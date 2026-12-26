# Ce qui reste

## À faire côté technique
- **Vérification du téléphone par SMS (OTP)** : aucun fournisseur SMS n'est branché, donc la propriété d'un numéro n'est pas prouvée. Mesure actuelle : un numéro non vérifié ne rattache pas une fiche client qui a déjà des commandes (il faut numéro de commande + montant).
- La réinitialisation de mot de passe ne marche que pour les comptes qui ont un e-mail.
- La CSP garde `'unsafe-inline'` pour les scripts (configuration embarquée dans les pages).
- Pas de fichier de verrouillage npm : les bibliothèques front viennent de CDN avec SRI ; l'audit des dépendances npm n'est pas possible.
- Compteurs d'événements des popups modifiables sans authentification ; l'inscription révèle si un e-mail ou un numéro existe déjà.
- Prendre le temps de tester l'assistant en mode IA avec une vraie clé (les tests utilisent des réponses simulées).
- Pull requests #1 à #9 fusionnées : `main` est à jour (au 24/12/2026) ; aucune pull request ouverte.

- Les e-mails sont testés avec `Mail::fake()` : essayer un vrai serveur SMTP depuis Paramètres › E-mails (bouton de test). Les relances de panier et le message de bienvenue des nouveaux clients existent maintenant (messages automatiques, désactivés par défaut) ; pas d'e-mail de bienvenue pour les abonnés newsletter seuls.

- Médiathèque : pas de sous-dossiers, pas encore de sélecteur pour les photos de variantes ni pour les images de bannières/logo des Paramètres. La limite d'envoi réelle dépend de PHP (`upload_max_filesize`, 2 Mo par défaut sous Herd) : la compression navigateur la contourne pour les images, pas pour les PDF.

- Éditeur de texte : seuls les champs description produit, articles et pages l'utilisent (pas les descriptions de catégories, marques ni popups). Les textes générés sans API restent génériques : relire avant publication, ou configurer une clé IA pour des textes plus riches.

- **À vérifier à la main** (le JS n'a pas été testé de bout en bout) : commande guidée dans le chat à 375×812, micro et lecture vocale (Chrome/Edge/Safari), boutons WhatsApp avec un vrai numéro (Paramètres › Contact), envoi réel d'un e-mail de test avec Gmail/Yahoo.
- Lancer la suite complète `php artisan test --compact` (≈ 40 s) : seuls les fichiers ciblés ont été relancés.
- WhatsApp : pas de balise `og:image` sur les fiches produit, donc pas d'aperçu visuel du lien dans WhatsApp. Coupon non saisissable dans la commande du chat (le code déjà appliqué au panier est repris).
- Le robot répond aux promos avant les règles « Questions / réponses » (l'ancienne règle « promo → /best-deals » ne passe plus en premier). Les suggestions par défaut du chat (promotions, catalogue) ne s'appliquent pas aux boutiques qui ont déjà enregistré les leurs.

## Après le dernier lot (mobile, SEO, Nos sites)
- À tester sur un vrai téléphone : chat visible, absence d'espace en bas, fluidité des animations, installation PWA et réception d'une notification push.
- Renseigner dans l'admin : liste « Nos sites », liens des réseaux sociaux, image de partage SEO, codes Google Search Console / Bing ; décocher l'indexation tant que le site reste un site de test.
- Soumettre `/sitemap.xml` à Google Search Console une fois le vrai domaine choisi ; pas de métadonnées SEO propres par produit/page (champs dédiés) : elles viennent des modèles de réglages.
- Audit mobile : accueil fait et corrigé ; fiche produit, panier et formulaire de commande faits et corrigés ; compte déconnecté fait ; confirmation de commande faite et corrigée ; espace client connecté fait et corrigé : l'audit mobile couvre toutes les pages principales (à confirmer sur un vrai téléphone). Images des bannières/catégories sans dimensions, boutons flottants (roue, panier, chat, retour en haut) pas davantage regroupés.

## Avant la mise en production
- `APP_DEBUG=false`, `ADMIN_PASSWORD` fort, `APP_URL` en https, sessions sécurisées.
- Brancher un vrai fournisseur d'e-mail pour la réinitialisation de mot de passe.
- Renseigner les réglages de la boutique (contact, livraison, paiement, documents imprimés).

## Dépend de l'utilisateur
- Choisir le fournisseur SMS (vérification de téléphone).
- Fournir une clé API si l'IA est souhaitée en plus du robot.
- Valider le contenu des règles du robot (« Paramètres › Assistant IA ») et des textes de la boutique.

## Déploiement (suite)
- Tester le site en ligne dans un navigateur (chat, commande guidée, panier) et vérifier que le cron tourne ; la page d'accueil ne semblait pas contenir `assistant.js` lors du premier contrôle : à confirmer.
- Changer le mot de passe admin, renseigner le numéro WhatsApp réel et l'e-mail d'envoi (test d'envoi depuis Paramètres › E-mails).
- Choisir le vrai nom de domaine : créer le domaine vers `~/makerade/public`, mettre à jour `APP_URL`, relancer `php artisan optimize`, puis supprimer le sous-domaine de test si souhaité.
- Le dépôt GitHub est public : le code et ces fichiers de reprise (identifiants de test locaux) sont visibles ; envisager de le passer en privé (le clone du serveur devra alors utiliser une clé de déploiement).
- Demander à Olazone d'ouvrir le SSH externe si besoin ; la charge combinée Hubmox + Makerade sur le même serveur mutualisé reste à surveiller.

## PWA et notifications (suite)
- **À tester sur un vrai téléphone, en HTTPS** : fiche d'installation, abonnement et réception d'une vraie notification (cloche admin + test, carte de la page de confirmation). L'envoi réel n'a pas été vérifié de bout en bout ; en cas d'échec, lire `storage/logs/laravel.log` (« Notification push… »).
- Sur iPhone, les notifications exigent l'application installée sur l'écran d'accueil.
- Pas d'audit mobile page par page (accueil, produit, panier, compte) : seuls la roue, les popups, le chat et l'invite ont été vérifiés à 375×812.
- Notifications seulement pour : commande passée (équipe, client) et changement de statut (client). Rien encore pour les promotions ni les messages de contact.
- Les abonnements push d'un admin déconnecté restent actifs sur l'appareil tant qu'il ne désactive pas la cloche.
- Mise à jour du serveur : `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan optimize`.

## À faire ensuite (audit admin mobile)
- Auditer les autres pages admin en mobile, page par page (commandes, produits, stock, clients, réglages, etc.) ; toutes les pages admin auditées et corrigées (connexion admin, 17 groupes de réglages et images sans dimensions faits).
- Vérifier le rendu desktop de l'admin après les ajustements mobiles.

- Logo trop lourd pour son affichage (174 Ko / 600 px pour 56 px) : choisir entre une copie réduite pour le site (en gardant l'original pour les icônes PWA) ou un logo optimisé envoyé dans les réglages.

## À vérifier ensuite
- Revoir le rendu desktop de l'admin après les règles communes mobiles, et tester sur un vrai téléphone.
- Auditer la page de connexion admin (déconnecté) et les groupes de Paramètres non mesurés.
- Ajouter width/height aux images restantes de l'admin.

## Reste à faire (bilan du 24/12/2026)
- **Livraison** : prévenir la cliente ou le client de `MD-2026-00002` du nouveau total (41 500 FCFA), aucune notification n'est partie ; retirer le secteur « Livraison offerte » dans les réglages de la roue.
- **Codes de la roue** : `FLASH20` est expiré, choisir une nouvelle date dans Codes promo si le secteur doit revenir.
- **Promotions** : créer la première (Admin → Marketing → Promotions) puis vérifier son application en ligne, sur ordinateur et sur téléphone (jamais testé avec une promotion réelle en ligne).
- **Fond des photos** : 675 photos à traiter (chiffre relevé en ligne) ; supprimer le script local `rembg` si aucune IA n'est souhaitée.
- **Bon de livraison** : faire un essai d'impression papier.
- **Messages automatiques** : activer et contrôler les 6 règles dans Admin → Messages automatiques (elles sont désactivées par défaut), relire leurs textes et choisir les canaux, et vérifier que le cron `schedule:run` tourne en production.
- **Tester sur un vrai téléphone** : boutons flottants (WhatsApp, assistant, flèche, bulle des ventes), ligne de commande WhatsApp, onglet « Messages » du compte, notifications push.
- **Cloudflare** : régler la transmission des en-têtes de localisation (ville et région des visiteurs).
- **Catalogue** : environ 604 produits inactifs à compléter, environ 250 produits sans format (chiffres relevés en production, non recontrôlés dans le code).
- **Pages offres** : reconstruire les anciens contenus.
- **Vérification SMS (OTP)** : toujours non branchée (fournisseur à choisir).
