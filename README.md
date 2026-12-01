# Seliweb-WP

Extension WordPress libre et gratuite pour gérer un **S.E.L.** (Système d'Échange Local) : annonces, membres, transactions en monnaie(s) locale(s), cotisations, abonnements, événements.

Seliweb-WP fonctionne avec n'importe quel thème WordPress, mais s'accompagne du thème dédié [**Seliweb-view**](https://github.com/leduigou/Seliweb-view), qui reprend l'habillage graphique d'origine.

Le manuel utilisateur complet se trouve dans [`docs/Manuel-Utilisateur-Seliweb-WP.odt`](docs/Manuel-Utilisateur-Seliweb-WP.odt).

## Prérequis

- WordPress 6.0 ou supérieur
- PHP 7.4 ou supérieur

WordPress vérifie ces prérequis à l'activation et refuse l'activation si l'un des deux n'est pas satisfait.

## Installation

1. Téléchargez le zip de la [dernière release](https://github.com/leduigou/seliweb/releases/latest) (`seliweb-X.Y.Z.zip`).
2. Dans l'administration WordPress : **Extensions → Ajouter une extension → Téléverser une extension**, sélectionnez le zip téléchargé, puis **Installer**.
3. Activez l'extension : le menu **Seliweb** apparaît dans la colonne de gauche.

À l'activation, Seliweb-WP crée automatiquement ses tables en base, ses réglages par défaut, ses pages front-end (Annonces, Connexion, S'inscrire, Mon compte, Contact, Événements) et un menu de navigation. Aucune de ces étapes ne nécessite d'intervention manuelle.

Pour le rendu d'origine, installez également le thème [Seliweb-view](https://github.com/leduigou/Seliweb-view/releases/latest) (même procédure, dans **Apparence → Thèmes**) et activez-le.

### Attention avant de désactiver l'extension

Désactiver Seliweb-WP supprime ses pages front-end et son menu de navigation — **aucune donnée n'est perdue** (tout reste dans les tables), et pages/menu sont recréés à la réactivation. Un message vous le rappelle avant toute désactivation. Si le menu a été modifié à la main entre-temps, ces modifications ne sont pas restaurées.

## Mises à jour

Les nouvelles versions sont publiées sur ce dépôt GitHub et détectées automatiquement par WordPress (Extensions / Mises à jour), comme pour une extension classique du répertoire officiel.

## Configuration

Une fois activé, retrouvez tous les réglages dans **Seliweb → Paramètres** (onglets Inscription, Monnaies, Groupes, Annonces, Mails, SEL, Cotisations, Abonnements, API). Voir le manuel utilisateur pour le détail de chaque onglet.

## Rôles et droits

- **Administrateur WordPress** : tous les droits.
- **Administrateur Seliweb** (rôle créé par l'extension) : pour un responsable de l'association. Tous les écrans Seliweb, Paramètres compris ; pages, articles, médias, commentaires ; Apparence → Personnaliser (couleurs du thème, menus, widgets, logo, et aussi titre, slogan, icône et page d'accueil du site) ; gestion des comptes WordPress (créer, modifier, attribuer les rôles d'Abonné à Éditeur, et Administrateur Seliweb : les responsables se cooptent). Jamais : extensions, thèmes, mises à jour, Réglages de WordPress (adresse du site, e-mail d'administration…), HTML libre. Il ne peut ni attribuer le rôle Administrateur, ni modifier, supprimer ou changer le rôle d'un compte Administrateur ou Administrateur Seliweb : retirer ce rôle passe par un administrateur WordPress.
- **Gestionnaires** (Paramètres → Gestionnaires) : accès au back-office Seliweb module par module, pour des membres qui gardent leur rôle (Abonné…).

Ces verrous valent pour tout compte qui n'est pas administrateur WordPress. Test : `php tests/test-roles.php "/chemin/du/site"`.

## Changelog
### 1.3.10
- Manuel PDF mis à jour pour le thème Seliweb-view 0.9.4 : menus de pied de page à rattacher aux emplacements Pied de page 1, 2 et 3 (Apparence → Menus → Gérer les emplacements), nouveau § 4.4.1. Pas de changement de code dans l'extension.

### 1.3.9
- Demandes d'adhésion : au moment du refus, l'administrateur choisit de prévenir ou non le demandeur par mail (« Refuser et prévenir par mail » / « Refuser sans mail »). Nouveau mail réglable « Adhésion refusée » dans Paramètres → Mails (expéditeur, sujet, introduction, signature) ; l'introduction permet d'ajouter une explication ou les coordonnées de l'association.

### 1.3.8
- Tableau de bord → Mises à jour : bouton et écran ouverts aussi aux Administrateurs Seliweb. Quand une version plus récente existe, un bouton « Mettre à jour » installe l'extension Seliweb et le thème Seliweb View, et eux seuls (même chemin que les mises à jour automatiques de WordPress : l'extension reste active, maintenance de quelques secondes). Il remplace le lien vers l'écran de mise à jour de WordPress.
- Thème Seliweb-view : le lien « Activer les mises à jour automatiques » (Apparence → Thèmes → Détails du thème) n'apparaissait pas quand le thème était à jour. Seliweb déclare maintenant le thème à WordPress dans tous les cas, comme il le faisait déjà pour l'extension.

### 1.3.7
- Administrateur Seliweb : l'avertissement de l'extension All-in-One WP Migration (« Your current profile role does not have Export/Import capabilities enabled ») ne s'affiche plus pour lui. Il n'a volontairement pas les droits de sauvegarde et de restauration du site ; un administrateur WordPress voit toujours ce message.


### 1.3.6
- Nouveau rôle **Administrateur Seliweb** : tous les écrans Seliweb (Paramètres compris), Personnaliser (titre, slogan, icône et page d'accueil compris) et la gestion des comptes (rôles d'Abonné à Éditeur, cooptation d'autres Administrateurs Seliweb), sans accès aux extensions, thèmes, mises à jour ni Réglages de WordPress. Les comptes Administrateur et Administrateur Seliweb sont protégés (ni modifiés, ni supprimés, ni changés de rôle par un non-administrateur WordPress).
- Les écrans et traitements réservés aux administrateurs vérifient la capacité `seliweb_administrer` (administrateurs WordPress et Administrateur Seliweb) au lieu de `manage_options`. Tableau de bord : boutons Paramètres et Mises à jour affichés seulement à qui peut s'en servir.
- Suppression de l'ancien rôle « Trésorier » (remplacé par Paramètres → Gestionnaires) : ses titulaires deviennent Abonnés ; leurs droits Seliweb se règlent dans l'onglet Gestionnaires.
- Script de test `tests/test-roles.php`.

### 1.3.5
- Nouvelle page « Demande d'adhésion » (`[seliweb_demande_adhesion]`), utilisable en SEL ouvert comme fermé, à placer où l'on veut dans le menu. Même formulaire que l'inscription, même contrôle de l'adresse e-mail par un code à 4 chiffres ; la demande n'est enregistrée qu'une fois le code validé, puis attend la validation d'un administrateur.
- Inscription et demande d'adhésion partagent désormais le même formulaire : sections Identité / Contact / Adresse, date de naissance, champ piège anti-robots, limite de 5 envois de code par heure et par adresse. Les choix de confidentialité ne sont plus demandés : tout est visible par défaut, le membre règle ensuite ses préférences dans Mon compte → Préférences. Le mail « Détails de connexion » le rappelle sous le lien pour choisir le mot de passe.
- Paramètres → Inscription : deux sous-onglets « Inscription » et « Demande d'adhésion », chacun avec son groupe par défaut, son titre et son texte de consentement. Pour la demande d'adhésion, le groupe par défaut est proposé sur chaque nouvelle demande (Aucun possible). Tant qu'il n'a pas été enregistré, le sous-onglet Demande d'adhésion reprend le consentement de l'inscription.
- Demande d'adhésion : case « Accepter les demandes d'adhésion » (Paramètres → Inscription → Demande d'adhésion), décochée par défaut. Quand les inscriptions sont fermées et les demandes ouvertes, la page S'inscrire invite à remplir la demande d'adhésion (bouton) et le lien sous le formulaire de connexion devient « Demander à adhérer ». Quand tout est fermé, ce lien n'apparaît plus.
- Inscription : un nouvel inscrit rattaché au groupe SEL reçoit maintenant son numéro SEL, comme lors d'un ajout par l'administrateur.
- Écran Membres : onglets « Membres » et « Demandes d'adhésion » (pastille avec le nombre de demandes en attente). Liste filtrable (en attente par défaut, refusées, toutes), groupe à choisir sur chaque ligne (groupe par défaut de la demande d'adhésion pré-sélectionné), détail de la demande, cases Accepter / Refuser. Accepter exige un groupe ; une demande refusée peut être acceptée après confirmation. L'acceptation crée le compte et le membre (numéro SEL si groupe SEL, notifications sur son groupe) et envoie au membre le mail WordPress pour choisir son mot de passe.
- Paramètres → Mails : deux nouveaux mails réglables. « Demande d'adhésion reçue », envoyé à chaque nouvelle demande (destinataire réglable, adresse de l'administrateur par défaut, avec lien vers l'onglet Demandes d'adhésion). « Adhésion acceptée », envoyé au membre à l'acceptation (identifiant, lien pour définir son mot de passe, rappel de régler ses préférences d'affichage dans Mon compte → Préférences), distinct du mail « Détails de connexion » de l'inscription ouverte.
- Menu « Événements » renommé « C.A./Événements » (même libellé pour la colonne du module dans Paramètres → Gestionnaires). L'écran a deux onglets : « Événements » (inchangé) et « Ordres du jour ».
- Ordres du jour du C.A. : date, titre, auteur (la personne connectée qui le crée), note explicative de 1000 caractères maximum, fichier joint facultatif (servi uniquement aux personnes ayant un droit sur le module). Case « Traité » en bout de ligne, avec saisie obligatoire de la date du C.A. ; une case décochée remet l'ordre du jour « à traiter ». Liste filtrable (À traiter par défaut, Traités, Tous), tri par date, titre, auteur ou date du C.A., impression de la liste affichée avec ou sans les notes. Droits du module C.A./Événements : lecture pour consulter et imprimer, modification pour modifier et cocher « Traité », création pour créer. Pas de suppression : un ordre du jour se passe en « Traité ».
- Correctif : les mises à jour qui modifient la structure de la base recréaient les monnaies d'origine (Euro, Sel, June) quand un SEL les avait renommées ou supprimées, avec parfois un second « Euro » marqué par défaut. Ces monnaies ne sont désormais créées qu'à la première installation.

### 1.3.4
- Page d'accueil (modèle "Annonces") : en affichage grille, les fiches annonces affichent désormais une étiquette de catégorie, jusqu'ici réservée à l'affichage liste. Pour la catégorie « Annonces », cette étiquette affiche « Offre »/« Demande » au lieu du nom générique de la catégorie ; pour les autres catégories (« Objets (prêt) », « Compétences »...), elle affiche le nom de la catégorie. La visibilité par groupe déjà réglée dans Paramétrage → Catégories continue de s'appliquer sans changement.
- Mail de notification « Nouvelle annonce publiée » : ajout du groupe de l'annonceur et de la catégorie de l'annonce (avec la même règle Offre/Demande que ci-dessus pour la catégorie « Annonces »).
- Correctif : le sujet de ce même mail ressortait vide dès que le champ « Sujet du mail » (Paramétrage → Mails → Nouvelle annonce) était laissé vide, au lieu d'utiliser le modèle par défaut annoncé dans l'aide du champ.
- Statuts d'annonce : « Répondu » devient « Terminé (annonce reste affichée) », en cohérence avec le bandeau « Terminé », et « Expiré » devient « Expiré (annonce non affichée) ». Libellés mis à jour automatiquement sur les sites existants. Côté public (fiche et carte d'annonce), seule la partie avant la parenthèse est affichée (« Terminé »).
- Formulaires d'annonce (admin et Mon compte) : « Prix » devient « Valeur de l'échange », avec les en-têtes de colonnes « Montant » et « Unité d'échange » ; l'option vide « — Monnaie — » est retirée (une nouvelle ligne part sur la première unité d'échange encore libre).
- Mon compte → Modifier une annonce : la case « Notifier les membres par mail de cette modification » est déplacée en bas du formulaire, juste au-dessus du bouton « Mettre à jour ».

### 1.3.3
- Deux filtres ajoutés pour les extensions tierces (ex. SeliwebMedia) : `seliweb_get_groupes` et `seliweb_get_membres_groupe`, pour récupérer les groupes et leurs membres sans dépendre de la structure interne des tables.

### 1.3.2
- Formulaire de création/modification d'annonce (admin et Mon compte) : statut par défaut renommé « Aucun » → « Actif » (plus clair pour les membres) ; bouton « Remettre à zéro » sous le champ Date d'expiration.

### 1.3.1
- Frontend : bandeau diagonal « Terminé » sur les annonces au statut Répondu (liste et détail), pour montrer que des membres répondent aux annonces.

### 1.3.0
- Photos d'annonces : réduction automatique à 2000 px maximum sur le plus grand côté, sans perte visible, pour réduire fortement leur poids (plafond d'envoi relevé à 15 Mo pour laisser passer les photos brutes de smartphone).
- Paramètres → Annonces : nouveau sous-onglet « Taille/Poids » rappelant les limites serveur (upload_max_filesize, post_max_size) et la recommandation à transmettre à l'hébergeur.
- Mon compte et admin : chaque photo est désormais envoyée en arrière-plan dès qu'elle est choisie, au lieu d'être transportée avec le reste du formulaire à la validation finale — évite les rejets liés à l'envoi de plusieurs photos à la fois (jusqu'à 10 selon le groupe) sur des hébergeurs aux réglages serveur plus stricts.

### 1.2.5
- Mail de signalement d'une annonce : ajout de la catégorie (affichée « Offre »/« Demande » pour la catégorie Annonces) et de la rubrique.

### 1.2.4
- Backend Annonces : colonne N° Membre ajoutée après Rubrique. Recherche « Membre » basée sur le N° membre/nom/prénom (plus l'identifiant interne). Nouvelle recherche « Annonce » (par ID, titre ou contenu) pour filtrer directement sur une annonce précise.

### 1.2.3
- Onglet Gestionnaires : colonnes Id et N° membre ajoutées devant le nom ; libellé « Création/suppression » raccourci en « Création/suppr. » pour alléger le tableau.

### 1.2.2
- Paramètres → Mails : avertissement si l'adresse email de l'expéditeur configurée est sur un domaine différent de celui du site (risque de blocage ou de classement en spam, SPF).

### 1.2.1
- Tableau de bord : correction de l'heure affichée pour le prochain passage du cron (décalage GMT/heure locale) ; la file des mails de notification n'affiche plus de « prochain passage » (peu utile à la minute), et précise que le nombre de mails envoyés est celui du dernier passage, pas un cumul.

### 1.2.0
- Notifications de nouvelle annonce : envoyées désormais via une file d'attente dépilée par un cron à la minute (20 mails/minute maximum), au lieu d'un envoi direct et massif — conforme à la limite de 30 mails/minute imposée par certains hébergeurs (ex. O2Switch). Panneau d'information ajouté au tableau de bord.

### 1.1.6
- Page SEL (/sel/) : la pagination, les filtres et le lien « Détail » restaient sur la page Annonces générale au lieu de rester sur la page SEL — corrigé, le filtre SEL reste maintenant actif en changeant de page.

### 1.1.5
- Le groupe par défaut (rattaché automatiquement à l'inscription) se choisit désormais dans Paramètres → Inscription, pas dans la fiche de chaque groupe. Impossible d'activer l'ouverture des inscriptions sans en avoir choisi un.

### 1.1.4
- Back-office : bandeau rappelant le niveau d'accès (« mode Lecture » / « mode Modification ») en haut de chaque écran, pour les gestionnaires n'ayant pas tous les droits. Rien pour Création/Suppression (accès complet) ni pour les administrateurs.

### 1.1.3
- Mon compte → Mon profil : lien « Accéder au back-office Seliweb » sous Groupe, visible pour les administrateurs et les gestionnaires.

### 1.1.2
- Onglet Gestionnaires : retrait du champ de recherche (liste toujours courte par nature).

### 1.1.1
- Onglet Gestionnaires : vue synthétique (seuls les membres ayant déjà un droit apparaissent), bouton « + Ajouter un gestionnaire » avec recherche intelligente pour en ajouter un nouveau.

### 1.1.0
- Nouvel onglet Paramètres → Gestionnaires : donner un accès au back-office Seliweb (Tableau de bord, Annonces, Membres, Transactions, Cotis. Abo., Événements) à des membres qui ne sont pas administrateurs WordPress, avec trois niveaux par module (Lecture < Modification < Création/Suppression). Les Paramètres restent réservés aux administrateurs WP.

### 1.0.13
- Tableau de bord : le bouton « + Nouveau groupe » ouvre désormais la bonne page (Paramètres → Groupes).
- Mon compte → Mes annonces : colonne Catégorie avec Offre / Demande / Comp. / Prêt (nom complet en infobulle), dates au format jj/mm/aa.
- Mon compte → Mon profil : groupe et N° SEL affichés en tête de profil (plus dans Préférences).
- Liste des annonces : pagination du bas centrée sous la liste ; le lien « Détail » garde le numéro de page d'origine pour le retour.
- Abonnements : un texte de consentement exige désormais un titre.
- Transactions (admin) : phrase explicative au-dessus du tableau.
- Mon compte → Transactions : vocabulaire Sortie / Entrée / Membre, colonne « de / vers », N° en dernier, dates jj/mm/aa.

### 1.0.4
- Un visiteur déconnecté ouvrant « Mon compte » est désormais renvoyé vers la page de connexion Seliweb (et non plus vers l'écran de connexion WordPress).
- Un mot de passe erroné depuis la page de connexion Seliweb reste sur cette page, même si le navigateur ne transmet pas l'en-tête referer (confidentialité, extensions).

### 1.0.3
- Correctif de sécurité (signalé par un testeur) : un compte créé via la page d'inscription native de WordPress (`wp-login.php?action=register`) échappait au formulaire d'inscription Seliweb, et pouvait publier des annonces sans restriction s'il n'était rattaché à aucun groupe. Corrigé en deux temps : la page d'inscription native redirige désormais systématiquement vers l'inscription Seliweb, et un membre sans groupe ne peut plus créer d'annonce même par un autre moyen.

### 1.0.2
- Événements → Synthèse des inscriptions : nouveau bouton « Ajouter une inscription », pour inscrire un membre manuellement (et répondre aux questions pour lui) depuis le back-office, sans passer par « Mon compte ». Sans restriction de groupe ni de date contrairement à l'inscription en front-end.

### 1.0.1
- Correctif de mise à jour automatique : la détection de la dernière version se fiait au premier fichier joint à la release GitHub, alors qu'un autre fichier (ex. le manuel en PDF) peut apparaître avant le zip de l'extension — WordPress tentait alors d'installer ce fichier comme s'il s'agissait du paquet, et échouait avec « PCLZIP_ERR_BAD_FORMAT : Unable to find End of Central Dir Record signature ». Corrigé en repérant explicitement le fichier `.zip`, quel que soit son ordre parmi les fichiers joints.

### 1.0.0
- Première version stable publiée.
- Gestion complète des annonces (catégories, rubriques, statuts, photos, prix libre/don), des membres (groupes, archivage RGPD, consentements tracés), des transactions SEL en monnaie(s) locale(s), des cotisations et abonnements (avec synchronisation HelloAsso et Paheko), des événements.
- Page Annonces et son affichage indépendants du thème actif.
- Prérequis WordPress/PHP annoncés à l'activation.
