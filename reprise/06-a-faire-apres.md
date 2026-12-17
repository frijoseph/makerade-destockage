# À faire après (bilan du 17/12/2026)

État : site en production sur makerade-destockage.com, environ 85–90 % terminé. 331 tests sur 331 passent (suite complète : environ 8 minutes).

## 1. Vérification du téléphone par SMS (OTP)
- [ ] Choisir le fournisseur SMS (en attente de l'utilisateur, sujet en pause).
- [ ] Brancher la vérification : aujourd'hui la propriété d'un numéro n'est pas prouvée.

## 2. Sécurité de production
- [ ] Vérifier `APP_DEBUG=false`, `ADMIN_PASSWORD` fort, `APP_URL` en https, sessions sécurisées.
- [ ] Passer le dépôt GitHub en privé (clé de déploiement pour le serveur) : il contient les fichiers de reprise.
- [ ] Retirer `'unsafe-inline'` de la CSP pour les scripts.
- [ ] Protéger les compteurs d'événements des popups (modifiables sans authentification).
- [ ] Inscription : ne plus révéler si un e-mail ou un numéro existe déjà.
- [ ] Réinitialisation de mot de passe : prévoir les comptes sans e-mail.
- [ ] Brancher un vrai fournisseur d'e-mail.

## 3. Jamais testé de bout en bout
- [ ] Sur un vrai téléphone en HTTPS : installation PWA, notification push, chat visible, fluidité.
- [ ] Commande guidée dans le chat à 375×812, micro et lecture vocale (Chrome, Edge, Safari).
- [ ] Boutons WhatsApp avec un vrai numéro.
- [ ] E-mail de test réel (Gmail, Yahoo) depuis Paramètres › E-mails.
- [ ] Assistant en mode IA avec une vraie clé.
- [ ] Vérifier que le cron tourne et que `assistant.js` est bien chargé sur l'accueil en ligne.
- [ ] Rendu desktop de l'admin après les ajustements mobiles.

## 4. Fonctions manquantes
- [ ] Relance de panier abandonné.
- [ ] E-mail de bienvenue newsletter.
- [ ] Balise `og:image` par produit (aperçu dans WhatsApp).
- [ ] Métadonnées SEO propres à chaque produit et page.
- [ ] Notifications push pour les promotions et les messages de contact.
- [ ] Médiathèque : sous-dossiers, sélecteur pour photos de variantes et images de bannières/logo.
- [ ] Éditeur de texte riche pour catégories, marques et popups.
- [ ] Coupon saisissable dans la commande du chat.
- [ ] Chat : l'ancienne règle « promo → /best-deals » ne passe plus en premier ; suggestions par défaut non appliquées aux boutiques qui ont déjà les leurs.

## 5. Contenu à renseigner dans l'admin
- [ ] Liste « Nos sites », réseaux sociaux, image de partage SEO.
- [ ] Google Search Console / Bing, puis soumettre `/sitemap.xml`.
- [ ] Numéro WhatsApp réel, e-mail d'envoi.
- [ ] Réactiver l'indexation quand le site est officiel.
- [ ] Valider les règles du robot et les textes de la boutique.

## 6. Petites dettes
- [ ] Logo trop lourd (174 Ko / 600 px pour 56 px) : copie réduite pour le site.
- [ ] Pas de fichier de verrouillage npm (bibliothèques via CDN avec SRI).
- [ ] Images restantes de l'admin et des bannières sans `width`/`height`.
- [ ] Boutons flottants (roue, panier, chat, retour en haut) pas regroupés.
- [ ] Limite d'envoi PHP à 2 Mo (PDF non compressés).
- [ ] Abonnements push d'un admin déconnecté toujours actifs.
- [ ] Suite de tests lente (environ 8 min contre 40 s annoncées) : chercher la cause.
- [ ] Aucune pull request ouverte : tout est sur `feat/back-office`.
- [ ] Surveiller la charge du serveur mutualisé (Hubmox + Makerade).
