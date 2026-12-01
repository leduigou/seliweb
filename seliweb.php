<?php
/*
 * Plugin Name: Seliweb-WP
 * Description: Gestion d'un S.E.L. Système d'Echange Local
 * Version: 1.3.10
 * Author: Philippe Le Duigou
 * Text Domain: seliweb
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SELIWEB_VERSION', '1.3.10' );
define( 'SELIWEB_DIR',     plugin_dir_path( __FILE__ ) );
define( 'SELIWEB_URL',     plugin_dir_url( __FILE__ ) );
// Chemin réel tel que WordPress l'a chargé (dossier/fichier.php) — ne pas
// supposer que le dossier s'appelle "seliweb" (cf. Seliweb_Updater).
define( 'SELIWEB_PLUGIN_FILE', plugin_basename( __FILE__ ) );

require_once SELIWEB_DIR . 'includes/class-database.php';
require_once SELIWEB_DIR . 'includes/class-parametres.php';
require_once SELIWEB_DIR . 'includes/class-groupes.php';
require_once SELIWEB_DIR . 'includes/class-paiements.php';
require_once SELIWEB_DIR . 'includes/class-annonces.php';
require_once SELIWEB_DIR . 'includes/class-transactions.php';
require_once SELIWEB_DIR . 'includes/class-cotisations.php';
require_once SELIWEB_DIR . 'includes/class-updater.php';
require_once SELIWEB_DIR . 'includes/class-front.php';
require_once SELIWEB_DIR . 'includes/class-recherche.php';
require_once SELIWEB_DIR . 'includes/class-contact.php';
require_once SELIWEB_DIR . 'includes/class-evenements.php';
require_once SELIWEB_DIR . 'includes/class-ordres-du-jour.php';
require_once SELIWEB_DIR . 'includes/class-membres.php';
require_once SELIWEB_DIR . 'includes/class-consentements.php';
require_once SELIWEB_DIR . 'includes/class-permissions.php';
require_once SELIWEB_DIR . 'includes/class-roles.php';
require_once SELIWEB_DIR . 'includes/class-mail-queue.php';
require_once SELIWEB_DIR . 'includes/class-inscription.php';
require_once SELIWEB_DIR . 'includes/class-adhesions.php';

Seliweb_Groupes::init();
Seliweb_Paiements::init();
Seliweb_Annonces::init();
Seliweb_Parametres::init();
Seliweb_Transactions::init();
Seliweb_Cotisations::init();
Seliweb_Updater::init();
Seliweb_Recherche::init();
Seliweb_Contact::init();
Seliweb_Evenements::init();
Seliweb_Ordres_Du_Jour::init();
Seliweb_Membres::init();
Seliweb_Consentements::init();
Seliweb_Permissions::init();
Seliweb_Roles::init();
Seliweb_Mail_Queue::init();
Seliweb_Adhesions::init();

class Seliweb {

    // Identifiant du jeton anti-spam du formulaire de signalement
    // (voir Seliweb_Contact::make_token()/token_age()).
    const SIGNAL_TOKEN_ACTION = 'seliweb_signal_send';

    public function __construct() {
        add_action( 'plugins_loaded',        array( $this, 'load_textdomain' ) );
        add_action( 'admin_init',            array( 'Seliweb_Database', 'install' ) );
        add_action( 'admin_init',            array( 'Seliweb_Database', 'heal_pages' ) );
        add_filter( 'display_post_states',   array( 'Seliweb_Database', 'page_states' ), 10, 2 );
        add_action( 'admin_menu',            array( $this, 'create_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_enqueue_scripts',    array( $this, 'enqueue_public_assets' ) );
        add_filter( 'plugin_action_links_' . SELIWEB_PLUGIN_FILE, array( $this, 'confirmer_desactivation' ) );
        add_action( 'init',                  array( $this, 'handle_contact_message' ) );
        add_action( 'init',                  array( $this, 'handle_signalement' ) );
        add_action( 'init',                  array( $this, 'handle_mon_compte_post' ) );

        // Rattachement au groupe par défaut à l'inscription
        add_action( 'user_register',         array( $this, 'rattacher_groupe_defaut' ) );

        // Suppression directe d'un compte WP membre Seliweb : bloquée (fiche
        // fantôme sinon — annonces/historique SEL orphelins). Renvoie vers
        // « Archiver » à la place (voir discussion RGPD/archivage).
        add_action( 'delete_user',           array( $this, 'bloquer_suppression_membre' ) );

        // Redirection connexion / déconnexion vers le front-end
        add_filter( 'login_redirect',        array( $this, 'redirect_apres_connexion' ), 10, 3 );
        add_action( 'wp_logout',             array( $this, 'redirect_apres_deconnexion' ) );

        // Bloque l'inscription native de WordPress (wp-login.php?action=register) :
        // un compte créé par ce formulaire échappe entièrement au formulaire
        // d'inscription Seliweb (pas de consentement, pas de rattachement à un
        // groupe si aucun groupe par défaut n'est configuré). "login_form_register"
        // se déclenche avant tout affichage/traitement de ce formulaire, en GET
        // comme en POST — redirige systématiquement vers l'inscription Seliweb,
        // qui affiche elle-même le message "inscriptions fermées" si besoin.
        add_action( 'login_form_register', array( $this, 'bloquer_inscription_native' ) );

        // Blocage de compte membre : refuse l'authentification, puis renvoie
        // vers la page de connexion front-end avec un message dédié.
        add_filter( 'authenticate',    array( $this, 'refuser_membre_bloque' ), 30 );
        add_action( 'wp_login_failed', array( $this, 'redirect_echec_connexion' ), 10, 2 );

        add_shortcode( 'seliweb_mon_compte',     array( $this, 'shortcode_mon_compte' ) );
        add_shortcode( 'seliweb_login',          array( $this, 'shortcode_login' ) );
        add_shortcode( 'seliweb_inscription',    array( $this, 'shortcode_inscription' ) );

        // WP-Cron : vérification quotidienne des annonces expirées
        add_action( 'seliweb_cron_expire', array( $this, 'cron_expire_annonces' ) );
        if ( ! wp_next_scheduled( 'seliweb_cron_expire' ) ) {
            wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', 'seliweb_cron_expire' );
        }
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'seliweb', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }

    public function enqueue_admin_assets( $hook ) {
        if ( strpos( $hook, 'seliweb' ) === false ) return;
        wp_enqueue_style(  'seliweb-admin', SELIWEB_URL . 'assets/css/admin.css',  array(), SELIWEB_VERSION );
        wp_enqueue_script( 'seliweb-admin', SELIWEB_URL . 'assets/js/admin.js', array( 'jquery' ), SELIWEB_VERSION, true );
        // Sélecteur d'image (médiathèque) sur l'écran Événements.
        if ( strpos( $hook, 'seliweb_evenements' ) !== false ) {
            wp_enqueue_media();
            // Écran « Ajouter une inscription » : réutilise le rendu des
            // champs de question du formulaire public (render_question_field()),
            // dont le style vit dans public.css, jamais chargé par défaut en admin.
            if ( ( $_GET['action'] ?? '' ) === 'inscrire' ) {
                wp_enqueue_style( 'seliweb-public', SELIWEB_URL . 'assets/css/public.css', array(), SELIWEB_VERSION );
            }
        }
    }

    public function enqueue_public_assets() {
        global $post;
        if ( ! is_a( $post, 'WP_Post' ) ) return;
        $has = has_shortcode( $post->post_content, 'seliweb_annonces' )
            || has_shortcode( $post->post_content, 'seliweb_mon_compte' )
            || has_shortcode( $post->post_content, 'seliweb_login' )
            || has_shortcode( $post->post_content, 'seliweb_inscription' )
            || has_shortcode( $post->post_content, 'seliweb_contact' )
            || has_shortcode( $post->post_content, 'seliweb_evenements' )
            // Page Annonces (liste + fiche détail) : pas de shortcode, elle est
            // rendue via le modèle de page fourni par le plugin (voir
            // swv_load_page_template() dans class-front.php). Sans ce test,
            // public.css — qui porte désormais tout le CSS de cette page,
            // indépendamment du thème actif — n'était jamais chargé ici.
            || in_array( get_page_template_slug( $post ), array( 'template-annonces.php', 'template-annonces-sel.php' ), true );
        if ( $has ) {
            wp_enqueue_style( 'seliweb-public', SELIWEB_URL . 'assets/css/public.css', array(), SELIWEB_VERSION );
        }
    }

    public function create_menu() {
        // Les 6 écrans partagés sont ouverts à la capacité technique
        // seliweb_backend (administrateurs + membres ayant au moins un
        // droit configuré dans Paramètres → Gestionnaires) : le menu reste
        // visible même sans droit sur un module précis, l'écran lui-même
        // affiche un refus poli (voir Seliweb_Permissions). Paramètres
        // reste réservé aux administrateurs Seliweb (administrateurs WP et
        // rôle « Administrateur Seliweb »), y compris sa visibilité.
        $cap = Seliweb_Permissions::CAP;
        add_menu_page( __('Seliweb','seliweb'), __('Seliweb','seliweb'), $cap, 'seliweb', array($this,'display_dashboard'), 'dashicons-networking', 2 );
        add_submenu_page( 'seliweb', __('Tableau de bord','seliweb'), __('Tableau de bord','seliweb'), $cap,              'seliweb',            array($this,'display_dashboard') );
        add_submenu_page( 'seliweb', __('Paramètres','seliweb'),      __('Paramètres','seliweb'),      Seliweb_Permissions::CAP_ADMIN, 'seliweb_parametres', array('Seliweb_Parametres','display') );
        add_submenu_page( 'seliweb', __('Annonces','seliweb'),        __('Annonces','seliweb'),        $cap,              'seliweb_annonces',   array('Seliweb_Annonces','display') );
        add_submenu_page( 'seliweb', __('Membres','seliweb'),         __('Membres','seliweb'),         $cap,              'seliweb_membres',    array($this,'display_membres') );
        if ( Seliweb_Transactions::sel_actif() ) {
            add_submenu_page( 'seliweb', __('Transactions','seliweb'), __('Transactions','seliweb'), $cap, 'seliweb_transactions', array('Seliweb_Transactions','display') );
        }
        if ( Seliweb_Cotisations::cotisations_actif() ) {
            add_submenu_page( 'seliweb', __('Trésorerie','seliweb'), __('Cotis. Abo.','seliweb'), $cap, 'seliweb_cotisations', array('Seliweb_Cotisations','display_cotisations') );
        }
        add_submenu_page( 'seliweb', __('C.A./Événements','seliweb'), __('C.A./Événements','seliweb'),      $cap,              'seliweb_evenements', array('Seliweb_Evenements','display') );
    }

    public function display_dashboard() {
        if ( ! Seliweb_Permissions::verifier_acces( 'dashboard', 'lire' ) ) return;
        include SELIWEB_DIR . 'templates/admin-dashboard.php';
    }
    public function display_membres() {
        if ( ! Seliweb_Permissions::verifier_acces( 'membres', 'lire' ) ) return;
        include SELIWEB_DIR . 'templates/admin-membres.php';
    }

    // ----------------------------------------------------------------
    // Rattachement au groupe par défaut à l'inscription
    // ----------------------------------------------------------------
    public function rattacher_groupe_defaut( $user_id ) {
        global $wpdb;
        $tm        = $wpdb->prefix . 'seliweb_membres';
        $groupe_id = Seliweb_Groupes::get_groupe_defaut_id();

        $existe = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $tm WHERE wp_user_id=%d", $user_id
        ) );

        if ( $existe ) {
            // Mettre à jour le groupe seulement si un groupe par défaut existe
            if ( $groupe_id ) {
                $wpdb->update( $tm, array( 'groupe_id' => $groupe_id ), array( 'wp_user_id' => $user_id ) );
            }
        } else {
            // Créer le membre dans tous les cas, avec ou sans groupe par défaut
            $wpdb->insert( $tm, array(
                'wp_user_id' => $user_id,
                'groupe_id'  => $groupe_id ?: null,
            ) );
        }
    }

    // ----------------------------------------------------------------
    // Confirmation avant désactivation du plugin (écran Extensions) :
    // la désactivation supprime les pages Seliweb et le menu de
    // navigation associé (voir seliweb_deactivate() /
    // Seliweb_Database::delete_pages_and_menu()) — aucune donnée n'est
    // perdue (tables intactes), tout est recréé à la réactivation, mais
    // un installateur qui « désactive pour tester » peut croire le
    // contraire en voyant ses pages disparaître.
    // ----------------------------------------------------------------
    public function confirmer_desactivation( $actions ) {
        if ( empty( $actions['deactivate'] ) ) {
            return $actions;
        }
        $message = __( "Désactiver Seliweb supprime les pages du site (Annonces, Connexion, Mon compte…) et le menu « Seliweb Navigation ».\n\nAucune donnée n'est perdue (tout reste en base) et les pages/le menu sont recréés à la réactivation, mais un menu recréé perd vos éventuelles modifications manuelles.\n\nContinuer ?", 'seliweb' );
        $actions['deactivate'] = preg_replace(
            '/<a /',
            '<a onclick="return confirm(\'' . esc_js( $message ) . '\');" ',
            $actions['deactivate'],
            1
        );
        return $actions;
    }

    // ----------------------------------------------------------------
    // Suppression WP bloquée pour un membre Seliweb (voir discussion
    // RGPD/archivage) : évite une fiche seliweb_membres orpheline (annonces,
    // écritures SEL, inscriptions… restant rattachées à un membre disparu).
    // L'admin est invité à archiver le membre à la place, ce qui bloque sa
    // connexion et dépublie ses annonces sans rien effacer.
    // ----------------------------------------------------------------
    public function bloquer_suppression_membre( $wp_user_id ) {
        global $wpdb;
        $tm        = $wpdb->prefix . 'seliweb_membres';
        $membre_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tm WHERE wp_user_id=%d", $wp_user_id ) );
        if ( ! $membre_id ) return; // pas un membre Seliweb : on laisse WordPress faire

        $url = admin_url( 'admin.php?page=seliweb_membres&action=edit&id=' . $membre_id );
        wp_die(
            sprintf(
                /* translators: %s: lien vers la fiche du membre */
                esc_html__( "Ce compte est un membre Seliweb : la suppression directe est désactivée pour éviter les incohérences (annonces, historique SEL orphelins…). Utilisez plutôt la case « Archiver » sur %s.", 'seliweb' ),
                '<a href="' . esc_url( $url ) . '">' . esc_html__( 'sa fiche membre', 'seliweb' ) . '</a>'
            ),
            esc_html__( 'Suppression bloquée', 'seliweb' ),
            array( 'back_link' => true )
        );
    }

    // ----------------------------------------------------------------
    // Redirection après connexion → page Mon compte front-end
    // ----------------------------------------------------------------
    public function redirect_apres_connexion( $redirect_to, $request, $user ) {
        // Ne pas rediriger les administrateurs (WordPress et Seliweb) : ils vont à l'administration.
        if ( is_wp_error( $user ) || Seliweb_Permissions::est_admin( $user ) ) {
            return $redirect_to;
        }
        $url = $this->get_page_url_par_shortcode( 'seliweb_mon_compte' );
        return $url ?: $redirect_to;
    }

    // ----------------------------------------------------------------
    // Redirection après déconnexion → page de connexion front-end
    // ----------------------------------------------------------------
    public function redirect_apres_deconnexion() {
        if ( is_admin() ) return;
        $url = $this->get_page_url_par_shortcode( 'seliweb_login' );
        if ( $url ) {
            wp_safe_redirect( $url );
            exit;
        }
    }

    // ----------------------------------------------------------------
    // Bloque wp-login.php?action=register (voir le hook login_form_register
    // ci-dessus) : redirige vers le formulaire d'inscription Seliweb, seul
    // point d'entrée garantissant consentement + rattachement au groupe.
    // ----------------------------------------------------------------
    public function bloquer_inscription_native() {
        $url = $this->get_page_url_par_shortcode( 'seliweb_inscription' );
        wp_safe_redirect( $url ?: home_url( '/' ) );
        exit;
    }

    // ----------------------------------------------------------------
    // Refuse l'authentification si le membre est marqué "bloqué"
    // ----------------------------------------------------------------
    public function refuser_membre_bloque( $user ) {
        if ( ! ( $user instanceof WP_User ) ) {
            return $user; // identifiants déjà invalides, ou pas encore résolus
        }
        global $wpdb;
        $tm     = $wpdb->prefix . 'seliweb_membres';
        $bloque = (int) $wpdb->get_var( $wpdb->prepare( "SELECT bloque FROM $tm WHERE wp_user_id=%d", $user->ID ) );
        if ( $bloque ) {
            return new WP_Error( 'seliweb_bloque', __( 'Compte bloqué.', 'seliweb' ) );
        }
        return $user;
    }

    // ----------------------------------------------------------------
    // Échec de connexion depuis la page de connexion front-end : on y
    // reste plutôt que de tomber sur l'écran wp-login.php par défaut.
    // Identifié par le champ caché du formulaire, et non par le referer,
    // que certains navigateurs/extensions/politiques de confidentialité
    // suppriment (ce qui renvoyait alors vers l'écran WordPress natif).
    // ----------------------------------------------------------------
    public function redirect_echec_connexion( $username, $error = null ) {
        if ( empty( $_POST['seliweb_login_form'] ) ) {
            return; // ne concerne pas notre formulaire (ex. wp-admin)
        }
        $login_url = $this->get_page_url_par_shortcode( 'seliweb_login' );
        if ( ! $login_url ) return;

        $code   = ( $error instanceof WP_Error ) ? $error->get_error_code() : '';
        $motif  = ( $code === 'seliweb_bloque' ) ? 'blocked' : 'failed';
        wp_safe_redirect( add_query_arg( 'login', $motif, $login_url ) );
        exit;
    }

    // ----------------------------------------------------------------
    // Utilitaire : trouver l'URL d'une page contenant un shortcode
    // ----------------------------------------------------------------
    private function get_page_url_par_shortcode( $shortcode ) {
        global $wpdb;
        $page_id = $wpdb->get_var( $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_status='publish' AND post_type='page'
               AND post_content LIKE %s LIMIT 1",
            '%' . $wpdb->esc_like( $shortcode ) . '%'
        ) );
        return $page_id ? get_permalink( $page_id ) : '';
    }

    // ----------------------------------------------------------------
    // Shortcode [seliweb_login]
    // Affiche un formulaire connexion + lien création de compte
    // ----------------------------------------------------------------
    public function shortcode_login( $atts ) {
        if ( is_admin() || ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) ) {
            return '<p><em>' . esc_html__( 'Formulaire de connexion Seliweb (prévisualisation désactivée).', 'seliweb' ) . '</em></p>';
        }
        if ( is_user_logged_in() && ! is_preview() ) {
            $url = $this->get_page_url_par_shortcode( 'seliweb_mon_compte' );
            if ( $url ) { wp_safe_redirect( $url ); exit; }
        }

        // Lien « S'inscrire » ou « Demander à adhérer » selon ce qui est ouvert (aucun si tout est fermé).
        $lien_entree = Seliweb_Inscription::lien_entree();

        ob_start(); ?>
        <div class="seliweb-wrap">

            <?php if ( isset( $_GET['login'] ) && $_GET['login'] === 'blocked' ) : ?>
                <div class="seliweb-notice" style="background:#fff5f5;border-left:4px solid #b32d2e;padding:10px 14px;border-radius:4px;margin-bottom:16px;color:#b32d2e;">
                    <?php esc_html_e( 'Compte bloqué. Veuillez contacter l\'administrateur.', 'seliweb' ); ?>
                </div>
            <?php elseif ( isset( $_GET['login'] ) && $_GET['login'] === 'failed' ) : ?>
                <div class="seliweb-notice" style="background:#fff5f5;border-left:4px solid #b32d2e;padding:10px 14px;border-radius:4px;margin-bottom:16px;color:#b32d2e;">
                    <?php esc_html_e( 'Identifiant ou mot de passe incorrect.', 'seliweb' ); ?>
                </div>
            <?php endif; ?>

            <?php if ( isset( $_GET['registered'] ) ) : ?>
                <div class="seliweb-notice seliweb-notice-ok">
                    <?php esc_html_e( "Inscription réussie ! Un mot de passe a été envoyé sur votre boîte mail. Vous pouvez maintenant vous connecter.", 'seliweb' ); ?>
                </div>
            <?php endif; ?>

            <?php if ( isset( $_GET['checkemail'] ) && $_GET['checkemail'] === 'confirm' ) : ?>
                <div class="seliweb-notice seliweb-notice-ok">
                    <?php esc_html_e( 'Un email vous a été envoyé avec un lien de réinitialisation de mot de passe.', 'seliweb' ); ?>
                </div>
            <?php endif; ?>

            <div class="seliweb-login-box" style="max-width:420px;background:#fff;border:1px solid #e0e0e0;border-radius:6px;padding:28px;">
                <h2 style="font-size:1.15rem;margin-bottom:16px;padding-bottom:10px;border-bottom:2px solid #e0e0e0;color:var(--color-primary,#1d6a4a);">
                    <?php esc_html_e( 'Connexion', 'seliweb' ); ?>
                </h2>
                <form method="post" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>">
                    <input type="hidden" name="seliweb_login_form" value="1">
                    <input type="hidden" name="redirect_to"
                           value="<?php echo esc_attr( $this->get_page_url_par_shortcode('seliweb_mon_compte') ?: home_url('/') ); ?>">
                    <div class="seliweb-field">
                        <label for="sel_login_user"><?php esc_html_e( 'Identifiant ou email', 'seliweb' ); ?></label>
                        <input type="text" id="sel_login_user" name="log" class="seliweb-input" required autocomplete="username">
                    </div>
                    <div class="seliweb-field">
                        <label for="sel_login_pwd"><?php esc_html_e( 'Mot de passe', 'seliweb' ); ?></label>
                        <div class="seliweb-pwd-wrap">
                            <input type="password" id="sel_login_pwd" name="pwd" class="seliweb-input" required autocomplete="current-password">
                            <button type="button" class="seliweb-pwd-toggle"
                                    aria-label="<?php esc_attr_e( 'Afficher le mot de passe', 'seliweb' ); ?>"
                                    aria-pressed="false"
                                    onclick="var i=document.getElementById('sel_login_pwd'),show=i.type==='password';i.type=show?'text':'password';this.setAttribute('aria-pressed',show?'true':'false');this.classList.toggle('seliweb-pwd-toggle-active',show);">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="seliweb-field">
                        <label>
                            <input type="checkbox" name="rememberme" value="forever">
                            <?php esc_html_e( 'Se souvenir de moi', 'seliweb' ); ?>
                        </label>
                    </div>
                    <div style="margin-top:12px;">
                        <button type="submit" name="wp-submit" class="seliweb-btn">
                            <?php esc_html_e( 'Se connecter', 'seliweb' ); ?>
                        </button>
                    </div>
                    <p style="margin-top:12px;font-size:.88rem;">
                        <a href="<?php echo esc_url( wp_lostpassword_url( add_query_arg( 'checkemail', 'confirm', get_permalink() ) ) ); ?>">
                            <?php esc_html_e( 'Mot de passe oublié ?', 'seliweb' ); ?>
                        </a>
                    </p>
                </form>

                <?php if ( $lien_entree ) : ?>
                <p style="margin-top:16px;padding-top:14px;border-top:1px solid #e0e0e0;font-size:.9rem;color:#555;">
                    <?php esc_html_e( "Pas encore de compte ?", 'seliweb' ); ?>
                    <a href="<?php echo esc_url( $lien_entree['url'] ); ?>" style="font-weight:600;">
                        <?php echo esc_html( $lien_entree['label'] ); ?>
                    </a>
                </p>
                <?php endif; ?>
            </div>

        </div>
        <?php
        return ob_get_clean();
    }


    // ----------------------------------------------------------------
    // Shortcode [seliweb_inscription]
    // ----------------------------------------------------------------
    public function shortcode_inscription( $atts ) {
        // Formulaire commun avec la demande d'adhésion (voir Seliweb_Inscription).
        return Seliweb_Inscription::formulaire( 'inscription' );
    }

    // ----------------------------------------------------------------
    // Shortcode [seliweb_annonces] — supprimé, affichage délégué au thème
    // ----------------------------------------------------------------

    // ----------------------------------------------------------------
    // Shortcode [seliweb_mon_compte]
    // ----------------------------------------------------------------
    public function shortcode_mon_compte( $atts ) {
        if ( is_admin() || ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) ) {
            return '<p><em>' . esc_html__( 'Espace membre Seliweb (prévisualisation désactivée).', 'seliweb' ) . '</em></p>';
        }
        ob_start();
        include SELIWEB_DIR . 'templates/public-mon-compte.php';
        return ob_get_clean();
    }

    // ----------------------------------------------------------------
    // WP-Cron : passage automatique des annonces expirées
    // ----------------------------------------------------------------
    public function cron_expire_annonces() {
        global $wpdb;
        $ta = $wpdb->prefix . 'seliweb_annonces';
        $ts = $wpdb->prefix . 'seliweb_statuts';

        $statut_expire  = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $ts WHERE slug=%s LIMIT 1", 'expire'
        ) );
        $statut_repondu = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $ts WHERE slug=%s LIMIT 1", 'repondu'
        ) );

        if ( ! $statut_expire ) return;

        $nb = $wpdb->query( $wpdb->prepare(
            "UPDATE $ta
             SET statut_id = %d
             WHERE date_expiration IS NOT NULL
               AND date_expiration < CURDATE()
               AND statut_id != %d
               AND ( statut_id != %d OR statut_id IS NULL )",
            $statut_expire,
            $statut_expire,   // déjà expiré → on ne retouche pas
            $statut_repondu ?? 0  // statut Répondu → on ne touche pas non plus
        ) );

        // Log discret dans les options WP pour suivi
        update_option( 'seliweb_cron_last_run', array(
            'date'              => current_time('mysql'),
            'annonces_expirees' => (int) $nb,
        ) );
    }

    // ----------------------------------------------------------------
    // Envoi message de contact — hook init
    // ----------------------------------------------------------------
    public function handle_contact_message() {
        if ( is_admin() ) return;
        if ( ! isset( $_POST['seliweb_envoyer_message'] ) ) return;

        $annonce_id = intval( $_POST['annonce_id'] );
        if ( ! wp_verify_nonce( $_POST['seliweb_contact_nonce'] ?? '', 'seliweb_contact_' . $annonce_id ) ) return;
        if ( ! is_user_logged_in() ) return;

        global $wpdb;
        $ta = $wpdb->prefix . 'seliweb_annonces';
        $tm = $wpdb->prefix . 'seliweb_membres';

        $annonce = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $ta WHERE id=%d", $annonce_id ) );
        if ( ! $annonce ) return;

        $destinataire = $wpdb->get_row( $wpdb->prepare(
            "SELECT u.user_email, u.display_name FROM $tm m
             LEFT JOIN {$wpdb->users} u ON u.ID=m.wp_user_id WHERE m.id=%d", $annonce->membre_id
        ) );
        if ( ! $destinataire || ! $destinataire->user_email ) return;

        $expediteur = wp_get_current_user();
        $message    = sanitize_textarea_field( wp_unslash( $_POST['message'] ) );

        // Charger la config mail contact_annonce
        $tp       = $wpdb->prefix . 'seliweb_parametres';
        $cfg_rows = $wpdb->get_results( "SELECT cle, valeur FROM $tp WHERE cle LIKE 'mail\_contact\_%'" );
        $cfg      = array();
        foreach ( $cfg_rows as $r ) $cfg[ $r->cle ] = $r->valeur;

        $from_email = $cfg['mail_contact_from_email'] ?? '';
        $from_name  = $cfg['mail_contact_from_name']  ?? '';
        $sujet_tpl  = $cfg['mail_contact_subject']    ?? '';
        $intro      = $cfg['mail_contact_intro']       ?? '';
        $signature  = $cfg['mail_contact_signature']   ?? '';

        $default_subject = sprintf( '[%s] Message concernant votre annonce : {titre}', get_bloginfo('name') );
        if ( ! $sujet_tpl ) $sujet_tpl = $default_subject;
        $sujet = str_replace( '{titre}', $annonce->titre, $sujet_tpl );

        $corps_systeme = sprintf(
            __("Bonjour %s,\n\n%s (%s) vous a envoyé un message concernant \"%s\" :\n\n%s",'seliweb'),
            $destinataire->display_name, $expediteur->display_name, $expediteur->user_email, $annonce->titre, $message
        );
        $corps = trim( ( $intro ? $intro . "\n\n" : '' ) . $corps_systeme . ( $signature ? "\n\n" . $signature : '' ) );

        // Coordonnées de l'expéditeur ajoutées en bas du message, pour que le
        // destinataire sache à qui il répond sans avoir à consulter la fiche
        // du membre en admin. N° SEL si l'expéditeur appartient au groupe SEL
        // (identifiant qui a du sens pour lui), sinon ID WP en repli.
        $expediteur_membre = $wpdb->get_row( $wpdb->prepare(
            "SELECT m.civilite, m.ville, m.groupe_id, m.numero_sel, g.nom AS groupe_nom
             FROM $tm m LEFT JOIN {$wpdb->prefix}seliweb_groupes g ON g.id = m.groupe_id
             WHERE m.wp_user_id = %d",
            $expediteur->ID
        ) );

        $civilite_label = '';
        if ( $expediteur_membre ) {
            if ( 'Mr' === $expediteur_membre->civilite )       $civilite_label = __( 'M.', 'seliweb' );
            elseif ( 'Mme' === $expediteur_membre->civilite )  $civilite_label = __( 'Mme', 'seliweb' );
        }

        $expediteur_sel = false;
        if ( $expediteur_membre && class_exists( 'Seliweb_Transactions' ) ) {
            $sel_info       = Seliweb_Transactions::get_sel_info();
            $expediteur_sel = $sel_info['actif'] && $sel_info['groupe_id'] > 0
                && (int) $expediteur_membre->groupe_id === $sel_info['groupe_id'];
        }
        $identifiant_label = $expediteur_sel
            ? sprintf( __( 'N° SEL : %s', 'seliweb' ), $expediteur_membre->numero_sel ?: '—' )
            : sprintf( __( 'ID WP : %d', 'seliweb' ), $expediteur->ID );

        $fiche_expediteur = "——\n" . implode( "\n", array(
            __( 'Civilité', 'seliweb' ) . ' : ' . ( $civilite_label ?: '—' ),
            __( 'Nom', 'seliweb' )      . ' : ' . ( $expediteur->last_name  ?: '—' ),
            __( 'Prénom', 'seliweb' )   . ' : ' . ( $expediteur->first_name ?: '—' ),
            __( 'Ville', 'seliweb' )    . ' : ' . ( ( $expediteur_membre->ville ?? '' ) ?: '—' ),
            __( 'Groupe', 'seliweb' )   . ' : ' . ( ( $expediteur_membre->groupe_nom ?? '' ) ?: '—' ),
            $identifiant_label,
        ) );
        $corps .= "\n\n" . $fiche_expediteur;

        $headers = array(
            'Reply-To: ' . $expediteur->display_name . ' <' . $expediteur->user_email . '>',
        );
        if ( $from_email && is_email( $from_email ) ) {
            $headers[] = 'From: ' . ( $from_name ? $from_name . ' <' . $from_email . '>' : $from_email );
        }

        wp_mail( $destinataire->user_email, $sujet, $corps, $headers );

        wp_safe_redirect( add_query_arg('seliweb_message_envoye','1', wp_get_referer() ?: home_url()) );
        exit;
    }

    // ----------------------------------------------------------------
    // Signalement d'une annonce — hook init
    // ----------------------------------------------------------------
    public function handle_signalement() {
        if ( is_admin() ) return;
        if ( ! isset( $_POST['seliweb_signaler_annonce'] ) ) return;

        $annonce_id = intval( $_POST['annonce_id'] ?? 0 );
        if ( ! wp_verify_nonce( $_POST['seliweb_signal_nonce'] ?? '', 'seliweb_signal_' . $annonce_id ) ) return;

        // Anti-spam : même mécanisme que le formulaire de contact — pot de
        // miel + jeton horodaté (rejet si <3s ou >3h). En cas de détection,
        // on simule un envoi réussi pour ne pas alerter le robot.
        $age = Seliweb_Contact::token_age( wp_unslash( $_POST['seliweb_ts'] ?? '' ), self::SIGNAL_TOKEN_ACTION );
        if ( ! empty( $_POST['seliweb_site_url'] ) || $age === false || $age < 3 || $age > 10800 ) {
            wp_safe_redirect( add_query_arg( 'seliweb_signal_envoye', '1', wp_get_referer() ?: home_url() ) );
            exit;
        }

        // Anti-spam : limite de fréquence par IP (3 signalements / heure max).
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if ( $ip ) {
            $rl_key   = 'seliweb_signal_rl_' . md5( $ip );
            $rl_count = (int) get_transient( $rl_key );
            if ( $rl_count >= 3 ) {
                wp_safe_redirect( add_query_arg( 'seliweb_signal_envoye', '1', wp_get_referer() ?: home_url() ) );
                exit;
            }
            set_transient( $rl_key, $rl_count + 1, HOUR_IN_SECONDS );
        }

        global $wpdb;
        $ta      = $wpdb->prefix . 'seliweb_annonces';
        $tc      = $wpdb->prefix . 'seliweb_categories';
        $tr      = $wpdb->prefix . 'seliweb_rubriques';
        $annonce = $wpdb->get_row( $wpdb->prepare(
            "SELECT a.id, a.titre, a.type_annonce, c.nom AS cat_nom, c.slug AS cat_slug, r.nom AS rub_nom
             FROM $ta a
             LEFT JOIN $tc c ON c.id = a.categorie_id
             LEFT JOIN $tr r ON r.id = a.rubrique_id
             WHERE a.id=%d",
            $annonce_id
        ) );
        if ( ! $annonce ) return;

        // Catégorie "Annonces" : on affiche Offre/Demande plutôt que le nom
        // générique de la catégorie (même logique que le filtre front-end,
        // voir class-front.php : cat_slug==='annonces' && type_annonce).
        $categorie_affichee = ( $annonce->cat_slug === 'annonces' && $annonce->type_annonce )
            ? ( $annonce->type_annonce === 'offre' ? __( 'Offre', 'seliweb' ) : __( 'Demande', 'seliweb' ) )
            : $annonce->cat_nom;

        $raison = sanitize_textarea_field( wp_unslash( $_POST['raison'] ?? '' ) );

        $tp       = $wpdb->prefix . 'seliweb_parametres';
        $cfg_rows = $wpdb->get_results( "SELECT cle, valeur FROM $tp WHERE cle LIKE 'mail\_signal\_%'" );
        $cfg      = array();
        foreach ( $cfg_rows as $r ) $cfg[ $r->cle ] = $r->valeur;

        $to_email      = trim( $cfg['mail_signal_to_email']      ?? '' );
        $from_email    = trim( $cfg['mail_signal_from_email']    ?? '' );
        $from_name     = trim( $cfg['mail_signal_from_name']     ?? '' );
        $sujet_tpl     = trim( $cfg['mail_signal_subject']       ?? '' );
        $avertissement = trim( $cfg['mail_signal_avertissement'] ?? '' );
        $prompt        = trim( $cfg['mail_signal_prompt']        ?? '' );
        $signature     = trim( $cfg['mail_signal_signature']     ?? '' );

        if ( ! $to_email || ! is_email( $to_email ) ) {
            $to_email = get_option( 'admin_email' );
        }

        $default_avertissement = __( "Toute annonce qui présente des caractéristiques contraires à la loi telles que pornographie, racisme, incitation à la haine, à la xénophobie, à la violence, vantant des produits illicites, incitant à l'intrusion dans des systèmes informatiques, atteinte aux droits d'auteur, etc. n'a pas sa place sur ce site.", 'seliweb' );
        $default_prompt        = __( "Vous allez signaler une annonce au webmaster de ce site. Merci d'en préciser les raisons.", 'seliweb' );

        $sujet = $sujet_tpl ?: sprintf( '[%s] %s', get_bloginfo('name'), __( "Signalement d'une annonce", 'seliweb' ) );

        if ( is_user_logged_in() ) {
            $user   = wp_get_current_user();
            $prenom = get_user_meta( $user->ID, 'first_name', true );
            $nom    = get_user_meta( $user->ID, 'last_name',  true );
            $declarant = sprintf(
                "ID : %d\n%s\n%s\n%s",
                $user->ID,
                __( 'Nom : ', 'seliweb' ) . trim( $prenom . ' ' . $nom ),
                __( 'Email : ', 'seliweb' ) . $user->user_email,
                ''
            );
        } else {
            $declarant = __( 'Visiteur non connecté', 'seliweb' );
        }

        $corps_systeme = sprintf(
            "%s %d\n%s %s\n%s %s\n%s %s\n\n%s\n%s\n\n%s\n%s",
            __( 'N° annonce :', 'seliweb' ), $annonce->id,
            __( 'Titre :', 'seliweb' ), $annonce->titre,
            __( 'Catégorie :', 'seliweb' ), $categorie_affichee,
            __( 'Rubrique :', 'seliweb' ), $annonce->rub_nom ?: '—',
            __( 'Déclarant :', 'seliweb' ), trim( $declarant ),
            __( 'Raison invoquée :', 'seliweb' ), $raison
        );

        $parts = array();
        if ( $avertissement ) $parts[] = $avertissement;
        elseif ( ! $avertissement ) $parts[] = $default_avertissement;
        if ( $prompt ) $parts[] = $prompt;
        elseif ( ! $prompt ) $parts[] = $default_prompt;
        $parts[] = $corps_systeme;
        if ( $signature ) $parts[] = $signature;
        $corps = implode( "\n\n", $parts );

        $headers = array();
        if ( $from_email && is_email( $from_email ) ) {
            $headers[] = 'From: ' . ( $from_name ? $from_name . ' <' . $from_email . '>' : $from_email );
        }

        wp_mail( $to_email, $sujet, $corps, $headers );

        wp_safe_redirect( add_query_arg( 'seliweb_signal_envoye', '1', wp_get_referer() ?: home_url() ) );
        exit;
    }

    // ----------------------------------------------------------------
    // POST espace membre — hook init
    // ----------------------------------------------------------------
    public function handle_mon_compte_post() {
        if ( is_admin() ) return;
        if ( ! is_user_logged_in() ) return;

        global $wpdb;
        $ta  = $wpdb->prefix . 'seliweb_annonces';
        $tap = $wpdb->prefix . 'seliweb_annonces_prix';
        $tm  = $wpdb->prefix . 'seliweb_membres';
        $wp_user_id = get_current_user_id();

        // URL propre de la page Mon compte, résolue par ID stocké : ce hook
        // tourne sur `init`, avant que WordPress n'ait déterminé la page
        // courante, donc get_permalink() sans argument y renvoie toujours
        // false — et add_query_arg() retombe alors sur l'URL de la requête
        // en cours (avec sel_action/sel_id/_wpnonce), d'où des redirections
        // qui gardaient l'action de suppression dans l'URL.
        $ids      = get_option( 'seliweb_page_ids', array() );
        $page_url = ! empty( $ids['seliweb_mon_compte'] )
            ? get_permalink( (int) $ids['seliweb_mon_compte'] )
            : home_url( '/' );

        // --- Profil ---
        if ( isset( $_POST['seliweb_nonce_profil'] )
             && wp_verify_nonce( $_POST['seliweb_nonce_profil'], 'seliweb_profil_' . $wp_user_id ) ) {

            $civilite    = in_array( $_POST['civilite'] ?? '', array('Mr','Mme') ) ? $_POST['civilite'] : null;
            $nom         = sanitize_text_field( wp_unslash( $_POST['nom']          ?? '' ) );
            $prenom      = sanitize_text_field( wp_unslash( $_POST['prenom']       ?? '' ) );
            $organisme   = sanitize_text_field( wp_unslash( $_POST['organisme']    ?? '' ) );
            $tel_port    = sanitize_text_field( wp_unslash( $_POST['tel_portable'] ?? '' ) );
            $tel_fixe    = sanitize_text_field( wp_unslash( $_POST['tel_fixe']     ?? '' ) );
            $email       = sanitize_email( wp_unslash( $_POST['user_email']        ?? '' ) );
            $adresse1    = sanitize_text_field( wp_unslash( $_POST['adresse1']     ?? '' ) );
            $adresse2    = sanitize_text_field( wp_unslash( $_POST['adresse2']     ?? '' ) );
            $ville       = sanitize_text_field( wp_unslash( $_POST['ville']        ?? '' ) );
            $cp          = sanitize_text_field( wp_unslash( $_POST['code_postal']  ?? '' ) );
            $new_pwd  = $_POST['new_password']         ?? '';
            $new_pwd2 = $_POST['new_password_confirm']  ?? '';
            $date_naissance_raw = sanitize_text_field( wp_unslash( $_POST['date_naissance'] ?? '' ) );
            $date_naissance = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_naissance_raw ) ? $date_naissance_raw : null;


            // Mettre à jour l'email WP si valide et non déjà utilisé par un autre
            if ( $email && is_email( $email ) ) {
                $existing = email_exists( $email );
                if ( ! $existing || $existing == $wp_user_id ) {
                    wp_update_user( array( 'ID' => $wp_user_id, 'user_email' => $email ) );
                }
            }

            // Mettre à jour les champs WP : nom, prénom, display_name, organisme
            if ( $nom && $prenom ) {
                wp_update_user( array(
                    'ID'           => $wp_user_id,
                    'first_name'   => $prenom,
                    'last_name'    => $nom,
                    'display_name' => $prenom . ' ' . $nom,
                ) );
            }
            update_user_meta( $wp_user_id, 'seliweb_organisme', $organisme );

            // Mettre à jour le mot de passe si renseigné
            // On utilise wp_update_user() et non wp_set_password() qui déconnecte l'utilisateur
            if ( ! empty( $new_pwd ) && strlen( $new_pwd ) >= 6 && $new_pwd === $new_pwd2 ) {
                wp_update_user( array( 'ID' => $wp_user_id, 'user_pass' => $new_pwd ) );
            }

            // Mettre à jour seliweb_membres (champs SEL uniquement)
            $data_membre = array(
                'civilite'       => $civilite,
                'tel_portable'   => $tel_port,
                'tel_fixe'       => $tel_fixe,
                'adresse1'       => $adresse1,
                'adresse2'       => $adresse2,
                'ville'          => $ville,
                'code_postal'    => $cp,
                'date_naissance' => $date_naissance,
            );
            $existe_membre = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $tm WHERE wp_user_id=%d", $wp_user_id
            ) );
            if ( $existe_membre ) {
                $wpdb->update( $tm, $data_membre, array( 'wp_user_id' => $wp_user_id ) );
            } else {
                $data_membre['wp_user_id'] = $wp_user_id;
                $wpdb->insert( $tm, $data_membre );
            }

            // Mettre à jour ou créer seliweb_inscriptions
            $ti = $wpdb->prefix . 'seliweb_inscriptions';
            $data_ins = array(
                'civilite'     => $civilite,
                'nom'          => $nom,
                'prenom'       => $prenom,
                'organisme'    => $organisme,
                'tel_portable' => $tel_port,
                'tel_fixe'     => $tel_fixe,
                'adresse1'     => $adresse1,
                'adresse2'     => $adresse2,
                'ville'        => $ville,
                'code_postal'  => $cp,
            );
            $existe_ins = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $ti WHERE wp_user_id=%d LIMIT 1", $wp_user_id
            ) );
            if ( $existe_ins ) {
                $wpdb->update( $ti, $data_ins, array( 'wp_user_id' => $wp_user_id ) );
            } else {
                $data_ins['wp_user_id'] = $wp_user_id;
                $wpdb->insert( $ti, $data_ins );
            }

            // Photo de profil
            if ( ! empty( $_FILES['seliweb_photo']['name'] ) && $_FILES['seliweb_photo']['error'] === UPLOAD_ERR_OK ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
                $att_id = media_handle_upload( 'seliweb_photo', 0 );
                if ( ! is_wp_error( $att_id ) ) {
                    $old_id = (int) get_user_meta( $wp_user_id, 'seliweb_photo_id', true );
                    if ( $old_id ) wp_delete_attachment( $old_id, true );
                    update_user_meta( $wp_user_id, 'seliweb_photo_id', $att_id );
                }
            }
            if ( isset( $_POST['delete_photo'] ) && (int) $_POST['delete_photo'] === 1 ) {
                $old_id = (int) get_user_meta( $wp_user_id, 'seliweb_photo_id', true );
                if ( $old_id ) wp_delete_attachment( $old_id, true );
                delete_user_meta( $wp_user_id, 'seliweb_photo_id' );
            }

            wp_safe_redirect( add_query_arg( array('sel_action'=>'profil','sel_saved_profil'=>'1'), $page_url ) );
            exit;
        }

        // --- Préférences membre ---
        if ( isset( $_POST['seliweb_nonce_prefs'] )
             && wp_verify_nonce( $_POST['seliweb_nonce_prefs'], 'seliweb_prefs_' . $wp_user_id ) ) {

            $notif_groupes_post = isset( $_POST['notif_groupes'] ) && is_array( $_POST['notif_groupes'] )
                ? array_filter( array_map( 'intval', $_POST['notif_groupes'] ) ) : array();

            $wpdb->update( $tm, array(
                'notif_groupes'    => $notif_groupes_post ? implode( ',', $notif_groupes_post ) : null,
                'show_email'       => isset( $_POST['show_email'] )       ? 1 : 0,
                'show_tel_portable'=> isset( $_POST['show_tel_portable'] ) ? 1 : 0,
                'show_tel_fixe'    => isset( $_POST['show_tel_fixe'] )    ? 1 : 0,
                'show_adresse'     => isset( $_POST['show_adresse'] )     ? 1 : 0,
            ), array( 'wp_user_id' => $wp_user_id ) );

            wp_safe_redirect( add_query_arg( array( 'sel_action' => 'prefs', 'sel_saved_prefs' => '1' ), $page_url ) );
            exit;
        }

        // --- Annonce membre ---
        if ( isset( $_POST['seliweb_nonce_annonce'] )
             && wp_verify_nonce( $_POST['seliweb_nonce_annonce'], 'seliweb_annonce_membre' ) ) {

            $membre = $wpdb->get_row( $wpdb->prepare(
                "SELECT m.*, g.limite_annonces FROM $tm m
                 LEFT JOIN {$wpdb->prefix}seliweb_groupes g ON g.id=m.groupe_id
                 WHERE m.wp_user_id=%d LIMIT 1", $wp_user_id
            ) );
            if ( ! $membre ) return;

            $monnaies_ok = array();
            if ( $membre->groupe_id ) {
                $monnaies_ok = $wpdb->get_col( $wpdb->prepare(
                    "SELECT monnaie_id FROM {$wpdb->prefix}seliweb_groupes_monnaies WHERE groupe_id=%d",
                    $membre->groupe_id
                ) );
            }

            $id_post = intval( $_POST['annonce_id'] ?? 0 );
            $is_new  = ( $id_post === 0 );

            // Un membre sans groupe n'a aucun droit de publication — à ne pas
            // confondre avec "limite_annonces" vide/0, qui signifie "illimité"
            // pour un groupe réel (cf. class-groupes.php). Sans cette garde,
            // un membre sans groupe (ex. inscrit via wp-login.php?action=register
            // avant le blocage ci-dessus, ou groupe retiré depuis) héritait par
            // erreur d'annonces illimitées via ce même cast.
            if ( $is_new && ! $membre->groupe_id ) {
                wp_safe_redirect( add_query_arg( 'sel_error', 'sans_groupe', wp_get_referer() ?: $page_url ) );
                exit;
            }

            $nb     = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM $ta WHERE membre_id=%d", $membre->id) );
            $limite = (int) ( $membre->limite_annonces ?? 0 );
            if ( $is_new && $limite > 0 && $nb >= $limite ) {
                wp_safe_redirect( add_query_arg('sel_limite','1', wp_get_referer() ?: $page_url) );
                exit;
            }

            $cat_id_f   = intval( $_POST['categorie_id'] );
            $rub_id_f   = ! empty($_POST['rubrique_id']) ? intval($_POST['rubrique_id']) : null;
            $statut_f   = ! empty($_POST['statut_id']) ? intval($_POST['statut_id']) : null;
            $date_exp_f = ! empty($_POST['date_expiration']) ? sanitize_text_field($_POST['date_expiration']) : null;

            // Validation : rubrique obligatoire
            if ( $cat_id_f && ! $rub_id_f ) {
                wp_safe_redirect( add_query_arg( array(
                    'sel_action' => $id_post ? 'modifier' : 'creer',
                    'sel_id'     => $id_post ?: '',
                    'sel_error'  => 'no_rubrique',
                ), $page_url ) );
                exit;
            }

            // Validation : catégorie restreinte à des groupes n'incluant pas
            // celui du membre — ne jamais faire confiance au <select> du
            // formulaire, un groupe sans droit de voir ne doit pas pouvoir
            // publier dedans non plus.
            if ( $cat_id_f ) {
                $cat_row_f = $wpdb->get_row( $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}seliweb_categories WHERE id=%d", $cat_id_f
                ) );
                if ( ! Seliweb_Annonces::categorie_visible_pour( $cat_row_f, (int) $membre->groupe_id ) ) {
                    wp_safe_redirect( add_query_arg( array(
                        'sel_action' => $id_post ? 'modifier' : 'creer',
                        'sel_id'     => $id_post ?: '',
                        'sel_error'  => 'categorie_interdite',
                    ), $page_url ) );
                    exit;
                }
            }

            // Validation : date expiration incohérente
            if ( $date_exp_f && $date_exp_f < date('Y-m-d') ) {
                $slug_f = $statut_f ? $wpdb->get_var( $wpdb->prepare(
                    "SELECT slug FROM {$wpdb->prefix}seliweb_statuts WHERE id=%d", $statut_f
                ) ) : '';
                if ( $slug_f !== 'expire' ) {
                    wp_safe_redirect( add_query_arg( array(
                        'sel_action' => $id_post ? 'modifier' : 'creer',
                        'sel_id'     => $id_post ?: '',
                        'sel_error'  => 'bad_date',
                    ), $page_url ) );
                    exit;
                }
            }

            // Validation : cohérence du choix de photo (voir aussi
            // Seliweb_Annonces::save_annonce_photos() qui applique la même
            // logique de secours côté serveur) —
            //  - pas de photo du tout  => "image de la rubrique" doit être coché ;
            //  - 2 photos ou plus      => une doit être désignée comme principale.
            $ta_photos_f      = $wpdb->prefix . 'seliweb_annonces_photos';
            $choix_photo_f    = sanitize_text_field( $_POST['photo_principale'] ?? '' );
            $a_supprimer_f    = array_map( 'intval', (array) ( $_POST['supprimer_photo'] ?? array() ) );
            $existantes_kept_f = 0;
            if ( ! $is_new ) {
                $existantes_kept_f = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM $ta_photos_f WHERE annonce_id=%d" .
                    ( $a_supprimer_f ? ' AND id NOT IN (' . implode( ',', $a_supprimer_f ) . ')' : '' ),
                    $id_post
                ) );
            }
            // Un emplacement est rempli soit par un fichier classique, soit par
            // l'identifiant d'une photo déjà envoyée en différé (voir
            // Seliweb_Annonces::ajax_upload_photo()).
            $slot_rempli_f = function( $i ) {
                return ! empty( $_FILES[ 'photo_new_' . $i ]['name'] ) || ! empty( $_POST[ 'photo_new_id_' . $i ] );
            };
            $nouvelles_count_f = 0;
            for ( $i = 1; $i <= 10; $i++ ) {
                if ( $slot_rempli_f( $i ) ) $nouvelles_count_f++;
            }
            $total_photos_f = $existantes_kept_f + $nouvelles_count_f;

            if ( $total_photos_f === 0 && $choix_photo_f !== 'rubrique' ) {
                wp_safe_redirect( add_query_arg( array(
                    'sel_action' => $id_post ? 'modifier' : 'creer',
                    'sel_id'     => $id_post ?: '',
                    'sel_error'  => 'no_photo_choice',
                ), $page_url ) );
                exit;
            }
            if ( $total_photos_f >= 2 && $choix_photo_f !== 'rubrique' ) {
                $principale_valide_f = false;
                if ( strpos( $choix_photo_f, 'existing_' ) === 0 ) {
                    $cid_f = intval( substr( $choix_photo_f, 9 ) );
                    $principale_valide_f = ! in_array( $cid_f, $a_supprimer_f, true ) && (bool) $wpdb->get_var( $wpdb->prepare(
                        "SELECT id FROM $ta_photos_f WHERE id=%d AND annonce_id=%d", $cid_f, $id_post
                    ) );
                } elseif ( strpos( $choix_photo_f, 'new_' ) === 0 ) {
                    $slot_f = intval( substr( $choix_photo_f, 4 ) );
                    $principale_valide_f = $slot_rempli_f( $slot_f );
                }
                if ( ! $principale_valide_f ) {
                    wp_safe_redirect( add_query_arg( array(
                        'sel_action' => $id_post ? 'modifier' : 'creer',
                        'sel_id'     => $id_post ?: '',
                        'sel_error'  => 'no_principale',
                    ), $page_url ) );
                    exit;
                }
            }

            $data = array(
                'categorie_id'    => $cat_id_f,
                'rubrique_id'     => $rub_id_f,
                'type_annonce'    => in_array($_POST['type_annonce']??'',array('offre','demande')) ? $_POST['type_annonce'] : null,
                'titre'           => sanitize_text_field( wp_unslash( $_POST['titre'] ) ),
                'texte'           => sanitize_textarea_field( wp_unslash( substr( $_POST['texte'] ?? '', 0, 1000 ) ) ),
                'statut_id'       => $statut_f,
                'date_expiration' => $date_exp_f,
                'est_don'         => isset($_POST['est_don']) ? 1 : 0,
                'est_prix_libre'  => isset($_POST['est_prix_libre']) ? 1 : 0,
            );

            // Plafond de photos = celui du groupe du membre (1 par défaut)
            $photos_max_f = $membre->groupe_id
                ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT photos_max FROM {$wpdb->prefix}seliweb_groupes WHERE id=%d", $membre->groupe_id ) )
                : 1;
            if ( ! $photos_max_f ) $photos_max_f = 1;

            if ( $is_new ) {
                $data['membre_id']     = $membre->id;
                $data['date_creation'] = current_time('mysql');
                $data = array_filter($data, fn($v) => $v !== null);
                $wpdb->insert($ta, $data);
                $id_post = $wpdb->insert_id;

                $photo_err_f = Seliweb_Annonces::save_annonce_photos( $id_post, $photos_max_f );
                if ( $photo_err_f ) {
                    wp_safe_redirect( add_query_arg( array( 'sel_action' => 'modifier', 'sel_id' => $id_post, 'sel_error' => $photo_err_f ), $page_url ) );
                    exit;
                }
                Seliweb_Annonces::notify_membres($id_post);
            } else {
                $proprio = (int) $wpdb->get_var($wpdb->prepare("SELECT membre_id FROM $ta WHERE id=%d",$id_post));
                if ($proprio !== (int)$membre->id) return;
                $wpdb->update($ta, $data, array('id'=>$id_post));

                $photo_err_f = Seliweb_Annonces::save_annonce_photos( $id_post, $photos_max_f );
                if ( $photo_err_f ) {
                    wp_safe_redirect( add_query_arg( array( 'sel_action' => 'modifier', 'sel_id' => $id_post, 'sel_error' => $photo_err_f ), $page_url ) );
                    exit;
                }
                if (isset($_POST['notifier_membres'])) Seliweb_Annonces::notify_membres($id_post);
            }

            $wpdb->delete($tap, array('annonce_id'=>$id_post));
            // Filtrer les lignes de prix aux monnaies autorisées par le groupe
            $post_filtré = $_POST;
            if ($membre->groupe_id && !empty($monnaies_ok)) {
                $monnaies_ok_int = array_map('intval', $monnaies_ok);
                $prix_ok = array();
                foreach ( (array)($post_filtré['prix'] ?? array()) as $line ) {
                    if (in_array(intval($line['monnaie_id'] ?? 0), $monnaies_ok_int)) {
                        $prix_ok[] = $line;
                    }
                }
                $post_filtré['prix'] = $prix_ok;
            }
            Seliweb_Annonces::save_prix_from_post($id_post, $post_filtré);

            // Alerte si statut Expiré
            $slug_saved_f = $statut_f ? $wpdb->get_var( $wpdb->prepare(
                "SELECT slug FROM {$wpdb->prefix}seliweb_statuts WHERE id=%d", $statut_f
            ) ) : '';
            $redir_args_f = array('sel_saved' => '1');
            if ( $slug_saved_f === 'expire' ) $redir_args_f['sel_warn_expire'] = '1';
            wp_safe_redirect(add_query_arg($redir_args_f, $page_url));
            exit;
        }

        // --- Suppression ---
        if (isset($_GET['sel_action'],$_GET['sel_id']) && $_GET['sel_action']==='supprimer') {
            $annonce_id = intval($_GET['sel_id']);
            if (!check_admin_referer('seliweb_suppr_'.$annonce_id)) return;
            $membre = $wpdb->get_row($wpdb->prepare("SELECT id FROM $tm WHERE wp_user_id=%d",$wp_user_id));
            if (!$membre) return;
            $proprio = (int)$wpdb->get_var($wpdb->prepare("SELECT membre_id FROM $ta WHERE id=%d",$annonce_id));
            if ($proprio===(int)$membre->id) {
                $wpdb->delete($tap, array('annonce_id'=>$annonce_id));
                $wpdb->delete($ta,  array('id'=>$annonce_id));
            }
            wp_safe_redirect(add_query_arg('sel_deleted','1',$page_url));
            exit;
        }
    }
}

register_activation_hook( __FILE__, array( 'Seliweb_Database', 'install' ) );
register_activation_hook( __FILE__, array( 'Seliweb_Database', 'create_pages_and_menu' ) );
register_deactivation_hook( __FILE__, 'seliweb_deactivate' );

function seliweb_deactivate() {
    wp_clear_scheduled_hook( 'seliweb_cron_expire' );
    wp_clear_scheduled_hook( Seliweb_Mail_Queue::CRON_HOOK );
    Seliweb_Database::delete_pages_and_menu();
}


// Flush rewrite rules à l'activation et désactivation
register_activation_hook( __FILE__, function() {
    flush_rewrite_rules();
} );

// Migration unique : assigner le template de page aux installations existantes
add_action( 'admin_init', function() {
    if ( get_option( 'seliweb_migrated_annonces_template' ) ) return;
    $page_ids = get_option( 'seliweb_page_ids', array() );
    $pid = isset( $page_ids['seliweb_annonces'] ) ? intval( $page_ids['seliweb_annonces'] ) : 0;
    if ( $pid > 0 ) {
        update_post_meta( $pid, '_wp_page_template', 'template-annonces.php' );
    }
    update_option( 'seliweb_migrated_annonces_template', '1' );
} );

// La page "/sel/" (annonces du groupe SEL, dès que le module SEL est actif)
// et l'auto-réparation de toutes les pages Seliweb sont gérées par
// Seliweb_Database::heal_pages() (hook admin_init, voir pages_spec()).

new Seliweb();
