# Ce qui est réalisé

Application Laravel 13 / PHP 8.4, MySQL en local (SQLite en mémoire pour les tests), Blade, JS/CSS maison dans `public/`.

## Principe directeur
Rien n'est figé dans le code : toute valeur métier est un réglage modifiable dans l'administration (`app/Support/SettingsSchema.php`, lu via `Setting::get`, `ShopSettings` / `$shop` dans les vues). Un champ peut dépendre d'un autre avec `show_when`.

## Boutique
- Catalogue, catégories, marques (marques de confiance paramétrables : affichage, titre, nombre, vitesse), fiche produit avec galerie (image principale + secondaires) et **variantes** (stock, prix, photo par variante ; entrées virtuelles `slug~variantId` dans `Catalog::clientCatalog`).
- Menu avec « Tous les produits » ; barre d'annonces et en-tête figés ensemble (`.topstack`) ; couleur principale (`theme_color`) appliquée partout, y compris notifications et assistant.
- Panier, codes promo, zones de livraison, paiement (espèces à la livraison, mobile money…), **commande sans compte** (mention paramétrable), page de confirmation pensée pour mobile (`pages/order-confirmation.blade.php`, styles `.ok-*` dans `promo.css`).
- Popups, roue de la chance, newsletter (bandeau avec téléphone), notifications d'achat.
- Téléphone prioritaire sur l'e-mail, indicatif par défaut 225, stocké au format E.164 (`App\Support\Phone`, composant `x-phone-input`).
- Espace client : inscription/connexion par téléphone, historique, reçus imprimables, rattachement d'anciennes commandes par numéro + montant (`AccountLinker`).

## Back-office (`/admin`)
- Tableau de bord, commandes (aperçu rapide, saisie manuelle, impression bon de livraison / reçu / ticket 58-80 mm : réglages « Documents imprimés »), clients, produits (import/export Excel avec aperçu, implémentation maison `App\Support\Spreadsheet`), catégories, marques, stock (mouvements par variante), codes promo, popups et roue, messages, pages et blog, paramètres par groupes.
- Menu latéral repliable en icônes (état mémorisé), profil en haut à droite avec menu (Mon profil, Déconnexion), page `/admin/profile` (nom, e-mail, mot de passe), en-tête opaque.
- Tableaux CRUD simples en modale, SweetAlert2 partout (`window.MKUI`).

## Médiathèque (admin › Médiathèque, Paramètres › Médiathèque)
- Dossiers (créer, renommer, supprimer : les fichiers survivent, ils repassent « sans dossier »), fichiers (envoi multiple par glisser-déposer, renommer, déplacer, copier le lien, supprimer ; suppression refusée tant qu'un produit utilise le fichier), recherche, téléchargement d'un dossier en ZIP. Tables `media_folders` / `media_files`.
- Compression : dans le navigateur avant l'envoi (une photo de 5 Mo passe sous la limite PHP de 2 Mo) puis côté serveur avec GD (`app/Support/Media/ImageOptimizer.php` : côté max, qualité, conversion WebP, orientation EXIF, garde-fou mémoire). Bouton « Optimiser » pour recompresser un dossier (format conservé pour ne pas casser les liens produits). Tous les réglages sont dans Paramètres › Médiathèque.
- Fiche produit : les photos envoyées sont compressées et rangées automatiquement dans un dossier au nom du produit (`MediaLibrary::storeForProduct`) ; boutons « Choisir dans la médiathèque » pour la photo principale et les secondaires (sélecteur `window.MKMedia.pick`). Les fichiers de la médiathèque ne sont jamais supprimés avec un produit.

## Utilisateurs (admin › Utilisateurs, réservé aux administrateurs)
- Créer, modifier, désactiver, supprimer un compte (administrateur, gestionnaire ou client) avec son profil (ville, adresse, stockés dans la fiche client liée). Mot de passe optionnel à la modification. Garde-fous : on ne peut ni se rétrograder, ni se désactiver, ni se supprimer, ni retirer le dernier administrateur actif ; un utilisateur qui a des commandes ne se supprime pas (on le désactive).
- Un administrateur ou gestionnaire qui ouvre /account est redirigé vers l'administration. L'inscription publique crée toujours un client actif (le rôle ne peut pas être imposé par le formulaire).

## Texte riche et rédaction automatique
- Éditeur façon traitement de texte (sans dépendance) : `public/js/admin-editor.js`, actif sur chaque `textarea[data-rich]` (description produit, contenu des articles et pages). Styles de paragraphe, gras/italique/souligné/barré, listes, alignements, liens, images (depuis la médiathèque), tableaux, séparateur, code HTML, plein écran, collage nettoyé depuis Word.
- Le HTML est nettoyé par liste blanche (`app/Support/RichText.php`) à l'enregistrement (mutateurs `Product::description` et `Page::body`) et à l'affichage. Ancien contenu conservé : texte brut (produits) et Markdown (pages) s'affichent comme avant et se convertissent à la prochaine sauvegarde. L'export Excel écrit le texte brut ; un import dont la cellule n'a pas changé ne détruit pas la mise en forme.
- Rédaction automatique (Paramètres › Rédaction automatique) : bouton « Rédiger » et rédaction dès la saisie du nom (si le champ est vide ou encore généré, jamais par-dessus un texte écrit à la main). Texte unique : dépend du nom, n'est jamais identique à un texte déjà utilisé, bouton pour une autre version. Sans API : phrases de `config/content.php` (familles lessive, vaisselle, entretien, salle de bain, hygiène, soins, rangement). Avec l'IA configurée (mode « IA avec clé API ») : le modèle rédige, la version sans API prend le relais en cas de panne. Classes `app/Support/Content/DescriptionWriter.php`, `Admin/ContentWriterController`.

## Audit du 23/11 (correctifs)
- Un compte désactivé est déconnecté dès sa requête suivante (middleware `LogoutDeactivatedUser`).
- Une commande ne réécrit plus la fiche d'un client rattaché à un compte (le téléphone n'est pas vérifié) ; les infos de livraison restent sur la commande.
- Noms de fichiers de la médiathèque nettoyés (`MediaLibrary::safeName`) : plus de `../` dans les ZIP.
- Aucune faille connue dans les dépendances Composer ; pas de SQL brut non paramétré ; sorties Blade/JS échappées.

## E-mails automatiques (Paramètres › E-mails)
- Menu « Votre messagerie » (Gmail, Yahoo, Outlook, iCloud, Zoho : serveur/port/chiffrement automatiques via `MailSettings::PROVIDERS`, l'adresse de connexion sert d'expéditeur par défaut ; Gmail/Yahoo/iCloud demandent un mot de passe d'application) ou serveur SMTP manuel (hôte, port, chiffrement, identifiant, mot de passe chiffré, expéditeur) ou configuration du `.env` ; appliqué à chaque requête par `App\Support\Mail\MailSettings`. Bouton « Envoyer un e-mail de test ».
- `Notifier` (app/Support/Mail) : alerte à la boutique (nouvelle commande, nouveau message de contact), confirmation de commande et suivi de statut au client (seulement s'il a une adresse e-mail). Chaque envoi a son interrupteur et ses textes modifiables ; une panne SMTP n'empêche jamais une commande. Gabarit unique `resources/views/emails/shop.blade.php` (classe `ShopMail`).

## Assistant vendeur : commande guidée, voix, WhatsApp
- **Mode vendeur** (`ai_sales_enabled`) : méthode de vente transmise à l'IA (`ai_sales_playbook`), réponses aux hésitations du robot (`bot_sales_objections` : prix, confiance, réflexion) et phrase d'invitation à commander après les produits (`bot_sales_closing`).
- **Promos et catalogue dans le chat** (robot : `ChatBot::browseReply`) : « promos » → meilleures remises réelles ; « promos en lessive » → filtrées par catégorie ; « produits pour la cuisine » → sélection de la catégorie ; « catalogue » → catégories avec liens `/shop?cat=`. En mode IA, les produits remisés et les noms de catégories sont ajoutés au contexte.
- **Commande guidée dans le chat** (`public/js/assistant.js`, réglages `ai_order_*`) : « je commande » ou bouton « Commander maintenant (n) » → nom, téléphone, ville (boutons = zones), adresse, e-mail facultatif, paiement (boutons), récapitulatif + réassurance, confirmation. Envoi sur `/checkout` (prix, livraison, promo recalculés côté serveur). Questions libres pendant la commande : réponse puis reprise de l'étape. Téléphone, adresse et e-mail masqués dans l'historique local. Les mots de suivi (suivre, colis, statut…) n'ouvrent pas la commande.
- **Voix** (`ai_voice_*`) : micro (dictée) et haut-parleur (lecture) via les API du navigateur, sans API externe ; mode mains libres (le micro se rouvre après la lecture).
- **Liens du chat cliquables** : chemins du site et adresses complètes du même site uniquement.
- Le bouton du chat se masque quand le panier latéral est ouvert ; un ajout depuis le chat n'ouvre plus le panier.

## WhatsApp (`App\Support\WhatsApp`)
- Question sur un produit : petit bouton « WhatsApp » sur chaque fiche du chat et bloc « Une question sur un produit ? » sur /contact (aperçu photo, nom, prix). Message `whatsapp_product_message` ({product}, {price}, {image}, {link}). `wa.me` ne joint pas d'image : le lien de la photo est dans le message (aucune balise og:image n'est publiée pour l'instant).
- Commande : bouton « Envoyer ma commande sur WhatsApp » sur la confirmation et dans le chat (`whatsapp_order_message` : numéro, articles, livraison, total, paiement, nom, téléphone, adresse). `/checkout` renvoie l'URL dans `whatsapp`.
- Interrupteurs : `whatsapp_product_enabled`, `whatsapp_order_enabled` ; numéro dans Paramètres › Contact.

## Menu de l'en-tête
- Menu principal paramétrable avec sous-menus (une ligne « Libellé | /adresse » par lien, ou le mot `catégories`). Sans menu personnalisé : les N premières catégories (`header_menu_auto_limit`, défaut 5) et le reste dans un sous-menu « Plus ». Tiroir mobile en accordéon.

## Assistant de discussion
- Deux modes (réglage `ai_mode`) : **robot intégré** (défaut, sans API : règles de mots-clés `bot_rules`, livraison, paiement, retours, contact, produits, suivi de commande ; `App\Support\Assistant\ChatBot`) ou **IA avec clé API** (Anthropic ou compatible OpenAI ; `LlmClient`, `KnowledgeBase`). Si l'IA est indisponible, le robot répond.
- Suivi de commande seulement avec numéro + téléphone correspondant, ou compte connecté. Conversations consultables en admin, purge planifiée.

## Sécurité (audit fait)
En-têtes (CSP, HSTS, anti-framing), SRI sur les scripts CDN, verrouillage de connexion par compte, sessions chiffrées, garde-fou mot de passe admin en production, formules neutralisées dans l'export CSV, liens `javascript:` bloqués, limitation de débit sur les routes sensibles.

## Tests
État au 24/12/2026 : suite complète à 483 tests réussis (6 577 assertions) ; les retouches faites ensuite sur le bon de livraison ont été revérifiées seules (`OrderDocumentsTest`, 6/6).

Historique : les tests PHPUnit passaient (193 avant le chantier assistant vendeur/WhatsApp ; les tests ciblés ChatBot, Assistant, Checkout, WhatsApp, E-mails, AdminPages et StorefrontSettings sont verts, la suite complète n'a pas été relancée depuis) (`php artisan test --compact`), Pint propre.

## Déploiement de test (cPanel Hubmox, Olazone)
*Historique : la mise à jour se fait aujourd'hui par archive zip (voir `03-logique-de-travail.md`), et non plus par `git pull`.*

- Site en ligne sur `https://makerade.hubmox.com` (sous-domaine de test ; le vrai nom de domaine sera choisi plus tard). Même compte cPanel que Hubmox mais **dossiers séparés** : code dans `~/makerade` (clone HTTPS de `feat/back-office`, dépôt public, pas de clé de déploiement nécessaire), racine web `~/makerade/public`. Ne jamais toucher aux dossiers de Hubmox (`public_html`, `apps`, `mesdeploiements`, etc.).
- Base MySQL dédiée `hubmoxco_makerade` (utilisateur `hubmoxco_mkrd`) ; `.env` de production (`APP_DEBUG=false`, `APP_URL` https, sessions sécurisées, `SESSION_DRIVER=file`, `CACHE_STORE=file`). Identifiants admin générés sur le serveur dans `~/makerade-admin.txt` (à changer à la première connexion).
- Composer 2.11 installé dans `~/bin/composer` ; `migrate --force --seed`, `storage:link`, `optimize` faits. Cron cPanel : `schedule:run` chaque minute (PHP 8.4) ajouté au crontab du compte, sauvegarde de l'ancien dans `~/tmp/crontab.bak`.
- Piège rencontré : erreur 500 tant que le sous-domaine avait une version PHP fixée (`ea-php84`) sans les extensions mbstring/pdo_mysql/curl/gd/zip/bcmath ; réglé en le remettant sur la version PHP par défaut du compte (`version=inherit`, PHP 8.4 « alt-php84 »).
- Pas d'accès SSH depuis le PC (port 22 fermé côté hébergeur) : tout se fait via le Terminal de cPanel (jailshell, `uapi` disponible). Alias local `hubmox_deploy` prêt dans `~/.ssh/config` si l'hébergeur ouvre le port.
- Mise à jour du site : dans le Terminal cPanel, `cd ~/makerade && git pull && ~/bin/composer install --no-dev --optimize-autoloader && php artisan migrate --force && php artisan optimize`.

## Mobile, PWA et notifications push
- **PWA** : manifeste dynamique `/manifest.webmanifest` (nom, couleurs, raccourcis), icônes `/pwa/icon/{taille}.png` générées avec GD depuis le logo, service worker `public/sw.js` (page `/offline`, cache des assets, jamais l'admin/checkout), méta Apple. Contrôleur `PwaController`, partials `pwa-head` et `pwa-scripts` dans les deux layouts.
- **Invite d'installation** (`public/js/pwa.js`, `public/css/pwa.css`) : fiche en bas d'écran sur mobile, après délai + première interaction, jamais pendant un popup, le chat, le mini-panier ou le panier ; report après « Plus tard » ; explication « Partager › Sur l'écran d'accueil » sur iPhone. Tout est réglable dans Paramètres › Application mobile (`pwa_*`).
- **Notifications push** (paquet `minishlink/web-push`, `App\Support\Push`, `PushController`, table `push_subscriptions`) : alerte équipe à chaque nouvelle commande (cloche de l'admin + test), confirmation et suivi de statut au client (carte sur la page de confirmation, lien signé lié à la commande). Clés VAPID générées une fois dans `storage/app/vapid.json` (ne pas versionner ; sous Windows, `openssl.cnf` est passé explicitement). Réglages `push_*`.
- **Roue, popups et chat** : textes de la roue lisibles partout, taille selon la hauteur de l'écran, popups scrollables, animations d'entrée en cascade, halo et aiguille animés ; chat qui suit la hauteur visible (clavier mobile), messages animés.
- Tests : `PwaTest` (8) ; suite complète 273 verts.
- **Déployé** sur makerade.hubmox.com (commit `b2c8961`) : manifeste, service worker, icône et clé push répondent en 200.

## Mobile fluide, SEO, réseaux sociaux et « Nos sites » (commit `4506563`, déployé)
- **Chat visible par défaut** : `ai_enabled` vaut vrai par défaut (il était invisible sur le serveur car jamais enregistré en base).
- **Animations** : réglage « Animations sur tous les téléphones » (`motion_always`, défaut oui) ; les règles `prefers-reduced-motion` ne s'appliquent que s'il est décoché (classe `mk-motion` sur `<html>`). Couche `public/css/motion.css` + `public/js/motion.js` : transitions de page (View Transitions), apparition au défilement, ondulation au toucher, rebond du panier, hauteur du menu mobile mesurée (plus d'espace vide en bas).
- **SEO** : `App\Support\Seo` + `partials/seo.blade.php` (titre, description, canonical, robots, Open Graph, X, JSON-LD Store/WebSite/Product/Offer/BreadcrumbList/BlogPosting), `SeoController` pour `/sitemap.xml` (produits avec photos, catégories, articles, pages) et `/robots.txt` dynamique (l'ancien fichier statique est supprimé). Pages privées et recherches en noindex. Groupe de réglages « Référencement (SEO) » : indexation on/off, titres/descriptions accueil-produit-catégorie, image de partage, compte X, codes Google/Bing.
- **Réseaux sociaux** : Facebook, Instagram, TikTok, YouTube, Pinterest, X, LinkedIn, Telegram + WhatsApp (depuis le numéro) avec icônes, en pied de page et en bloc « Suivez-nous » sur la page Contact (`partials/social-links`).
- **Menu** : lien « Contact » en fin de menu (réglable) ; « Nos sites » dans le pied de page et le menu.
- **Page « Nos sites »** (`/nos-sites`) : groupe de réglages « Nos sites » (titre, intro, bouton, liste nom/adresse/description/image) ; 404 tant que la liste est vide.
- Tests : `SeoTest` (9) ; suite complète 283 verts.

## Audit mobile de l'accueil et corrections (commit `7de3bcd`, déployé)
- Audit à 375×812 (mesures par script + captures) : pas de débordement horizontal, menu du bas et marge corrects ; points corrigés ci-dessous.
- **Un seul `<h1>`** : seul le titre du premier slide est un h1, les autres sont des `h2.fh-h` (mêmes styles via `:is(h1,h2.fh-h)` dans fresh/fx/promo.css).
- **Zones tactiles 44 px** (bloc mobile en fin de `public/css/motion.css`) : puces du slider, favoris, « Voir tout », noms de produits, fermeture de l'annonce, panier d'en-tête, liens du pied de page (zone invisible `::after` qui déborde du dessin).
- **Textes** : petits textes (variantes, anciens prix, étiquettes) à 12 px minimum, badges à 11,5 px.
- **Images produit** : `width`/`height` ajoutés (`product-art`) pour éviter les sauts de mise en page.
- **Bouton retour en haut** déplacé à droite, au-dessus du chat.

## Audit mobile de la fiche produit et corrections (commit `c279758`, déployé)
- **En-tête compact** sur mobile (`.phead` réduit) ; le nom du produit dans le bloc d'achat n'est plus un `<h2>` mais `p.pd-title` : un seul `<h1>` par page.
- **Fil d'Ariane complet** : `partials/page-head` accepte `$crumbs` ; la fiche affiche Accueil › Boutique › catégorie › produit, liens avec zone tactile de 44 px.
- **Barre d'achat fixe** (`#stickyBuy`, `public/js/promo.js`) : classe `mk-sticky` sur `<html>` tant qu'elle est visible ; le chat remonte au-dessus et le panier flottant du menu s'efface ; elle se masque à l'approche du pied de page (pas sur la newsletter, la page étant courte).
- Badges de remise à 12 px.
- Non vérifié : position réelle de la barre sur un vrai téléphone (le navigateur intégré ne la place pas correctement).

## Audit mobile du panier et corrections (commit `aa59796`, déployé)
- **Barre de paiement fixe** (`#cartBar` dans `pages/cart.blade.php`, logique dans `public/js/motion.js`) : total + « Passer la commande » au-dessus du menu du bas ; visible quand le bouton principal sort de l'écran, masquée quand le formulaire de livraison s'ouvre ou que le panier est vide ; classe `mk-cartbar` sur `<html>` qui fait remonter le chat et le bouton retour en haut.
- **Zones tactiles 44 px** : Moins/Plus, Retirer, « J'ai un code promo », champ et bouton du code (bloc « Panier » de `public/css/motion.css`). Pas de clavier numérique : la quantité est en lecture seule.
- Bouton panier flottant du menu masqué sur le panier ; newsletter, colonnes de liens et moyens de paiement du pied de page masqués sur cette page (`body[data-page="cart"]`).
- Non vérifié : plusieurs articles, code promo appliqué, panier vide, position réelle de la barre sur un vrai téléphone.

## Audit mobile du formulaire de commande et corrections (commit `9593064`, déployé)
- **Plus de défilement horizontal** : les boutons radio cachés des moyens de paiement (`.pay-opt input`) étaient positionnés hors de leur carte (page à 413 px) ; `.pay-opt` est maintenant en position relative.
- **Champs à 16 px** sur mobile (`#checkoutForm`, avec `!important` car `font: inherit` l'emportait) : plus de zoom automatique sur iPhone.
- **Barre du bas du panier** (`#cartBar`, `public/js/motion.js`) : une fois le formulaire ouvert elle devient « Confirmer la commande » avec le total et soumet le formulaire (`requestSubmit`) ; elle se masque quand le bouton du formulaire est visible.
- Sélecteur d'indicatif déjà à 44 px minimum ; récapitulatif toujours placé après le formulaire (non modifié, le total reste visible dans la barre).
- Non vérifié : envoi réel d'une commande, test sur iPhone, page de confirmation de commande (non auditée).

## Audit mobile de la page compte (déconnecté) et corrections (commit `1dfb053`, déployé)
- Champs de connexion/inscription à 16 px (plus de zoom iPhone), onglets à 44 px, œil du mot de passe 44×44, cases à cocher « Rester connecté » / conditions avec ligne de 44 px, liens « Mot de passe oublié » et « conditions générales » à 45 px (bloc « Compte » de `public/css/motion.css`, ciblé par `body[data-page="account"]`).
- Bouton panier flottant masqué sur la page ; newsletter, colonnes de liens et moyens de paiement du pied de page masqués (page d'inscription de ~2 980 px à ~1 650 px).
- Non audité : l'espace connecté (commandes, profil, adresses), qui demande une session ; rien testé sur un vrai téléphone.

## Audit mobile de la confirmation de commande et corrections (commit `f92d826`, déployé)
- **Cartes de commande en premier** : suppression de `.ok-side { order: -1 }` (`public/css/promo.css`) ; Livraison/Paiement/Articles démarrent vers 630 px au lieu de ~1 100 px, création de compte et notifications passent après.
- **« Suivre ma commande » visible** sur mobile : seule la règle `.ok-actions a[href*="/recu"]` masque désormais « Imprimer mon reçu ».
- Téléphone cliquable à 44 px, bouton panier flottant masqué, newsletter/colonnes/moyens de paiement du pied de page masqués (`body[data-page="checkout.show"]` dans `public/css/motion.css`) : page de 3 200 px à ~1 900 px.
- Méthode d'audit : adresse signée `checkout.show` générée par un script PHP temporaire (supprimé) sur la dernière commande locale.
- Non vérifié : confettis, bouton WhatsApp de commande (désactivé en local), vrai téléphone.

## Audit mobile de l'espace client et corrections (commit `c29b3ae`, déployé)
- Audité avec un **client de test local** (`client.audit@makerade.test`, mot de passe dans le dossier temporaire de session, pas dans le dépôt) ; la commande `MK-2026-00153` a été rattachée à ce client en base locale pour voir une carte de commande. Le navigateur intégré était connecté en administrateur (`/account` redirige alors vers `/admin`) : déconnexion faite pour tester.
- Champs de l'espace client (infos, mot de passe, rattachement d'une commande) à 16 px sur mobile ; liens « Voir le détail » et « Reçu » des cartes de commande à 44 px (bloc « Espace client » de `public/css/motion.css`).
- `autocomplete` ajouté au profil : `name`, `email`, `address-level2`, `street-address` (`pages/account.blade.php`).
- Onglets « Mes commandes / Mes informations / Mot de passe » laissés tels quels (111 px chacun).
- Piège de déploiement : après rechargement du terminal cPanel, `php` pointait sur le PHP web (en-têtes HTTP au lieu d'artisan) ; utiliser `/opt/alt/php84/usr/bin/php artisan …`. Sur le serveur, `public/.htaccess` modifié et `public/.user.ini` non suivi sont des fichiers de l'hébergeur, à ne pas toucher.
- Audit mobile terminé pour toutes les pages (accueil, produit, panier, commande, confirmation, compte déconnecté et connecté). Non vérifié sur un vrai téléphone.

## Mots de passe 4 caractères, connexion client, tableau de bord admin mobile (commit `8e39cb1`, déployé)
- **Mots de passe** : minimum 4 caractères pour tous (clients et équipe), paramétrable dans le groupe « Sécurité des comptes » (`password_min_length`, défaut 4). Règle commune `app/Support/PasswordPolicy.php` utilisée par inscription, compte, réinitialisation, profil admin et gestion des utilisateurs ; textes, placeholders et `minlength` suivent la valeur. Tests adaptés + un test sur le défaut et le réglage. Le seeder impose toujours 12 caractères pour l'admin initial en production.
- **Connexion client (mobile)** : bouton « Connexion » juste sous le mot de passe, large (52 px) et collé au-dessus de la barre de navigation ; « Rester connecté » et « Mot de passe oublié ? » en dessous ; en-tête compact.
- **Tableau de bord admin (mobile, bloc en fin de `admin-ui.css`)** : cartes KPI en grille 2×2 (435 px au lieu de 1 006), en-tête sur une ligne (nom masqué, avatar seul), cibles tactiles à 44 px (liens « Tout voir », barres de statut, numéros de commande, boutons, profil, interrupteur sombre via zone élargie), tableau « Commandes récentes » sans défilement latéral (Date et Paiement masqués en mobile), bandeau de réapprovisionnement compact, dimensions sur l'image des meilleurs produits.
- Non vérifié : rendu desktop de l'admin, taille réelle des libellés de graphiques (12 px demandés), autres pages admin (commandes, produits, réglages…), onglet « Créer un compte » en mobile.

## Page Commandes admin en mobile (commit `897daa7`, déployé)
- Tableau en **cartes** (numéro + total, client, statut + paiement, date + canal, Aperçu/Imprimer) ; colonne « Articles » masquée en mobile ; plus de défilement latéral de la page (largeur 375 px).
- Filtres : recherche + bouton « Filtres » (déplie les 4 listes et « Filtrer ») ; champs à 16 px.
- En-tête : bouton « Commande » (libellé court), phrase d'intro masquée (128 px au lieu de 143).
- Cibles à 44 px : onglets de statut, numéros de commande, Aperçu, Imprimer, pagination, menu latéral.
- Classes ajoutées : `orders-table`, `orders-toolbar`, `filters-toggle`, `lbl-long/lbl-short` (fin de `admin-ui.css`). Le déploiement utilise `/opt/alt/php84/usr/bin/php`.
- Non vérifié : rendu desktop de la page, détail d'une commande, fenêtre d'aperçu, test sur site en ligne (connexion admin).

## Page Produits admin en mobile (commit `e9b009a`, déployé)
- Liste en **cartes** (image + nom, prix + stock, catégorie/marque en petit, badges, actions Stock/Modifier/Supprimer) ; plus de défilement latéral (largeur 375 px).
- En-tête : Exporter/Importer rangés dans un menu « Plus » (`details.more-menu`, mobile seulement), bouton « Produit » (libellé court) ; sur desktop rien ne change.
- Filtres repliables derrière « Filtres », champs à 16 px ; images avec `width/height` 44.
- Cibles à 44 px (noms, boutons d'action, menu Plus).
- Le style des filtres repliables est partagé : classe `fold-toolbar` (renommée depuis `orders-toolbar`, page Commandes mise à jour) ; `products-table`, `act-secondary`, `more-menu` ajoutés en fin de `admin-ui.css`.
- Non vérifié : rendu desktop de Produits et Commandes après renommage, pagination (17 produits seulement), formulaire produit, Exporter/Importer, test sur site en ligne.

## Page Clients admin en mobile (commit `5c038f9`, déployé)
- Liste en **cartes** (avatar + nom, téléphone + total dépensé, ville + « N cmd. », « Dernière commande : date ») ; plus de défilement latéral (largeur 375 px).
- Filtres repliables derrière « Filtres » (classe partagée `fold-toolbar`), champs à 16 px ; cartes de statistiques de même hauteur (104 px) ; noms de clients à 44 px ; pagination déjà à 44 px.
- Classe `customers-table` ajoutée en fin de `admin-ui.css`.
- Non vérifié : rendu desktop de Clients, fiche détail d'un client, test sur site en ligne (connexion admin).

## Audit mobile des 16 pages admin restantes + corrections communes (commit `5acae98`, déployé)
- Audit en une passe : chaque page chargée dans un cadre de 375×812 et mesurée par script (débordement, cibles, champs, tableaux, images). Pages : catégories, marques, médiathèque, stock, codes promo, popups (+ formulaires), messages (+ détail, newsletter), assistant (+ conversation), pages (+ édition), utilisateurs, paramètres, saisir une commande, détail commande, fiche client, formulaire produit, import, profil.
- **Tableaux génériques en cartes** : `public/js/admin.js` pose la classe `is-cards` et copie les en-têtes en `data-label` (hors tableaux déjà traités : orders-table, products-table, customers-table, dash-orders) ; un MutationObserver gère les lignes ajoutées.
- **Blocs répétables des réglages repliés** (`.rr-toggle`, titre « Élément N · texte », ouverts si erreur ou ajout) : Accueil 14 110 → 4 624 px, Assistant 8 118 → 6 833 px.
- **Règles communes** (fin de `admin-ui.css`, ≤ 640 px) : pas de débordement (`min-width:0`, boutons d'en-tête qui passent à la ligne), champs 16 px, cibles 44 px (boutons, icônes, éditeur de texte avec défilement interne, liens tel/WhatsApp/e-mail), titre 21 px.
- Résultat mesuré : aucune page ne déborde, aucune cible sous 42 px, aucun champ sous 16 px.
- Non fait / non vérifié : page de connexion admin (session ouverte), 8 groupes de Paramètres non mesurés (9 sur 17 faits), images sans dimensions (≈ 14 : réglages Accueil, détail commande, produit), en-tête de Produits passé de 128 à 178 px, rendu desktop non revérifié, lignes ajoutées dynamiquement non testées, aucun test sur vrai téléphone.

## Images des cartes produit plus grandes (commit `13f3667`, déployé)
- Constat : les photos sont déjà recadrées près des bords ; c'étaient les marges intérieures du cadre (34 px en haut pour les badges, 18 px sur les côtés) qui les rendaient petites.
- Correction en fin de `public/css/motion.css` : `.pcard .pimg` en `padding: 8px 8px 2px`, image à 100 % du cadre (`object-fit: contain`). La hauteur du cadre et le format des cartes ne changent pas.
- Mesuré : desktop 1280 px ≈ 199×116 → 215×140 px ; mobile 375 px ≈ 134×92 → 150×120 px ; pas de débordement.
- Limites : les photos très larges (tubes Colgate, ratio 3:1) restent limitées par la largeur du cadre ; badges et cœur se superposent à l'image sur les photos larges ; cartes de l'accueil non vérifiées visuellement. Pour des produits encore plus grands il faudrait augmenter la hauteur du cadre (change le format).

## Accueil façon marketplace (commit `be6853f`, déployé)
Inspiration : analyse de jumia.ci (web et mobile), mécaniques seulement (pas de visuels ni de textes repris). Tout est paramétrable dans Réglages > Page d'accueil.
- Ventes flash en carrousel (défilement tactile, flèches sur ordinateur), pastille « N articles restants » sur les cartes flash.
- Rangées « Top ventes · catégorie » (catégories les mieux fournies, tri par ventes) : titre, nombre de catégories et de produits réglables.
- Bloc thématique à tuiles colorées (titre, fond, tuiles : libellé, lien, image, couleur).
- Ligne « Commande par appel » (mobile) avec le numéro de contact ; rangée « Recommandé pour vous » selon les produits consultés (masquée sans historique).
- Corrections : attribut `data-scroller` (conflit avec `data-carousel` de app.js) ; test AdminPagesTest complété.
- Non vérifié : flèches avec un catalogue plus fourni, rangée « Recommandé », tactile sur vrai téléphone. Déjà présents et non refaits : barre d'annonces, bannière flottante, balayage du héros, étoiles (si avis), popups.

## Slides animées façon vidéo Jumia (commit `4ad59d8`, déployé)
- Animations du texte rejouées à chaque slide (avant : une seule fois au chargement) ; effets : mots qui montent (défaut), apparition douce, glissement, zoom ; zoom lent de l'image.
- Par slide : étiquette, texte avant le prix, prix (pastille), fond personnalisé (hex), couleur du texte, animation propre. Globaux : durée (5 s), transition (glissement/fondu/zoom), animation par défaut ; barre de progression calée sur la durée.
- Vérifié à 1280 px sur une slide de test (restaurée) ; non vérifié : 375 px, vrai téléphone, animation en continu. Les slides existantes n'ont pas encore d'étiquette ni de prix : à remplir dans l'admin.

## Slides mobile/tablette : texte sur l'image (commits `1967326` et `719844c`, déployés le 2026-12-15)
- Mobile et tablette (≤ 1024 px) : l'image remplit le cadre de la slide et le texte est posé dessus (dégradé sombre, texte blanc), sans agrandir la slide : format d'origine 16/10 (258 px à 412 px de large). Mobile : paragraphe et atouts masqués, sur-titre masqué si une étiquette est présente ; tablette : paragraphe masqué si un prix est présent.
- Bug corrigé : la balise des titres des slides 2 et 3 était rendue avec des guillemets échappés (`class="&quot;fh-h&quot;"`), donc sans style ; règles `promo.css` (!important, bandeau 250 px) retirées. Cadre du héros en `overflow:hidden` ≤ 1024 px (la transition en glissement faisait déborder la page à 401 px).
- Caractères accentués réparés dans `promo.js` et `motion.css` (double encodage UTF-8 causé par des ajouts via PowerShell). Leçon : ne pas ajouter de fichiers texte avec `Get-Content -Raw` + `Add-Content` sous PowerShell 5.1.
- Cartes produit : hauteurs égales par rangée, boutons d'action alignés en bas ; tablette (721–1024 px) : 4 produits par ligne (grilles et carrousels).
- Vérifié en simulation (375, 412, 768 px), jamais sur un vrai appareil ; 900–1024 px non mesuré.
- Déployé sur le serveur (HEAD `1f06b31`, accueil en 200) ; rendu en ligne non vérifié visuellement (Ctrl+F5 conseillé : feuilles de style en cache).

## Mobile : notification de commande, popup, bons plans, assistant (commits `d14da7b`, `adda2f3`, `1f26ec9`, déployés le 2026-12-15)
- Notification « Commandé à… » compactée (≈197×55 px, à gauche, sans recouvrir le bouton de l'assistant) ; popup newsletter compacté (marges, icône, titre, champs 42 px, boutons empilés). Le vrai popup avec sélecteur d'indicatif n'a pas été testé (maquette seulement).
- Bons plans (bloc thématique) : une seule ligne alignée (tuiles 150×64 px), défilement horizontal manuel ou automatique aller-retour (gauche-droite puis retour), pause au toucher/survol, désactivé si « réduire les animations » ou onglet masqué ; réglage admin « Défilement automatique des tuiles » (`season_autoscroll`, défaut actif). Aucun mouvement vertical.
- Assistant : le clic sur le micro demande d'abord l'autorisation (getUserMedia) puis lance la dictée ; AUCUN message d'erreur affiché si refus (demande explicite de l'utilisateur) ; chat mobile réduit en feuille (≈52 px du site visibles en haut, coins arrondis, fond assombri, suggestions limitées à 26 % de la hauteur).
- Non vérifié : micro et autorisation sur un vrai téléphone (le navigateur intégré les bloque) ; si le micro est déjà bloqué dans les réglages du site, il reste muet sans explication ; tests PHP non relancés (JS/CSS seulement, hors schéma des réglages).

## Assistant : commande guidée corrigée (commit `432b577`, déployé le 2026-12-15)
- Bug corrigé : « Oui, je confirme » ne faisait rien (le verrou « occupé » posé par l'envoi du message bloquait submitOrder) → verrou dédié `submitting`.
- Robustesse : une erreur dans une étape de la commande ne bloque plus l'assistant (try/catch, message « Un petit souci est survenu… », déverrouillage garanti).
- Étape ville : bouton « Autre ville » (absent si « livrer seulement dans les zones » est actif) → le client précise sa ville dans le champ.
- Testé en local à 361 px (checkout simulé) : nom → téléphone → ville → adresse → e-mail « Passer » → paiement → confirmation OK. Non testé sur un vrai téléphone ni avec une vraie commande.

## Audit commande par chat sur mobile (commit `863a0eb`, déployé le 2026-12-15)
- Parcours testé à 375 px : bouton Commander → nom → téléphone → ville (ou « Autre ville ») → adresse → e-mail (ou Passer) → paiement → récapitulatif → confirmation ; vraie commande locale créée une fois (MK-2026-00154, base locale), puis checkout simulé pour les variantes (entrées invalides, question au milieu, Modifier mes infos) : aucun indicateur de frappe bloqué, bouton d'envoi toujours libre, aucun débordement.
- Corrigé : les « •••••• » à la place du téléphone/adresse/e-mail dans la conversation → le client voit ce qu'il a saisi ; la copie conservée sur l'appareil est remplacée par « Numéro de téléphone saisi », « Adresse de livraison saisie », « Adresse e-mail saisie » (aucune donnée perso en localStorage).
- Corrigé : le popup (newsletter, etc.) ne s'ouvre plus par-dessus le chat ouvert (nouvel essai toutes les 5 s) ; le bouton « Commander maintenant (N) » est en tête des suggestions dès l'ouverture quand le panier n'est pas vide.
- Non vérifié : clavier mobile réel, fenêtre d'autorisation du micro, montants réels (prix locaux de test).

## Audit connexion admin sur mobile (commit `47a6f67`, déployé le 2026-12-15)
- Déjà bon : pas de débordement (320/375/paysage 667×375), champs 44 px / 16 px, bouton 50 px, erreur « Identifiants incorrects. » lisible, e-mail conservé.
- Ajouté : bouton Afficher/Masquer le mot de passe ; plus de focus automatique sur écran tactile (le clavier masquait le formulaire) ; e-mail avec inputmode/autocapitalize off ; cibles tactiles 44 px (Rester connecté, Retour à la boutique) ; bouton désactivé « Connexion… » après envoi ; marges réduites sous 420 px.
- Non vérifié : capture visuelle de la version modifiée (panneau masqué), connexion réussie sur mobile, vrai téléphone. 79 tests admin OK.

## Audit mobile des 17 groupes de réglages (commit `a4afb15`, déployé le 2026-12-15)
- Mesure par script, chaque groupe dans un cadre de 375 px : aucun débordement, champs à 16 px (seul le sélecteur de couleur est à 13 px, sans saisie de texte). Pages de 1 038 px (Sécurité) à 6 833 px (Assistant) ; Accueil 6 485, Livraison 4 644, E-mails 3 735.
- Corrigé : interrupteurs « Activé » et cases (moyens de paiement) à 44 px (23/42 px avant) ; aperçus d'images avec width/height 64×64 (template `admin/settings/field.blade.php` et aperçu JS dans `admin.js`) — les ≈ 14 images sans dimensions des réglages sont réglées.
- Non vérifié : vrai téléphone, capture visuelle, rendu desktop de l'admin. 79 tests admin OK. Les images sans dimensions du détail commande et du formulaire produit n'ont pas été revues.

## Images admin avec dimensions (commit `ae50f84`, déployé le 2026-12-15)
- width/height ajoutés : détail commande (44), formulaire produit (photo 400, galerie 104), pages (couverture 400), popups (400), marques et catégories (64), médiathèque (160×120) et les aperçus JS de `admin-media.js` (120 / 400 / 104).
- Mesuré en cadre 375 px sur 9 pages : 0 image sans dimensions, aucun débordement ; tailles affichées inchangées (le CSS les fixe). 79 tests admin OK.
- Non couvert : images de la boutique publique, images insérées dans le contenu par l'éditeur de texte, vrai téléphone, rendu desktop non revérifié.

## Audit des images de la boutique publique sur mobile (2026-12-15, aucun code modifié)
- Mesuré à 375 px sur accueil, boutique, bons plans, fiche produit, panier, favoris, compte, suivi : aucune image cassée, toutes avec alt, toutes en chargement différé sauf la 1re slide (prioritaire), aucun débordement, décalage de mise en page (CLS) mesuré à 0 sur accueil, boutique et fiche produit.
- ≈ 60 images sans width/height (pastilles de catégories, feuilles du pied de page, cartes, bandeaux, vignettes JS) : leur taille est imposée par le CSS (boîtes fixes, absolues ou aspect-ratio), donc aucun gain à ajouter les attributs.
- Seul point réel : `img/logo.png` pèse 174 Ko (600 px) pour 56 px affichés. Non réduit : il sert aussi de source aux icônes PWA (jusqu'à 512 px, `PwaController`). Options : copie `logo-300.png` pour l'en-tête/pied/écran de chargement, ou logo ≈ 512 px optimisé envoyé via Réglages > Boutique.
- Non couvert : /blog et /sites (aucune image en local), images ajoutées en JS en cours de visite, vrai téléphone, réseau lent.

## Audit mobile blog et « Nos sites » (commit `985c611`, déployé le 2026-12-15)
- Routes réelles : `/blogs`, `/blog/{slug}`, `/nos-sites` (404 tant qu'aucun site n'est renseigné, voulu). Mesuré à 375 px : aucun débordement ; cartes de site 343 px, bouton « Visiter le site » 44 px ; étiquettes 12,5 px.
- Corrigé : « Lire la suite » 21 → 44 px (`.post .link-all`) ; images de « Nos sites » rognées (logo carré coupé) → `object-fit: contain` + marge, image en absolu dans la case 16/10 (fin de `motion.css`).
- Démo locale (2 sites) créée puis restaurée ; 284 tests OK.
- Non vérifié : articles avec photo de couverture (aucune en local), vrai téléphone.

## Audit mobile des pages légales et du contact (commit `59f314e`, déployé le 2026-12-15)
- Pages `/page/{about,returns,shipping,terms,privacy}` à 375 px : aucun débordement, un seul h1, texte 16 px / interligne 27 px, ni tableau ni formulaire : rien à corriger.
- Contact : déjà bon (champs 46-50 px, bouton 50 px, autocomplete, champ piège invisible) ; envoi vide → nom/téléphone/message en rouge, envoi complet → « Message envoyé… » (mail en log local, un message de test reste dans l'admin local).
- Corrigé : champs à 13 px (zoom iOS) → 16 px ; liens tél/e-mail 20 → 44 px ; `valid()` de `app.js` met le premier champ invalide au point et à l'écran (vaut aussi pour la newsletter et autres formulaires validés). 284 tests OK.
- Non vérifié : clavier mobile réel, vrai téléphone, détail du sélecteur d'indicatif.

## Audit mobile du compte et des commandes client (commit `e4a2697`, déployé le 2026-12-15)
- Mesuré à 375 px avec un compte client de test local : connexion/inscription (champs 16 px, boutons 44-52 px), espace connecté (3 onglets 44 px, champs 16 px avec autocomplete, aucun débordement), carte de commande 343 px (« Voir le détail » et « Reçu » 44 px), détail de commande signé et reçu sans débordement.
- Déconnexion : bouton déplacé **en bas de page sur mobile** (`.acc-logout-bottom`, pleine largeur, même confirmation SweetAlert, filet de séparation) ; en haut sur ordinateur (`.acc-logout-top`).
- Corrigé : « Mot de passe oublié ? » 37 → 44 px ; `GET /account/login` et `/account/register` redirigent vers `/account` (RedirectController, compatible avec `route:cache`, `Route::redirect` interdit car il capte aussi le POST) ; `CustomerAuthController::login` ignore une adresse `url.intended` d'administration (un client était renvoyé vers /admin/login et se retrouvait déconnecté).
- Vérifié en ligne : accueil 200, /account 200, /account/login 302 ; optimize (cache des routes) OK. 284 tests OK.
- Non vérifié : vrai téléphone, déconnexion complète, tablette 721-1024 px.

## Audit mobile du panier et du paiement (commit `bcbb6ca`, déployé le 2026-12-15)
- Mesuré à 375 px : cartes du panier 343 px, Moins/Plus/Retirer 44 px, champs 16 px, 5 moyens de paiement 56 px, bouton de confirmation 50 px, aucun débordement.
- Corrigé : « Oui, je commande » semblait ne rien faire quand un article était épuisé (erreur serveur peu visible). Maintenant : contrôle du stock avant confirmation (fenêtre « Stock insuffisant » + « Ajuster mon panier ») et, si le serveur refuse, fenêtre « Commande non enregistrée » avec défilement vers le message.
- Corrigé : la barre fixe « Total / Passer la commande » ne collait pas à l'écran (l'animation d'entrée `.page` en `both` créait un repère de positionnement ; passée en `backwards`).
- Corrigé : « Retirer » plus contrasté (#6b7570).
- Vérifié en ligne : accueil 200, /cart 200. Commande locale réussie, 284 tests OK.
- Non vérifié : vrai téléphone, clavier mobile, paiements Mobile Money réels, barre d'achat de la fiche produit.

## Moyens de paiement paramétrables (commit `df3299c`, déployé le 2026-12-15)
- Réglages > Monnaie et paiement : pour chaque moyen, nom affiché, numéro marchand, nom du compte, instructions (le paiement à la livraison : nom + instructions). `PaymentMethod::label()` lit le nom saisi (partout : panier, confirmation, reçu, e-mails, admin, assistant).
- Réglages communs : envoi de capture activé, titre, texte (`{total}`, `{method}`, `{merchant_number}`), bouton, message WhatsApp (`{number}`, `{total}`, `{payment}`, `{name}`, `{phone}`, `{shop_name}`). Aucune valeur en dur : numéros vides par défaut.
- Panier : au choix d'un moyen, encadré avec numéro marchand + Copier (44 px), titulaire, instructions. Confirmation : bloc « Réglez votre commande » + bouton WhatsApp vers `whatsapp_number` avec message prérempli (le client joint la capture lui-même). Rien pour le paiement à la livraison.
- À faire en production : saisir les numéros marchands et le numéro WhatsApp. Validation du paiement (« payée ») toujours manuelle. Bouton Copier non testé sur vrai téléphone. 288 tests OK.

## Audit mobile de la fiche produit (commit `337ba2d`, déployé le 2026-12-15)
- Barre d'achat fixe (nom, prix, Ajouter) : elle ne s'affichait qu'après le bloc d'achat (≈1 100 px sous la photo) et le pied de page la masquait aussitôt (fenêtre d'une quinzaine de pixels). Elle apparaît maintenant dès l'ouverture, jusqu'à ce que le bloc d'achat soit à l'écran, et se masque près du pied de page (`promo.js`).
- Boutons − / + de la quantité 44 px. Aucun débordement, champ de recherche 16 px, produit épuisé : message + bouton désactivé + pas de barre fixe.
- Non vérifié : produit avec variantes (aucun en local ; le bouton de la barre reste désactivé tant qu'aucune variante n'est choisie), vrai téléphone.

## Audit mobile de la boutique et de la recherche (commit `b913db6`, déployé le 2026-12-15)
- Mesuré à 375 px : grille 2 colonnes (cartes 166 px), aucun débordement, images avec dimensions et en chargement différé, menu de tri 44 px (options 44 px), recherche sans résultat avec bouton 44 px.
- Corrigé : pastilles de catégories 38 → 44 px ; − / + des cartes 32×30 → 44×38 ; suggestions de recherche 34 → 48 px ; le champ de recherche de l'en-tête garde le mot cherché sur /shop ; « 1 produit trouvé » (accord).
- Non vérifié : vrai téléphone, clavier mobile avec les suggestions. La pastille flottante « Tentez votre chance » recouvre un coin de carte (réglage des fenêtres promo, laissé tel quel).

## Audit mobile des favoris et du suivi de commande (commit `0e00905`, déployé le 2026-12-15)
- Suivi (/track-order) : formulaire OK (champs 16 px, erreurs visibles, commande inconnue = message rouge). Corrigé : après une recherche réussie, les 5 étapes débordaient (page à 560 px) car la règle `repeat(var(--n))` de promo.css annulait la disposition verticale mobile ; `.steps` en colonne ≤ 720 px (motion.css).
- Favoris : vide (bouton 44 px), remplis (2 colonnes, produit épuisé « Indisponible », cœur à zone tactile 44 px, retrait immédiat) : rien à corriger.
- Non vérifié : vrai téléphone, commande annulée sur la page de suivi.

## Audit mobile des marques et des catégories (commit `92e5cd4`, déployé le 2026-12-15)
- Marques (/brands) : grille passée de 1 à 2 colonnes sur mobile (cartes 166 px, logos 72 px, sans débordement) ; « 1 produit » au singulier. Les marques mènent à /shop?q=<nom> (pas de page dédiée par marque).
- Catégories (/shop?cat=…) : le titre et le fil d'Ariane affichent le nom de la catégorie (au lieu de « Tous les produits », uniquement sur /shop) ; la catégorie active est ramenée au centre de la bande de filtres défilante (`motion.js`). 288 tests OK.
- Non vérifié : vrai téléphone.

## Audit mobile de l'accueil et des bannières (commit `b7f5d3e`, déployé le 2026-12-15)
- Mesuré à 375, 320 et 768 px : bannière (3 diapositives : étiquette, titre, bouton 339×44, badge de remise ; points 9 px à zone tactile 44 px), toutes les sections sans débordement, décalage de mise en page (CLS) 0,007.
- Corrigé : `Phone::format` ramène d'abord le numéro à ses chiffres (un contact saisi avec espaces dans les réglages s'affichait « +225 0 7 00 0 0 00 0 0 ») ; test unitaire `PhoneFormatTest`. En production, la ligne « Commande par appel » affiche bien « +225 07 00 00 00 00 ».
- 23 images sans width/height dans la page d'accueil : laissées (tailles fixées en CSS, CLS quasi nul). 289 tests OK.
- Non vérifié : vrai téléphone, accueil ≥ 1 280 px.

## Newsletter : téléphone mobile (commit `f5df81d`, déployé le 2026-12-15)
- Le sélecteur d'indicatif fait déjà 126×49 px (liste à options de 44 px) : le vrai défaut était la saisie du numéro en 14 px (zoom automatique sur iPhone) ; passée à 16 px ≤ 720 px (motion.css).
- Décisions : vérification SMS (OTP) laissée de côté ; domaine acheté chez LWS, retour de l'utilisateur attendu avant la bascule depuis makerade.hubmox.com.

## Catalogue réel (commit `a02e8c0`, déployé le 2026-12-15)
- 45 produits repris de la page Facebook Makerade Destockage (noms, formats, prix FCFA des publications, photos) via `RealCatalogSeeder` (données dans `database/seeders/real-catalog/`), relançable sans doublon.
- 17 vraies marques (texte coloré, pas de logos) ; marques et produits de démo retirés (masqués s'ils ont des commandes).
- Stock initial 50 à ajuster ; 5 produits sans photo omis ; photos parfois 300 px. Seuil de livraison offerte ("49 FCFA") à corriger dans les réglages.

## Livraison en FCFA (commit `b93776c`, déployé le 2026-12-15)
- Défauts : livraison offerte dès 25 000 FCFA (avant 49), frais 1 500 FCFA (avant 4,99). Modifiables dans Réglages > Livraison et retours ; rien n'était enregistré en base.

## Devise FCFA par défaut (commit `ca948e8`, déployé le 2026-12-15)
- La production affichait « $25,000.00 » : aucun réglage monétaire enregistré, donc défauts en dollars. Défauts devenus FCFA après le montant, 0 décimale, code XOF (modifiables dans Réglages).

## Accueil : visuels réels (commit `b4e4508`, déployé le 2026-12-16)
- 3 slides et 5 bannières recomposées avec les photos produits (public/img/home/, cartes blanches sur fond doux) ; textes et liens adaptés (lessives, maison, soins). Les valeurs par défaut changent ; des slides déjà enregistrées dans l'admin restent prioritaires.

## Accueil : humains et vraies marques (commit `dcf2915`, déployé le 2026-12-16)
- 4 slides (lessives avec lave-linge, maison en famille, soins en couple, offre spéciale fêtes) et 2 bannières avec des personnes et les vraies marques (Skip, Le Chat, Ariel, Gama, Ambi Pur, Sanytol, Le Petit Marseillais) ; rendus ChatGPT à partir des photos produits. Défauts modifiables dans Réglages.
- Barre d'annonces animée (CSS) + image/GIF optionnel par message.

## Accueil : corrections en ligne (commits `f5ab27e` et `39f7037`, déployés le 2026-12-16)
- Bannière « Propre, net et frais » refaite avec les vraies marques (fichier `ban-fraicheur-2.jpg`, renommé pour contourner le cache Cloudflare).
- Séparateur de milliers par défaut = espace (la production affichait « 25,000 FCFA »).
- Tremblement de la page au défilement léger : l'en-tête rétréci (`.stuck`) repassait sous le seuil de 20 px en boucle. Hystérésis (réduit après 90 px, rétabli sous 8 px) + `overflow-anchor:none` sur l'en-tête et la barre d'annonces.

## Admin : rapports et ventes du jour (commit `6069c7f`, déployé le 2026-12-16)
- Page Rapports (menu Ventes) : périodes rapides + dates libres, regroupement jour/semaine/mois, KPI comparés, ventilations (catégorie, marque, paiement, canal, ville), rythme (jours/heures), suivi des commandes, meilleurs produits, export CSV. Analyse intelligente (SalesInsights) avec seuils réglables (Boutique : attente 24 h, couverture stock 14 j, annulations 15 %).
- Tableau de bord : carte « Ventes du jour » (vs hier) + sélecteur de période étendu.
- Commandes : onglet « En attente » en premier et par défaut (`status=all` pour tout voir, en attente d'abord), filtre Du/Au.

## Admin : export PDF du rapport (commit `9b89254`, déployé le 2026-12-16)
- Bouton « Exporter PDF » sur Rapports : page A4 imprimable (documents/report) qui ouvre l'impression du navigateur (« Enregistrer au format PDF »). Aucune bibliothèque ajoutée.

## Rapport PDF : graphique (commit `fe569cc`, déployé le 2026-12-16)
- Histogramme SVG du chiffre d'affaires (jour/semaine/mois) dans le PDF. Les périodes sans vente apparaissent à 0 dans le graphique et les tableaux (SalesReport::timeline).

## Rapport : export Excel (commit `45408ee`, déployé le 2026-12-16)
- Bouton « Exporter Excel » : classeur .xlsx (Résumé, Ventes par jour/semaine/mois, Catégories, Marques, Paiements, Canaux, Villes, Produits, Analyse), montants numériques ; réutilise XlsxWriter (ReportSpreadsheet).

## Rapport : envoi automatique par e-mail (commit `dbaad06`, déployé le 2026-12-16)
- Paramètres > E-mails : interrupteur, fréquence (jour/semaine/mois), jour, heure, destinataires, Excel joint. Commande `reports:send` (planifiée toutes les 5 min dans routes/console.php, via le cron schedule:run existant ; envoi unique par période, `--force` possible). Bouton « Envoyer par e-mail » sur Rapports. Nécessite le SMTP configuré en production (sinon écrit dans le journal).

## Comparaison de périodes, ajout de client (commit `5c4068f`, déployé le 2026-12-16)
- Rapports > Comparer : période A contre B (B par défaut = période précédente), écarts en %, catégories, paiements, villes, produits.
- Clients : bouton « Ajouter un client » (modale, téléphone unique) et « Saisir une commande » ; fiche client : saisie de commande pré-remplie (?customer=).

## Menu et textes d'accueil (commit `dc6c2cf`, déployé le 2026-12-16)
- fresh.css : espacements du sous-menu resserrés sous 1440 px, lien « Offres spéciales » en flex:none (plus coupé).
- Paramètres > Page d'accueil : 13 petits textes rendus modifiables (Voir tout, compte à rebours, pastilles de remise, test de propreté, etc.). Prix : slides dans Page d'accueil, cartes dans Produits.

## Comparaison : export PDF (commit `c20296c`, déployé le 2026-12-16)
- Bouton « Exporter PDF » sur Rapports > Comparer : page A4 imprimable (documents/report-compare.blade.php, route reports.compare.pdf), chiffres clés + catégories, paiements, villes, produits.

## Comparaison : export Excel (commit `f7ecf5d`, déployé le 2026-12-16)
- Bouton « Exporter Excel » sur Rapports > Comparer : classeur 5 feuilles (Résumé, Catégories, Paiements, Villes, Produits) A / B / écart %, montants numériques (ComparisonSpreadsheet, route reports.compare.excel).

## Domaine makerade-destockage.com et panier (commit `ead1c57`, déployé le 2026-12-16)
- Panier : plus d'ouverture automatique après un ajout ; notification avec lien « Voir le panier » qui ouvre le panneau (live.js).
- Domaine : ajouté au cPanel Hubmox (racine ~/makerade/public) ; A @ -> 152.53.211.182 chez N0C et dans la zone LWS ; transfert chez LWS à demander par l'utilisateur (option « Mettre à jour ma zone DNS », code de l'ancien informaticien). Reste : après transfert, mettre les NS LWS, vérifier la zone, AutoSSL (certificat encore provisoire), puis APP_URL=https://makerade-destockage.com.


## Pages offres, notifications, bandeau, slides (commit `b6bbd37`, déployé le 2026-12-16)
- Pages offres « joker » (admin : Marketing > Pages offres) : nom = lien de menu (header, tiroir, menu des catégories), couleurs/motif/effet/ruban, dates + minuteur en jours/h/min/s, offres (packs à prix fixe, prix barré, pastille, photo de panier facultative ; sans photo, panier CSS automatique). Remise calculée côté serveur depuis le contenu du panier (EventOffers). Route /offres/{slug}.
- Notifications de confiance toujours affichées (messages paramétrables, intervalle), bandeau du haut animé (effet/vitesse), slides activables et planifiables, menu du header simplifié (réglages), seconde photo produit au survol/toucher.
- Production : migrations event_pages (+ pattern/ribbon) passées ; seeder EventPageSeeder (database/seeders/assets/events = 6 photos de paniers générées avec ChatGPT) a créé la page de test black-friday-test.


## Données de démonstration (2026-12-16)
- php artisan demo:fill remplit clients/commandes (notes [DEMO], stock réel inchangé) et active la section Avis clients (réglages Accueil) ; php artisan demo:clear supprime tout et masque les avis. A lancer demo:clear avant la mise en service réelle.


## Photos secondaires produits (2026-12-16)
- php artisan products:gallery crée 2 photos secondaires par produit (fonds pêche et menthe, à partir de la photo principale ; --force pour regénérer). Elles servent à l'effet de survol/toucher et à la galerie des fiches. Pour de vraies photos (autre angle), les téléverser dans la fiche produit.


## Menu événement et page événement animée (2026-12-16)
- Bouton événement en étoile bordeaux clignotante (PC, pastille en haut du mobile, ligne dans Parcourir par catégorie) avec petit doigt. Tiroir mobile réduit aux catégories. Lien Offres spéciales masqué par défaut (réglage special_link_enabled).
- Page événement : 2 colonnes mobile / 6 PC, badge étoile, bandeau défilant, slider auto, cartes qui glissent.


## Slides accueil mobile = web (2026-12-16)
- Les slides tablette/mobile reprennent la composition du PC (texte à gauche, image à droite, prix, bouton) ; anciennes règles de superposition retirées de motion.css et promo.css ; nouveau bloc en fin de motion.css.


## Slides accueil mobile moins hautes (2026-12-17)
- Mobile : hauteur du héros ~290-340 px, paragraphe masqué, image 58 %, bouton 40 px (fin de motion.css).


## Slides mobile encore réduites (2026-12-17)
- Héros mobile ~250-290 px, titre et bouton plus petits (fin de motion.css).


## Slides mobile : même visuel que le PC (2026-12-17)
- Mobile/tablette : photo du slide ancrée à droite (72 % de la largeur), dégradé à gauche, texte à gauche (fin de motion.css).


## Slides mobile : -40 % de hauteur, sans chevauchement (2026-12-17)
- Héros mobile ~185-205 px, texte 54 % à gauche, photo 46 % à droite (fin de motion.css).


## Images à jour sur hubmox (cache Cloudflare) (2026-12-17)
- Cloudflare servait d'anciennes photos de slides (cache 7 j, URL sans version). Setting::imageUrl et Product::image_url ajoutent ?v=filemtime pour img/.


## Domaine makerade-destockage.com en production (2026-12-17)
- Transfert chez LWS terminé : « Configuration DNS personnalisée = Non », serveurs de noms ns17-20.lwsdns.com ; zone LWS : A @ -> 152.53.211.182, CNAME www -> @, mail/MX/SPF/DKIM/DMARC conservés.
- cPanel : domaine additionnel (racine ~/makerade/public), certificat Let's Encrypt pour apex + www (mail. exclu).
- Serveur .env : APP_URL=https://www.makerade-destockage.com (sauvegarde .env.bak-domain), caches Laravel régénérés.
- Propagation : résolveurs publics OK ; certains FAI gardent l'ancienne IP 199.16.129.224 quelques heures (TTL).
- Optionnel : redirection apex -> www ; demo:clear avant la mise en service réelle.


## Redirection makerade-destockage.com -> www (commit `77be826`, déployé le 2026-12-17)
- public/.htaccess : RewriteCond sur l'hôte nu + 301 vers https://www.makerade-destockage.com (chemin conservé). Vérifié : apex 301, www 200.
- Sur le serveur, public/.htaccess contient aussi des blocs générés par cPanel (version PHP) : au déploiement, faire `git stash && git pull --ff-only && git stash pop`.


## Bouton événement : éclat rouge moderne (commit `c95b490`, 2026-12-17)
- Menu desktop : le bouton événement (.ev-link) prend la forme du modèle fourni par le client (éclat irrégulier rouge, contour sombre), redessinée aux proportions du bouton (SVG en fond de ::before, pointes courtes), dégradé rouge, contour 1,3 px, pulsation légère, main 👆 retirée, badge blanc sur rouge (fin de fresh.css).
- Non vérifié sur mobile (le bouton n'apparaît que sur écran large). Déploiement en attente d'une nouvelle session cPanel.


## Messages aux clients (commit `c673677`, 2026-12-23)
- Admin → Marketing → « Envois aux clients » (`/admin/campaigns`, `Admin\CampaignController`) : un message écrit par la boutique (objet, texte, bouton + lien) envoyé à un groupe ou à un client. Modèles `Campaign` et `InboxMessage`, logique d'envoi dans `App\Support\Messaging\CustomerMessenger`.
- Canaux (plusieurs possibles) : e-mail (seulement si le réglage `mail_enabled` est actif), **espace client** (boîte de réception : onglet « Messages » du compte, avec « Marquer comme lu ») et notification push.
- Audiences : tous les clients, clients ayant déjà commandé, sans commande, inactifs depuis X jours, clients choisis dans une liste.
- Envoi immédiat, ou programmé à une date : la commande `campaigns:dispatch` (planifiée chaque minute dans `routes/console.php`) envoie les messages dont l'heure est arrivée (statut `scheduled` → `sending` → `sent`, pas de double envoi). Un message envoyé ne se supprime pas ; un message programmé s'annule.
- Bouton « Envoyer un message » sur la fiche client (`admin.campaigns.create?customer=`).
- Modèles de messages dans le formulaire : vente flash, bons plans, retours en stock, merci.

## Messages automatiques et paniers abandonnés (commits `fdf7615` et `0355e07`, 2026-12-23)
- Admin → Marketing → « Messages automatiques » (`/admin/automations`, `Admin\AutomationController`) : 6 règles décrites dans `AutomationCatalog` : bienvenue, panier abandonné, commande en attente, merci après livraison, clients inactifs, anniversaire de la première commande. Chaque règle a son interrupteur, son délai, ses canaux, son texte (placeholders `{prenom}`, `{boutique}`, `{commande}`, `{panier}`, `{code}`) et un code promo facultatif. **Les règles sont créées désactivées** (`Automation::ensureAll`).
- `AutomationRunner` (commande `automations:run`, toutes les 10 minutes) : aucun envoi entre 21 h et 8 h ; au plus **1 message automatique par client et par jour** ; la table `automation_logs` (unique `(automation_key, customer_id, subject_id)`) évite les doublons.
- **Le cron cPanel `schedule:run` (chaque minute) doit tourner**, sinon ni les envois programmés ni les automatisations ne partent.
- Paniers abandonnés (`AbandonedCart`) : clients connectés via `POST /account/cart/sync`, visiteurs sans compte via `POST /cart/capture` (téléphone, nom, e-mail saisis au paiement). Écran Admin → « Paniers abandonnés » (`/admin/abandoned-carts`). Les visiteurs sans compte ne reçoivent la relance que par e-mail (s'ils ont laissé une adresse). Le panier est supprimé une fois la commande passée (`OrderPlacement`).
- Migrations du 23/12/2026 : `campaigns`, `inbox_messages`, `abandoned_carts`, `automations`, `automation_logs`, champs visiteur des paniers.

## Roue de la chance, codes promo et livraison (2026-12-22 / 23)
- Roue : le tirage ignore les secteurs dont le code est expiré, épuisé ou inutilisable (`4dce42c`). Bouton Activer/Désactiver dans Admin → Popups & roue (`PATCH admin/popups/{popup}/toggle`, `PopupController::toggle`) ; une roue désactivée n'est plus affichée ni jouable (`b1e2f43`, PR #3).
- Montants des codes de la roue **en production** (état de la base, pas du code) : LIVRAISON min 25 000 FCFA (désactivé le 24/12/2026, voir plus bas), ROUE15 plafond 20 000, FLASH20 min 50 000 plafond 15 000, REMISE5 5 000 dès 80 000.
- Codes promo sans double réduction (`c19bf1f`) : réglage `coupon_exclude_reduced` (actif par défaut) = le code ne réduit pas les produits déjà au prix barré (`Promotions::reducedAmount`) ; réglage `coupon_offer_rule` (`after` / `block` / `free`) pour le cumul avec les offres spéciales (`resolveWithOffers`). Test : `PromotionsTest`.
- Livraison : ville hors liste → « Livraison non incluse / À confirmer », montant confirmé par la boutique (`Order::shippingFeeToConfirm()`, `shippingLabel()`, `OrderPlacement::isDeliveryFeeToConfirm`). Seuil de livraison offerte global `free_shipping_threshold` (0 = jamais) et par zone ; `free_shipping_show` ne masque que les mentions.

## WhatsApp unique et mobile (2026-12-23, PR #2 à #6)
- Le réglage `whatsapp_number` (Réglages → Contact, défaut 2250100341215) est le numéro unique de tout le site. La ligne de commande rapide du mobile (sous la recherche, `home.blade.php`) affiche « Commande par WhatsApp : {phone} » ; réglages `call_order_enabled`, `call_order_channel` (whatsapp|phone), `call_order_number` (vide = numéro WhatsApp du site), `call_order_text`, `call_order_message` (`SettingsSchema`).
- Boutons flottants mobiles rangés sans chevauchement (`public/css/promo.css`, variable `--fab0`) : WhatsApp et assistant à droite, flèche « retour en haut » en bas à gauche, bulle des ventes récentes au-dessus de la flèche.
- Correction de l'espace insécable avant la devise dans le script de formatage des prix (`layouts/app.blade.php`) : « 0 FCFA » ne s'affiche plus « 0A FCFA ».
- Pièges de déploiement découverts : voir `DOCUMENTATION_TECHNIQUE.md` §9.2 (terminal cPanel sans accents, `!` entre guillemets doubles) et §9.3 (cache Cloudflare de l'accueil).

## Fond neutre des photos produit (commit `fc8b732`, PR #8, déployé)
- Admin → « Fond des photos » (`/admin/photos`, `Admin\ProductPhotoController`) : traitement produit par produit ou par lot, filtres (fait / non fait), comparaison avant/après, validation, refus, reprise, retour à l'original. **Rien ne change sur le site tant que la proposition n'est pas validée.**
- Mode « intact » : les pixels du produit sont copiés tels quels, sortie sans perte ; les photos risquées sont laissées intactes.
- Détourage intégré avec GD (`app/Support/Media/BackgroundRemover.php`, sans IA ni service externe) pour les fonds simples. Pour les fonds difficiles : modèle local sans API (`rembg`) lancé sur le PC (`resources/tools/photo-detourage/` : export ZIP depuis la page, ZIP glissé sur `Detourage.bat`, import des masques).
- Proposition créée automatiquement à l'ajout ou au changement d'une photo (réglage `photo_bg_auto`), supprimée avec le produit. Couleur, tolérance et marge dans les réglages Médiathèque (`photo_bg_*`). Table `product_photo_edits`, test `ProductPhotoBackgroundTest`.

## Promotions par quantité (commit `580e00c`, PR #8, déployé)
- Admin → Marketing → « Promotions » (`Admin\PromotionController`) : 4 avantages (prix de lot, remise en % à partir d'une quantité, produit offert, livraison offerte), réglés **produit par produit**, avec dates ou permanente, activation/désactivation et duplication. Page boutique `/promotions`.
- Le serveur calcule tout (`App\Support\ProductPromotions`) et applique automatiquement au panier et à la commande ; les cadeaux sont limités par le stock.
- Un produit couvert par plusieurs promotions reçoit la plus avantageuse (égalité : la priorité la plus haute). Dans une promotion : le meilleur entre prix de lot et pourcentage ; cadeaux et livraison offerte s'ajoutent.
- Un code promo ne réduit pas une seconde fois un produit en promotion, sauf si la promotion est marquée cumulable.
- Conditions et avantages affichés sur la carte produit, la fiche, le panier et `/promotions`.
- Modification réservée aux administrateurs (réglage `promotions_managers_can_edit` pour l'ouvrir aux gestionnaires). Tables `promotions`, `promotion_rules`, colonne `orders.promotions_applied`, test `ProductPromotionTest`.

## Frais de livraison modifiables (commit `54b414d`, PR #8, déployé)
- Fiche commande (admin), carte « Livraison » : saisie des frais, total et état du paiement recalculés, auteur et date gardés (`orders.shipping_fee_set_at` / `_set_by`, `OrderPlacement::changeShippingFee`, route `admin.orders.shipping`). Refusé sur une commande annulée ; ouvert aux gestionnaires.
- Ville hors zones : une fois le montant saisi, plus de « À confirmer » ni de note sur les documents. Les e-mails et le message WhatsApp n'écrivent plus « Gratuite » pour une livraison à confirmer. Test `OrderShippingFeeTest`.
- Aucune notification automatique n'est envoyée au client quand les frais changent.

## Bon de livraison et reçu sur une ligne (commits `54b414d` et `9651486`, PR #8 et #9, déployés)
- Titre et référence sur la même ligne ; dans le tableau, une seule ligne par produit (la police se réduit pour les noms longs afin de tenir sur la largeur A4). Le ticket de caisse garde le retour à la ligne (`resources/views/documents/order.blade.php`).
- Vérifié à l'écran en local et en ligne ; **impression papier non testée**.

## Corrections de données en production (24/12/2026)
- Deux commandes affichaient la livraison offerte à tort : `MD-2026-00001` et `MD-2026-00002` sont passées à 1 500 FCFA de livraison (totaux mis à jour).
- Cause : le code `LIVRAISON` (livraison offerte dès 25 000 FCFA, gagné à la roue). Il est **désactivé** (réversible dans Codes promo) ; le secteur « Livraison offerte » reste affiché sur la roue.
