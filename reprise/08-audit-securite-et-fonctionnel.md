# Audit sécurité et fonctionnel : 18/12/2026

Audit en lecture seule du code (aucune faille critique trouvée). Les lignes citées viennent du code lu ; ce qui n'a pas été relu est indiqué en fin de document. Aucun point de cette liste n'est encore corrigé, sauf mention contraire.

## 1. Sécurité

### Haute
- **H1. Roue de la chance : tours illimités.** `PromoController::spin`. « Un tour par personne » repose sur un téléphone ou un e-mail non vérifié ; limite `throttle:10,1` par IP seulement ; pas d'unicité en base sur le téléphone ; test puis écriture hors transaction (requêtes parallèles) ; le code gagné est un code partagé. Correctif : unicité `(popup_id, phone)` + transaction, plafond par IP et par jour, coupon unique lié au gagnant, vérification du numéro par SMS quand il sera disponible.
- **H2. `once_per_customer` et coupon de bienvenue contournables.** `Promotions.php`, `OrderPlacement.php`, `CustomerAuthController`. La limite compare un téléphone libre : un autre numéro, ou un nouveau compte, redonne droit au code. Correctif : croiser compte, IP, adresse ; vérification du téléphone.

### Moyenne
- **M1. Fausses commandes qui bloquent le stock** (paiement à la livraison, sans vérification). Correctif : captcha (Cloudflare Turnstile), plafond par IP et par téléphone sur 24 h, annulation automatique des commandes non confirmées.
- **M2. Injection de l'en-tête Host** : le lien de réinitialisation du mot de passe prend l'hôte de la requête. Correctif : `trustHosts` ou `URL::forceRootUrl(config('app.url'))` en production.
- **M3. Mots de passe faibles par défaut** (4 caractères, y compris pour l'équipe, pas de 2FA admin). Correctif : défaut et plancher à 8, 10 pour l'équipe, 2FA admin à terme.
- **M4. Énumération de comptes** à l'inscription (messages « existe déjà »).
- **M5. Revendication de commande** (`claim`) via un numéro de profil modifiable sans vérification, avec des numéros de commande séquentiels. Correctif : vérifier le téléphone, suffixe aléatoire dans le numéro.
- **M6. Push client : endpoint HTTPS arbitraire** appelé par le serveur (SSRF aveugle). Correctif : liste blanche des services push (fcm.googleapis.com, mozilla, apple, wns).
- **M7. CSP avec `'unsafe-inline'`** : n'arrête pas un XSS stocké. Correctif : nonces.

### Basse
- **B1. Avant la production** : `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, utilisateur MySQL dédié (pas `root`), `.env` hors du dossier web.
- **B2. Verrouillage de compte par identifiant seul** (déni de service) ; `/admin/login` révèle qu'un mot de passe client est valide ; les admins peuvent aussi se connecter via `/account/login`.
- **B3. Données du catalogue non échappées dans `innerHTML`** (`app.js:175`, `live.js:67` : slug, image) ; à échapper et à revalider à l'import.
- **B4. Statistiques des popups falsifiables** (`popups.event`).
- **B5. Énumération des codes promo** (messages distincts, throttle 40/min).
- **B6. Numéro de commande non atomique** (voir fonctionnel B4).
- **B7. Upload d'images sans `mimes:`** (réglages, pages, événements) : le SVG peut passer. Ajouter `mimes:jpg,jpeg,png,webp`.

### Déjà bien fait
Prix, remises et frais recalculés côté serveur ; stock sous verrou de ligne ; coupon à limite globale sous verrou ; commandes servies par URL signée ; autorisations admin par rôle et protection du dernier admin ; `#[Fillable]` partout ; aucune injection SQL repérée ; Blade échappé et `RichText` filtré ; clés secrètes chiffrées ; throttles sur les formulaires ; en-têtes de sécurité complets ; import XLSX et export CSV protégés.

## 2. Fonctionnel

### Bugs de logique
- **B1 (haute). Annulation concurrente : double remise en stock** (`OrderPlacement::changeStatus`, pas de verrou sur la commande). Correctif : `lockForUpdate` et nouvelle lecture du statut.
- **B2 (haute). Une annulation ne rend pas le coupon** (`used_count` jamais décrémenté) et ne bascule pas le paiement en « remboursé ».
- **B3. Coupon et pack événement cumulés** sur les mêmes articles : le coupon est calculé sur le prix plein. Décider d'une règle (coupon sur le net, ou réglage « non cumulable »).
- **B4. Numéro de commande** : `max()+1` sans verrou, la seconde commande simultanée échoue en 500. Correctif : nouvelle tentative sur doublon ou séquence atomique.
- **B5. Double soumission du checkout** (double clic, réseau lent) : deux commandes, stock décrémenté deux fois.
- **B6. E-mails et push envoyés dans la requête du checkout**, alors que la file existe (`QUEUE_CONNECTION=database`).
- **B7.** Roue : voir sécurité H1. **B8.** Popups : voir B4.
- **B10.** Pas de machine à états des commandes (Livrée → En attente possible, `delivered_at` jamais remis à zéro).
- **B11. CA du tableau de bord incohérent** : CA par catégorie et top produits (lignes brutes) ne recoupent pas le CA global (net, livraison incluse) ; les commandes « En attente » ne comptent pas, ce qui sous-estime les ventes en paiement à la livraison.
- **B12.** Fuseau horaire `UTC` en dur : mettre `Africa/Abidjan`.

### Manques
Remboursements et avoirs ; factures numérotées ; avis clients ; relance de panier abandonné (le panier n'existe que dans le navigateur) ; alerte stock bas par e-mail ou push ; multi-adresses ; annulation automatique des commandes en attente ; export des commandes filtrées ; état de paiement Mobile Money ; SMS/OTP ; choix d'un coupon sur une commande saisie à la main ; `og:image` produit.

### Dette technique et performance
- **P1 (haute).** Le catalogue complet part en JSON dans chaque page (`layouts/app.blade.php:43`), sans cache : lourd sur mobile. À mettre en cache (invalidé à l'enregistrement) ou à charger à la demande.
- Le catalogue est filtré et trié en PHP, sans pagination ; la recherche est sensible aux accents.
- Règles de total dispersées (`Promotions`, `EventOffers`, `OrderPlacement`, `PromoController::coupon`) ; pas d'arrondi monétaire systématique.
- Verrouillage des produits dans l'ordre du panier : risque d'interblocage MySQL (trier par `product_id`).
- `SalesReport` agrège en PHP sur des collections complètes.
- Aucun test de concurrence (stock, coupon, numéro, double annulation) ; suite de tests lente (~8 min).

## 3. Ordre de correction conseillé
1. Roue et coupons (H1, H2) ; annulation, stock et coupon (fonctionnel B1, B2) ; numéro de commande et double soumission (B4, B5).
2. Avant la production : B1 sécurité, `trustHosts` (M2), mots de passe (M3).
3. Captcha sur la commande (M1) ; cache du catalogue (P1) ; e-mails en file d'attente (B6).
4. Durcissement : M6, M7, B3, B7.
5. Tests de concurrence et d'annulation.

## 4. Fait pendant cet audit : statistiques visiteurs
Nouveau rapport **Ventes › Visiteurs** (`/admin/visitors`) : visiteurs uniques, visites, pages vues, rebond, durée, nouveaux et récurrents, acheteurs et conversion, entonnoir (visite → produit vu → panier → début de commande → commande), évolution par jour, sources et campagnes (`utm_campaign`), appareils, navigateurs, pays (si l'hébergeur le fournit), communes des acheteurs, produits les plus consultés (vus, panier, achetés), produits les plus achetés, recherches, actions (WhatsApp, appel, favoris, roue, newsletter, clic événement), pages les plus vues, pages d'arrivée, jours et heures, derniers parcours détaillés, visiteurs en ligne.

Données anonymes : aucune adresse IP, aucun nom ni numéro. Réglages dans Paramètres › Statistiques visiteurs : activer le suivi, respecter « Ne pas me suivre », durée d'une visite, conservation (nettoyage nocturne `visits:prune`). Le back-office, les robots et les comptes équipe ne sont pas comptés.

Limite connue : la **commune** d'un visiteur qui n'achète pas n'est pas connue (il faudrait une géolocalisation par IP, que le suivi n'enregistre volontairement pas) ; les communes affichées sont celles des commandes. Le **pays** n'apparaît que si l'hébergeur envoie l'en-tête `CF-IPCountry`.

## 5. Non relu pendant l'audit
Assistant IA, import tableur en détail, médias, PWA/push en détail, JS du panier, SEO complet, newsletter. Aucun test lancé par les deux relectures.
