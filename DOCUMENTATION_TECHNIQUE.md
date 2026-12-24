# Documentation technique — Makerade Destockage

> Boutique e-commerce de produits d'entretien et de bien-être (déstockage), Côte d'Ivoire.
> Ce document sert à la maintenance et aux prochaines évolutions. Il décrit le code tel qu'il est au moment de la rédaction (branche `feat/back-office`, 24/12/2026 ; `main` est à jour : pull requests #1 à #9 fusionnées).
> Aucun secret n'y figure : seuls les **noms** des variables d'environnement sont cités.
>
> Les notes du dossier `reprise/` (historique de travail) sont utiles mais parfois périmées : en cas de doute, **le code fait foi**. Les écarts constatés sont listés en section 11.

## Sommaire

1. [Vue d'ensemble](#1-vue-densemble)
2. [Installation locale et outillage](#2-installation-locale-et-outillage)
3. [Architecture applicative](#3-architecture-applicative)
4. [Modèle de données](#4-modèle-de-données)
5. [Fonctionnalités](#5-fonctionnalités)
   - 5.1 Catalogue · 5.2 Panier et commande · 5.3 Livraison · 5.4 Paiement · 5.5 Stock · 5.6 Promotions · 5.7 Comptes clients et droits · 5.8 Contenu · 5.9 SEO · 5.10 Suivi des visiteurs · 5.11 Assistant · 5.12 PWA et push · 5.13 Maintenance · 5.14 Import/export · 5.15 E-mails · 5.16 Autres
   - [5.17 Messages clients et automatisations](#517-messages-clients-et-automatisations) (envois, messages automatiques, paniers abandonnés)
   - [5.18 Fond neutre des photos produit](#518-fond-neutre-des-photos-produit)
6. [Système de réglages](#6-système-de-réglages)
7. [Back-office : écrans et droits](#7-back-office--écrans-et-droits)
8. [Sécurité](#8-sécurité)
9. [Déploiement en production](#9-déploiement-en-production)
10. [Conventions et recettes d'extension](#10-conventions-et-recettes-dextension)
11. [Pièges connus, dette technique, évolutions](#11-pièges-connus-dette-technique-évolutions)
12. [Annexes](#12-annexes)

---

## 1. Vue d'ensemble

### 1.1 Objectif

Site de vente en ligne (catalogue, panier, commande sans compte obligatoire, paiement à la livraison ou Mobile Money avec preuve de paiement) accompagné d'un back-office complet (commandes, stock, produits, clients, promotions, contenu, rapports, réglages). La langue de l'interface est le **français** ; la monnaie par défaut est le **FCFA** (réglable). Les valeurs métier ne sont pas codées en dur : elles vivent dans la table `settings` et sont décrites par `app/Support/SettingsSchema.php` (voir section 6).

### 1.2 Stack

| Élément | Détail (vérifié dans `composer.json`, `package.json`, `phpunit.xml`) |
|---|---|
| Langage | PHP `^8.3` requis par Composer ; le projet cible **PHP 8.4** (Herd en local, `/opt/alt/php84` en production) |
| Framework | Laravel `13.42.0` installé (`laravel/framework ^13.17`) |
| Paquets directs (prod) | `laravel/framework`, `laravel/tinker 3.1.0`, `minishlink/web-push 11.0.1` (notifications push) |
| Paquets directs (dev) | `fakerphp/faker 1.24.1`, `laravel/boost 2.10.4`, `laravel/pail 1.3.0`, `laravel/pao 1.1.5`, `laravel/pint 1.32.3`, `mockery/mockery 1.6.15`, `nunomaduro/collision 8.9.6`, `phpunit/phpunit 12.5.44` |
| Base de données | MySQL en développement et production ; **SQLite en mémoire** pour les tests (`phpunit.xml`). `config/database.php` retombe sur `sqlite` si `DB_CONNECTION` est absent |
| Front public et admin | JavaScript « maison » sans framework (`public/js/*.js`) et CSS écrit à la main (`public/css/*.css`), chargés directement par les vues Blade avec `?v=<filemtime>` |
| Vite / Tailwind | `vite.config.js` et `resources/css/app.css`, `resources/js/app.js` existent (modèle de départ Laravel, `@tailwindcss/vite`, `laravel-vite-plugin`) mais les mises en page `resources/views/layouts/app.blade.php` et `admin/layouts/app.blade.php` **n'utilisent pas `@vite`** : le site ne dépend pas de `npm run build` |
| Bibliothèques tierces | SweetAlert2 11.14.5 et Tom Select 2.3.1 chargés depuis `cdn.jsdelivr.net` avec empreintes SRI ; polices Google Fonts |
| Files d'attente | Table `jobs` créée (migration standard) ; en test `QUEUE_CONNECTION=sync`. Les e-mails du site sont envoyés **après la réponse HTTP** (voir 5.16), pas par un worker |
| Tâches planifiées | `routes/console.php` (voir 12.2), déclenchées par `php artisan schedule:run` chaque minute (cron) |
| PWA | `public/sw.js` (cache `mk-v5`), `public/js/pwa.js`, manifeste dynamique |
| Images | Extension PHP **GD** (avec WebP) : médiathèque et fond des photos (5.18) |
| Outil local facultatif | Python 3.9+ avec `rembg` et `pillow`, sur le PC seulement (`resources/tools/photo-detourage/`, voir 5.18) : ce n'est pas une dépendance du site |

### 1.3 Arborescence commentée

```
app/
  *.php (enums)              OrderStatus, PaymentMethod, PaymentStatus, PaymentProofStatus, OrderChannel,
                             StockMovementType, CouponType, PageType, UserRole, PromotionRuleType
                             (namespace racine App\)
  Console/Commands/          11 commandes artisan personnalisées (annexe 12.2)
  Http/Controllers/          contrôleurs publics (ShopController, CheckoutController, PromoController…)
  Http/Controllers/Admin/    29 contrôleurs du back-office
  Http/Controllers/Auth/     connexion/inscription client, réinitialisation du mot de passe
  Http/Middleware/           MaintenanceMode, SecurityHeaders, TrackVisit, LogoutDeactivatedUser,
                             EnsureUserCanAccessAdmin, ForcePasswordChange
  Http/Requests/             validation (CheckoutRequest, ProductRequest, SettingsRequest…)
  Mail/ShopMail.php          mailable générique (vue resources/views/emails/shop.blade.php)
  Models/                    34 modèles Eloquent
  Providers/AppServiceProvider.php   partages de vues, limiteur « assistant », directive @nonce, e-mail de reset
  Support/                   logique métier (voir 3.5) : Catalog, OrderPlacement, Inventory, Promotions,
                             EventOffers, SettingsSchema, ShopSettings, Seo, Push, WhatsApp, SalesReport…
  Support/Analytics|Assistant|Content|Mail|Media|Messaging|Spreadsheet/   sous-domaines
bootstrap/app.php            routage, alias de middlewares, pile web, TRUSTED_HOSTS
config/                      app, auth, cache, content (banques de phrases du rédacteur), database,
                             filesystems, logging, mail, phone, queue, services, session, shop
database/migrations|factories|seeders
public/                      index.php, sw.js, .htaccess, css/, js/, img/ (images livrées avec le code)
resources/tools/             photo-detourage/ : script local de détourage (5.18)
reprise/                     notes d'historique et de reprise (01 à 08 + README)
resources/views/             pages publiques (pages/, partials/, components/), admin/, documents/ (impressions), emails/
routes/web.php               toutes les routes (aucun fichier api.php) ; routes/console.php = planification
tests/Feature, tests/Unit    ~63 fichiers de tests (annexe 12.3)
CLAUDE.md / AGENTS.md        règles Laravel Boost pour les assistants de code
```

---

## 2. Installation locale et outillage

### 2.1 Pré-requis et première installation

- Laravel Herd (PHP 8.4, MySQL) ; le site local répond sur `http://makerade.test`.
- Dans l'environnement de travail Windows de l'équipe, `php` n'est **pas** dans le PATH de Git Bash : utiliser **PowerShell** pour `php`, `composer`, `artisan` (noté dans `reprise/03-logique-de-travail.md`).

```bash
composer install
cp .env.example .env        # puis php artisan key:generate
# renseigner la base dans .env (DB_CONNECTION=mysql, DB_DATABASE…)
php artisan migrate --seed
php artisan storage:link
```

`DatabaseSeeder` appelle : `CatalogSeeder`, `PageSeeder`, `DeliveryZoneSeeder`, `CouponSeeder`, `PopupSeeder`, `AdminUserSeeder` ; **uniquement en environnement `local`** il ajoute `DemoOrderSeeder` (clients et commandes de démonstration). Autres seeders présents, non appelés par défaut : `RealCatalogSeeder`, `EventPageSeeder`.

### 2.2 Variables d'environnement importantes (noms seulement)

| Variable | Rôle (vérifié dans `.env.example`, `config/*.php`, `bootstrap/app.php`) |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` | Base Laravel. `APP_KEY` sert aussi à chiffrer les réglages « secret » et à hacher la clé visiteur et le jeton de maintenance |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | Langue. Défaut du code : `en` ; l'interface est rédigée en français dans les vues |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Base de données |
| `CATALOG_USE_DB` | `config('shop.catalog_from_db')` : `true` = le catalogue public vient de MySQL ; sinon données intégrées (`Catalog::seedProducts()`…). **À mettre à `true` en production** |
| `SESSION_DRIVER`, `SESSION_ENCRYPT`, `SESSION_DOMAIN`, `CACHE_STORE`, `QUEUE_CONNECTION` | Sessions, cache (réglages, catalogue, sitemap, verrous), file |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | E-mail ; surchargés par l'écran Paramètres › E-mails via `MailSettings::apply()` |
| `TRUSTED_HOSTS` | Liste (séparée par des virgules) des hôtes autorisés ; active `trustHosts` dans `bootstrap/app.php` |
| `SECURITY_CSP`, `SECURITY_HSTS` | Active/désactive la CSP et HSTS (`config/shop.php`, défaut `true`) |
| `AI_API_KEY` | Clé de secours de l'assistant IA (sinon clé saisie dans Paramètres › Assistant IA) |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Premier compte admin créé par `AdminUserSeeder` |
| `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` | Compte propriétaire créé par `php artisan shop:super-admin` (lus dans `config/shop.php`) |

### 2.3 Commandes courantes

| Besoin | Commande (PowerShell) |
|---|---|
| Lister les routes | `php artisan route:list --except-vendor` |
| Migrer | `php artisan migrate` (production : `--force`) |
| Tests complets | `php artisan test --compact` |
| Tests ciblés | `php artisan test --compact tests/Feature/CheckoutTest.php` ou `--filter=nomDuTest` |
| Style | `vendor\bin\pint --dirty --format agent` (obligatoire avant de terminer, `CLAUDE.md`) |
| Créer un fichier | `php artisan make:model|controller|request|test --phpunit … --no-interaction` |
| Vérifier la production | `php artisan app:production-check` |
| Planificateur à la main | `php artisan schedule:run` |

### 2.4 Tests

- PHPUnit 12 ; `phpunit.xml` force `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`.
- Les migrations doivent rester **portables SQLite/MySQL** (pas de `UPDATE … JOIN`, noté dans `reprise/03`).
- Les e-mails sont testés avec `Mail::fake()` ; l'envoi réel n'est donc couvert par aucun test.
- Suite complète : 483 tests réussis (6 577 assertions) le 24/12/2026, en environ 8 minutes (durée relevée dans `reprise/06`, cause non identifiée). Lancer des tests ciblés pendant le développement.

### 2.5 Pint

`vendor\bin\pint --dirty --format agent` formate uniquement les fichiers modifiés. Ne pas lancer `pint --test` (consigne de `CLAUDE.md`).

---

## 3. Architecture applicative

### 3.1 Routes (`routes/web.php`)

Un seul fichier de routes web (pas d'API). `bootstrap/app.php` déclare aussi `/up` (contrôle de santé).

**Groupes et middlewares**

| Zone | Middlewares / limites |
|---|---|
| Pile `web` globale (ajoutée dans `bootstrap/app.php`) | `MaintenanceMode`, `SecurityHeaders`, `LogoutDeactivatedUser`, `TrackVisit` (en plus des middlewares web de Laravel) |
| Boutique publique | aucun middleware propre ; limites `throttle` ciblées (tableau ci-dessous) |
| `account/*` invité | `guest` ; connexion `throttle:8,1`, inscription `throttle:6,1`, mot de passe oublié `throttle:5,1`, reset `throttle:6,1` |
| `account/*` connecté | `auth` |
| `commande/{order:number}…` | `signed` (URL signée) ; paiement : `throttle:10,1` sur le POST |
| `admin/login` | public, `throttle:6,1` sur le POST |
| `admin/*` (le reste) | `auth`, `admin` (alias `EnsureUserCanAccessAdmin`), `password.fresh` (alias `ForcePasswordChange`) |
| `admin/users`, `admin/zones`, `admin/settings/*` | en plus `admin:admin` (administrateurs uniquement) |

**Limites de débit explicites**

| Route | Limite |
|---|---|
| `POST /checkout` | 10 / minute |
| `POST /contact`, `POST /newsletter` | 5 / minute |
| `POST /track-order` | 10 / minute |
| `POST /promo/coupon` | 40 / minute |
| `POST /wheel/spin` | 10 / minute |
| `POST /popups/{popup}/event` | 60 / minute |
| `POST /t` (suivi visiteurs) | 120 / minute |
| `POST /assistant/message` | limiteur nommé `assistant` : réglage `ai_rate_limit` (défaut 10) par minute et par IP (`AppServiceProvider`) |
| `POST /acces-maintenance` | 6 / minute |
| `POST /cart/capture` (panier d'un visiteur sans compte) | 20 / minute |
| `POST /account/cart/sync` (panier d'un client connecté) | 30 / minute |
| `POST /push/unsubscribe` 20/min, `POST /push/commande/{order}` 10/min | |
| Admin : `media.upload` 60/min, `media.optimize` 6/min, `content.generate` 40/min, `assistant.test` 20/min, `reports.mail` 6/min, `settings.mail-test` 6/min, import produits : aperçu 20/min, application 10/min | |

**Routes publiques principales** (nom → contrôleur)

| URL | Nom | Contrôleur@méthode |
|---|---|---|
| `/` | `home` | `ShopController@home` |
| `/shop`, `/best-deals`, `/new-arrivals`, `/promotions` | `shop`, `deals`, `arrivals`, `promotions` | `ShopController` |
| `/product/{slug}` | `product` | `ShopController@product` |
| `/brands`, `/blogs`, `/blog/{slug}`, `/nos-sites`, `/contact`, `/track-order`, `/cart`, `/wishlist`, `/page/{slug}` | `brands`, `blogs`, `blog.show`, `sites`, `contact`, `track`, `cart`, `wishlist`, `info` | `ShopController` |
| `POST /contact`, `POST /newsletter`, `POST /track-order` | `contact.store`, `newsletter.store`, `track.lookup` | `ContactController` |
| `POST /checkout` | `checkout.store` | `CheckoutController@store` |
| `/commande/{order:number}` (+ `/recu`) | `checkout.show`, `checkout.receipt` | `CheckoutController` |
| `/commande/{order:number}/paiement` (GET/POST) | `checkout.pay`, `checkout.pay.store` | `PaymentController` |
| `/offres/{event:slug}`, `/offres/{event:slug}/pack/{offer}` | `event`, `event.pack` | `EventController` |
| `POST /promo/coupon`, `/wheel/spin`, `/popups/{popup}/event` | `promo.coupon`, `wheel.spin`, `popups.event` | `PromoController` |
| `POST /assistant/message` | `assistant.message` | `AssistantController` |
| `POST /t` | `track.event` | `TrackController` |
| `/sitemap.xml`, `/robots.txt` | `seo.sitemap`, `seo.robots` | `SeoController` |
| `/manifest.webmanifest`, `/pwa/icon/{size}.png`, `/offline` | `pwa.*` | `PwaController` |
| `/push/key`, `POST /push/unsubscribe`, `POST /push/commande/{order}` | `push.*` | `PushController` |
| `POST /acces-maintenance` | `maintenance.access` | `MaintenanceAccessController` |
| `POST /cart/capture` | `cart.capture` | `CartSyncController@guest` (visiteur sans compte, voir 5.17) |
| `POST /account/cart/sync` (connecté) | `cart.sync` | `CartSyncController` |
| `POST /account/inbox/{message}/read` (connecté) | `account.inbox.read` | `AccountController@readMessage` |
| `/account` et sous-routes | `account*`, `password.*` | `AccountController`, `Auth\CustomerAuthController`, `Auth\PasswordResetController` |

**Routes d'administration ajoutées pour les messages** (préfixe `admin/`, middlewares `auth`, `admin`, `password.fresh`) : `campaigns` (ressource `index/create/store/show/destroy`, `admin.campaigns.*`, `Admin\CampaignController`), `GET /automations` (`admin.automations.index`), `PUT /automations/{automation}` (`admin.automations.update`), `GET /abandoned-carts` (`admin.carts.index`) — ces trois dans `Admin\AutomationController` — et `PATCH popups/{popup}/toggle` (`admin.popups.toggle`, `PopupController::toggle`, active ou désactive un popup ou une roue).

**Routes d'administration des promotions, des photos et de la livraison** (mêmes préfixe et middlewares) :
- `promotions` (ressource sans `show`, `admin.promotions.*`), `PATCH promotions/{promotion}/toggle` et `POST promotions/{promotion}/duplicate` (`Admin\PromotionController`).
- `GET /photos`, `GET /photos/ids`, `GET /photos/export`, `GET /photos/{product}`, `POST /photos/bulk` (30/min), `POST /photos/{product}/mask` et `/process` (200/min), `POST /photos/{product}/approve`, `/reject`, `/revert` (`admin.photos.*`, `Admin\ProductPhotoController`).
- `PATCH /orders/{order}/shipping` (`admin.orders.shipping`, `OrderController@updateShipping`).

`GET /account/login` et `/account/register` redirigent vers `/account` (le formulaire est sur cette page).

### 3.2 Middlewares

| Classe | Rôle (vérifié dans le code) |
|---|---|
| `MaintenanceMode` | Si le réglage `maintenance_enabled` est actif, renvoie la vue `pages.maintenance` en **503** (`Retry-After: 3600`, `Cache-Control: no-store, private`). Laisse passer : `admin`, `admin/*`, `up`, `acces-maintenance`, les comptes qui `canAccessAdmin()`, et les visiteurs dont la session contient le jeton `maintenance_unlocked` = HMAC-SHA256 du mot de passe d'accès avec `APP_KEY` (changer le mot de passe invalide tous les accès) |
| `SecurityHeaders` | Génère un **nonce CSP** par réponse (`app()->instance('csp.nonce')`), pose `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, la CSP (si `shop.security.csp`), HSTS (HTTPS et `shop.security.hsts`), et `Cache-Control: no-store, private` sur `admin*`, `account*`, `commande/*`, `wishlist` |
| `TrackVisit` | Après la réponse : enregistre une `page_view` (et `product_view`, `search`) pour les requêtes GET HTML 200 non-AJAX, hors `admin*`, `up`, `sitemap.xml`, `robots.txt`, `manifest.webmanifest`, `pwa/*`, `offline`, `push/*`, `t`, `commande/*`, `account/*`. Entouré de `rescue()` : une panne du suivi ne casse jamais le site |
| `LogoutDeactivatedUser` | Déconnecte (et redirige) un utilisateur dont `is_active` est devenu faux pendant sa session |
| `EnsureUserCanAccessAdmin` | Exige `User::canAccessAdmin()` (actif + rôle ≠ client) ; paramètre `admin` ⇒ `isAdmin()` obligatoire (403 sinon) |
| `ForcePasswordChange` | Si `must_change_password`, redirige vers `admin.password.force` (sauf routes `admin.password.*` et `admin.logout`) |

`bootstrap/app.php` définit aussi : redirection des invités vers `admin.login` (chemins `admin*`) ou `account`, redirection des connectés vers `account`, et rendu JSON des exceptions pour `api/*` ou requêtes `expectsJson`.

### 3.3 Contrôleurs publics

| Contrôleur | Rôle |
|---|---|
| `ShopController` | Accueil, boutique (filtres, tri, pagination), promos, nouveautés, marques, blog, fiche produit, panier, favoris, contact, suivi, pages d'information, « Nos sites » |
| `CheckoutController` | Création de commande (`store`), confirmation signée (`show`), reçu imprimable (`receipt`) |
| `PaymentController` | Page de paiement et dépôt d'une preuve de paiement (URL signée) |
| `PromoController` | Aperçu du panier avec promotions, compteurs de popups, roue de la chance |
| `EventController` | Pages « offres » et packs |
| `AccountController`, `Auth\*` | Espace client, inscription/connexion par téléphone ou e-mail, réinitialisation du mot de passe |
| `ContactController` | Message de contact, newsletter, suivi de commande |
| `AssistantController` | Point d'entrée du chat (`Assistant::reply`) |
| `PushController`, `PwaController`, `SeoController`, `TrackController`, `MaintenanceAccessController` | Voir sections 5.12 à 5.15 |

### 3.4 Contrôleurs `Admin\*` et enums

Voir section 7 pour la liste écran par écran.

**Enums** (dossier `app/`, namespace `App\`)

| Enum | Cas |
|---|---|
| `OrderStatus` | `Pending`, `Confirmed`, `Processing`, `Shipped`, `Delivered`, `Cancelled` ; `billable()` = Confirmed, Processing, Shipped, Delivered ; `holdsStock()` = tous sauf `Cancelled` ; `label()`, `tone()` |
| `PaymentMethod` | `CashOnDelivery`, `OrangeMoney`, `MtnMomo`, `Wave`, `MoovMoney`, `Card` ; `isOnline()` = tous sauf paiement à la livraison ; `label()` lit `pay_<valeur>_label` dans les réglages |
| `PaymentStatus` | `Unpaid`, `Partial`, `Paid`, `Refunded` |
| `PaymentProofStatus` | `Pending`, `Confirmed`, `Rejected` (preuve de paiement du client) |
| `OrderChannel` | `Web`, `WhatsApp`, `Phone`, `Store` |
| `StockMovementType` | `Restock`, `Sale`, `Return`, `Adjustment`, `Loss` |
| `CouponType` | `Percent`, `Fixed`, `FreeShipping` |
| `PageType` | `Page`, `Article` |
| `UserRole` | `Admin`, `Manager`, `Customer` ; `canAccessAdmin()` = ≠ Customer |
| `PromotionRuleType` | `Lot`, `Percent`, `Gift`, `Shipping` (avantages d'une promotion, 5.6) ; `label()` |

### 3.5 Classes `app/Support/*`

| Classe | Rôle |
|---|---|
| `Catalog` | **Source unique du catalogue public** : catégories, marques, produits (tableaux prêts pour les vues et le JS), `clientCatalog()` (JSON embarqué dans chaque page pour le panier), promos, badges « auto: », statistiques d'accueil, `recentSales()` (ville + produit, jamais le nom). Mise en cache 10 min par version (`catalog:version`) ; `Catalog::flush()` incrémente la version. Si `shop.catalog_from_db` est faux, ou si la requête renvoie un tableau vide, retombe sur les données intégrées (`seedProducts()`…) |
| `OrderPlacement` | Création de commande (transaction), calcul serveur des prix, remises, frais de livraison, mouvements de stock ; `advantages` (promotions, offres et base du code promo) ; `changeStatus` (verrou + remise en stock à l'annulation + coupon rendu) ; `changePaymentStatus` ; `changeShippingFee` |
| `ProductPromotions` | Promotions par quantité et cadeaux : calcul des avantages du panier (`evaluate`), phrases affichées (`describe`), données d'affichage par produit (`forCatalog`) |
| `Inventory` | Seul point d'entrée des mouvements de stock (`move`, `setTo`) |
| `CartResolver` | Traduit le panier navigateur (`slug` ou `slug~variantId` ⇒ quantité) en lignes de commande ; `pricing` calcule sous-total, promotions, offres et base du code promo |
| `Promotions` | Règles des codes promo et promotions automatiques ; `resolveWithOffers` applique le réglage `coupon_offer_rule` ; `reducedAmount` exclut les produits déjà au prix barré (réglage `coupon_exclude_reduced`) ; `assertUsable` |
| `EventOffers` | Offres des pages événement : lecture du texte saisi, prix en direct, packs (stock, lignes de commande), remise de panier |
| `ProductVariants` | Enregistrement des variantes et de la galerie depuis le formulaire produit (écarts de stock tracés) |
| `OrderPayments` | Déclaration d'un paiement par le client, validation/refus par le gestionnaire, recalcul du montant payé et de l'état de paiement |
| `AccountLinker` | Rattachement sûr d'une fiche client (téléphone non vérifié) à un compte ; `claim` exige numéro de commande + montant |
| `Setting` (modèle) / `SettingsSchema` / `ShopSettings` | Système de réglages (section 6) |
| `Money`, `Phone` | Formatage monétaire selon les réglages ; téléphones au format international (`+2250700000000`) |
| `PasswordPolicy` | Règle de mot de passe commune (longueur mini et complexité réglables) |
| `RichText` | Nettoyage par liste blanche du HTML de l'éditeur riche, rendu sûr, texte brut |
| `Seo` | Titre, description, canonique, robots, cartes sociales, JSON-LD (singleton, partagé aux vues en `$seo`) |
| `WhatsApp` | Liens `wa.me` (question produit, commande, preuve de paiement) vers le numéro unique `whatsapp_number` |
| `Messaging\CustomerMessenger` | Audiences d'un message (`audience`), envoi d'une campagne (`send`) et d'un message à un client (`deliverMessage`) sur les canaux e-mail, espace client (`inbox`) et push |
| `Messaging\AutomationCatalog`, `Messaging\AutomationRunner` | Les 6 messages automatiques (textes par défaut) et leur exécution (commande `automations:run`) |
| `Push` | Notifications Web Push (clés VAPID dans `storage/app/vapid.json`, créées au premier usage) |
| `SalesReport`, `SalesInsights` | Chiffres du tableau de bord et des rapports ; constats en langage clair |
| `Analytics\VisitTracker`, `VisitorReport`, `UserAgent` | Suivi anonyme des visiteurs et rapport |
| `Assistant\Assistant`, `ChatBot`, `KnowledgeBase`, `LlmClient` | Chat : robot intégré ou modèle IA |
| `Content\DescriptionWriter` | Rédaction automatique de descriptions produit et d'articles |
| `Mail\Notifier`, `MailSettings`, `AccountMailer`, `ReportMailer` | E-mails automatiques, configuration SMTP depuis l'admin, accès utilisateurs, rapport des ventes |
| `Media\MediaLibrary`, `ImageOptimizer` | Médiathèque (dossiers, compression GD, WebP, ZIP) |
| `Media\ProductPhotoStudio`, `BackgroundRemover`, `UntreatablePhoto` | Fond neutre des photos produit : proposition, validation, retour à l'original ; détourage avec GD (5.18) |
| `Spreadsheet\ProductSpreadsheet`, `XlsxReader`, `XlsxWriter`, `ReportSpreadsheet`, `ComparisonSpreadsheet` | Import/export Excel sans dépendance Composer |

### 3.6 Modèles (`app/Models`)

`User`, `Customer`, `Campaign`, `InboxMessage`, `Automation`, `AbandonedCart`, `Category`, `Brand`, `Product`, `ProductVariant`, `ProductImage`, `ProductPhotoEdit`, `Order`, `OrderItem`, `OrderPayment`, `StockMovement`, `Coupon`, `Promotion`, `PromotionRule`, `Popup`, `WheelSpin`, `EventPage`, `Page`, `ContactMessage`, `NewsletterSubscriber`, `DeliveryZone`, `Setting`, `MediaFolder`, `MediaFile`, `PushSubscription`, `AiConversation`, `AiMessage`, `Visit`, `VisitEvent`.

Conventions : attribut `#[Fillable([...])]` (pas de `$fillable`), `casts()` en méthode, scopes `active()`, `live()`, `published()`, `usable()`, `billable()`, `lowStock()`. `Product` écoute `saved/deleted` dans `AppServiceProvider` (avec `Category`, `Brand`, `ProductVariant`, `ProductImage`) pour appeler `Catalog::flush()`.

### 3.7 Partages de vues

`AppServiceProvider::boot()` partage `$shop` (`ShopSettings`) et `$seo` (`Seo`) avec toutes les vues, et le composeur de `admin.layouts.app` fournit `shopName`, `pendingOrders`, `lowStockCount`, `unreadMessages` (pastilles du menu et cloche de notifications).

---

## 4. Modèle de données

Sauf mention contraire, chaque table a `id` et `created_at/updated_at`. Les noms ci-dessous viennent des migrations de `database/migrations`.

### 4.1 Tables

| Table | Colonnes clés | Index / contraintes |
|---|---|---|
| `users` | `name`, `email` (nullable), `phone` (nullable, **unique**), `password`, `role` (`admin|manager|customer`, défaut `customer`), `is_active`, `last_login_at`, `is_super_admin`, `must_change_password`, `email_verified_at` | e-mail unique (au moins pour les valeurs non nulles) |
| `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | tables standard Laravel | `sessions.user_id` indexé |
| `customers` | `user_id` (→ users, null à la suppression), `name`, `phone` (**unique**, 30), `email`, `city`, `address`, `notes` | |
| `categories` | `slug` (unique), `name`, `description`, `icon`, `bg`, `image`, `position`, `is_active` | |
| `brands` | `slug` (unique), `name`, `color`, `style`, `logo`, `url`, `is_featured`, `position`, `is_active` | |
| `products` | `category_id` (→ categories, **restrict**), `brand_id` (→ brands, null à la suppression), `slug` (unique), `sku` (unique, 40), `name`, `variant` (format, ex. « 1 L »), `option_names` (JSON), `description`, `meta_title`, `meta_description`, `price`, `old_price`, `cost_price` (décimal 12,2), `stock`, `low_stock_threshold` (défaut 10), `rating`, `reviews`, `kind`, `c1`, `c2`, `label`, `image`, `is_new`, `is_hot`, `is_active`, `pack_only` | index `(is_active, category_id)` |
| `product_variants` | `product_id` (cascade), `name`, `option1..3`, `sku` (unique, nullable), `price`, `old_price` (null = hérite du produit), `stock`, `image`, `is_active`, `position` | |
| `product_images` | `product_id` (cascade), `path`, `alt`, `position` | |
| `product_photo_edits` | `product_id` (cascade), `status` (`pending|approved|rejected|reverted|skipped`), `original_image`, `source_path`, `preview_path`, `applied_path`, `settings` et `warnings` (JSON), `cropped_only`, `busy_background`, `risky`, `processed_at`, `reviewed_at` | `product_id` unique ; index `status`, `busy_background`, `risky` |
| `promotions` | `name`, `label` (pastille), `is_active`, `combinable_with_coupon`, `priority`, `starts_at`, `ends_at`, `created_by`, `updated_by` (→ users) | index `(is_active, starts_at, ends_at)` |
| `promotion_rules` | `promotion_id` (cascade), `product_id` (cascade), `type` (`lot|percent|gift|shipping`), `min_qty`, `value`, `gift_product_id` (cascade), `gift_variant_id` (null à la suppression), `gift_qty`, `max_times`, `position` | |
| `orders` | `number` (unique), `customer_id` (restrict), `user_id` (null), `status` (indexé), `payment_status`, `payment_method`, `channel`, `subtotal`, `shipping_fee`, `discount`, `coupon_id` (null), `coupon_code`, `total`, `amount_paid`, `shipping_name/phone/city/address`, `notes`, `placed_at` (indexé), `paid_at`, `delivered_at`, `promotions_applied` (JSON), `shipping_fee_set_at`, `shipping_fee_set_by` (→ users, null à la suppression) | |
| `order_items` | `order_id` (cascade), `product_id` (null à la suppression), `variant_id`, `product_name`, `variant_name`, `sku`, `unit_price`, `quantity`, `line_total` | noms et prix **copiés** : l'historique ne change pas si le produit change |
| `order_payments` | `order_id` (cascade), `method`, `amount`, `reference`, `sender_phone`, `proof_path` (disque privé), `status` (indexé), `confirmed_amount`, `review_note`, `reviewed_by` (→ users), `reviewed_at` | |
| `stock_movements` | `product_id` (cascade), `variant_id`, `order_id`, `user_id` (tous null à la suppression), `type`, `quantity` (signée), `stock_after`, `reason` | index `(product_id, created_at)` |
| `settings` | `key` (unique), `value` (texte ; JSON pour listes/cases ; chiffré pour les « secret ») | |
| `pages` | `type` (`page|article`), `slug`, `title`, `tag`, `excerpt`, `body`, `cover`, `cover_color`, `icon`, `is_published`, `published_at` | unique `(type, slug)` |
| `contact_messages` | `name`, `phone`, `email` (nullable), `subject`, `message`, `read_at` | |
| `newsletter_subscribers` | `email` (nullable, unique), `phone` (nullable, unique) | |
| `delivery_zones` | `name` (unique), `fee`, `free_threshold`, `delay`, `position`, `is_active` (frais/seuil null = valeurs par défaut des réglages) | |
| `coupons` | `code` (unique), `customer_phone` (indexé), `label`, `type`, `value`, `min_subtotal`, `max_discount`, `usage_limit`, `used_count`, `once_per_customer`, `auto_apply`, `starts_at`, `ends_at`, `is_active` | |
| `popups` | `name`, `kind` (`promo|newsletter|wheel`), `title`, `body`, `image`, `coupon_code`, boutons, `trigger`/`trigger_value`, `frequency`, `pages` (JSON), `devices`, `accent`, `segments` (JSON, segments de la roue), `priority`, dates, `is_active`, `impressions`, `clicks` | |
| `campaigns` | `subject` (150), `body`, `button_label`, `url`, `audience` (`all|with_orders|no_orders|inactive|selected`, indexé), `audience_days`, `customer_ids` (JSON), `channels` (JSON : `mail|inbox|push`), `status` (`draft|scheduled|sending|sent`, indexé), `scheduled_at` (indexé), `sent_at`, `recipients_count`, `delivered` (JSON : compteurs par canal), `user_id` (→ users, null à la suppression) | |
| `inbox_messages` | `customer_id` (cascade), `campaign_id` (null à la suppression), `subject`, `body`, `button_label`, `url`, `read_at` | index `(customer_id, read_at)` |
| `abandoned_carts` | `customer_id` (nullable, cascade ; client connecté), `phone` (nullable, **unique** ; visiteur sans compte), `name`, `email`, `items` (JSON `{clé panier: quantité}`), `subtotal`, `reminded_at` | `customer_id` unique ; index `updated_at` |
| `automations` | `key` (**unique**), `is_enabled` (défaut faux), `delay`, `channels` (JSON), `subject`, `body`, `button_label`, `url`, `coupon_code` | |
| `automation_logs` | `automation_key`, `customer_id` (cascade), `subject_id` (commande, panier… ; 0 sinon), `sent_at` (pas de `created_at`) | unique `(automation_key, customer_id, subject_id)` ; index `(customer_id, sent_at)` |
| `wheel_spins` | `popup_id` (cascade), `email`, `phone`, `prize`, `coupon_code`, `ip` | uniques `(popup_id, email)` et `(popup_id, phone)` |
| `event_pages` | `name`, `slug` (unique), `title`, `subtitle`, `intro`, `badge`, `countdown_label`, couleurs, `effect`, `pattern`, `ribbon_color`, `is_active`, `show_in_menu`, `position`, `starts_at`, `ends_at`, `offers` (JSON) | |
| `media_folders` | `name`, `product_id` (null) | |
| `media_files` | `media_folder_id`, `name`, `path` (unique), `mime`, `size`, `original_size`, `width`, `height` | index `(media_folder_id, created_at)` |
| `push_subscriptions` | `audience` (`admin|customer`), `user_id`, `order_id` (cascade), `endpoint_hash` (unique), `endpoint`, `public_key`, `auth_token`, `content_encoding`, `last_used_at` | |
| `ai_conversations` | `token` (unique), `user_id`, `summary`, `messages_count`, `last_message_at` | |
| `ai_messages` | `ai_conversation_id` (cascade), `role`, `content`, `meta` (JSON) | |
| `visits` | `visitor_key` (SHA-256, indexé), `is_returning`, `started_at` (indexé), `last_seen_at`, `landing_path`, `referrer_host`, `source` (indexé), `utm_source/medium/campaign`, `device`, `browser`, `os`, `country` (2), `city`, `region`, `pages_count`, `events_count`, `order_id`, `order_total` | |
| `visit_events` | `visit_id` (cascade), `type`, `path`, `subject`, `value`, `created_at` (pas de `updated_at`) | index `created_at`, `(type, created_at)`, `(type, subject)` |

### 4.2 Schéma des relations principales (Mermaid)

```mermaid
erDiagram
    USERS ||--o{ ORDERS : "user_id (compte)"
    USERS ||--o| CUSTOMERS : "user_id"
    CUSTOMERS ||--o{ ORDERS : "customer_id"
    ORDERS ||--|{ ORDER_ITEMS : contient
    ORDERS ||--o{ ORDER_PAYMENTS : "preuves de paiement"
    ORDERS ||--o{ STOCK_MOVEMENTS : "ventes / retours"
    ORDERS }o--o| COUPONS : "coupon_id"
    PROMOTIONS ||--|{ PROMOTION_RULES : avantages
    PRODUCTS ||--o{ PROMOTION_RULES : "produit acheté ou offert"
    PRODUCTS ||--o| PRODUCT_PHOTO_EDITS : "fond neutre"
    CATEGORIES ||--o{ PRODUCTS : "category_id (restrict)"
    BRANDS ||--o{ PRODUCTS : "brand_id"
    PRODUCTS ||--o{ PRODUCT_VARIANTS : options
    PRODUCTS ||--o{ PRODUCT_IMAGES : galerie
    PRODUCTS ||--o{ STOCK_MOVEMENTS : mouvements
    PRODUCTS ||--o{ ORDER_ITEMS : "product_id (copie du nom/prix)"
    POPUPS ||--o{ WHEEL_SPINS : tours
    CUSTOMERS ||--o{ INBOX_MESSAGES : "customer_id"
    CAMPAIGNS ||--o{ INBOX_MESSAGES : "campaign_id"
    CUSTOMERS ||--o| ABANDONED_CARTS : "customer_id (ou téléphone visiteur)"
    CUSTOMERS ||--o{ AUTOMATION_LOGS : "anti-doublons"
    VISITS ||--o{ VISIT_EVENTS : evenements
    VISITS }o--o| ORDERS : "achat"
    MEDIA_FOLDERS ||--o{ MEDIA_FILES : fichiers
    AI_CONVERSATIONS ||--o{ AI_MESSAGES : messages
    ORDERS ||--o{ PUSH_SUBSCRIPTIONS : "abonnement client"
```

Points d'attention :
- Un **client** (`customers`, identifié par téléphone) et un **compte** (`users`) sont deux notions distinctes. Une commande web référence toujours un `customer` ; `orders.user_id` est renseigné si la personne était connectée (ou a revendiqué la commande).
- Une catégorie qui contient des produits ne peut pas être supprimée (restriction + contrôle dans `CategoryController@destroy`). Un produit déjà commandé est **désactivé** au lieu d'être supprimé (`ProductController@destroy`).
- Les `stock_movements` sont créés exclusivement par `Inventory::move`.

---

## 5. Fonctionnalités

### 5.1 Catalogue (produits, variantes, catégories, marques, médias)

- **Fichiers** : `app/Models/Product.php`, `ProductVariant.php`, `Category.php`, `Brand.php`, `app/Support/Catalog.php`, `ProductVariants.php`, `Http/Controllers/Admin/{Product,Category,Brand,Media}Controller.php`, `Http/Requests/ProductRequest.php`, vues `resources/views/admin/products|categories|brands|media`, composant `resources/views/components/product-card.blade.php`.
- **Produit** : prix, prix barré (`old_price` ⇒ pourcentage de remise calculé dans `discount_percent`), prix de revient, SKU unique (préfixe `sku_prefix`), « format » (`variant`), « kind » (forme dessinée par le composant `product-art` si pas de photo : `bottle|pack|tube|box|soap`), badges `is_new` / `is_hot`, `pack_only` (vendu uniquement dans un pack : le bouton d'achat est remplacé par le message `pack_only_message`), métadonnées SEO propres (`meta_title`, `meta_description`). La description est nettoyée par `RichText::storable` à l'enregistrement.
- **Variantes (options)** : jusqu'à 3 options (`option1..3`, intitulés dans `products.option_names`). Une variante peut avoir son propre prix, prix barré, stock, SKU, photo. S'il existe des variantes **actives**, le stock vendable est la somme de leur stock (`Product::sellableStock()`), et la commande **exige** le choix d'une option (`OrderPlacement::resolveLines`). `products.stock` est recalculé comme somme du stock de **toutes** les variantes par `Inventory::move`.
- **Images** : photo principale dans `products.image` (disque `public`) ; sinon fichier livré `public/img/products/<slug>.jpg` ; galerie dans `product_images` (la commande `products:gallery` peut générer des photos secondaires). `image_url` ajoute `?v=filemtime` aux fichiers livrés pour contourner le cache Cloudflare.
- **Médiathèque** (`MediaLibrary`) : dossiers, envoi avec compression automatique (GD, redimensionnement, qualité, conversion WebP, selon les réglages du groupe `media`), dossier automatique par produit, ZIP d'un dossier, refus de suppression d'un fichier encore utilisé par un produit. Les noms de fichiers sont assainis (`safeName`).
- **Catalogue public** : `Catalog::products()` et `clientCatalog()` produisent les tableaux utilisés par les vues et par le JSON `<script id="catalog">` de chaque page (clé = `slug` ou `slug~idVariante`). Mise en cache 10 min ; invalidation par `Catalog::flush()` à chaque sauvegarde/suppression de produit, catégorie, marque, variante, image, promotion et à chaque `Setting::putMany`. La promotion en cours de chaque produit (`promo`) est ajoutée **hors du cache**, pour qu'elle démarre et s'arrête à l'heure.
- **Catégories et marques** : activables, ordonnées (`position`), icône/couleur ; les marques ont style de logo, logo, lien, option « mise en avant ».

### 5.2 Panier et commande

**Côté navigateur** (`public/js/app.js`, `variants.js`, `track.js`) :
- Le panier est dans `localStorage` sous la clé `dn_cart` (`{clé: quantité}`, clé = `slug` ou `slug~idVariante`), les favoris sous `dn_wish`, le code promo mémorisé sous `mk_coupon`.
- Les endpoints serveur (`coupon`, `checkout`…) arrivent par `window.MK_SHOP.endpoints` (voir `ShopSettings::forScripts()` et `layouts/app.blade.php`).
- Avant l'envoi, le JS compare quantités et stock du catalogue embarqué et propose d'ajuster le panier.

**Côté serveur** :
1. `POST /checkout` → `CheckoutRequest` : nom, téléphone au format `+\d{8,15}` (normalisé par `NormalizesPhone`), ville et adresse obligatoires, `payment_method` ∈ enum **et** ∈ réglage `payment_methods`, 1 à 50 lignes, quantité 1 à 99. Si `restrict_to_zones` est actif et qu'il existe des zones actives, une ville hors liste est refusée.
2. `CheckoutController@store` : traduit le panier (`CartResolver::lines`), calcule une **empreinte** (téléphone, panier, coupon, paiement, adresse) : la même commande renvoyée dans les 2 minutes retourne la commande déjà créée ; un verrou de cache de 20 s évite les doubles soumissions simultanées (réponse 409).
3. `OrderPlacement::place` (transaction) : résout les lignes avec **prix lus en base** (jamais ceux du navigateur), crée/met à jour le `Customer` (sans écraser la fiche d'un client rattaché à un autre compte), applique promotions, remises d'offres et coupon (`consumeCoupon` sous verrou), ajoute les produits offerts en lignes à 0, calcule les frais, crée `orders` et `order_items`, puis décrémente le stock via `Inventory::move` dans un ordre fixe `(product_id, variant_id)` pour éviter les interblocages. En cas de collision de numéro de commande (`UniqueConstraintViolationException` sur `number`), la création est relancée (5 essais maximum).
4. Après la transaction : `VisitTracker::purchase`, `Notifier::orderPlaced` (e-mails), `Push::orderPlaced` (notifications).
5. Réponse JSON : numéro, total, lien WhatsApp éventuel et `redirect` = **URL signée valable 7 jours** vers la page de confirmation (`checkout.show`).

**Numéro de commande** : `Order::nextNumber()` = préfixe (réglage `order_prefix`, défaut `MK`) + année + séquence sur 5 chiffres, par ex. `MK-2026-00042` ; la séquence repart à 1 chaque année (le préfixe contient l'année).

**Statuts** : `OrderPlacement::changeStatus` n'impose **aucune machine à états** (toute transition est permise). Il verrouille la commande, puis : passage vers `Cancelled` ⇒ remise en stock (mouvement `Return`) et restitution d'un usage du coupon ; réactivation ⇒ nouveau décompte de stock (peut lever une `DomainException` si le stock manque) et nouvel usage du coupon ; `delivered_at` est renseigné à la première livraison et n'est jamais remis à zéro.

**Saisie manuelle** (canal `whatsapp`, `phone`, `store`) : `Admin\OrderController@create/store` appelle `OrderPlacement::place` avec le canal choisi ; dans ce cas les packs « réservés » sont autorisés (`allowPackOnly`) et ni coupon, ni promotions, ni offres automatiques ne s'appliquent (remise manuelle possible).

### 5.3 Livraison (zones et règle « zone hors liste »)

- **Fichiers** : `Models/DeliveryZone.php`, `Admin\DeliveryZoneController`, `OrderPlacement::shippingFeeFor/isDeliveryFeeToConfirm`, vue `admin/settings/zones.blade.php` (affichée dans le groupe de réglages **Livraison et retours**).
- Une zone = nom de ville (unique, comparaison insensible à la casse), frais, seuil de livraison offerte, délai, position, activation. Frais ou seuil vides ⇒ valeurs des réglages `shipping_fee` / `free_shipping_threshold`.
- `shippingFeeFor($sous_total, $ville)` : 0 si le sous-total est nul ; **0 si la ville est « à confirmer »** ; sinon frais de la zone (ou du réglage), offerts si sous-total ≥ seuil (> 0).
- **Règle « zone hors liste »** : `isDeliveryFeeToConfirm($ville)` est vrai quand une ville est saisie, qu'il existe au moins une zone active, et qu'aucune zone ne correspond. Dans ce cas les frais ne sont **pas inclus dans le total**, et la commande reçoit en tête de ses notes `[Zone hors liste : frais de livraison à confirmer au client avant l’envoi, non inclus dans le total.]`. L'équipe confirme les frais au client avant l'envoi.
- Le seuil de livraison offerte est **global** (`free_shipping_threshold`, 0 = jamais offerte) et **par zone** (`free_threshold`, prioritaire quand il est renseigné). Le réglage `free_shipping_show` ne masque que les **mentions** « livraison offerte dès… » (barre d'annonces, fiches produit, barre de progression), jamais le calcul.
- Affichage : `Order::shippingFeeToConfirm()` (frais nuls et zone hors liste) et `Order::shippingLabel()` donnent « À confirmer » (ou « Livraison non incluse ») à la place de « Offerte » dans le panier, la confirmation, les documents et l'admin ; le montant est confirmé par la boutique au client.
- **Frais saisis après la commande** : carte « Livraison » de la fiche commande (administrateurs et gestionnaires), montant de 0 à 1 000 000. `OrderPlacement::changeShippingFee` (transaction et verrou) refuse une commande annulée, recalcule `total` (sous-total − remise + frais) et l'état du paiement si un montant a été encaissé (sauf commande remboursée ; le montant payé est plafonné au nouveau total), retire la note « Zone hors liste » et garde l'auteur et la date (`shipping_fee_set_at`, `shipping_fee_set_by`). Dès lors, `shippingFeeToConfirm()` est faux. Le client n'est pas prévenu automatiquement. Test : `OrderShippingFeeTest`.
- Les e-mails et le message WhatsApp utilisent `shippingLabel()` : une livraison à confirmer n'y est plus écrite « Gratuite ».
- Le réglage `restrict_to_zones` (défaut faux) transforme cette tolérance en refus (validation `CheckoutRequest`).
- Réglages liés (groupe `delivery`) : `delivery_delay`, `return_days`, `default_city`, `checkout_*`, garanties `product_perks`.

### 5.4 Paiement (modes, preuves, WhatsApp)

- **Modes** : `PaymentMethod` (paiement à la livraison, Orange Money, MTN MoMo, Wave, Moov Money, Carte). Les modes **proposés** sont ceux cochés dans le réglage `payment_methods` (défaut : livraison, Orange, MTN, Wave, Moov). Chaque mode a des réglages `pay_<mode>_label|number|holder|note` (générés par `SettingsSchema::paymentFields`).
- **Paiement en ligne manuel** : aucune passerelle bancaire. Le client paie sur le numéro marchand affiché, puis déclare son transfert :
  - page `commande/{numéro}/paiement` (URL signée, `Order::payUrl()`, 180 min par défaut) ⇒ `PaymentController@store` ⇒ `OrderPayments::declare` (référence, téléphone émetteur, capture facultative stockée sur le **disque local privé**) ;
  - limite de preuves en attente par commande : réglage `payment_proof_max_per_order` ; capture obligatoire ou non : `payment_proof_image_required` ; formulaire activable : `payment_form_enabled`.
  - Le gestionnaire valide ou refuse dans la commande (`OrderController@reviewPayment`, `proof` pour voir l'image) ⇒ `OrderPayments::review` (montant confirmé total ou partiel) ⇒ `recalculate` : `amount_paid` = somme des paiements confirmés ; état `unpaid|partial|paid` ; une commande `refunded` le reste.
  - Notifications associées : e-mail et push à l'équipe (preuve reçue) et au client (décision).
- **WhatsApp** (`app/Support/WhatsApp.php`) : liens `wa.me` vers le numéro `whatsapp_number` (Réglages → Contact, défaut `2250100341215`) — **numéro unique de tout le site** (bouton flottant, pied de page, page Contact, ligne de commande rapide) pour une question produit, la commande (`orderUrl`) et l'envoi d'une capture (`proofUrl`, réglage `payment_proof_enabled`). Aucun envoi automatique : le client ouvre WhatsApp et envoie lui-même.
- `PaymentController@store` renvoie 404 si le formulaire est désactivé (`payment_form_enabled`) ; validation : référence ≥ 4 caractères, montant ≥ 1, capture image `jpg|jpeg|png|webp` ≤ 5 Mo. Les règles métier (limite de preuves en attente, etc.) sont dans `OrderPayments::declare` (qui lève une `DomainException` affichée en erreur du champ référence). `Order::acceptsPayment()` (mode en ligne et reste à payer > 0) sert aux vues.

### 5.5 Stock

- **Fichiers** : `app/Support/Inventory.php`, `Models/StockMovement.php`, `Admin\StockController`, `StockAdjustmentRequest`, `resources/views/admin/stock/index.blade.php`, enum `StockMovementType`.
- **Règle** : *tout* changement de stock passe par `Inventory::move(Product, type, quantité signée, motif, ?Order, ?User, ?ProductVariant)`. Dans une transaction, il verrouille la ligne produit (et variante), refuse un stock négatif (`DomainException` « Stock insuffisant… »), met à jour le stock, recalcule `products.stock` (somme des variantes) et écrit un `stock_movements` (quantité signée, `stock_after`, motif, commande, utilisateur).
- `Inventory::setTo` ajuste à un stock compté (mouvement `Adjustment`).
- **Types** : `Restock` (réapprovisionnement), `Sale` (vente, créé par les commandes), `Return` (retour / annulation), `Adjustment` (inventaire), `Loss` (perte). L'écran Stock permet les ajustements manuels ; les ventes et annulations sont automatiques.
- **Statuts qui retiennent le stock** : `OrderStatus::holdsStock()` = tout statut sauf `Cancelled` — le stock est décompté dès la création (statut `Pending`), restitué à l'annulation, repris à la réactivation.
- **Alertes** : un produit est « sous le seuil » quand `stock <= low_stock_threshold` (`Product::isLowStock`, scope `lowStock`) ; la pastille du menu Stock et la cloche de notifications utilisent ce compte. Le réglage `default_low_stock_threshold` propose la valeur d'un nouveau produit.
- **Côté boutique** : le catalogue embarqué contient `stock` (vendable) ; `app.js` bloque l'ajout au panier au-delà du stock, `variants.js` désactive les options épuisées et affiche « Plus que X en stock » ; la fiche produit et la carte produit affichent « Plus que X en stock » selon le seuil du réglage `low_stock_badge` (défaut 20, 0 = jamais).
- **Interrupteur global de gestion du stock** (`stock_management_enabled`, type `boolean`, défaut **activé**, groupe **Boutique** de Paramètres — `SettingsSchema.php`) : un seul réglage pour tous les produits. D'après son texte d'aide dans le schéma :
  - **Activé** : les quantités sont décomptées à chaque commande, un produit à 0 est en rupture et le client ne peut pas commander plus que le stock ;
  - **Désactivé** : tous les produits restent toujours disponibles, **plus aucun décompte**, **plus de rupture**, et les alertes et badges de stock (dont « Plus que X en stock ») disparaissent ; les quantités déjà saisies sont **conservées**.
  - Points d'appui dans le code : `Inventory::tracking()` lit le réglage ; `Inventory::unitsOf($produitCatalogue)` renvoie `PHP_INT_MAX` quand la gestion est coupée. Un test dédié existe : `tests/Feature/StockManagementSwitchTest.php` (commande impossible sur un produit à 0 quand c'est activé ; produits toujours commandables et rien décompté quand c'est coupé ; libellés « épuisé » et « plus que X » masqués).
  - **Où l’interrupteur s’applique** : `OrderPlacement` (ni décompte à la commande, ni retour à l’annulation, ni reprise à la réactivation), `Product::sellableStock()` (illimité) et `Product::toCatalogArray()` (variantes comprises : `stock` vaut `null`, donc `public/js/app.js` ne plafonne plus le panier), `Seo` (disponibilité `InStock`), `Assistant`/`ChatBot`/`KnowledgeBase` (jamais « en rupture »), `SalesInsights::stockRisks()` (aucune alerte de couverture), le tableau de bord (carte « Gestion de stock : Désactivée », bandeau de réapprovisionnement masqué) et l’écran Stock (avertissement). `Inventory::move()` reste utilisable pour les ajustements manuels. Le catalogue étant mémorisé par `once()` pendant une requête, un test qui bascule le réglage doit appeler `Illuminate\Support\Once::flush()`.

#### Inventaires groupés (fonction réservée)

Écran `/admin/stock/inventaire` (routes `admin.stock.inventory` et `admin.stock.inventory.store`, `Admin\InventoryController`, vues `admin/stock/inventory.blade.php` et `inventory-denied.blade.php`).

- **Deux modes de saisie.** (1) Tableau « catégorie ou tous les produits » : filtre par catégorie, recherche nom/référence, option « produits inactifs » ; une ligne par produit, ou par variante quand il y en a ; seules les lignes renseignées sont envoyées (le JavaScript désactive les champs vides pour rester sous `max_input_vars`). (2) « Liste produit par produit » : un sélecteur (Tom Select) et une quantité alimentent une liste construite en JavaScript, envoyée d’un bloc (`list[clé]`).
- **Clés de ligne** : `idProduit` ou `idProduit:idVariante`. Un produit à variantes sans variante précisée est refusé.
- **Moteur** : `Inventory::applyBatch(array $lignes, string $mode, ?string $motif, ?User $user)`. Mode `count` = `Inventory::setTo()` (le stock devient la valeur comptée), mode `add` = `Inventory::move()` de type `Restock`. Chaque ligne passe par `move()`, donc le journal des mouvements reste cohérent ; les erreurs (stock négatif, ligne inconnue) sont renvoyées sans bloquer les autres lignes.
- **Quantité fictive** : action `fictive` du même formulaire. Même quantité pour les produits cochés (`pick[]`) ou pour tous les produits affichés par le filtre courant (le serveur recalcule la liste depuis les filtres renvoyés en champs cachés). Mouvement noté « Quantité fictive ». Aucun type d’enum ni migration dédiés : c’est le motif qui les distingue.
- **Accès réservé** : `Inventory::canCount(?User)` autorise l’administrateur principal (`Inventory::isOwner`, adresse du réglage `inventory_owner_email`, défaut `sivatech.ci@gmail.com`), les e-mails listés dans `inventory_allowed_emails` (un par ligne, insensible à la casse) et, si `inventory_access` vaut `all`, tout le personnel de l’administration. Les autres reçoivent la vue `inventory-denied` en **HTTP 403** avec le message « Vos ressources ne vous permettent pas d’accéder à cette fonctionnalité. Contactez l’administrateur : … ». Le mouvement unitaire de l’écran Stock reste ouvert à tous.
- **Réglages** : groupe `inventory` (« Inventaires ») dans `SettingsSchema`, **visible et modifiable uniquement par l’administrateur principal** (`SettingController::edit` retire l’onglet et répond 403 aux autres ; `SettingsRequest::authorize` refuse l’enregistrement). Pour ouvrir la fonction à tous : `inventory_access` = « Tous les utilisateurs de l’administration ».
- **Protection du compte principal** : `UserController::update` et `destroy` refusent (422) toute modification, suppression, changement de rôle, d’état ou de mot de passe, ou envoi d’accès, sur le compte `Inventory::isOwner`, sauf par son titulaire ; la liste des utilisateurs affiche « Protégé » à la place des boutons. Le titulaire change son mot de passe depuis son profil. La réinitialisation par e-mail part vers sa propre boîte. Attention : la protection suit l’adresse du réglage `inventory_owner_email`.
- **Script en ligne** de l’écran : il porte `@nonce` (la CSP bloque sinon l’inline).
- Tests : `tests/Feature/GroupedInventoryTest.php`.

### 5.6 Promotions

**Promotions par quantité et cadeaux (`promotions`, `ProductPromotions`, Admin → Marketing → « Promotions »)**
- Une promotion a un nom, une pastille facultative, un début et une fin (vides = permanente), une priorité, un interrupteur et l'option « cumulable avec un code promo ». Elle porte sur 1 à 200 produits, chacun avec 1 à 10 avantages (`promotion_rules`).
- Avantages (`PromotionRuleType`) : **prix de lot** (au moins 2 unités, inférieur au prix normal), **remise en %** à partir d'une quantité (90 % au plus), **produit offert** (le même ou un autre, avec son option, `max_times` limite le nombre de fois), **livraison offerte** à partir d'une quantité. Contrôles dans `PromotionRequest`.
- Calcul **serveur** (`ProductPromotions::evaluate`), appliqué au panier (`PromoController@coupon`) et à la commande web ; les packs et les saisies manuelles en sont exclus. Les quantités d'un même produit sont additionnées, toutes options confondues.
- Plusieurs promotions sur un produit : la plus avantageuse l'emporte (égalité : priorité la plus haute). Dans une promotion : le meilleur entre les prix de lot (combinés entre eux) et le pourcentage ; cadeaux et livraison offerte s'ajoutent.
- Les cadeaux sont des lignes de commande à 0, marquées « [Offert — nom] », limitées au stock restant quand la gestion du stock est active. Les avantages appliqués sont gardés dans `orders.promotions_applied`.
- Affichage : pastille sur la carte produit, conditions sur la fiche, détail et incitations (« Ajoutez 1 … ») dans le panier, page `/promotions` et lien « Promotions » dans l'en-tête quand une promotion est en cours.
- Droits : tout le personnel consulte ; création, modification, duplication (copie désactivée) et suppression réservées aux administrateurs, ou aussi aux gestionnaires avec le réglage `promotions_managers_can_edit`.
- Test : `ProductPromotionTest`.

**Codes promo (`coupons`, `Promotions`, `Admin\CouponController`)**
- Types : pourcentage, montant fixe, livraison offerte. Paramètres : minimum d'achat, plafond de remise, limite d'utilisations globale, **un usage par client** (`once_per_customer`), dates de début/fin, `auto_apply` (la meilleure promotion automatique est appliquée sans saisie), `customer_phone` (code personnel, ex. gagné à la roue).
- `Promotions::resolve` choisit le code saisi, sinon la meilleure promotion automatique ; `assertUsable` vérifie activité, dates, limite, minimum, propriétaire ; le **même code** sert à l'aperçu du panier (`PromoController@coupon`) et à la commande réelle.
- À la commande, l'usage est compté sous verrou de ligne (`consumeCoupon`) ; à l'annulation il est restitué.
- `coupons:prune` (planifiée chaque jour) supprime les codes personnels expirés et jamais utilisés.

**Règle anti-double-réduction** (commit `c19bf1f`, `PromotionsTest::test_a_promo_code_does_not_discount_products_that_are_already_reduced`) :
- Réglage `coupon_exclude_reduced` (actif par défaut) : `Promotions::reducedAmount` additionne les lignes de produits **déjà vendues à prix réduit** (prix barré `old_price` supérieur au prix, variante comprise ; les packs sont ignorés) et ce montant est **retiré de la base de calcul du code** (`$subtotal - reducedAmount`, dans `OrderPlacement::place` et `PromoController@coupon` via `CartResolver::reducedAmount`). Exemple du test : un produit à 20 + un produit à 20 déjà barré (ancien prix 30), code −10 % ⇒ remise de 2 (seul le produit non réduit compte), et 4 une fois le réglage désactivé.
- Promotions par quantité (`OrderPlacement::advantages`) : un produit dont la promotion n'est **pas** cumulable est retiré en entier de la base du code ; si elle est cumulable, seul le montant déjà gagné est retiré. Un produit avantagé par une promotion ne compte pas non plus pour une offre événement.
- Réglage `coupon_offer_rule` : un code ne se cumule pas avec une offre spéciale déjà appliquée selon la règle ci-dessous (`after`, `block`, `free`). Un code refusé renvoie « Ce code promo ne se cumule pas avec les offres spéciales de votre panier. »

**Cumul avec les offres événement** : réglage `coupon_offer_rule` (`after` : le code s'applique après les offres ; `block` : pas de code avec une offre ; `free` : les deux sur le sous-total plein), via `Promotions::resolveWithOffers`.

**Popups (`popups`, `Admin\PopupController`, `public/js/promo.js`)** : types `promo`, `newsletter`, `wheel` ; déclencheurs (délai, défilement, sortie de page) ; fréquence (une fois, par visite, par jour, toujours) ; pages ciblées ; appareils ; priorité ; dates ; compteurs `impressions`/`clicks` alimentés par `POST /popups/{popup}/event` (**non authentifié**, limité à 60/min).

**Roue de la chance (`PromoController@spin`, table `wheel_spins`)** : le lot est tiré **côté serveur** parmi les `segments` du popup ; une participation par roue pour un même téléphone **ou** e-mail (contraintes d'unicité en base sur `(popup_id, email)` et `(popup_id, phone)`, vérification préalable, verrou de cache de 15 s par identité) ; refus si un cookie `mk_spun_<id>` existe ou si l'IP a dépassé le plafond journalier `wheel_max_per_ip_day` (réglage, groupe `marketing`) ; lot gagnant = coupon personnel dérivé d'un modèle de coupon (verrou de ligne) ; suivi `wheel_spin`. Le tirage (`drawSegment`) **ignore les secteurs dont le code est expiré, épuisé ou inutilisable** (si aucun secteur n'est utilisable, tous restent tirables). Une roue (ou un popup) peut être **activée/désactivée** depuis la liste Admin → Popups & roue (`PopupController::toggle`) : une roue désactivée n'est plus affichée et `spin` répond 404 (« Cette animation n'est plus disponible », scope `live()`). *Montants des codes de la roue en production (état de la base, pas du code)* : `LIVRAISON` minimum 25 000 FCFA, `ROUE15` plafond de remise 20 000, `FLASH20` minimum 50 000 et plafond 15 000, `REMISE5` 5 000 dès 80 000 d'achat.

**Pages « offres » et packs (`event_pages`, `EventOffers`, `EventController`, `Admin\EventPageController`)** : page événement thématique (couleurs, effet, motif, ruban, compte à rebours, présence dans le menu) dont le champ JSON `offers` contient des offres saisies en texte (parsées par `EventOffers::parseItems`). Deux modes d'offre (`EventOffers::mode`) : remise de panier quand le client réunit tous les produits de l'offre ; **pack** = lot vendu à prix unique (clé panier `pack~<offerId>`), dont les produits sont décomptés à leurs quantités réelles et dont le prix est réparti sur les lignes (`packLines`). Le stock d'un pack est limité par le produit le plus contraint (`packStock`). Une page est « en direct » (`live` scope) selon `is_active` et ses dates.

### 5.7 Comptes clients, rôles et droits

| Rôle (`UserRole`) | Accès | Droits exacts (d'après les routes) |
|---|---|---|
| `admin` | `/admin` | Tout : commandes, catalogue, stock, clients, marketing, rapports, visiteurs **+ Utilisateurs, zones de livraison, Paramètres** (routes sous `admin:admin`) |
| `manager` (gestionnaire) | `/admin` | Tout le back-office **sauf** Utilisateurs, zones de livraison, Paramètres (y compris test e-mail) |
| `customer` (client) | espace `/account` uniquement | Voir ses commandes, modifier profil et mot de passe, revendiquer d'anciennes commandes. Pas d'accès à `/admin` |

- **Super administrateur** : `users.is_super_admin`. Créé/protégé par `php artisan shop:super-admin` (e-mail, mot de passe provisoire, nom, lus dans `config/shop.php` ou en options). Il ne peut être modifié que par lui-même, reste toujours administrateur actif (`UserController@update`), et doit choisir son mot de passe à la première connexion.
- **Mot de passe à changer** : `users.must_change_password` ⇒ middleware `ForcePasswordChange` redirige tout l'admin vers `/admin/mot-de-passe` jusqu'au changement. Utilisé pour le super administrateur et les comptes créés avec un mot de passe provisoire envoyé par e-mail (`AccountMailer`).
- **Garde-fous** (`UserController`) : on ne peut ni retirer ses propres droits ni se désactiver ; il doit toujours rester **au moins un administrateur actif** ; un compte désactivé est déconnecté à sa prochaine requête (`LogoutDeactivatedUser`).
- **Connexion client** (`Auth\CustomerAuthController@login`) : identifiant = téléphone **ou** e-mail (détecté par la présence de `@`), exige `is_active`, verrou à 8 échecs par identifiant (15 min), `throttle:8,1`. Une adresse `/admin` mémorisée n'est jamais réutilisée pour un client.
- **Connexion admin** (`/admin/login`, `Admin\AuthController`) : e-mail + mot de passe, même logique de verrou ; un compte sans droit d'admin est refusé.
- **Inscription** : `RegisterRequest` (téléphone obligatoire, e-mail facultatif). Le téléphone **n'est pas vérifié** (pas de SMS) : un client existant qui a déjà des commandes n'est pas rattaché automatiquement ; la personne les revendique depuis son compte avec **numéro de commande + montant** (`AccountLinker::claim`).
- **Mot de passe oublié** : seulement pour les comptes ayant un e-mail ; durée du lien = réglage `password_link_minutes`. Politique : `PasswordPolicy` (longueur mini `password_min_length`, défaut 4 ; options majuscule/minuscule, chiffre, symbole).
- Création de comptes depuis l'admin (`Admin\UserController`) avec envoi facultatif des accès (identifiants provisoires ou lien de création de mot de passe).

### 5.8 Contenu (pages, blog, réglages)

- `pages` : types `page` (pages d'information : à propos, livraison, conditions…, URL `/page/{slug}`) et `article` (blog, `/blog/{slug}`), éditeur riche (`public/js/admin-editor.js`, nettoyage `RichText`), publication et date, couverture, étiquette, extrait. Écran « Pages & blog » (`Admin\PageController`).
- Page d'accueil, menus, pied de page, textes des pages (Marques, Blog, Suivi, Contact), diaporama, réassurance, etc. : réglages (groupes `home`, `navigation`, `contact`…). Les liens de menu peuvent être de la forme `Libellé | /url` ; un lien vers une page désactivée ou non publiée est masqué (`ShopSettings::isLinkAvailable`).
- Pages pouvant être désactivées : Contact, Suivi de commande, Marques, Blog (`page_*_enabled`) ; elles répondent alors 404.
- **Rédaction automatique** (`Content\DescriptionWriter`, `Admin\ContentWriterController`, `public/js/admin-writer.js`, `config/content.php`) : génère des descriptions de produits et articles à partir d'un nom, soit par composition de phrases sans API, soit via le modèle IA si `writer_use_ai` est activé.

### 5.9 SEO

- **Fichiers** : `app/Support/Seo.php`, `SeoController`, `resources/views/partials/seo.blade.php`, groupe de réglages `seo`.
- `Seo` (singleton) calcule titre, description, URL canonique (seul le paramètre `cat` est conservé), règle `robots` (noindex pour `cart`, `wishlist`, `account`, `track`, `checkout.show`, `checkout.receipt`, `pwa.offline`, `password.*`…), image de partage, cartes sociales et un **graphe JSON-LD** (organisation, produit, catégorie, article, fil d'Ariane).
- Gabarits de titre/description pilotés par réglages : `seo_home_title`, `seo_product_title` (valeurs `{name}`, `{variant}`, `{brand}`, `{category}`, `{price}`), `seo_product_description`, `seo_category_*`, plus `meta_title`/`meta_description` propres à chaque produit.
- `/robots.txt` : `Disallow: /` si `seo_indexing` est faux ; sinon interdit `/admin`, `/cart`, `/account`, `/commande/`, etc. et annonce le sitemap.
- `/sitemap.xml` : **404** si l'indexation est coupée ; sinon pages statiques, catégories, produits (avec images), articles et pages d'information, mis en cache 10 min (clé `seo.sitemap`).
- Codes de vérification Google Search Console / Bing dans les réglages.

### 5.10 Suivi des visiteurs

- **Fichiers** : `Http/Middleware/TrackVisit.php`, `Support/Analytics/{VisitTracker,VisitorReport,UserAgent}.php`, `Http/Controllers/TrackController.php`, `public/js/track.js`, `Admin\VisitorController`, vue `admin/visitors/index.blade.php`, commande `visits:prune`, modèles `Visit`, `VisitEvent`.
- **Anonyme** : aucune adresse IP, aucun nom ni téléphone n'est stocké. Un cookie aléatoire `mk_vid` (1 an, HttpOnly) identifie le navigateur ; la base ne garde que `SHA-256(cookie + APP_KEY)` (`visitor_key`). Une **visite** = une session de navigation ; elle se termine après `analytics_session_minutes` d'inactivité (défaut 30).
- **Exclusions** : suivi désactivé (`analytics_enabled`), « Ne pas me suivre » / `Sec-GPC` si `analytics_respect_dnt`, robots (`UserAgent::isBot`), comptes équipe, back-office, requêtes AJAX.
- **Pays, ville, région** : enregistrés **silencieusement** depuis les en-têtes que Cloudflare (ou l'hébergeur) ajoute à la requête : `CF-IPCountry` (ou `X-Country-Code`), `CF-IPCity` (ou `X-City`), `CF-Region` (ou `X-Region`). Le navigateur n'est jamais sollicité (pas de géolocalisation JS) et rien n'est affiché au visiteur. Valeurs absentes ou invalides (caractères non reconnus) ⇒ `null`. La ville/région ne sont disponibles chez Cloudflare que si la transformation « ajouter les en-têtes de localisation du visiteur » est activée sur la zone (information d'exploitation à vérifier côté Cloudflare, non vérifiable dans le code).
- **Événements** (`VisitEvent::TYPES`) : `page_view`, `product_view`, `add_to_cart`, `remove_from_cart`, `begin_checkout`, `purchase`, `search`, `coupon`, `wishlist`, `whatsapp`, `call`, `wheel_spin`, `newsletter`, `event_click`. Ceux envoyés par le navigateur (`CLIENT_TYPES`) arrivent par `POST /t` ; les autres sont posés par le serveur.
- **Rapport** (`/admin/visitors`) : visiteurs, visites, pages vues, rebond, durée, nouveaux/récurrents, conversion, entonnoir, sources et campagnes (`utm_*`), appareils, navigateurs, pays, produits (vus → panier → achetés), recherches, pages d'entrée, rythme, parcours récents, visiteurs en ligne. Les périodes sont celles de `SalesReport`.
- **Conservation** : `visits:prune` (quotidienne) supprime selon `analytics_retention_days` (défaut 365, 0 = illimitée).

### 5.11 Assistant (robot de discussion et IA)

- **Fichiers** : `Support/Assistant/{Assistant,ChatBot,KnowledgeBase,LlmClient}.php`, `AssistantController`, `Admin\AssistantController`, `public/js/assistant.js`, `public/css/assistant.css`, tables `ai_conversations`/`ai_messages`, groupe de réglages `assistant` (clés `ai_*`).
- `Assistant::reply` traite un message : le **modèle IA** n'est utilisé que si la boutique l'a choisi (`ai_mode`) **et** qu'une clé existe (`ai_api_key` saisie, ou `AI_API_KEY`) ; sinon le **robot intégré** (`ChatBot`) répond sans API : règles « question/réponse » de la boutique, promos, catalogue, catégories, objections de vente, suivi de commande, livraison, retours, contact, recherche de produits. En cas d'échec du modèle, repli sur le robot / message de secours.
- `KnowledgeBase::build` compose l'invite système : identité, comportement commercial, faits boutique, livraison et paiements, pages, blog, offres, catalogue pertinent, commandes que la personne a le droit de voir (comptes connectés, ou numéro de commande vérifié).
- `LlmClient::complete` : une complétion vers le fournisseur configuré (API Anthropic Messages, ou compatible OpenAI via `ai_base_url`). Clé stockée chiffrée, jamais envoyée au navigateur (`ShopSettings::assistantConfig`).
- Garde-fous : limite par minute et par IP (`ai_rate_limit`), limite quotidienne (`ai_daily_limit`), historique borné (`ai_history_length`), conservation des conversations (`ai_save_conversations`, purge planifiée selon `ai_retention_days`).
- Le chat peut mener une **commande guidée** (réglages `ai_order_*`), proposer la voix (`ai_voice_*`) et passer la main à WhatsApp (`ai_handoff_*`).
- Admin : liste et lecture des conversations, test du modèle, purge.

### 5.12 PWA et notifications push

- **PWA** : manifeste dynamique `/manifest.webmanifest` (404 si `pwa_enabled` faux), icônes générées `/pwa/icon/{size}.png`, page `/offline`, service worker `public/sw.js` (cache `mk-v5`, gestion des notifications), `public/js/pwa.js` (fiche d'installation, délais `pwa_install_*`), partiels `pwa-head`, `pwa-scripts`.
- **Push** (`Support/Push.php`, `PushController`, `PushSubscription`, bibliothèque `minishlink/web-push`) : clés VAPID créées au premier usage dans `storage/app/vapid.json` (droits 0600) ; abonnements `admin` (équipe, via la cloche du back-office, `admin.push.subscribe`) ou `customer` (rattaché à **une commande**, via lien signé `push.customer`). Événements : commande passée (équipe et client), preuve de paiement reçue (équipe), décision sur un paiement (client), changement de statut (client). Chaque famille a son interrupteur et ses textes dans le groupe `app`.
- Les notifications sont envoyées dans la requête ; en cas d'échec, lire `storage/logs/laravel.log` (message « Notification push… », d'après `reprise/02`).

### 5.13 Mode maintenance

- Réglages du groupe `maintenance` : `maintenance_enabled`, titre, message, retour prévu, affichage des contacts, libellé du lien d'accès, **`maintenance_password`** (champ secret chiffré).
- Fonctionnement : voir `MaintenanceMode` (3.2). Le lien d'accès de la page ouvre un champ de mot de passe qui poste sur `POST /acces-maintenance` (`MaintenanceAccessController`, 6 tentatives/min) ; en cas de succès la session mémorise le jeton. Sans mot de passe défini, le lien d'accès n'est pas affiché.
- Réponse en 503 + `Retry-After` : les moteurs de recherche comprennent une indisponibilité temporaire. Le back-office reste accessible (`/admin*`).
- Ce mode est indépendant du `php artisan down` de Laravel.

### 5.14 Import / export tableur de produits

- **Fichiers** : `Support/Spreadsheet/ProductSpreadsheet.php`, `XlsxReader.php`, `XlsxWriter.php`, `Admin\ProductImportController`, vue `admin/products/import.blade.php`.
- Routes : `GET /admin/products/export` (catalogue complet), `GET /admin/products/template` (classeur vide avec 2 exemples et feuille d'instructions), `GET|POST /admin/products/import` (aperçu), `POST /admin/products/import/apply`.
- Le classeur a deux feuilles : **Produits** et **Variantes**. Le fichier est la source de vérité **pour les colonnes qu'il contient** ; les colonnes absentes ne sont jamais modifiées. Les catégories et marques inconnues sont créées.
- Déroulé en deux temps : `parse()` lit et valide **sans toucher à la base** (erreurs listées ligne par ligne) ; le fichier est conservé dans `storage/app/imports` ; `apply()` écrit en **une seule transaction**. Les aperçus jamais confirmés sont supprimés après 24 h par une tâche planifiée (`product-imports-cleanup`).
- `XlsxReader` n'a aucune dépendance, limite la taille des archives et ne résout pas les entités externes XML ; `XlsxWriter` écrit tout texte en cellule de type chaîne (jamais évalué comme formule).
- Exports de rapports : `ReportSpreadsheet` (rapport des ventes) et `ComparisonSpreadsheet` (comparaison de deux périodes).

### 5.15 E-mails

- **Configuration** : groupe de réglages `emails` ; `MailSettings::apply()` (appelé au démarrage) applique serveur SMTP, expéditeur, fournisseurs prédéfinis par-dessus le `.env`. Bouton « test d'envoi » : `POST /admin/settings/emails/test`. Si le mailer vaut `log` ou `array`, aucun e-mail réel ne part (le message dit que l'envoi est écrit dans le journal).
- **E-mails automatiques** (`Mail\Notifier`, chacun avec son interrupteur) : nouvelle commande (équipe et client), changement de statut (statuts choisis), preuve de paiement reçue, décision sur un paiement, message de contact reçu. Gabarit unique `ShopMail` + `emails/shop.blade.php`. L'envoi part **après la réponse HTTP** (pas de worker nécessaire sur mutualisé) et un échec n'interrompt pas la commande.
- **Accès utilisateurs** (`AccountMailer`) : identifiants provisoires ou lien de création de mot de passe, envoyés immédiatement pour que l'administrateur voie tout de suite un refus du serveur de mail.
- **Mot de passe oublié** : notification Laravel personnalisée dans `AppServiceProvider`.
- **Rapport des ventes** (`ReportMailer`, commande `reports:send`) : quotidien, hebdomadaire ou mensuel ; destinataires, jour, heure et pièce jointe Excel réglables ; l'envoi se fait une seule fois par période.

### 5.16 Autres

- **Clients (`customers`)** : fiche créée automatiquement à la commande (clé = téléphone) ; création manuelle depuis l'admin (`StoreCustomerRequest`).
- **Newsletter / contact** : tables `newsletter_subscribers`, `contact_messages` ; export des abonnés.
- **Rapports** (`Admin\ReportController`, `SalesReport`, vues `documents/report*.blade.php`) : tableau de bord, rapport détaillé, PDF (vue imprimable), Excel, comparaison de périodes, envoi par e-mail. Un chiffre d'affaires « facturable » ne compte que les commandes `Confirmed` à `Delivered`.
- **Documents imprimables** : bon de livraison, reçu, ticket (`admin.orders.print`, vue `documents/order.blade.php`) et reçu client signé. Sur le bon de livraison et le reçu, le titre et la référence tiennent sur une ligne, et chaque produit aussi : un script (avec `@nonce`) réduit la police du tableau jusqu'à ce qu'il tienne sur la largeur A4. Le ticket garde le retour à la ligne. L'impression papier n'a pas été essayée.
- **Recherche globale admin** (`Admin\SearchController`, palette de commandes `Ctrl+K` dans la mise en page).
- **Notifications d'achat** de la page d'accueil : `Catalog::recentSales()` (ville + produit, jamais le nom du client). Sur mobile, la bulle des ventes récentes (`.sale`) se place **au-dessus de la flèche « retour en haut »**.
- **Ligne de commande rapide (mobile)** : sous la recherche de l'accueil (`home.blade.php`), « Commande par WhatsApp : {phone} ». Réglages (groupe d'accueil, `SettingsSchema`) : `call_order_enabled`, `call_order_channel` (`whatsapp` | `phone`), `call_order_number` (vide = numéro WhatsApp du site), `call_order_text` (`{phone}` = numéro affiché avec espaces), `call_order_message` (message WhatsApp pré-rempli, `{shop_name}`).
- **Boutons flottants mobiles** (`public/css/promo.css`, variable `--fab0` = 18 px du bas, plus haut au-dessus du menu mobile, de la barre sticky ou de la barre panier) : WhatsApp et assistant à droite (l'assistant 62 px au-dessus du WhatsApp), flèche « retour en haut » en bas à gauche, bulle des ventes juste au-dessus de la flèche — sans chevauchement.
- **Formatage des prix** : le script de `layouts/app.blade.php` utilise une vraie espace insécable avant la devise (un échappement mal encodé affichait « 0A FCFA »).
- **Export statique** : `php artisan site:export` génère des pages HTML dans `dist/`.

### 5.17 Messages clients et automatisations

Vue d'ensemble : la boutique peut écrire à ses clients (envois ponctuels), leur envoyer des messages automatiques selon leur comportement et relancer les paniers abandonnés. Tout passe par `App\Support\Messaging\CustomerMessenger::deliverMessage`, sur trois canaux au choix (constante `Campaign::CHANNELS`) :
- **E-mail** (`mail`) : gabarit `ShopMail`, envoyé seulement si le réglage `mail_enabled` est actif et si l'adresse du client est valide ; une erreur d'envoi est journalisée (`report`) sans bloquer les autres.
- **Espace client** (`inbox`) : une ligne `inbox_messages` ; le client la lit dans l'onglet **« Messages »** de `/account` (l'onglet n'apparaît que s'il existe au moins un message, 30 derniers messages, badge « non lus », bouton « Marquer comme lu » = `POST /account/inbox/{message}/read`, limité à ses propres messages).
- **Notification push** (`push`) : seulement si `Push::enabled()` ; abonnements non administrateurs rattachés au compte (`user_id`) ou aux commandes du client.

**Envois aux clients** (Admin → Marketing → « Envois aux clients », `/admin/campaigns`, `Admin\CampaignController`, `CampaignRequest`, modèle `Campaign`)
- Un message = objet, texte, bouton (libellé + lien commençant par `/` ou `https://`), canaux, **audience** (`Campaign::AUDIENCES`) : `all` (tous), `with_orders` (ont déjà commandé), `no_orders` (sans commande), `inactive` (aucune commande facturable depuis X jours, `audience_days`), `selected` (clients choisis, `customer_ids`). `CustomerMessenger::audience` construit la requête.
- Sans date, le message part **immédiatement** (`CustomerMessenger::send`, par paquets de 100) et la fiche affiche les compteurs par canal (`delivered`). Avec une date, statut `scheduled` ; la commande **`campaigns:dispatch`** (planifiée **chaque minute**, `withoutOverlapping`) réserve chaque message (`scheduled` → `sending`, mise à jour conditionnelle : jamais deux envois) puis l'envoie. Un message programmé peut être annulé (suppression) ; un message envoyé ne peut pas être supprimé.
- Le formulaire propose des **modèles prêts à l'emploi** (vente flash, bons plans de la semaine, retours en stock, merci) et la liste des pages offres actives pour le lien.
- Raccourci : bouton **« Envoyer un message »** sur la fiche client (`admin.campaigns.create?customer=<id>`) qui préselectionne le client.

**Messages automatiques** (Admin → Marketing → « Messages automatiques », `/admin/automations`, `Admin\AutomationController`, modèle `Automation`, textes par défaut dans `AutomationCatalog`)
| Clé | Déclencheur (délai par défaut) | Canaux par défaut |
|---|---|---|
| `welcome` | nouveau client inscrit depuis moins de 7 jours (1 h après l'inscription) | espace client, e-mail |
| `abandoned_cart` | panier non commandé (3 h après le dernier ajout, panier vieux de moins de 7 jours) | espace client, e-mail, push |
| `pending_order` | commande toujours `Pending` (24 h après la commande) | espace client, e-mail |
| `after_delivery` | commande `Delivered` (48 h après la livraison) | espace client, e-mail |
| `reactivation` | client sans commande facturable depuis 60 jours, au plus une fois par trimestre | espace client, e-mail, push |
| `anniversary` | jour anniversaire de la première commande, chaque année | espace client, e-mail |

- Chaque règle se règle dans l'écran : interrupteur, délai, canaux, objet, texte, bouton, lien, **code promo à joindre** (`{code}`). Placeholders : `{prenom}`, `{boutique}`, `{commande}`, `{panier}`, `{code}`.
- **Les règles sont créées désactivées** (`Automation::ensureAll`, au premier affichage de l'écran ou à la première exécution) : rien ne part tant qu'un administrateur ne les a pas activées.
- `AutomationRunner::run` (commande **`automations:run`**, **toutes les 10 minutes**, sans chevauchement) : **aucun envoi entre 21 h et 8 h** ; **au plus 1 message automatique par client et par jour** ; la table `automation_logs` (clé unique `(automation_key, customer_id, subject_id)`) garantit qu'un même événement (commande, panier, trimestre, année) n'est traité qu'une fois. L'écran affiche le nombre d'envois des 30 derniers jours par règle.
- **Le cron `schedule:run` (chaque minute) doit tourner** en production, faute de quoi ni les envois programmés ni les automatismes ne partent (9.1).

**Paniers abandonnés** (`AbandonedCart`, `CartSyncController`, écran Admin → Messages automatiques → bouton « Paniers abandonnés », `/admin/abandoned-carts`, `AutomationController@carts` ; pas d'entrée propre dans le menu)
- Client connecté : le navigateur envoie son panier à `POST /account/cart/sync` (clé `cartSync` de `MK_SHOP.endpoints`, temporisé) ; un panier vide supprime la ligne.
- Visiteur sans compte : au paiement, `POST /cart/capture` (clé `cartCapture`) mémorise le panier sous son **téléphone** (obligatoire) avec nom et e-mail s'ils sont saisis ; si le téléphone appartient déjà à un client, le panier est rattaché à ce client. Les visiteurs sans compte ne reçoivent que la relance **par e-mail** (et seulement s'ils ont laissé une adresse).
- Un panier modifié redevient relançable (`reminded_at` remis à zéro). Le panier est **supprimé quand la commande est passée** (`OrderPlacement::place`, par client ou par téléphone). Les totaux passent par `CartResolver::subtotal`.

Tests : `CampaignTest`, `AutomationTest`.

### 5.18 Fond neutre des photos produit

Admin → Catalogue → « Fond des photos » (`/admin/photos`, `Admin\ProductPhotoController`, `Support/Media/ProductPhotoStudio`, `public/js/admin-photos.js`), ouvert aux administrateurs et gestionnaires. La pastille du menu compte les propositions à valider.

- **Principe** : on traite une photo, on compare avant/après, puis on valide. La photo du produit ne change qu'à la validation. Une proposition peut être refusée ou refaite ; une photo validée peut revenir à l'original.
- **Liste** : filtres (recherche, catégorie, marque, état, avec ou sans photo, produit actif ou non), traitement un par un ou par lot ; validation, refus et retour à l'original groupés (500 au plus ; les détourages peu fiables se valident un par un).
- **Fichiers** (disque `public`) : copie de l'original dans `product-originals/` (chaque nouveau passage repart d'elle, la photo ne se dégrade pas), proposition dans `product-photo-previews/`, photo validée rangée dans le dossier du produit de la médiathèque.
- **Détourage intégré** (`BackgroundRemover`, GD, sans IA ni service externe) : il sépare des couleurs et convient aux fonds unis. En mode « intact » (défaut), les pixels du produit sont copiés tels quels et la sortie est sans perte ; une photo risquée est marquée « Non traitable » et laissée telle quelle, sauf si on force.
- **Détourage avec un modèle local** pour les fonds difficiles : « Exporter » (ZIP, 200 photos au plus), puis le ZIP est glissé sur `resources/tools/photo-detourage/Detourage.bat` (Python 3.9+, `rembg`, modèle `birefnet-general-lite` d'environ 220 Mo téléchargé une fois ; aucune photo n'est envoyée ailleurs), puis « Importer les masques ». Le site applique chaque masque à la photo d'origine.
- **Automatique** : à la création d'un produit avec photo, ou au changement de photo, une proposition est préparée (réglage `photo_bg_auto`) ; un échec ne bloque pas l'enregistrement. La suppression d'un produit efface la copie et la proposition.
- **Réglages** (Paramètres → Médiathèque) : `photo_bg_auto`, `photo_bg_color`, `photo_bg_tolerance`, `photo_bg_margin`.
- Test : `ProductPhotoBackgroundTest`.

---

## 6. Système de réglages

### 6.1 Principe

Un réglage est décrit **une seule fois** dans `SettingsSchema::groups()` (groupe, clé, type, libellé, défaut, règles de validation, aide). Cette description sert à : (1) générer l'écran d'administration, (2) valider la saisie, (3) fournir la valeur par défaut à `Setting::get()`.

Groupes actuels (clé → libellé) : `shop` Boutique, `contact` Contact, `social` Réseaux sociaux, `money` Monnaie et paiement, `delivery` Livraison et retours, `home` Page d'accueil, `navigation` Menus et pied de page, `documents` Documents imprimés, `media` Médiathèque, `writer` Rédaction automatique, `emails` E-mails, `sites` Nos sites, `inventory` Inventaires (compte principal seulement), `maintenance` Maintenance, `security` Sécurité des comptes, `analytics` Statistiques visiteurs, `seo` Référencement (SEO), `app` Application mobile, `assistant` Assistant IA, `marketing` Promotions et animations.

### 6.2 Génération de l'écran

- Routes : `GET /admin/settings/{group?}` (`SettingController@edit`, défaut `shop`, 404 si le groupe n'existe pas) et `PUT /admin/settings/{group}` (`update`), toutes deux réservées aux **administrateurs**.
- Vues : `admin/settings/edit.blade.php` (onglets = groupes), `field.blade.php` (un champ selon son type), `list-row.blade.php` (ligne répétable), `zones.blade.php` (zones de livraison, groupe `delivery`).
- `SettingsRequest` récupère les champs du groupe depuis le schéma : `prepareForValidation` convertit les cases non cochées en `false` et les listes vides en `[]` ; `rules()` utilise `rules` du champ ou des règles déduites du type ; une image accepte `jpg,jpeg,png,webp` jusqu'à 4 Mo.

### 6.3 Types de champs

| Type | Usage | Stockage (`settings.value`) |
|---|---|---|
| `text`, `textarea`, `markdown`, `email`, `url`, `tel`, `color`, `datetime`, `select` | Saisie simple (`select` : `options` clé ⇒ libellé) | chaîne |
| `number` | Entier ou décimal | chaîne, relue en `int` ou `float` |
| `boolean` | Case à cocher | `0` / `1`, relue en `bool` |
| `checkboxes` | Liste de valeurs parmi `options` (ex. moyens de paiement) | JSON |
| `image` | Fichier envoyé (disque `public`, dossier `settings/`) ou chemin livré `img/...` | chemin |
| `list` | Lignes répétables décrites par `fields` (ex. diaporama, garanties) | JSON |
| `secret` | Clé ou mot de passe | **chiffré** (`Crypt::encryptString`) |

Champs `secret` actuels : `mail_password`, `maintenance_password`, `ai_api_key`. Ils ne sont **jamais réaffichés** : l'écran reçoit seulement « renseigné ou non » ; une valeur vide laisse le secret inchangé ; une case `clear_secrets[clé]` l'efface.

### 6.4 API

| Appel | Effet |
|---|---|
| `Setting::get($clé, $défaut = null)` | Valeur typée ; retourne le `default` du schéma si la clé est absente ou `NULL` en base (une chaîne **vide** enregistrée reste vide) |
| `Setting::putMany(array)` | Enregistre (JSON pour les tableaux, chiffrement des `secret` non vides), puis **vide le cache `shop.settings`** et appelle `Catalog::flush()` |
| `Setting::interpolate($texte)` | Remplace `{clé}` par la valeur du réglage de même nom (`{shop_name}`, `{return_days}`…) ; les montants `free_shipping_threshold` et `shipping_fee` sont formatés en monnaie |
| `Setting::imageUrl($chemin)` | URL publique (URL absolue, fichier livré `img/…` avec `?v=filemtime`, ou disque `public`) |
| `Setting::link($url)` | Transforme un lien relatif en URL ; **neutralise** `javascript:`, `data:`, `vbscript:`, `file:` (renvoie `#`) |
| `$shop->clé` (Blade) | `ShopSettings::__get` : lecture d'un réglage depuis les vues ; autres aides : `money()`, `phone()`, `paymentMethods()`, `paymentOptions()`, `socialNetworks()`, `headerMenu()`, `footerColumns()`, `zones()`, `announcements()`, `forScripts()` |

**Cache** : `Setting::allValues()` lit toute la table `settings` dans le cache `shop.settings` (`rememberForever`). Si la table n'existe pas ou en cas d'erreur, retourne `[]` (donc les défauts) : le site démarre même avant la première migration. **Toute écriture directe en base doit être suivie de `Cache::forget('shop.settings')`** (ou passer par `putMany`).

### 6.5 Ajouter un réglage

1. Ouvrir `app/Support/SettingsSchema.php`, choisir le groupe, ajouter par exemple :
   ```php
   'mon_reglage' => ['type' => 'boolean', 'label' => 'Libellé affiché', 'help' => 'Aide courte', 'default' => false],
   ```
   (ajouter `'rules' => [...]` si la validation par défaut ne suffit pas ; `options` pour un `select` ou `checkboxes`).
2. Rien d'autre pour l'écran : il apparaît dans l'onglet du groupe, est validé et enregistré automatiquement.
3. Lire la valeur : `Setting::get('mon_reglage')` (PHP) ou `$shop->mon_reglage` (Blade). Pour le JS, l'exposer via `ShopSettings::forScripts()`.
4. Si la valeur change le **catalogue** public, rien à faire : `putMany` appelle `Catalog::flush()`.
5. Écrire un test (ex. dans `tests/Feature/StorefrontSettingsTest.php`) qui change le réglage avec `Setting::putMany` et vérifie l'effet.
6. Un réglage `secret` : type `secret`, ne jamais le renvoyer au navigateur.

---

## 7. Back-office : écrans et droits

Menu latéral défini dans `resources/views/admin/layouts/app.blade.php`. « Gest. » = gestionnaire, « Adm. » = administrateur.

| Groupe | Écran | Route (nom) | Contrôleur | Accès |
|---|---|---|---|---|
| — | Vue d'ensemble | `/admin` (`admin.dashboard`) | `DashboardController` | Adm. + Gest. |
| Ventes | Commandes (liste, détail, saisie manuelle, statut, paiement, frais de livraison, impressions) | `admin.orders.*`, `admin.payments.*` | `OrderController` | Adm. + Gest. |
| Ventes | Clients (fiche avec bouton « Envoyer un message ») | `admin.customers.*` | `CustomerController` | Adm. + Gest. |
| Ventes | Visiteurs | `admin.visitors.index` | `VisitorController` | Adm. + Gest. |
| Ventes | Rapports (PDF, Excel, comparaison, envoi mail) | `admin.reports.*` | `ReportController` | Adm. + Gest. |
| Catalogue | Produits (+ import/export) | `admin.products.*` | `ProductController`, `ProductImportController` | Adm. + Gest. |
| Catalogue | Catégories | `admin.categories.*` | `CategoryController` | Adm. + Gest. |
| Catalogue | Marques | `admin.brands.*` | `BrandController` | Adm. + Gest. |
| Catalogue | Médiathèque | `admin.media.*` | `MediaController` | Adm. + Gest. |
| Catalogue | Fond des photos (5.18) | `admin.photos.*` | `ProductPhotoController` | Adm. + Gest. |
| Catalogue | Stock | `admin.stock.*` | `StockController` | Adm. + Gest. |
| Marketing | Promotions (5.6) | `admin.promotions.*` | `PromotionController` | Consultation : Adm. + Gest. ; modification : Adm. (Gest. si réglage) |
| Marketing | Codes promo | `admin.coupons.*` | `CouponController` | Adm. + Gest. |
| Marketing | Pages offres | `admin.events.*` | `EventPageController` | Adm. + Gest. |
| Marketing | Popups & roue (liste avec bouton Activer/Désactiver : `admin.popups.toggle`) | `admin.popups.*` | `PopupController` | Adm. + Gest. |
| Marketing | Envois aux clients (messages groupés ou individuels, programmation) | `admin.campaigns.*` | `CampaignController` | Adm. + Gest. |
| Marketing | Messages automatiques (6 règles) | `admin.automations.index`, `admin.automations.update` | `AutomationController` | Adm. + Gest. |
| Marketing | Paniers abandonnés (bouton de l'écran précédent) | `admin.carts.index` | `AutomationController@carts` | Adm. + Gest. |
| Marketing | Messages et abonnés | `admin.messages.*`, `admin.subscribers.*` | `MessageController` | Adm. + Gest. |
| Marketing | Assistant IA (conversations) | `admin.assistant.*` | `Admin\AssistantController` | Adm. + Gest. |
| Marketing | Pages & blog | `admin.pages.*` | `PageController` | Adm. + Gest. |
| Boutique | Utilisateurs | `admin.users.*` | `UserController` | **Adm. seulement** |
| Boutique | Paramètres (20 groupes) + test e-mail | `admin.settings.*` | `SettingController` | **Adm. seulement** |
| (dans Paramètres › Livraison) | Zones de livraison | `admin.zones.*` | `DeliveryZoneController` | **Adm. seulement** |
| Transverse | Mon profil, mot de passe | `admin.profile.*` | `ProfileController` | Adm. + Gest. |
| Transverse | Mot de passe obligatoire | `admin.password.force` / `change` | `ProfileController` | Adm. + Gest. |
| Transverse | Recherche globale | `admin.search` | `SearchController` | Adm. + Gest. |
| Transverse | Rédacteur automatique (AJAX) | `admin.content.generate` | `ContentWriterController` | Adm. + Gest. |
| Transverse | Notifications push (abonnement, test) | `admin.push.*` | `PushController` | Adm. + Gest. |
| Public | Connexion / déconnexion | `admin.login`, `admin.logout` | `AuthController` | tous |

Mécanismes communs : tableaux CRUD simples en fenêtre modale (attribut `data-crud`, modèle : `admin/coupons/index.blade.php`), confirmations par SweetAlert2, thème clair/sombre mémorisé (`mk_admin_theme`), menu repliable (`mk_side_collapsed`). Scripts : `admin.js`, `admin-ui.css`, `admin-editor.js`, `admin-media.js`, `admin-variants.js`, `admin-writer.js`.

---

## 8. Sécurité

### 8.1 En-têtes et CSP (`SecurityHeaders`)

- CSP activable (`SECURITY_CSP`, défaut oui) : `default-src 'self'` ; scripts `'self'` + **nonce par réponse** + `https://cdn.jsdelivr.net` ; `script-src-attr 'none'` (aucun gestionnaire d'événement inline) ; styles `'self' 'unsafe-inline'` + jsDelivr + Google Fonts ; images `'self' data: blob: https:` ; `connect-src 'self'` ; `frame-ancestors 'self'` ; `object-src 'none'` ; `form-action 'self'`.
- Toute balise `<script>` inline doit porter `@nonce` (directive Blade définie dans `AppServiceProvider`), sinon elle est bloquée. Voir les vues pour des exemples (`<script @nonce>`).
- Autres en-têtes : `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (caméra, micro, géolocalisation, paiement, USB interdits), `Cross-Origin-Opener-Policy: same-origin`, HSTS 1 an (HTTPS, `SECURITY_HSTS`), `Cache-Control: no-store, private` sur les pages privées.
- La limite connue : les styles inline restent autorisés (`'unsafe-inline'`), car les pages utilisent des attributs `style`.

### 8.2 Limitation de débit, validation, authentification

- Limites `throttle` sur tous les points d'entrée publics sensibles (tableau 3.1) ; verrous par identifiant sur les connexions (8 essais / 15 min).
- Validation par classes `FormRequest` ; prix, remises et frais **toujours recalculés côté serveur** ; quantités bornées (1–99, 50 lignes).
- Pages de commande, de paiement et de reçu servies par **URL signées** (`signed`) : le numéro de commande seul n'ouvre rien. Les preuves de paiement sont sur un disque privé et servies par une route authentifiée (`admin.payments.proof`).
- `TRUSTED_HOSTS` active `trustHosts` (protection contre l'injection de l'en-tête Host, notamment dans les liens de réinitialisation).

### 8.3 Chiffrement et données sensibles

- Réglages `secret` chiffrés avec `APP_KEY` : **changer `APP_KEY` rend illisibles** ces valeurs (`Setting::decrypt` renvoie alors une chaîne vide) et invalide les jetons de maintenance.
- Mots de passe hachés (cast `hashed`) ; `User` masque `password` et `remember_token` ; modèles protégés par `#[Fillable]`.
- Contenu riche nettoyé par liste blanche (`RichText`) ; liens des réglages filtrés (`Setting::link`) ; imports XLSX limités ; noms de fichiers assainis pour les ZIP.
- Visiteurs : aucune IP stockée ; les commandes ne montrent que ville + produit dans les « achats récents ».

### 8.4 Points d'attention

- Le téléphone n'est pas vérifié (pas de SMS/OTP) : la revendication de commande exige numéro + montant, mais la propriété d'un numéro n'est pas prouvée.
- `POST /popups/{popup}/event` est public : les compteurs de popups peuvent être faussés.
- L'inscription et le formulaire de codes promo distinguent « existe déjà » / « n'existe pas » (énumération possible, limitée par throttle).
- Politique de mot de passe par défaut faible (`password_min_length` = 4) : relever à 8+ en production (`app:production-check` le signale).
- Le dépôt GitHub a été noté **public** dans `reprise/` (qui contient des identifiants de test locaux) : vérifier sa visibilité.
- Cloudflare devant le site : l'IP vue par Laravel dépend de la configuration des proxys de confiance (non vérifiée ici) ; les limiteurs par IP en dépendent.

---

## 9. Déploiement en production

> Aucun identifiant ni mot de passe n'est consigné ici. Les accès (cPanel, SSH, base de données) sont détenus par l'équipe.

### 9.1 Environnement

- Hébergement mutualisé **cPanel** chez **Olazone** ; Cloudflare devant le site (DNS/proxy, cache).
- Chemin de l'application sur le serveur : `/home/hubmoxco/makerade` ; racine web : `/home/hubmoxco/makerade/public`.
- PHP en ligne de commande : **`/opt/alt/php84/usr/bin/php`** (le `php` du terminal cPanel peut pointer vers le PHP « web » : toujours utiliser le chemin complet).
- Le même compte cPanel héberge un autre site (Hubmox) : **ne jamais toucher à ses dossiers**.
- Fichiers de l'hébergeur à ne pas écraser : `public/.htaccess` (blocs générés par cPanel) et `public/.user.ini`. L'archive d'envoi ne doit pas les remplacer sans précaution.
- Extension PHP **GD** avec WebP (vérifiée sur le serveur) : médiathèque et fond des photos.
- Tâche cron cPanel : `schedule:run` toutes les minutes avec le PHP 8.4 (envois programmés `campaigns:dispatch` chaque minute, messages automatiques `automations:run` toutes les 10 minutes, rapports e-mail toutes les 5 minutes, purges quotidiennes, nettoyage des imports). **Sans ce cron, les messages programmés et automatiques ne partent pas.**

### 9.2 Méthode d'envoi retenue : archive zip

1. En local : tester (`php artisan test --compact` ciblé), formater (Pint), committer et pousser.
2. Construire une archive zip des fichiers modifiés (`git archive --format=zip -o <archive>.zip HEAD <fichiers>`, avec un nom unique ; jamais `.env`, `node_modules`, `storage` volatile ni `.git`) et l'envoyer avec le gestionnaire de fichiers cPanel dans `~/deploy-mk/`.
3. Sauvegarder les fichiers qui vont être remplacés (zip dans `~/deploy-mk/`), puis `unzip -oq ~/deploy-mk/<archive>.zip -d ~/makerade` (écrase les fichiers).
4. Exécuter **dans cet ordre** (avec `/opt/alt/php84/usr/bin/php artisan …`) :
   1. `optimize:clear` puis `config:cache` — **avant** `migrate`, pour que les migrations et le code lisent une configuration à jour ;
   2. `migrate --force` ;
   3. `route:cache`, `view:cache` ;
   4. `cache:clear` (vide notamment les réglages mis en cache `shop.settings` et le catalogue).
5. Si les dépendances Composer ont changé : `composer install --no-dev --optimize-autoloader` (Composer installé dans `~/bin/composer`, d'après `reprise/01`).
6. Vérifier `/opt/alt/php84/usr/bin/php artisan app:production-check` (échoue si `APP_DEBUG`, `APP_URL` non https, cookies non sécurisés…).
7. Contrôler dans un navigateur (accueil, panier, commande de test, admin).

**Pièges rencontrés avec le terminal cPanel** :
- Le terminal cPanel **perd les accents** : n'y taper que des commandes en ASCII. Pour des données accentuées (textes, noms de produits, modèles de messages…), envoyer un fichier PHP ou SQL (encodé en UTF-8) avec le gestionnaire de fichiers, puis l'exécuter (`php fichier.php` ou import SQL) et le supprimer ensuite.
- Un **`!` dans une commande entourée de guillemets doubles** déclenche l'expansion d'historique de bash (`event not found`) : utiliser des **guillemets simples**.

> `reprise/01` décrit aussi une ancienne méthode par `git pull` sur le serveur ; la méthode actuelle est l'archive zip. Les archives écrasent les fichiers : le clone Git du serveur n'est plus la référence, ne pas y lancer `git pull` sans avoir d'abord contrôlé `git status`.

### 9.3 Cloudflare et cache

- Les pages chargent `js/app.js?v=<filemtime>` (et tous les CSS/JS avec leur `filemtime`) : après un déploiement, le paramètre `v` change donc automatiquement, ce qui contourne le cache de Cloudflare pour `/js/app.js`. Si une ancienne version persiste, purger le cache Cloudflare.
- Images livrées dans `public/img/` : les modèles ajoutent `?v=filemtime`. Remplacer une image **sous le même nom** peut rester en cache (7 jours observés) : changer le nom du fichier ou purger Cloudflare.
- Le service worker (`public/sw.js`, version `mk-v5`) met des ressources en cache côté navigateur : en cas de changement de logique de cache, incrémenter `VERSION`.
- **Cache de l'accueil** : Cloudflare peut continuer à servir une ancienne version de la page d'accueil après un déploiement. Pour vérifier le vrai état du serveur, ajouter un paramètre de requête unique (ex. `/?t=123456`) ; purger le cache Cloudflare si besoin.
- `/sitemap.xml` est mis en cache 10 min (serveur) et `Cache-Control: public` ; `robots.txt` 1 h.
- Pour la ville et la région des visiteurs (5.10), Cloudflare doit transmettre les en-têtes de localisation.

### 9.4 Sauvegardes

**Toute opération sur les données (migration lourde, import de produits, purge, suppression en masse) doit être précédée d'une sauvegarde SQL** (export de la base depuis cPanel/phpMyAdmin ou `mysqldump`) conservée hors du serveur web. Les fichiers envoyés (`storage/app/public`) et les preuves de paiement (`storage/app`, disque privé) ne sont pas dans la base : les sauvegarder séparément.

### 9.5 Mise en production d'un nouveau domaine (rappel d'historique)

D'après `reprise/` : le domaine est ajouté au cPanel avec la racine `~/makerade/public`, certificat Let's Encrypt (apex + www), puis `APP_URL` en https et `php artisan optimize`. Variables de production attendues : `APP_ENV=production`, `APP_DEBUG=false`, `CATALOG_USE_DB=true`, `TRUSTED_HOSTS`, sessions sécurisées/chiffrées, `MAIL_*` réels, utilisateur MySQL dédié.

---

## 10. Conventions et recettes d'extension

### 10.1 Conventions du projet

Issues de `CLAUDE.md` (Laravel Boost) et de `reprise/03-logique-de-travail.md` :
- Respecter les conventions existantes : regarder un fichier voisin avant de créer ou modifier.
- **Pint** avant de terminer : `vendor\bin\pint --dirty --format agent`.
- **Tests ciblés** : `php artisan test --compact <fichier>` ; tests = PHPUnit, créés par `php artisan make:test --phpunit NomTest` (sans préfixe de dossier).
- Utiliser `php artisan make:…  --no-interaction` pour créer migrations, contrôleurs, modèles, requêtes, classes (`make:class`).
- Types de retour explicites et types de paramètres ; accolades obligatoires ; promotion de propriétés dans les constructeurs ; enums en `TitleCase` ; noms descriptifs ; PHPDoc plutôt que commentaires.
- Liens : `route('nom')` plutôt que des URL en dur.
- Modèles : attribut `#[Fillable]`, factories et seeders pour tout nouveau modèle ; tests avec les factories.
- Pas de nouvelle dépendance Composer/npm sans accord ; pas de nouveaux dossiers racine sans accord ; pas de fichiers de documentation sans demande.
- Aucune valeur métier en dur : tout paramétrable dans l'admin (`SettingsSchema`).
- Notifications et confirmations côté navigateur avec **SweetAlert2** (jamais `alert()`/`confirm()`).
- Mobile d'abord : vérifier le rendu à 375×812.
- Migrations portables SQLite/MySQL.

### 10.2 Recettes

**Ajouter un champ produit**
1. `php artisan make:migration add_xxx_to_products_table --table=products --no-interaction` (colonne nullable ou avec défaut).
2. Ajouter la colonne à `#[Fillable]` et, si besoin, à `casts()` de `Product`.
3. Règles dans `Http/Requests/ProductRequest.php` ; champ dans `resources/views/admin/products/form.blade.php` ; sauvegarde dans `Admin\ProductController` (contrôler s'il utilise `validated()`).
4. Si la boutique doit l'afficher : l'ajouter à `Product::toCatalogArray()` (ce qui l'expose à `Catalog` et au JS), puis à la vue (`pages/product.blade.php`, `components/product-card.blade.php`).
5. Import/export : colonnes de `ProductSpreadsheet` (entêtes, `validateProduct`, `apply`).
6. Ajouter/mettre à jour la factory (`ProductFactory`) et un test (`ProductManagementTest`). `Catalog::flush()` se déclenche tout seul à l'enregistrement.

**Ajouter un réglage** : voir 6.5.

**Ajouter un écran d'administration**
1. `php artisan make:controller Admin/XxxController --no-interaction` (et `make:request` si formulaire).
2. Routes dans `routes/web.php`, **dans le groupe** `auth` + `admin` + `password.fresh` ; ajouter `->middleware('admin:admin')` (groupe prévu) si réservé aux administrateurs.
3. Vues sous `resources/views/admin/xxx/` en étendant `admin.layouts.app` (voir `admin/coupons/index.blade.php` pour un CRUD modal).
4. Lien de menu : tableau `$groups` de `admin/layouts/app.blade.php` (n'oubliez pas le motif de route pour l'état actif).
5. Tests d'accès pour les trois rôles (voir `AdminAccessTest`, `UserAccessTest`).

**Ajouter un moyen de paiement**
1. Ajouter un cas à l'enum `App\PaymentMethod` avec `defaultLabel()`, `tone()` (et `isOnline()` si ce n'est pas le paiement à la livraison).
2. Les réglages `pay_<valeur>_*` et l'option dans `payment_methods` sont générés automatiquement par `SettingsSchema` à partir de `PaymentMethod::cases()`.
3. Icône : composant `components/payment-icon.blade.php`.
4. Vérifier `CheckoutRequest` (la valeur doit aussi figurer dans `payment_methods`) et les tests `PaymentMethodsSettingsTest`, `OrderPaymentProofTest`.
5. Aucune migration : `orders.payment_method` est un `string(30)`.

**Ajouter un statut de commande**
1. Ajouter le cas à `OrderStatus` avec `label()`, `tone()` ; décider si le statut est **facturable** (`billable()`) et s'il **retient le stock** (`holdsStock()`).
2. Aucune migration : `orders.status` est un `string(20)`.
3. Passer en revue : `OrderPlacement::changeStatus`, `SalesReport` (chiffre d'affaires), filtres d'`OrderController`, e-mails de statut (`mail_customer_status_statuses`), notifications push, `ChatBot`/`KnowledgeBase`, rapports PDF/Excel.
4. Compléter `OrderIntegrityTest` / `StockManagementTest`.

**Ajouter un test** : `php artisan make:test --phpunit NomDuTestTest --no-interaction` (feature par défaut ; `--unit` pour du pur PHP) ; utiliser les factories (`database/factories`), vérifier si elles ont des états ; lancer `php artisan test --compact --filter=…` après chaque modification.

---

## 11. Pièges connus, dette technique, évolutions

### 11.1 Pièges de développement

- `php` introuvable dans Git Bash ⇒ PowerShell.
- PowerShell 5.1 : ne pas réécrire un fichier avec `Get-Content -Raw` puis `Set-Content` (les accents sont abîmés).
- Sous Windows, `php artisan test --filter='A|B'` échoue (le `|` est interprété) : passer un fichier de test.
- Un changement de réglage ne se voit pas ? Cache `shop.settings` : passer par `Setting::putMany` ou `Cache::forget('shop.settings')`. En production : `cache:clear` après déploiement.
- Un produit modifié directement en base n'apparaît pas ? `Catalog::flush()` n'est déclenché que par les événements Eloquent (`saved`/`deleted`), pas par du SQL brut ; le cache dure aussi 10 minutes.
- **Catalogue vide = catalogue intégré** : `Catalog::fromDb` retourne `null` (donc les données de démonstration intégrées) si la requête renvoie 0 ligne ou échoue, et si `CATALOG_USE_DB` est faux. `Catalog::products()` ne charge que les produits **actifs** : si tous les produits sont désactivés, la requête renvoie un tableau vide et la boutique réaffiche les produits d'exemple intégrés. À garder en tête avant de désactiver massivement des produits.
- Une balise `<script>` inline sans `@nonce` est bloquée par la CSP ; un gestionnaire `onclick=""` aussi (`script-src-attr 'none'`).
- Les fichiers du dépôt sont en CRLF (avertissements Git sans conséquence).
- `Order::nextNumber()` calcule `max + 1` sans verrou : la collision est rattrapée par `OrderPlacement::place` (réessais). Ne pas contourner `place()`.
- `products.stock` est dérivé du stock des variantes quand il y en a : ne jamais l'éditer directement, passer par `Inventory`.
- Fuseau horaire : `config/app.php` fixe `'timezone' => 'UTC'` (ni variable d'environnement ni réglage) ; les dates affichées sont en UTC. `Africa/Abidjan` a le même décalage (UTC+0), donc pas d'écart visible, mais l'intention n'est pas explicite.
- `APP_LOCALE` vaut `en` par défaut dans `config/app.php` : si `.env` ne le surcharge pas, les messages de validation Laravel restent en anglais là où le projet n'en fournit pas.
- Le fichier `public/.htaccess` du serveur contient des blocs cPanel : ne pas le remplacer aveuglément.
- Un Excel d'import non confirmé reste 24 h dans `storage/app/imports`.
- Le fichier `storage/app/vapid.json` (clés push) doit être **conservé** : le supprimer invalide tous les abonnements push existants.
- Un changement de `APP_KEY` casse les réglages chiffrés, les visiteurs « récurrents » (clé hachée avec `APP_KEY`) et les accès de maintenance.

### 11.2 Écarts entre les notes `reprise/` et le code (vérifiés au 22/12/2026, complétés le 23/12/2026)

L'audit `reprise/08` indique « aucun point corrigé » ; le code montre que plusieurs l'ont été depuis :
- Annulation concurrente et double remise en stock : **corrigé** (`changeStatus` verrouille la commande et relit le statut).
- Coupon non restitué à l'annulation : **corrigé** (`used_count` décrémenté).
- Numéro de commande concurrent : **atténué** (réessais sur collision).
- Double soumission du checkout : **corrigé** (empreinte + verrou de cache).
- Injection de l'en-tête Host : **atténué** (`TRUSTED_HOSTS` supporté si renseigné).
- CSP avec `'unsafe-inline'` pour les scripts : **corrigé** (nonce) ; reste pour les styles.
- Upload d'images sans `mimes:` dans les réglages : **corrigé** (`jpg,jpeg,png,webp`).
- Roue : unicité `(popup_id, phone)` et verrou ajoutés, mais l'identité reste un téléphone/e-mail non vérifié.
- Relance de panier abandonné, notifications push et messages aux clients : **ajoutés le 23/12/2026** (5.17) ; `reprise/02` et `reprise/06` l'indiquaient encore comme manquant avant leur mise à jour. « Pas de pull request ouverte » est aussi périmé : les PR #1 à #9 sont fusionnées dans `main`.
- Les statistiques visiteurs « sans ville ni région » : la ville et la région sont désormais enregistrées depuis les en-têtes Cloudflare.

### 11.3 Dette technique restante (constatée dans le code ou `reprise/`)

1. **Vérification de téléphone** (SMS/OTP) absente (`reprise/06`).
2. **Pas de machine à états des commandes** : un statut peut revenir en arrière ; `delivered_at` n'est pas remis à zéro.
3. **E-mails/push dans la requête** (même si l'e-mail part après la réponse) : pas de file d'attente ; en cas de panne SMTP, seul le journal conserve la trace.
4. **Chiffres du tableau de bord** : règles de cumul réparties entre `ProductPromotions`, `Promotions`, `EventOffers`, `OrderPlacement`, `PromoController::coupon` ; pas d'arrondi monétaire systématique ; `SalesReport` agrège en PHP sur des collections complètes (risque de lenteur avec le volume).
5. **Catalogue embarqué** dans le JSON de chaque page (mis en cache 10 min côté serveur mais envoyé en entier au navigateur) : lourd sur mobile quand le catalogue grossit ; filtrage/tri en PHP sans pagination côté données.
6. **Recherche** sensible aux accents.
7. **Suite de tests lente** (≈ 8 min annoncées dans `reprise/06`) et sans test de concurrence (stock, coupon, numéro, double annulation).
8. **Pas de fichier de verrouillage npm** (`package-lock.json` absent) et bibliothèques via CDN : pas d'audit de dépendances front ; Vite/Tailwind présents mais inutilisés par les mises en page.
9. **Médiathèque** : pas de sous-dossiers ; limite d'envoi PHP (2 Mo par défaut sous Herd) pour les PDF.
10. **Fonctions manquantes** : e-mail de bienvenue des abonnés newsletter seuls (les clients inscrits ont la règle automatique « Bienvenue »), `og:image` par produit, avis clients, remboursements/avoirs, factures numérotées, multi-adresses, alerte de stock bas par e-mail ou push.
11. **Notifications push d'un administrateur déconnecté** : l'abonnement reste actif sur l'appareil.
12. **Charge du serveur mutualisé** partagé avec Hubmox à surveiller.
13. **Messages automatiques** : règles désactivées par défaut, à activer et relire en production ; dépendent du cron `schedule:run` ; envois dans la requête cron (pas de file d'attente).
14. **Contenus de production à compléter** (chiffres relevés en production, non vérifiables dans le code) : environ 604 produits inactifs, environ 250 produits sans format, anciens contenus des pages offres à reconstruire, réglage Cloudflare des en-têtes de localisation des visiteurs.
15. **Promotions, photos et livraison (24/12/2026)** : aucune promotion réelle n'a encore été essayée en ligne, ni l'affichage mobile de ses éléments ; les promotions ne s'appliquent pas aux commandes saisies à la main ; le traitement des photos se fait dans la requête (il allonge l'enregistrement d'un produit avec photo) et 675 photos restaient à traiter ; la modification des frais de livraison ne prévient pas le client.

### 11.4 Idées d'évolution

- Passerelle de paiement mobile (Orange/MTN/Wave/Moov) avec confirmation automatique, en remplacement de la preuve manuelle.
- File d'attente (`database`) et worker pour e-mails, push, rapports.
- Vérification OTP par SMS ; captcha (Turnstile) sur la commande ; annulation automatique des commandes non confirmées.
- Catalogue chargé à la demande (API JSON paginée) plutôt qu'embarqué.
- Journal d'audit des actions admin ; authentification à deux facteurs pour les administrateurs.
- Statuts de commande avec transitions contrôlées et horodatage par étape.

---

## 12. Annexes

### 12.1 Glossaire

| Terme | Sens |
|---|---|
| Client (`customers`) | Fiche d'acheteur, identifiée par son téléphone ; peut exister sans compte |
| Compte (`users`) | Identité de connexion (admin, gestionnaire, client) |
| Variante / option | Déclinaison d'un produit (taille, parfum…) avec prix et stock propres |
| Pack | Lot de produits vendu à prix unique via une page « offres » |
| Page offres / événement | Page thématique à durée limitée (`event_pages`) |
| Preuve de paiement | Déclaration de transfert Mobile Money (référence + capture) à valider par le gestionnaire |
| Promotion | Avantage automatique lié à la quantité achetée (lot, pourcentage, cadeau, livraison) |
| Proposition de fond | Photo détourée en attente de validation |
| Zone de livraison | Ville avec frais, seuil de gratuité et délai |
| Zone hors liste | Ville saisie absente des zones : frais « à confirmer », non inclus dans le total |
| Facturable | Commande comptée dans le chiffre d'affaires (Confirmée à Livrée) |
| Retient le stock | Commande non annulée : son stock est déjà décompté |
| Réglage | Valeur de la table `settings`, décrite par `SettingsSchema` |
| Nonce | Valeur aléatoire par réponse autorisant un script inline (CSP) |
| VAPID | Clés d'identification de l'envoi de notifications Web Push |
| Super administrateur | Compte propriétaire protégé (`is_super_admin`) |

### 12.2 Commandes artisan personnalisées (`app/Console/Commands`) et tâches planifiées

| Commande | Rôle |
|---|---|
| `app:production-check` | Vérifie les réglages sensibles (`APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` https, cookies sécurisés, sessions chiffrées, `TRUSTED_HOSTS`, mailer réel, lien `storage`, mot de passe ≥ 8) ; échoue si une vérification obligatoire échoue |
| `shop:super-admin {--email=} {--password=} {--name=}` | Crée ou protège le compte super administrateur |
| `demo:fill {--days=60} {--customers=36}` | Remplit la base de clients, commandes et avis de démonstration |
| `demo:clear` | Supprime ces données de démonstration |
| `products:gallery {--force}` | Crée des photos secondaires (fonds colorés) à partir de la photo principale |
| `coupons:prune` | Supprime les codes personnels expirés et jamais utilisés |
| `visits:prune` | Supprime les visites au-delà de la durée de conservation |
| `reports:send {--force}` | Envoie le rapport des ventes selon la fréquence réglée |
| `campaigns:dispatch` | Envoie les messages clients programmés dont l'heure est arrivée (chaque minute) |
| `automations:run` | Envoie les messages automatiques (panier abandonné, bienvenue, relances…) ; rien entre 21 h et 8 h (toutes les 10 minutes) |
| `site:export {--root=} {--out=dist}` | Exporte le site en pages HTML statiques |

**Planification** (`routes/console.php`) : nettoyage quotidien des aperçus d'import (`product-imports-cleanup`), purge quotidienne des conversations IA (`ai-conversations-retention`, selon `ai_retention_days`), `visits:prune` et `coupons:prune` quotidiens, `reports:send` toutes les 5 minutes, `campaigns:dispatch` chaque minute et `automations:run` toutes les 10 minutes (tous trois sans chevauchement) ; le cron `schedule:run` doit donc tourner chaque minute.

### 12.3 Tests par domaine (`tests/`)

| Domaine | Fichiers (`tests/Feature` sauf mention) |
|---|---|
| Commande et paiement | `CheckoutTest`, `OrderPlacementTest`, `OrderIntegrityTest`, `OrderDocumentsTest`, `OrderPaymentProofTest`, `PaymentMethodsSettingsTest`, `WhatsAppTest` |
| Stock | `StockManagementTest`, `StockManagementSwitchTest` (interrupteur global), `GroupedInventoryTest` |
| Catalogue et produits | `StorefrontCatalogTest`, `CatalogCacheTest`, `ProductManagementTest`, `ProductVariantsAndGalleryTest`, `ProductGalleryCommandTest`, `ProductSpreadsheetTest`, `PackOnlyProductTest`, `RealCatalogSeederTest`, `ShopPaginationTest`, `StorefrontBrandsMenuTest`, `MediaLibraryTest`, `ProductPhotoBackgroundTest` |
| Messages clients | `CampaignTest`, `AutomationTest` (envois, programmation, boîte de réception, règles automatiques, paniers abandonnés) |
| Promotions | `PromotionsTest`, `ProductPromotionTest`, `PopupWheelTest`, `CouponPruneTest`, `EventPageTest`, `PackOfferTest` |
| Livraison | `DeliveryZoneTest`, `OrderShippingFeeTest` |
| Comptes et droits | `AdminAccessTest`, `UserAccessTest`, `UserManagementTest`, `CustomerAccountTest`, `LoginFlowTest`, `PasswordPolicyTest`, `AdminProfileTest`, `AdminCustomerCreateTest` |
| Back-office | `AdminPagesTest`, `AdminReportsTest`, `AdminSearchAndFiltersTest`, `ReportMailTest`, `AutomaticEmailsTest` |
| Boutique et contenu | `HomeShowcaseTest`, `HeaderMenuTest`, `StorefrontEnhancementsTest`, `StorefrontSettingsTest`, `SitePagesSwitchTest`, `RichTextAndWriterTest`, `SeoTest`, `MaintenanceModeTest` |
| Assistant | `AssistantTest`, `ChatBotTest` |
| Visiteurs | `VisitorAnalyticsTest` |
| PWA | `PwaTest` |
| Sécurité et audit | `SecurityHardeningTest`, `AuditFixesTest` |
| Démo | `DemoDataTest` |
| Squelettes Laravel | `ExampleTest` (Feature), `tests/Unit/ExampleTest`, `tests/Unit/PhoneFormatTest` |

### 12.4 Fichiers de référence à connaître

| Besoin | Fichier |
|---|---|
| Ajouter/modifier un réglage | `app/Support/SettingsSchema.php` |
| Logique de commande | `app/Support/OrderPlacement.php` |
| Stock | `app/Support/Inventory.php` |
| Promotions | `app/Support/ProductPromotions.php` |
| Fond des photos | `app/Support/Media/ProductPhotoStudio.php` |
| Catalogue public | `app/Support/Catalog.php` |
| Pile de middlewares | `bootstrap/app.php` |
| Toutes les routes | `routes/web.php` |
| Planification | `routes/console.php` |
| Mise en page publique / admin | `resources/views/layouts/app.blade.php`, `resources/views/admin/layouts/app.blade.php` |
| Panier côté navigateur | `public/js/app.js` |
| Service worker | `public/sw.js` |
