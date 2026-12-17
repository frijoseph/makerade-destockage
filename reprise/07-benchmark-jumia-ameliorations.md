# Benchmark Jumia CI et améliorations pour Makerade (17/12/2026)

Méthode : jumia.ci observé dans le navigateur (PC puis mobile 375×812), avec inspection du DOM et du CSS. Fiche produit, panier et tunnel de commande de Jumia non analysés (accueil uniquement). Makerade comparé d'après le code (`public/css`, `public/js`, `resources/views`), sans nouvelle capture du site en ligne.

## 1. Ce que fait Jumia

### En-tête
- **PC :** 3 étages. Bandeau promo cliquable en image tout en haut, ligne de services (Vendez sur Jumia, Jforce, Delivery), puis logo + grande barre de recherche orange + compte / aide / panier. Barre de catégories en dessous. L'en-tête est `position: sticky`, 72 px de haut, sans ombre au repos.
- **Mobile :** burger, logo, compte, panier, puis la recherche en pleine largeur, toujours visible. La ligne « Commande par appel : 25 20 00 61 61 » reste affichée.
- La recherche est le premier élément de l'écran : « Cherchez un produit, une marque ou une catégorie ».

### Comment les promotions apparaissent
- **Carrousel principal** : bannières images pleine largeur (un seul message, un prix d'appel « à partir de 500 F », un badge « Livraison gratuite »), points de pagination animés (le point actif s'étire en pilule), défilement automatique.
- **Rangée de pastilles** « Cap sur les fêtes » : grandes tuiles carrées avec icône + libellé, défilement horizontal, flèches sur PC.
- **Ventes Flash** : bloc rouge sombre qui tranche avec le reste, **compte à rebours** (03 h : 21 m : 27 s) dans une pastille, lien « Voir plus », cartes avec **stock restant** (« 71 articles en stock »), prix en gras, ancien prix barré et **badge de remise vert** (-63 %).
- **Bandeau livraison gratuite** avec minimum de commande affiché (7 500 F) et mention « paiement cash à la livraison ».
- **Blocs « Top vente »** par univers (mode homme, femme, enfants, électroménager, beauté, supermarché, électronique) : une section par catégorie, avec fond coloré léger et bouton « Voir plus ».
- **Personnalisation** : « Vous avez vu ces produits », « Inspiré de vos visites », « Recommandé pour vous ».
- **Thème saisonnier** (Noël) appliqué partout : bandeau, tuiles, guirlandes, couleurs vertes et rouges.
- **Popup d'accueil** : code promo de 15 % sur la première commande pour télécharger l'appli, avec formulaire de newsletter.

### Techniques d'animation et de rendu
- **Pas de bibliothèque de carrousel** (ni Swiper, ni Slick, ni jQuery) : défilement natif en CSS (`overflow-x: auto` sur 34 conteneurs, `scroll-snap`) plus un peu de JS.
- Animations sobres : transitions `opacity 0.5s`, quelques `@keyframes` (apparition / disparition douce, déploiement du bouton « ajouter au panier », spinner). Rien de lourd, tout est rapide.
- **Images lazy-loadées avec un fond gris et une étoile** (squelette) pendant le chargement : la mise en page ne saute pas.
- Un bouton **« + »** rond sur chaque carte ajoute au panier sans quitter la page, puis s'étend (`atc-expand`).
- Bouton rond « retour en haut » discret en bas à droite.
- Icônes en SVG (plus de 1 000 sur la page), police Ubuntu, coins très arrondis (24 px sur les boutons).
- Mesure et marketing : Google Tag Manager, Google Ads, MoEngage (notifications et relances).

### Ce qui attire l'acheteur et simplifie
- Un seul message par bandeau, un chiffre fort (-70 %, 500 F).
- Réassurance répétée : livraison gratuite, paiement à la livraison, boutiques officielles, « Prix usine », numéro d'appel visible.
- Urgence réelle : compte à rebours + stock limité.
- Preuve sociale : note en étoiles et nombre d'avis sur chaque carte.
- Navigation par catégories en barre horizontale, accessible partout.

## 2. Points à améliorer sur Makerade

Priorité : **A** = fort impact sur les ventes, **B** = confort et modernité, **C** = finition.

### En-tête et navigation
- [ ] **A** Barre de recherche en pleine largeur et toujours visible sur mobile (vérifier l'état actuel), avec suggestions et recherche de produits pendant la frappe.
- [ ] **A** Numéro « Commande par appel / WhatsApp » toujours visible dans l'en-tête mobile.
- [ ] **B** En-tête qui se réduit et reste collé au défilement (déjà partiellement fait : valider qu'il ne tremble plus, voir le commit « fin du tremblement »).
- [ ] **B** Barre de catégories horizontale défilante sur mobile, sous la recherche.
- [ ] **C** Ombre de l'en-tête uniquement après le début du défilement.

### Promotions
- [ ] **A** Bloc **Ventes Flash** sur l'accueil : fond contrasté, compte à rebours en pastille, stock restant (« 12 en stock »), badge de remise vert, lien « Voir plus ». Les pages événement existent déjà : y relier ce bloc.
- [ ] **A** Barre de réassurance sous le carrousel : livraison offerte dès X FCFA, paiement à la livraison, support WhatsApp, produits d'origine (valeurs prises dans les réglages).
- [ ] **A** Sections « Top vente » par catégorie sur l'accueil (une rangée défilante par univers).
- [ ] **B** Sections personnalisées : « Vus récemment » et « Recommandé pour vous » (cookie ou stockage local).
- [ ] **B** Thème saisonnier activable depuis l'admin (couleurs, guirlandes, bandeau).
- [ ] **B** Popup d'accueil avec code promo sur la première commande, déclenché après délai ou intention de sortie, une seule fois.
- [ ] **C** Un seul message et un chiffre fort par slide ; vérifier la lisibilité sur mobile.

### Animations et fluidité
- [ ] **A** Images avec **squelette de chargement** (fond gris + logo) et dimensions `width`/`height` pour éviter les sauts de page. Aucun squelette dans le code actuel.
- [ ] **A** Images responsives : `srcset` et `sizes` (aucun `srcset` actuellement) et format WebP depuis la médiathèque.
- [ ] **A** Bouton **« + »** sur chaque carte produit pour ajouter au panier d'un tap, sans ouvrir la fiche.
- [ ] **B** Carrousels de produits en `scroll-snap` natif (12 usages de scroll-snap dans le CSS : généraliser), flèches sur PC uniquement.
- [ ] **B** Points de pagination en pilule animée sur les slides.
- [ ] **B** `IntersectionObserver` pour les apparitions au défilement (déjà utilisé dans le JS : vérifier qu'il ne ralentit pas le mobile).
- [ ] **B** Respecter `prefers-reduced-motion` sur toutes les animations.
- [ ] **C** Bouton « retour en haut » discret ; regrouper les boutons flottants (roue, panier, chat, retour en haut), point déjà noté dans `02-reste.md`.

### Confiance et conversion
- [ ] **A** Note en étoiles et nombre d'avis sur les cartes et fiches produit (aujourd'hui section « Avis clients » paramétrable, mais pas d'avis réels par produit).
- [ ] **A** Page de livraison et de retour claire, liée depuis le pied de page et le panier.
- [ ] **B** Relance de panier abandonné (WhatsApp ou e-mail) : déjà dans les fonctions manquantes.
- [ ] **B** Aperçu WhatsApp du lien produit (`og:image`).
- [ ] **B** Garder le panier en place si l'ajout se fait depuis une carte : mini-notification avec lien « Voir le panier » (déjà fait).

### Performance et technique
- [ ] **A** Mesurer avec Lighthouse sur mobile (accueil, boutique, fiche produit) avant et après : score de performance, LCP, CLS.
- [ ] **B** 12 fichiers CSS et 15 fichiers JS à regrouper, minifier et charger en différé (`defer`).
- [ ] **B** Service worker pour le cache hors ligne des pages vues (la PWA existe déjà, vérifier le cache).
- [ ] **C** Ajouter un suivi (Google Tag Manager ou équivalent) pour mesurer clics et conversions.

## 3. À vérifier avant de développer
- Faire des captures de Makerade en production sur PC et mobile pour chaque point ci-dessus, afin de ne pas refaire ce qui existe déjà (barre de réassurance, recherche mobile, compte à rebours des pages événement).
- Analyser aussi la fiche produit, le panier et le tunnel de commande de Jumia (non vus ici).
- Respecter le principe du projet : tout nouveau bloc doit être paramétrable dans l'admin, rien en dur dans le code.
