# À faire après (bilan du 17/12/2026, mis à jour le 24/12/2026)

État : site en production sur makerade-destockage.com, à jour avec `main`. Suite complète à 483 tests réussis le 24/12/2026 (environ 8 minutes).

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
- [x] Relance de panier abandonné (fait le 23/12/2026 : messages automatiques + écran Paniers abandonnés ; à activer et contrôler en production).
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
- [x] Boutons flottants mobiles rangés sans chevauchement (23/12/2026) ; à tester sur un vrai téléphone.
- [ ] Limite d'envoi PHP à 2 Mo (PDF non compressés).
- [ ] Abonnements push d'un admin déconnecté toujours actifs.
- [ ] Suite de tests lente (environ 8 min contre 40 s annoncées) : chercher la cause.
- [x] Pull requests #1 à #9 fusionnées dans `main` ; aucune pull request ouverte.
- [ ] Surveiller la charge du serveur mutualisé (Hubmox + Makerade).

## 7. Ajouts du 23/12/2026
- [ ] Activer et contrôler les 6 messages automatiques (bienvenue, panier abandonné, commande en attente, merci après livraison, clients inactifs, anniversaire) et relire leurs textes ; vérifier le cron `schedule:run`.
- [ ] Tester sur un vrai téléphone (boutons flottants, ligne WhatsApp, messages du compte, push).
- [ ] Cloudflare : en-têtes de localisation des visiteurs.
- [ ] Compléter les ~604 produits inactifs et les ~250 produits sans format.
- [ ] Reconstruire les anciens contenus des pages offres.
- [ ] Vérification SMS (OTP) non branchée.

## 8. Ajouts du 24/12/2026
- [ ] Prévenir du nouveau total la personne ayant passé `MD-2026-00002` (41 500 FCFA).
- [ ] Retirer le secteur « Livraison offerte » de la roue (code `LIVRAISON` désactivé) ; redater `FLASH20` si besoin.
- [ ] Créer une première promotion et la contrôler en ligne, y compris sur téléphone.
- [ ] Traiter les photos dans « Fond des photos » (675 relevées).
- [ ] Imprimer un bon de livraison sur papier.
- [x] Promotions, fond des photos et saisie des frais de livraison ajoutés à `DOCUMENTATION_TECHNIQUE.md`.
- [x] Documents de formation (Word et PDF) et version Word de la documentation technique mis à jour le 24/12 (dossier « Guides Makerade » du Bureau).
