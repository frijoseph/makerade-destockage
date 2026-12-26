# Commits (branche `feat/back-office`, tous poussés et fusionnés dans `main`)

Mis à jour le 24/12/2026 d'après `git log --oneline` (213 commits sur `feat/back-office`). Pull requests fusionnées dans `main` : #1 (fusion de `feat/back-office`, 199 commits), #2 (espace insécable avant la devise), #3 (bouton Activer/Désactiver de la roue), #4 (ligne de commande rapide WhatsApp), #5 (numéro WhatsApp unique et boutons mobiles), #6 (bulle des ventes récentes), #7 (documentation), #8 (fond des photos, promotions, frais de livraison), #9 (bon de livraison sur une ligne par produit).

| Commit | Date | Message |
| --- | --- | --- |
| `9651486` | 2026-12-24 | Bon de livraison et recu : une seule ligne par produit dans le tableau |
| `54b414d` | 2026-12-24 | Commandes : frais de livraison modifiables, bon de livraison sur une ligne |
| `580e00c` | 2026-12-23 | Promotions : prix de lot, produits offerts, remises et livraison offerte par quantite |
| `fc8b732` | 2026-12-23 | Admin : fond neutre des photos produit (detourage local, mode intact, validation avant/apres) |
| `392ee73` | 2026-12-23 | Documentation : messages clients et automatisations, roue, WhatsApp unique, livraison a confirmer, deploiement, reprise a jour |
| `fc57e40` | 2026-12-23 | Mobile : la bulle des ventes recentes se place au-dessus de la fleche de retour en haut |
| `6f7c921` | 2026-12-23 | Mobile : boutons flottants plus bas (18 px du bas, au-dessus du menu quand il existe) |
| `71cb3dc` | 2026-12-23 | Mobile : fleche de retour en haut en bas a gauche |
| `7d1b908` | 2026-12-23 | Numero WhatsApp unique et reglable pour tout le site, boutons flottants mobiles en colonne sans chevauchement |
| `dde4198` | 2026-12-23 | Ligne de commande rapide : WhatsApp par defaut (numero, texte, message et mode reglables) |
| `b1e2f43` | 2026-12-23 | Roue et popups : bouton Activer/Desactiver dans la liste |
| `8c37b6b` | 2026-12-23 | Corrige l'espace insecable casse avant la devise (0 FCFA affiche 0A FCFA) |
| `0355e07` | 2026-12-23 | Relances : paniers de visiteurs sans compte, page des paniers abandonnes, modeles de messages promo |
| `fdf7615` | 2026-12-23 | Messages automatiques : panier abandonne, relances commande, bienvenue, inactifs, anniversaire |
| `c673677` | 2026-12-23 | Envois aux clients : messages groupes ou individuels (e-mail, espace client, push), programmation |
| `fc80bdb` | 2026-12-23 | Livraison hors zone : mention « non incluse, montant confirme par la boutique », champs date et fichier stylises |
| `4dce42c` | 2026-12-22 | Roue : les secteurs dont le code est expire ou epuise ne sont plus tires |
| `c19bf1f` | 2026-12-22 | Codes promo sans double reduction, bannière image seule dans le diaporama |
| `993e72a` | 2026-12-22 | Promos de fin d'annee : image et titre mene a la fiche produit, defilement plus lent |
| `0978b65` | 2026-12-22 | Livraison offerte : mentions affichables ou masquables depuis les reglages |
| `556f91f` | 2026-12-22 | Inventaires groupes reserves, protection du compte principal |
| `170002c` | 2026-12-22 | Stock : interrupteur global de gestion de stock, documentation technique |
| `d1b1f83` | 2026-12-22 | Visiteurs : ville et région enregistrées en silence depuis l'hébergeur, cartes dans les statistiques |
| `851391a` | 2026-12-22 | Accueil : le bouton du test de propreté et les liens par défaut mènent à de vraies catégories |
| `89cca2e` | 2026-12-22 | Page de maintenance : mode activable, textes et mot de passe d'accès réglables |
| `f933f7c` | 2026-12-22 | Panier : zone hors liste, livraison « À confirmer » par l'équipe et non incluse dans le total |
| `ae75aa3` | 2026-12-22 | Panier : texte explicatif quand la zone de livraison n'est pas choisie, champ « Votre quartier » |
| `3697096` | 2026-12-22 | Retire la mention « Retours faciles sous 30 jours » partout et la colonne Boutique du pied de page |
| `111c84e` | 2026-12-22 | Panier : livraison « À choisir » tant que la zone n'est pas choisie, ville non pré-remplie |
| `223134d` | 2026-12-22 | Panier : confirmation SweetAlert avant de retirer un produit |
| `e16736c` | 2026-12-22 | Menu mobile : miniatures des catégories (image ou pastille de couleur) et icône pour Boutique |
| `410c51a` | 2026-12-22 | Menu mobile : entrée « Boutique » en tête des catégories, qui affiche tous les produits |
| `7e3dbec` | 2026-12-22 | Fiches produit : titre et description Google propres à chaque produit, sans mention des retours ; page Nos sites pour sites physiques |
| `4e0b911` | 2026-12-18 | Pages offres : sélecteur de produits (recherche, quantité +/−) à la place de la saisie d'adresses, options avancées repliées |
| `4d8d5c5` | 2026-12-18 | En-tête admin : profil en haut à droite, titre sur une ligne, recherche et filtres alignés |
| `cecdebc` | 2026-12-18 | Super admin protégé (mot de passe provisoire à changer), envoi des accès par e-mail (lien ou identifiants), validité des liens réglable |
| `a8d31fa` | 2026-12-18 | Chat : connaissances élargies (blog, marques, packs, pages), miniatures d'articles, commande depuis les fiches, historique en session, plus d'annulation |
| `8373fa5` | 2026-12-18 | Pagination intelligente (boutique, blog) : taille de page et tri au choix, réglages paramétrables |
| `ffa2c10` | 2026-12-18 | Menu : Accueil et Tous les produits ; bloc offres d'accueil centré, complété par les produits, défilable |
| `7723d81` | 2026-12-18 | Service worker sur un périmètre à part (/mk-push/) : il ne contrôle plus les pages, la connexion et les messages fonctionnent ; notifications conservées |
| `9d6ed3f` | 2026-12-18 | Service worker : sans gestionnaire fetch (la connexion revenait vide dans Chrome), réservé aux notifications |
| `c194946` | 2026-12-18 | Service worker : les navigations de formulaire, connexion, compte et admin passent directement au réseau |
| `9c4e274` | 2026-12-18 | Retour sur .htaccess (modifié par cPanel sur le serveur) ; l'adresse versionnée du service worker suffit |
| `723eeb1` | 2026-12-18 | Service worker : adresse versionnée et jamais mis en cache (le CDN servait l'ancienne version) |
| `7da3d1f` | 2026-12-18 | Service worker : plus de préchargement de navigation (connexion qui revenait vide) ; test du parcours de connexion |
| `ff6a457` | 2026-12-18 | Compteur de preuves à vérifier, produits réservés aux packs, complexité des mots de passe, textes éditables des pages, mémoire des tests |
| `8dfdff1` | 2026-12-18 | Menu catégories défilable ; pages du site activables et liens masqués si la page est retirée |
| `c289ccc` | 2026-12-18 | Mails et push en arrière-plan, purge des codes personnels, règle code/offre, cache catalogue, bloc offres d'accueil, CSP à nonce |
| `588caa7` | 2026-12-18 | Paiement : le client est prévenu des décisions ; boutons renommables ; image de pack cliquable |
| `9099fa1` | 2026-12-18 | Page événement : bandeau d'accueil compact et pastille de remise mise en valeur |
| `8a614ea` | 2026-12-18 | Alerte du gestionnaire à l'arrivée d'une preuve de paiement |
| `56db045` | 2026-12-18 | Paiement par transfert : preuve de paiement, validation partielle ou totale, suivi par téléphone ou numéro |
| `ef38dfa` | 2026-12-18 | Packs vendus en lot indivisible, durcissement de production, panier sans articles fantômes |
| `e55f0ae` | 2026-12-18 | Commandes : annulation sûre, numéro de commande atomique, double soumission évitée |
| `c943a94` | 2026-12-18 | Statistiques visiteurs, audit et durcissement de la roue et des codes promo |
| `7dc314a` | 2026-12-18 | Événement et roue : bandeau moderne avec compte à rebours, bouton roue discret, vitrine compacte |
| `f94e8e2` | 2026-12-17 | Accueil : vitrine animée, ajout rapide, squelettes, compte et panier en haut sur mobile |
| `c02e188` | 2026-12-17 | Reprise : benchmark Jumia CI et points d'amélioration |
| `e158028` | 2026-12-17 | Reprise : liste des points à faire après le bilan du 17/12 |
| `893099c` | 2026-12-17 | Reprise : bouton événement en éclat rouge |
| `c95b490` | 2026-12-17 | Menu : bouton événement en éclat rouge fin et moderne |
| `77be826` | 2026-12-17 | Redirection du domaine nu vers www |
| `036af4c` | 2026-12-17 | Images : version dans l'URL (cache Cloudflare) |
| `5bf4018` | 2026-12-17 | Accueil mobile : slides 40 % moins hautes, sans chevauchement |
| `dc61f97` | 2026-12-17 | Accueil mobile : slides avec le même visuel que sur ordinateur |
| `4e8655c` | 2026-12-17 | Accueil mobile : slides encore moins hautes |
| `dc75a53` | 2026-12-17 | Accueil mobile : slides moins hautes |
| `edc9a92` | 2026-12-16 | Accueil : slides mobile identiques à la version web |
| `d71deda` | 2026-12-16 | Boutique : menu événement en étoile bordeaux clignotante, page événement animée, tiroir mobile simplifié |
| `bf92bdc` | 2026-12-16 | Produits : photos secondaires de présentation (products:gallery) |
| `c06ee27` | 2026-12-16 | Démonstration : commandes de démo (demo:fill / demo:clear) et section Avis clients paramétrable |
| `b6bbd37` | 2026-12-16 | Boutique : pages offres événementielles configurables, notifications de confiance, bandeau animé, slides planifiables, menu simplifié, seconde photo au survol |
| `ead1c57` | 2026-12-16 | Boutique : le panier ne s'ouvre plus automatiquement après un ajout |
| `f7ecf5d` | 2026-12-16 | Admin : export Excel de la comparaison de périodes |
| `c20296c` | 2026-12-16 | Admin : export PDF du rapport de comparaison |
| `dc6c2cf` | 2026-12-16 | Accueil : lien « Offres spéciales » jamais coupé, petits textes modifiables depuis l'admin |
| `5c4068f` | 2026-12-16 | Admin : comparaison de deux périodes, ajout de client, saisie de commande depuis les clients |
| `dbaad06` | 2026-12-16 | Admin : envoi automatique du rapport par e-mail (fréquence, heure, destinataires, Excel joint, envoi manuel) |
| `45408ee` | 2026-12-16 | Admin : export Excel du rapport (9 feuilles, montants numériques) |
| `fe569cc` | 2026-12-16 | Rapport PDF : graphique des ventes, périodes sans vente affichées à zéro |
| `9b89254` | 2026-12-16 | Admin : export PDF du rapport (version A4 imprimable) |
| `6069c7f` | 2026-12-16 | Admin : rapports par date et période, analyse intelligente, ventes du jour, commandes en attente par défaut |
| `39f7037` | 2026-12-16 | Accueil : fin du tremblement (hystérésis de l'en-tête rétréci, pas d'ancre de défilement) |
| `f5ab27e` | 2026-12-16 | Accueil : bannière Fraîcheur avec vraies marques, séparateur de milliers par défaut en espace |
| `dcf2915` | 2026-12-16 | Accueil : slides et bannières avec humains et vraies marques, barre d'annonces animée |
| `b4e4508` | 2026-12-16 | Accueil : slides et bannières avec les vraies photos produits |
| `ca948e8` | 2026-12-15 | Devise par défaut en FCFA (symbole après, 0 décimale, XOF) |
| `b93776c` | 2026-12-15 | Livraison : seuil offert (25 000) et frais (1 500) par défaut en FCFA |
| `a02e8c0` | 2026-12-15 | Catalogue réel : 45 produits Facebook (prix FCFA, photos) et vraies marques |
| `f5df81d` | 2026-12-15 | Newsletter mobile : saisie du téléphone en 16 px |
| `b7f5d3e` | 2026-12-15 | Accueil mobile : numéro de la ligne Commande par appel bien formaté (réglage saisi avec espaces) |
| `92e5cd4` | 2026-12-15 | Marques et catégories mobile : marques sur 2 colonnes, titre de catégorie, filtre actif visible |
| `0e00905` | 2026-12-15 | Suivi de commande mobile : étapes à la verticale sans débordement |
| `b913db6` | 2026-12-15 | Boutique et recherche mobile : filtres et quantités 44 px, suggestions 48 px, recherche conservée dans le champ, accord du compteur |
| `337ba2d` | 2026-12-15 | Fiche produit mobile : barre d'achat fixe visible dès l'ouverture, quantité 44 px |
| `df3299c` | 2026-12-15 | Paiement : moyens paramétrables (nom, numéro marchand, instructions), numéro affiché au choix, capture envoyée sur WhatsApp |
| `bcbb6ca` | 2026-12-15 | Panier : contrôle du stock avant confirmation, erreur de commande visible, barre fixe corrigée, Retirer contrasté |
| `e4a2697` | 2026-12-15 | Compte mobile : déconnexion en bas de page, lien mot de passe oublié 44 px, /account/login redirigé, intended admin ignoré |
| `59f314e` | 2026-12-15 | Contact mobile : champs 16 px, liens 44 px, focus sur le premier champ invalide |
| `985c611` | 2026-12-15 | Blog et Nos sites : Lire la suite à 44 px, images de sites non rognées |
| `ae50f84` | 2026-12-15 | Admin : dimensions des images (commande, produit, pages, popups, marques, catégories, médiathèque) |
| `a4afb15` | 2026-12-15 | Admin : réglages mobile (interrupteurs 44 px, dimensions des aperçus d'images) |
| `47a6f67` | 2026-12-15 | Admin : connexion mobile (afficher le mot de passe, pas de focus auto, cibles tactiles 44 px) |
| `863a0eb` | 2026-12-15 | Assistant : plus de « •••• » dans la commande, popup jamais sur le chat, bouton Commander dès l'ouverture |
| `432b577` | 2026-12-15 | Assistant : commande guidée (confirmation qui ne se bloque plus, « Autre ville ») |
| `1f26ec9` | 2026-12-15 | Assistant : autorisation du micro au clic sans message d'erreur, fenêtre mobile réduite |
| `adda2f3` | 2026-12-15 | Bons plans : une ligne alignée, défilement manuel ou automatique aller-retour (réglable) |
| `d14da7b` | 2026-12-15 | Mobile : notification de commande, popup newsletter compactés, bons plans en grille fixe |
| `57f7378` | 2026-12-15 | Reprise : déploiement des slides mobile/tablette |
| `1f06b31` | 2026-12-15 | Reprise : commits récents |
| `2da5fa7` | 2026-12-15 | Reprise : slides mobile/tablette, cartes alignées |
| `719844c` | 2026-12-15 | Accueil mobile/tablette : slides texte sur image, balise h2 corrigée, cartes alignées, 4 produits par ligne |
| `1967326` | 2026-12-15 | Accueil mobile : texte sur l'image, débordement du diaporama corrigé, caractères accentués réparés |
| `4ad59d8` | 2026-12-15 | Accueil : slides animées (texte rejoué, étiquette, prix, fond coloré, transitions) paramétrables |
| `be6853f` | 2026-12-15 | Accueil : ventes flash en carrousel, rangées Top ventes, bloc thématique, commande par appel, recommandé |
| `13f3667` | 2026-12-14 | Cartes produit : l'image remplit le cadre (marges intérieures réduites) |
| `0f55bb0` | 2026-12-14 | Reprise : audit mobile des pages admin |
| `5acae98` | 2026-12-14 | Admin mobile : tableaux en cartes, champs 16px, cibles 44px, sans débordement, réglages repliables |
| `34b1667` | 2026-12-14 | Reprise : page Clients admin mobile |
| `5c038f9` | 2026-12-14 | Clients admin mobile : cartes, filtres repliables, cibles 44px |
| `75911ee` | 2026-12-14 | Reprise : page Produits admin mobile |
| `e9b009a` | 2026-12-14 | Produits admin mobile : cartes, filtres repliables, menu Plus, cibles 44px |
| `8eb7ed1` | 2026-12-14 | Reprise : page Commandes admin mobile |
| `897daa7` | 2026-12-14 | Commandes admin mobile : cartes, filtres repliables, en-tête compact, cibles 44px |
| `bc0ab9c` | 2026-12-14 | Reprise : mots de passe, connexion client, tableau de bord admin mobile |
| `8e39cb1` | 2026-12-14 | Mots de passe dès 4 caractères (paramétrable), bouton de connexion client replacé, tableau de bord admin mobile |
| `fd6bc0e` | 2026-12-14 | Reprise : audit mobile de l'espace client |
| `c29b3ae` | 2026-12-14 | Espace client mobile : champs à 16px, liens de commande 44px, autocomplétion du profil |
| `fa9fe05` | 2026-12-14 | Reprise : audit mobile de la confirmation de commande |
| `f92d826` | 2026-12-14 | Confirmation de commande mobile : cartes en premier, suivi visible, téléphone 44px, pied de page allégé |
| `9591592` | 2026-12-14 | Reprise : audit mobile de la page compte |
| `1dfb053` | 2026-12-14 | Compte mobile : champs à 16px, zones tactiles 44px, bouton flottant masqué, pied de page allégé |
| `0b4578b` | 2026-12-14 | Reprise : correction d'une phrase dupliquée |
| `3ff1436` | 2026-12-14 | Reprise : audit mobile du formulaire de commande |
| `9593064` | 2026-12-14 | Commande mobile : plus de débordement horizontal, champs à 16px, barre Confirmer la commande avec total |
| `2d9c6c5` | 2026-12-14 | Reprise : audit mobile du panier |
| `aa59796` | 2026-12-14 | Panier mobile : barre de paiement fixe, zones tactiles 44px, bouton flottant masqué, pied de page allégé |
| `b253a2a` | 2026-12-14 | Reprise : audit mobile de la fiche produit |
| `c279758` | 2026-12-14 | Fiche produit mobile : en-tête compact, fil d'Ariane complet et tactile, barre d'achat dégagée du chat |
| `e418f30` | 2026-12-14 | Reprise : audit mobile de l'accueil et corrections |
| `7de3bcd` | 2026-12-14 | Accueil mobile : un seul h1, zones tactiles 44px, textes lisibles, images dimensionnées, bouton retour en haut rangé |
| `df6ee93` | 2026-12-14 | Reprise : mobile fluide, SEO, réseaux sociaux et page Nos sites |
| `4506563` | 2026-12-14 | Mobile : chat par défaut, animations fluides, SEO complet, réseaux sociaux, lien Contact et page Nos sites |
| `4eb2198` | 2026-12-14 | Reprise : PWA, notifications push, mobile et déploiement à jour |
| `b2c8961` | 2026-12-14 | PWA installable, notifications push de commande, roue/popups/chat adaptés au mobile et animés |
| `b0a2ebf` | 2026-12-14 | Reprise : déploiement de test sur cPanel (makerade.hubmox.com) et suite à donner |
| `63a6188` | 2026-12-14 | Assistant vendeur : commande guidée, voix, promos/catalogue, WhatsApp et messageries e-mail prêtes à l'emploi |
| `4c5bcf8` | 2026-11-24 | Éditeur de texte riche et rédaction automatique unique des descriptions et articles |
| `2fb5fd9` | 2026-11-23 | Panier : formulaire de livraison dans la grande colonne |
| `0d9aad5` | 2026-11-23 | Retrait du texte de crédits photos du pied de page |
| `2485a54` | 2026-11-23 | Audit de sécurité : déconnexion des comptes désactivés, fiches clients protégées, noms de fichiers sûrs |
| `c3fe400` | 2026-11-23 | Gestion des utilisateurs en admin, redirection des admins depuis /account |
| `4aa74aa` | 2026-11-23 | Médiathèque : dossiers, compression des images et sélecteur dans les fiches produit |
| `eb7859a` | 2026-11-23 | E-mails automatiques, réglages SMTP dans l'admin et sous-menus de l'en-tête |
| `f645b5d` | 2026-11-23 | Ajout du dossier de reprise du projet |
| `ea8d392` | 2026-11-22 | Admin : page Mon profil, menu profil/déconnexion et en-tête opaque |
| `817bee7` | 2026-11-22 | Bandeau newsletter : le champ téléphone n'est plus écrasé par le bouton |
| `7a806dd` | 2026-11-22 | Confirmation de commande repensée pour mobile et commande sans compte mise en avant |
| `627c515` | 2026-11-22 | Assistant : la fenêtre passe au-dessus de l'en-tête figé |
| `6d6e62f` | 2026-11-22 | Menu admin repliable, profil dans l'en-tête et assistant en robot intégré sans API |
| `8928d8e` | 2026-11-22 | Téléphone prioritaire, variantes, import Excel, assistant IA et durcissement sécurité |
| `426c063` | 2026-11-21 | Espace client, promotions, administration enrichie et paramétrage complet |
| `3804155` | 2026-11-21 | Back-office Laravel/MySQL et commandes depuis la boutique |
| `f1a91d3` | 2026-11-16 | Export statique (GitHub Pages) et liens relatifs à la base du site |
| `d418a51` | 2026-11-16 | Makerade Destockage : site Laravel e-commerce (entretien et bien-être) |

Les messages de commit se terminent par une ligne `Co-Authored-By: Claude … <noreply@anthropic.com>` au nom du modèle utilisé.
