<?php

namespace App\Support;

use App\OrderStatus;
use App\PaymentMethod;
use App\Support\Mail\MailSettings;
use App\Support\Mail\ReportMailer;

/**
 * Every shop setting editable from the admin: group, field type, label and default value.
 * The settings screen is generated from this schema and Setting::get() falls back to these defaults.
 *
 * Field types: text, textarea, markdown, email, url, tel, number, select, boolean, color, image, datetime,
 * checkboxes (list of values) and list (repeatable rows described by "fields").
 */
class SettingsSchema
{
    /**
     * Icons available in the storefront icon component, for perks and reassurance blocks.
     *
     * @var array<string, string>
     */
    public const ICONS = [
        'truck' => 'Camion', 'shieldcheck' => 'Bouclier validé', 'shield' => 'Cadenas', 'leaf' => 'Feuille',
        'grid' => 'Grille', 'refresh' => 'Retour', 'return' => 'Horloge retour', 'chat' => 'Discussion',
        'headset' => 'Casque', 'award' => 'Médaille', 'tag' => 'Étiquette', 'package' => 'Colis',
        'heart' => 'Cœur', 'smile' => 'Étoile', 'clock' => 'Horloge', 'dollar' => 'Dollar', 'phone' => 'Téléphone',
        'spray' => 'Spray', 'pump' => 'Flacon pompe', 'utensils' => 'Couverts', 'dispenser' => 'Distributeur', 'box' => 'Boîte', 'bowl' => 'Bol',
    ];

    /**
     * @return array<string, array{label: string, icon: string, fields: array<string, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        $icons = self::ICONS;

        return [
            'shop' => [
                'label' => 'Boutique',
                'icon' => 'home',
                'fields' => [
                    'shop_name' => ['type' => 'text', 'label' => 'Nom de la boutique', 'default' => 'Makerade Destockage', 'rules' => ['required', 'max:120']],
                    'shop_tagline' => ['type' => 'textarea', 'label' => 'Présentation courte (pied de page)', 'default' => 'Produits d’entretien et de bien-être pour une maison saine et une vie sereine.'],
                    'meta_description' => ['type' => 'textarea', 'label' => 'Description pour les moteurs de recherche', 'default' => '{shop_name} — le déstockage au meilleur prix : tous vos produits du quotidien à prix cassés. Livraison rapide et paiement à la livraison.'],
                    'logo' => ['type' => 'image', 'label' => 'Logo', 'default' => 'img/logo.png'],
                    'favicon' => ['type' => 'image', 'label' => 'Icône d’onglet (favicon)', 'default' => 'img/favicon.png'],
                    'theme_color' => ['type' => 'color', 'label' => 'Couleur principale', 'help' => 'Appliquée aux boutons, liens, notifications (messages), assistant et à la barre du navigateur mobile.', 'default' => '#0f6a26', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                    'motion_always' => ['type' => 'boolean', 'label' => 'Animations sur tous les téléphones', 'help' => 'Garde les animations même quand le téléphone est en économie d’énergie ou « réduire les animations » (Android les coupe souvent sans que l’utilisateur le sache). Décochez pour respecter ce réglage à la lettre.', 'default' => true],
                    'delivery_zone' => ['type' => 'text', 'label' => 'Zone de livraison (en-tête)', 'default' => 'Côte d’Ivoire'],
                    'default_country' => ['type' => 'select', 'label' => 'Pays par défaut des numéros de téléphone', 'help' => 'Indicatif proposé d’office dans tous les formulaires.', 'default' => 'CI', 'options' => collect(Phone::countries())->mapWithKeys(fn (array $country, string $iso): array => [$iso => $country['flag'].' '.$country['name'].' (+'.$country['dial'].')'])->all()],
                    'language_label' => ['type' => 'text', 'label' => 'Langue affichée (pied de page)', 'default' => 'Français'],
                    'search_placeholder' => ['type' => 'text', 'label' => 'Texte du champ de recherche', 'default' => 'Rechercher un produit d’entretien, de bien-être...'],
                    'order_prefix' => ['type' => 'text', 'label' => 'Préfixe des numéros de commande', 'help' => 'Ex. MK → MK-2026-00042.', 'default' => 'MK', 'rules' => ['required', 'alpha_num', 'max:6']],
                    'sku_prefix' => ['type' => 'text', 'label' => 'Préfixe des références produit', 'default' => 'MK', 'rules' => ['required', 'alpha_num', 'max:6']],
                    'stock_management_enabled' => ['type' => 'boolean', 'label' => 'Gestion de stock (tous les produits)', 'help' => 'Activée : les quantités sont décomptées à chaque commande, un produit à 0 est en rupture et le client ne peut pas commander plus que le stock. Désactivée : tous les produits restent toujours disponibles, rien n’est décompté, et les alertes et badges de stock disparaissent. Les quantités déjà saisies sont conservées.', 'default' => true],
                    'default_low_stock_threshold' => ['type' => 'number', 'label' => 'Seuil d’alerte stock proposé pour un nouveau produit', 'default' => 10, 'rules' => ['required', 'integer', 'min:0']],
                    'report_pending_alert_hours' => ['type' => 'number', 'label' => 'Rapports : alerte commande en attente après (heures)', 'help' => 'Une commande « En attente » plus ancienne est signalée dans les analyses.', 'default' => 24, 'rules' => ['required', 'integer', 'min:1', 'max:720']],
                    'report_cover_days' => ['type' => 'number', 'label' => 'Rapports : alerte rupture si le stock couvre moins de (jours)', 'help' => 'Calculé d’après le rythme des ventes de la période analysée.', 'default' => 14, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
                    'report_cancel_alert_rate' => ['type' => 'number', 'label' => 'Rapports : alerte si les annulations dépassent (%)', 'default' => 15, 'rules' => ['required', 'integer', 'min:1', 'max:100']],
                ],
            ],
            'contact' => [
                'label' => 'Contact',
                'icon' => 'phone',
                'fields' => [
                    'contact_phone' => ['type' => 'tel', 'label' => 'Téléphone', 'default' => '+225 07 00 00 00 00'],
                    'contact_email' => ['type' => 'email', 'label' => 'E-mail', 'default' => 'contact@makerade-destockage.com', 'rules' => ['nullable', 'email']],
                    'contact_address' => ['type' => 'text', 'label' => 'Adresse', 'default' => 'Abidjan, Côte d’Ivoire'],
                    'opening_hours' => ['type' => 'text', 'label' => 'Horaires', 'default' => 'Lun–Sam, 8h00 – 19h00'],
                    'response_time' => ['type' => 'text', 'label' => 'Délai de réponse annoncé', 'default' => '24 heures'],
                    'whatsapp_number' => ['type' => 'text', 'label' => 'Numéro WhatsApp', 'help' => 'Format international, chiffres uniquement (ex. 2250100341215). Utilisé partout : bouton flottant, ligne de commande rapide, pied de page, page Contact, assistant.', 'default' => '2250100341215', 'rules' => ['nullable', 'regex:/^\d{8,15}$/']],
                    'page_brands_title' => ['type' => 'text', 'label' => 'Page Marques : titre', 'default' => 'Nos marques', 'rules' => ['required', 'max:120']],
                    'page_brands_intro' => ['type' => 'textarea', 'label' => 'Page Marques : introduction', 'default' => 'Des marques de confiance, réunies dans une seule boutique.', 'rules' => ['nullable', 'max:400']],
                    'page_blogs_title' => ['type' => 'text', 'label' => 'Page Blog : titre', 'default' => 'Notre blog', 'rules' => ['required', 'max:120']],
                    'page_blogs_intro' => ['type' => 'textarea', 'label' => 'Page Blog : introduction', 'default' => 'Conseils, guides et idées pour mieux vivre au quotidien.', 'rules' => ['nullable', 'max:400']],
                    'page_blogs_empty' => ['type' => 'text', 'label' => 'Page Blog : message quand il n’y a aucun article', 'default' => 'Aucun article pour l’instant', 'rules' => ['required', 'max:120']],
                    'page_track_title' => ['type' => 'text', 'label' => 'Page Suivi : titre', 'default' => 'Suivre ma commande', 'rules' => ['required', 'max:120']],
                    'page_track_intro' => ['type' => 'textarea', 'label' => 'Page Suivi : introduction', 'default' => 'Saisissez votre numéro de commande ou le téléphone utilisé lors de l’achat pour suivre ou régler vos commandes.', 'rules' => ['nullable', 'max:400']],
                    'page_contact_title' => ['type' => 'text', 'label' => 'Page Contact : titre', 'default' => 'Contact', 'rules' => ['required', 'max:120']],
                    'pack_only_message' => ['type' => 'text', 'label' => 'Produit réservé aux packs : message', 'help' => 'Affiché à la place du bouton d’achat des produits marqués « Réservé aux packs ».', 'default' => 'Ce produit est vendu uniquement dans nos packs.', 'rules' => ['required', 'max:160']],
                    'page_contact_enabled' => ['type' => 'boolean', 'label' => 'Activer la page Contact', 'help' => 'Désactivée : la page répond « introuvable » et ses liens disparaissent du site.', 'default' => true],
                    'page_track_enabled' => ['type' => 'boolean', 'label' => 'Activer la page « Suivre ma commande »', 'default' => true],
                    'page_brands_enabled' => ['type' => 'boolean', 'label' => 'Activer la page Marques', 'default' => true],
                    'page_blogs_enabled' => ['type' => 'boolean', 'label' => 'Activer le Blog', 'default' => true],
                    'contact_intro' => ['type' => 'textarea', 'label' => 'Texte d’introduction de la page Contact', 'default' => 'Nous serions ravis de vous lire. Notre équipe répond sous {response_time}.'],
                ],
            ],
            'social' => [
                'label' => 'Réseaux sociaux',
                'icon' => 'users',
                'fields' => [
                    'social_facebook' => ['type' => 'url', 'label' => 'Facebook', 'default' => ''],
                    'social_instagram' => ['type' => 'url', 'label' => 'Instagram', 'default' => ''],
                    'social_tiktok' => ['type' => 'url', 'label' => 'TikTok', 'default' => ''],
                    'social_youtube' => ['type' => 'url', 'label' => 'YouTube', 'default' => ''],
                    'social_pinterest' => ['type' => 'url', 'label' => 'Pinterest', 'default' => ''],
                    'social_twitter' => ['type' => 'url', 'label' => 'X (Twitter)', 'default' => ''],
                    'social_linkedin' => ['type' => 'url', 'label' => 'LinkedIn', 'default' => ''],
                    'social_telegram' => ['type' => 'url', 'label' => 'Telegram', 'default' => ''],
                    'social_whatsapp_show' => ['type' => 'boolean', 'label' => 'Afficher WhatsApp parmi les réseaux', 'help' => 'Utilise le numéro WhatsApp de l’onglet Contact (pied de page et page Contact).', 'default' => true],
                ],
            ],
            'money' => [
                'label' => 'Monnaie et paiement',
                'icon' => 'wallet',
                'fields' => [
                    'currency_symbol' => ['type' => 'text', 'label' => 'Symbole monétaire', 'default' => 'FCFA', 'rules' => ['required', 'max:8']],
                    'currency_code' => ['type' => 'text', 'label' => 'Code devise (pied de page)', 'default' => 'XOF', 'rules' => ['required', 'max:8']],
                    'currency_position' => ['type' => 'select', 'label' => 'Position du symbole', 'default' => 'after', 'options' => ['before' => 'Avant ($10)', 'after' => 'Après (10 FCFA)']],
                    'currency_decimals' => ['type' => 'select', 'label' => 'Décimales', 'default' => '0', 'options' => ['2' => '2 (10.50)', '0' => '0 (1 050)']],
                    'decimal_separator' => ['type' => 'select', 'label' => 'Séparateur décimal', 'default' => 'dot', 'options' => ['dot' => 'Point (10.50)', 'comma' => 'Virgule (10,50)']],
                    'thousands_separator' => ['type' => 'select', 'label' => 'Séparateur de milliers', 'default' => 'space', 'options' => ['comma' => 'Virgule (1,000)', 'space' => 'Espace (1 000)', 'dot' => 'Point (1.000)', 'none' => 'Aucun (1000)']],
                    'payment_methods' => ['type' => 'checkboxes', 'label' => 'Moyens de paiement proposés', 'default' => ['cash_on_delivery', 'orange_money', 'mtn_momo', 'wave', 'moov_money'], 'options' => collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->defaultLabel()])->all()],
                    ...self::paymentFields(),
                ],
            ],
            'delivery' => [
                'label' => 'Livraison et retours',
                'icon' => 'truck',
                'fields' => [
                    'shipping_fee' => ['type' => 'number', 'label' => 'Frais de livraison', 'default' => 1500, 'rules' => ['required', 'numeric', 'min:0']],
                    'free_shipping_threshold' => ['type' => 'number', 'label' => 'Livraison offerte dès', 'help' => '0 = jamais offerte. Montant en FCFA.', 'default' => 25000, 'rules' => ['required', 'numeric', 'min:0']],
                    'free_shipping_show' => ['type' => 'boolean', 'label' => 'Afficher « livraison offerte dès… » sur le site', 'help' => 'Activé : la mention apparaît dans la barre d’annonces, sur les fiches produit et dans la barre de progression du panier. Désactivé : toutes ces mentions disparaissent, mais la livraison reste offerte au-delà du montant ci-dessus.', 'default' => true],
                    'delivery_delay' => ['type' => 'text', 'label' => 'Délai de livraison standard', 'default' => '2 à 4 jours ouvrés'],
                    'return_days' => ['type' => 'number', 'label' => 'Délai de retour (jours)', 'default' => 30, 'rules' => ['required', 'integer', 'min:0']],
                    'restrict_to_zones' => ['type' => 'boolean', 'label' => 'Livrer uniquement les villes du tableau ci-dessus', 'help' => 'Si activé, une commande vers une ville absente du tableau est refusée.', 'default' => false],
                    'default_city' => ['type' => 'text', 'label' => 'Ville pré-remplie au panier', 'default' => 'Abidjan'],
                    'checkout_guest_note' => ['type' => 'text', 'label' => 'Mention « commande sans compte » (panier)', 'help' => 'Affichée au-dessus du bouton de confirmation aux visiteurs non connectés. Vide = masquée.', 'default' => 'Pas besoin de compte : votre nom, téléphone et adresse suffisent.'],
                    'confirm_account_cta' => ['type' => 'text', 'label' => 'Invitation à créer un compte (page de confirmation)', 'help' => 'Montrée aux visiteurs sans compte après leur commande. Vide = masquée.', 'default' => 'Créez un compte gratuit pour suivre vos commandes et recommander en un clic.'],
                    'checkout_hint' => ['type' => 'textarea', 'label' => 'Message sous le formulaire de commande', 'default' => 'Nous vous appelons pour confirmer la commande avant la livraison.'],
                    'product_perks' => ['type' => 'list', 'label' => 'Garanties affichées sur la fiche produit', 'default' => [
                        ['icon' => 'truck', 'text' => 'Livraison gratuite dès {free_shipping_threshold} d’achat'],
                        ['icon' => 'shield', 'text' => 'Paiement 100 % sécurisé'],
                    ], 'fields' => ['icon' => ['type' => 'select', 'label' => 'Icône', 'options' => $icons], 'text' => ['type' => 'text', 'label' => 'Texte']]],
                    'product_default_description' => ['type' => 'textarea', 'label' => 'Description par défaut d’un produit', 'help' => 'Utilisée quand le produit n’a pas de description.', 'default' => 'Une qualité de confiance pour le quotidien. Sélectionné avec soin par {shop_name}, livré rapidement.'],
                ],
            ],
            'home' => [
                'label' => 'Page d’accueil',
                'icon' => 'grid',
                'fields' => [
                    'hero_slides' => ['type' => 'list', 'label' => 'Diaporama', 'default' => [
                        ['layout' => 'promo', 'theme' => 'fs1', 'bg' => '#5bbf09', 'tone' => 'dark', 'tag' => 'Lessives de grandes marques', 'eyebrow' => 'Skip · Le Chat · Ariel · Gama', 'title' => 'Du linge', 'highlight' => 'propre|parfumé|éclatant', 'text' => 'Chargez, lavez, c’est prêt. Livraison rapide en {delivery_zone}.', 'price_prefix' => 'À partir de', 'price' => '1 500 FCFA', 'button_label' => 'J’achète', 'button_url' => '/shop?cat=lessive-linge', 'image' => 'img/home/hero-lessive.jpg', 'badge' => '', 'script' => ''],
                        ['layout' => 'promo', 'theme' => 'fs2', 'bg' => '#cf0305', 'tone' => 'light', 'tag' => 'Nouveautés', 'eyebrow' => 'Maison & désinfection', 'title' => 'Une maison', 'highlight' => 'nette et fraîche', 'text' => 'Ambi Pur, Sanytol, Décap Four, Ouragan à prix déstockés.', 'price_prefix' => 'À partir de', 'price' => '2 000 FCFA', 'button_label' => 'J’achète', 'button_url' => '/shop?cat=nettoyants-multi-usages', 'image' => 'img/home/hero-maison.jpg', 'badge' => '', 'script' => ''],
                        ['layout' => 'promo', 'theme' => 'fs3', 'bg' => '#015e6e', 'tone' => 'light', 'tag' => 'Soins & douceur', 'eyebrow' => 'Le Petit Marseillais', 'title' => 'Prenez soin', 'highlight' => 'de vous', 'text' => 'Laits corps et gels douche pour toute la famille.', 'price_prefix' => 'À partir de', 'price' => '3 500 FCFA', 'button_label' => 'J’achète', 'button_url' => '/shop?cat=soins-du-corps-douche', 'image' => 'img/home/hero-soins.jpg', 'badge' => '', 'script' => ''],
                        ['layout' => 'promo', 'theme' => 'fs1', 'bg' => '#4ea725', 'tone' => 'dark', 'tag' => 'Offre spéciale', 'eyebrow' => 'Vive les fêtes', 'title' => 'Méga déstockage', 'highlight' => 'Tout doit disparaître !', 'text' => 'Stock limité, profitez-en vite.', 'price_prefix' => 'À partir de', 'price' => '1 500 FCFA', 'button_label' => 'J’achète', 'button_url' => '/best-deals', 'image' => 'img/home/hero-fetes.jpg', 'badge' => '', 'script' => ''],
                    ], 'fields' => [
                        'layout' => ['type' => 'select', 'label' => 'Mise en page', 'options' => ['feature' => 'Vedette (pastille + texte manuscrit)', 'promo' => 'Promotion (pastille de remise)', 'banner' => 'Bannière (image seule, cliquable)']],
                        'theme' => ['type' => 'select', 'label' => 'Fond', 'options' => ['fs1' => 'Vert clair', 'fs2' => 'Pêche', 'fs3' => 'Crème']],
                        'bg' => ['type' => 'text', 'label' => 'Couleur de fond personnalisée', 'help' => 'Code hexadécimal, ex. #c8202f. Remplace le fond ci-dessus ; vide = fond prédéfini.'],
                        'tone' => ['type' => 'select', 'label' => 'Couleur du texte', 'options' => ['dark' => 'Sombre (fond clair)', 'light' => 'Clair (fond coloré ou sombre)']],
                        'tag' => ['type' => 'text', 'label' => 'Étiquette', 'help' => 'Ex. Offre spéciale, Nouveau.'],
                        'price_prefix' => ['type' => 'text', 'label' => 'Texte avant le prix', 'help' => 'Ex. À partir de.'],
                        'price' => ['type' => 'text', 'label' => 'Prix mis en avant', 'help' => 'Ex. 1 000 FCFA. Vide = pas de pastille de prix.'],
                        'text_effect' => ['type' => 'select', 'label' => 'Animation du texte (cette slide)', 'options' => ['' => 'Celle par défaut', 'words' => 'Mots qui montent', 'rise' => 'Apparition douce', 'slide' => 'Glissement latéral', 'zoom' => 'Zoom']],
                        'eyebrow' => ['type' => 'text', 'label' => 'Sur-titre'],
                        'title' => ['type' => 'text', 'label' => 'Titre'],
                        'highlight' => ['type' => 'text', 'label' => 'Mot mis en avant', 'help' => 'Séparez plusieurs mots par | pour les faire défiler.'],
                        'text' => ['type' => 'textarea', 'label' => 'Texte'],
                        'button_label' => ['type' => 'text', 'label' => 'Bouton'],
                        'button_url' => ['type' => 'text', 'label' => 'Lien du bouton'],
                        'image' => ['type' => 'image', 'label' => 'Image'],
                        'badge' => ['type' => 'text', 'label' => 'Pastille', 'help' => 'Texte libre, ou auto:slug-categorie pour afficher la plus forte remise réelle de la catégorie.'],
                        'script' => ['type' => 'text', 'label' => 'Texte manuscrit (mise en page vedette)'],
                        'enabled' => ['type' => 'boolean', 'label' => 'Slide visible', 'default' => true],
                        'starts_at' => ['type' => 'datetime', 'label' => 'Affichée à partir du (facultatif)'],
                        'ends_at' => ['type' => 'datetime', 'label' => 'Affichée jusqu’au (facultatif)'],
                    ]],
                    'hero_perks' => ['type' => 'list', 'label' => 'Atouts sous le diaporama', 'default' => [
                        ['icon' => 'truck', 'text' => 'Livraison rapide et fiable'],
                        ['icon' => 'shieldcheck', 'text' => '100 % authentiques et de qualité'],
                        ['icon' => 'shield', 'text' => 'Paiement sûr et sécurisé'],
                    ], 'fields' => ['icon' => ['type' => 'select', 'label' => 'Icône', 'options' => $icons], 'text' => ['type' => 'text', 'label' => 'Texte']]],
                    'hero_interval' => ['type' => 'number', 'label' => 'Durée d’affichage d’une slide (secondes)', 'default' => 5, 'rules' => ['required', 'integer', 'min:2', 'max:60']],
                    'hero_transition' => ['type' => 'select', 'label' => 'Transition entre les slides', 'default' => 'slide', 'options' => ['slide' => 'Glissement', 'fade' => 'Fondu', 'zoom' => 'Zoom']],
                    'hero_text_effect' => ['type' => 'select', 'label' => 'Animation du texte des slides', 'default' => 'words', 'options' => ['words' => 'Mots qui montent', 'rise' => 'Apparition douce', 'slide' => 'Glissement latéral', 'zoom' => 'Zoom']],
                    'flash_enabled' => ['type' => 'boolean', 'label' => 'Afficher les ventes flash', 'default' => true],
                    'flash_title' => ['type' => 'text', 'label' => 'Titre des ventes flash', 'default' => 'Ventes Flash'],
                    'flash_ends_at' => ['type' => 'datetime', 'label' => 'Fin des ventes flash', 'help' => 'Vide = pas de compte à rebours.', 'default' => ''],
                    'flash_count' => ['type' => 'number', 'label' => 'Nombre de produits en vente flash', 'default' => 6, 'rules' => ['required', 'integer', 'min:1', 'max:24']],
                    'flash_carousel' => ['type' => 'boolean', 'label' => 'Ventes flash en carrousel défilant', 'help' => 'Désactivé = grille classique.', 'default' => true],
                    'call_order_enabled' => ['type' => 'boolean', 'label' => 'Afficher la ligne de commande rapide (mobile, sous la recherche)', 'default' => true],
                    'call_order_channel' => ['type' => 'select', 'label' => 'Un clic sur la ligne ouvre', 'default' => 'whatsapp', 'options' => ['whatsapp' => 'WhatsApp (conversation avec la boutique)', 'phone' => 'L’appel téléphonique']],
                    'call_order_number' => ['type' => 'text', 'label' => 'Numéro de la ligne de commande rapide', 'help' => 'Format international, chiffres uniquement (ex. 2250100341215). Vide = même numéro WhatsApp que partout sur le site (ou, pour l’appel, numéro de contact).', 'default' => '', 'rules' => ['nullable', 'regex:/^\d{8,15}$/']],
                    'call_order_text' => ['type' => 'text', 'label' => 'Texte de la ligne de commande rapide', 'help' => '{phone} = numéro ci-dessus, affiché avec espaces.', 'default' => 'Commande par WhatsApp : {phone}'],
                    'call_order_message' => ['type' => 'text', 'label' => 'Message WhatsApp pré-rempli de cette ligne', 'default' => 'Bonjour {shop_name}, je souhaite passer commande.'],
                    'season_enabled' => ['type' => 'boolean', 'label' => 'Afficher le bloc thématique (saison, fête, opération)', 'default' => true],
                    'season_title' => ['type' => 'text', 'label' => 'Titre du bloc thématique', 'default' => 'Les bons plans du moment'],
                    'season_bg' => ['type' => 'color', 'label' => 'Couleur de fond du bloc thématique', 'default' => '#e7f6ea'],
                    'season_autoscroll' => ['type' => 'boolean', 'label' => 'Défilement automatique des tuiles (gauche-droite puis retour)', 'default' => true],
                    'season_tiles' => ['type' => 'list', 'label' => 'Tuiles du bloc thématique', 'default' => [
                        ['label' => 'Ventes flash', 'url' => '/best-deals', 'image' => '', 'bg' => '#15833b'],
                        ['label' => 'Nouveautés', 'url' => '/new-arrivals', 'image' => '', 'bg' => '#e8452c'],
                        ['label' => 'Entretien', 'url' => '/shop?cat=nettoyants-multi-usages', 'image' => '', 'bg' => '#0a5226'],
                        ['label' => 'Bien-être', 'url' => '/shop?cat=soins-du-corps-douche', 'image' => '', 'bg' => '#c9941a'],
                    ], 'fields' => [
                        'label' => ['type' => 'text', 'label' => 'Libellé'],
                        'url' => ['type' => 'text', 'label' => 'Lien'],
                        'image' => ['type' => 'image', 'label' => 'Image (facultatif)'],
                        'bg' => ['type' => 'color', 'label' => 'Couleur'],
                    ]],
                    'rows_enabled' => ['type' => 'boolean', 'label' => 'Afficher les rangées « Top ventes » par catégorie', 'default' => true],
                    'rows_title' => ['type' => 'text', 'label' => 'Titre des rangées par catégorie', 'help' => '{category} = nom de la catégorie.', 'default' => 'Top ventes · {category}'],
                    'rows_categories' => ['type' => 'number', 'label' => 'Nombre de catégories en rangée', 'default' => 3, 'rules' => ['required', 'integer', 'min:0', 'max:12']],
                    'shop_per_page' => ['type' => 'number', 'label' => 'Boutique : produits par page', 'help' => 'Nombre de produits affichés avant la pagination (le visiteur peut choisir 12, 24, 48 ou 96).', 'default' => 24, 'rules' => ['required', 'integer', 'min:4', 'max:96']],
                    'blog_per_page' => ['type' => 'number', 'label' => 'Blog : articles par page', 'default' => 9, 'rules' => ['required', 'integer', 'min:3', 'max:48']],
                    'rows_products' => ['type' => 'number', 'label' => 'Produits par rangée', 'default' => 10, 'rules' => ['required', 'integer', 'min:2', 'max:24']],
                    'recommended_enabled' => ['type' => 'boolean', 'label' => 'Afficher « Recommandé pour vous » (selon les produits consultés)', 'default' => true],
                    'recommended_title' => ['type' => 'text', 'label' => 'Titre de « Recommandé pour vous »', 'default' => 'Recommandé pour vous'],
                    'featured_title' => ['type' => 'text', 'label' => 'Titre des produits à la une', 'default' => 'Produits à la une'],
                    'home_see_all_label' => ['type' => 'text', 'label' => 'Lien « Voir tout » (ventes flash)', 'default' => 'Voir tout'],
                    'flash_countdown_label' => ['type' => 'text', 'label' => 'Texte avant le compte à rebours', 'default' => 'Se termine dans'],
                    'featured_link_label' => ['type' => 'text', 'label' => 'Lien sous les produits à la une', 'default' => 'Voir tous les produits'],
                    'rows_link_label' => ['type' => 'text', 'label' => 'Lien des rangées par catégorie', 'default' => 'Voir plus'],
                    'badge_discount_prefix' => ['type' => 'text', 'label' => 'Pastille de remise : texte du haut', 'default' => 'JUSQU\'À'],
                    'badge_discount_suffix' => ['type' => 'text', 'label' => 'Pastille de remise : texte du bas', 'default' => 'DE REMISE'],
                    'recently_viewed_title' => ['type' => 'text', 'label' => 'Titre « Récemment consultés »', 'default' => 'Récemment consultés'],
                    'brands_link_label' => ['type' => 'text', 'label' => 'Lien « Voir toutes les marques »', 'default' => 'Voir toutes les marques'],
                    'clean_test_pill' => ['type' => 'text', 'label' => 'Test de propreté : pastille', 'default' => 'Essayez !'],
                    'clean_test_hint' => ['type' => 'text', 'label' => 'Test de propreté : invite sur la vitre', 'default' => 'Frottez ici ✨'],
                    'clean_test_progress' => ['type' => 'text', 'label' => 'Test de propreté : progression', 'help' => '{percent} = avancement du nettoyage.', 'default' => '{percent} % nettoyé'],
                    'clean_test_done' => ['type' => 'text', 'label' => 'Test de propreté : message final', 'default' => '100 % nettoyé ✨ Bravo !'],
                    'clean_test_button' => ['type' => 'text', 'label' => 'Test de propreté : bouton', 'default' => 'Voir les produits'],
                    'featured_count' => ['type' => 'number', 'label' => 'Nombre de produits à la une', 'default' => 6, 'rules' => ['required', 'integer', 'min:1', 'max:24']],
                    'home_banners' => ['type' => 'list', 'label' => 'Bannières', 'default' => [
                        ['style' => 'fb-peach2', 'title' => 'Une maison qui sent bon, à prix déstockés', 'text' => 'Ambi Pur, Febreze, désinfectants et nettoyants.', 'button_label' => 'Acheter', 'url' => '/shop?cat=nettoyants-multi-usages', 'image' => 'img/home/ban-maison.jpg', 'badge' => 'auto:maison'],
                        ['style' => 'fb-cream', 'title' => 'Soins & bien-être, plus de douceur', 'text' => '', 'button_label' => 'Acheter les soins', 'url' => '/shop?cat=soins-du-corps-douche', 'image' => 'img/home/ban-soins.jpg', 'badge' => ''],
                        ['style' => 'fb-pink', 'title' => 'Linge propre, parfum de frais', 'text' => '', 'button_label' => 'Acheter les lessives', 'url' => '/shop?cat=lessive-linge', 'image' => 'img/home/ban-lessive.jpg', 'badge' => ''],
                        ['style' => 'fb-gold', 'title' => 'Bons plans du moment', 'text' => 'Nos plus fortes remises', 'button_label' => 'Voir les offres', 'url' => '/best-deals', 'image' => 'img/home/ban-offres.jpg', 'badge' => 'auto:all'],
                        ['style' => 'fb-light', 'title' => 'Propre, net et frais au quotidien', 'text' => 'Des produits d’hygiène et de propreté importés, fiables et abordables.', 'button_label' => 'En savoir plus', 'url' => '/page/about', 'image' => 'img/home/ban-fraicheur-2.jpg', 'badge' => ''],
                    ], 'fields' => [
                        'style' => ['type' => 'select', 'label' => 'Couleur', 'options' => ['fb-peach2' => 'Pêche', 'fb-cream' => 'Crème', 'fb-pink' => 'Rose', 'fb-gold' => 'Doré', 'fb-light' => 'Vert clair']],
                        'title' => ['type' => 'text', 'label' => 'Titre'],
                        'text' => ['type' => 'text', 'label' => 'Texte'],
                        'button_label' => ['type' => 'text', 'label' => 'Bouton'],
                        'url' => ['type' => 'text', 'label' => 'Lien'],
                        'image' => ['type' => 'image', 'label' => 'Image'],
                        'badge' => ['type' => 'text', 'label' => 'Pastille de remise', 'help' => 'Texte libre, ou auto:slug-categorie / auto:all pour la plus forte remise réelle.'],
                    ]],
                    'stats' => ['type' => 'list', 'label' => 'Chiffres clés', 'default' => [
                        ['source' => 'customers', 'value' => '', 'suffix' => '', 'label' => 'clients nous font confiance'],
                        ['source' => 'products', 'value' => '', 'suffix' => '', 'label' => 'produits d’entretien et de bien-être'],
                        ['source' => 'brands', 'value' => '', 'suffix' => '', 'label' => 'marques disponibles'],
                        ['source' => 'orders', 'value' => '', 'suffix' => '', 'label' => 'commandes livrées'],
                    ], 'fields' => [
                        'source' => ['type' => 'select', 'label' => 'Valeur', 'options' => ['customers' => 'Nombre de clients (auto)', 'products' => 'Produits en ligne (auto)', 'brands' => 'Marques (auto)', 'orders' => 'Commandes livrées (auto)', 'fixed' => 'Valeur saisie']],
                        'value' => ['type' => 'number', 'label' => 'Valeur saisie'],
                        'suffix' => ['type' => 'text', 'label' => 'Suffixe (ex. +, h, %)'],
                        'label' => ['type' => 'text', 'label' => 'Libellé'],
                    ]],
                    'clean_test_enabled' => ['type' => 'boolean', 'label' => 'Afficher le « test de propreté »', 'default' => true],
                    'clean_test_title' => ['type' => 'text', 'label' => 'Titre du test de propreté', 'default' => 'Le test de propreté ✨'],
                    'clean_test_text' => ['type' => 'textarea', 'label' => 'Texte du test de propreté', 'default' => 'Passez la souris (ou le doigt) sur la vitre sale pour la nettoyer et découvrir nos produits d’entretien.'],
                    'clean_test_image' => ['type' => 'image', 'label' => 'Image du test de propreté', 'default' => 'img/photos/hero-entretien.jpg'],
                    'clean_test_url' => ['type' => 'text', 'label' => 'Lien du test de propreté', 'default' => '/shop'],
                    'brands_enabled' => ['type' => 'boolean', 'label' => 'Afficher le bandeau des marques', 'default' => true],
                    'brands_title' => ['type' => 'text', 'label' => 'Titre du bandeau des marques', 'default' => 'Nos marques de confiance'],
                    'brands_limit' => ['type' => 'number', 'label' => 'Nombre maximum de marques', 'help' => '0 = toutes les marques mises en avant.', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:100']],
                    'brands_speed' => ['type' => 'number', 'label' => 'Durée d’un défilement complet (secondes)', 'help' => '0 = bandeau fixe, sans défilement.', 'default' => 32, 'rules' => ['required', 'integer', 'min:0', 'max:300']],
                    'brands_link_all' => ['type' => 'boolean', 'label' => 'Afficher le lien « Voir toutes les marques »', 'default' => true],
                    'testimonials_enabled' => ['type' => 'boolean', 'label' => 'Afficher les avis clients', 'help' => 'À activer uniquement avec de vrais avis de clients.', 'default' => false],
                    'testimonials_title' => ['type' => 'text', 'label' => 'Titre des avis clients', 'default' => 'Ils nous font confiance'],
                    'testimonials' => ['type' => 'list', 'label' => 'Avis clients', 'default' => [], 'fields' => [
                        'name' => ['type' => 'text', 'label' => 'Prénom et initiale'],
                        'city' => ['type' => 'text', 'label' => 'Ville'],
                        'rating' => ['type' => 'number', 'label' => 'Note (1 à 5)', 'default' => 5],
                        'text' => ['type' => 'textarea', 'label' => 'Avis'],
                    ]],
                    'home_offers_enabled' => ['type' => 'boolean', 'label' => 'Accueil : annoncer les offres spéciales en ligne', 'help' => 'Dès qu’une page offre est en ligne, l’accueil affiche son titre, son compte à rebours, quelques offres et un bouton vers la page.', 'default' => true],
                    'home_offers_title' => ['type' => 'text', 'label' => 'Accueil, offres : étiquette', 'help' => 'Affichée si la page offre n’a pas de pastille.', 'default' => 'Offres spéciales', 'rules' => ['required', 'max:40']],
                    'home_offers_count' => ['type' => 'number', 'label' => 'Accueil, offres : nombre de cartes montrées', 'help' => 'Les offres d’abord, puis les produits qui les composent pour ne laisser aucun vide.', 'default' => 10, 'rules' => ['required', 'integer', 'min:1', 'max:24']],
                    'home_offers_button' => ['type' => 'text', 'label' => 'Accueil, offres : texte du bouton', 'default' => 'Voir toutes les offres', 'rules' => ['required', 'max:40']],
                    'showcase_enabled' => ['type' => 'boolean', 'label' => 'Afficher la vitrine animée (camion, éponge, machine à laver)', 'default' => true],
                    'showcase_title' => ['type' => 'text', 'label' => 'Titre de la vitrine animée', 'help' => 'Laissez vide pour ne pas afficher de titre.', 'default' => '', 'rules' => ['nullable', 'string', 'max:120']],
                    'showcase_items' => ['type' => 'list', 'label' => 'Vitrine animée : panneaux', 'default' => [
                        ['kind' => 'truck', 'title' => 'Livraison rapide', 'text' => 'Commandez aujourd’hui, on s’occupe du reste.', 'url' => '/shop'],
                        ['kind' => 'sponge', 'title' => 'Propre en un clin d’œil', 'text' => 'Des produits qui font disparaître la saleté.', 'url' => '/shop'],
                        ['kind' => 'machine', 'title' => 'Lessive qui sent bon', 'text' => 'Du linge frais et des couleurs éclatantes.', 'url' => '/shop'],
                    ], 'fields' => [
                        'kind' => ['type' => 'select', 'label' => 'Animation', 'options' => ['truck' => 'Camion de livraison', 'sponge' => 'Éponge qui nettoie', 'machine' => 'Machine à laver']],
                        'title' => ['type' => 'text', 'label' => 'Titre'],
                        'text' => ['type' => 'text', 'label' => 'Texte'],
                        'url' => ['type' => 'text', 'label' => 'Lien (facultatif)'],
                    ]],
                    'why_title' => ['type' => 'text', 'label' => 'Titre « Pourquoi nous choisir »', 'default' => 'Pourquoi choisir {shop_name} ?'],
                    'why_items' => ['type' => 'list', 'label' => 'Arguments « Pourquoi nous choisir »', 'default' => [
                        ['icon' => 'grid', 'title' => 'Large choix', 'text' => 'Entretien et bien-être au même endroit'],
                        ['icon' => 'leaf', 'title' => 'Qualité garantie', 'text' => 'Des marques reconnues et authentiques'],
                        ['icon' => 'truck', 'title' => 'Livraison rapide', 'text' => 'Partout en {delivery_zone}'],
                        ['icon' => 'chat', 'title' => 'À votre écoute', 'text' => 'Réponse sous {response_time}'],
                    ], 'fields' => ['icon' => ['type' => 'select', 'label' => 'Icône', 'options' => $icons], 'title' => ['type' => 'text', 'label' => 'Titre'], 'text' => ['type' => 'text', 'label' => 'Texte']]],
                ],
            ],
            'navigation' => [
                'label' => 'Menus et pied de page',
                'icon' => 'orders',
                'fields' => [
                    'header_deliver_enabled' => ['type' => 'boolean', 'label' => 'Afficher « Livrer à… » dans l’en-tête', 'help' => 'Désactivé = en-tête plus simple : recherche, compte et panier.', 'default' => false],
                    'header_contact_enabled' => ['type' => 'boolean', 'label' => 'Ajouter « Contact » à la fin du menu', 'default' => false],
                    'header_contact_label' => ['type' => 'text', 'label' => 'Libellé du lien « Contact »', 'default' => 'Contact', 'rules' => ['required', 'max:40']],
                    'home_link_enabled' => ['type' => 'boolean', 'label' => 'Ajouter « Accueil » en premier dans le menu', 'default' => true],
                    'home_link_label' => ['type' => 'text', 'label' => 'Libellé du lien « Accueil »', 'default' => 'Accueil'],
                    'all_products_link_enabled' => ['type' => 'boolean', 'label' => 'Ajouter « Tous les produits » en tête du menu', 'default' => true],
                    'all_products_link_label' => ['type' => 'text', 'label' => 'Libellé du lien « Tous les produits »', 'default' => 'Tous les produits'],
                    'header_menu' => ['type' => 'list', 'label' => 'Menu principal', 'help' => 'Laissez vide pour afficher automatiquement les catégories actives. Chaque entrée peut avoir un sous-menu : une ligne par lien au format « Libellé | /adresse » (le mot catégories seul liste les catégories).', 'default' => [], 'fields' => self::linkFields() + ['children' => ['type' => 'textarea', 'label' => 'Sous-menu (facultatif)']]],
                    'header_menu_auto_limit' => ['type' => 'number', 'label' => 'Menu automatique : catégories affichées directement', 'help' => 'Les autres sont regroupées dans un sous-menu. 0 = toutes affichées. Sans effet si vous remplissez le menu principal ci-dessus.', 'default' => 4, 'rules' => ['required', 'integer', 'min:0', 'max:30']],
                    'header_more_label' => ['type' => 'text', 'label' => 'Menu automatique : libellé du sous-menu', 'default' => 'Plus', 'rules' => ['nullable', 'string', 'max:40']],
                    'special_link_enabled' => ['type' => 'boolean', 'label' => 'Afficher le lien mis en avant (en-tête)', 'default' => false],
                    'special_link_label' => ['type' => 'text', 'label' => 'Lien mis en avant (en-tête)', 'default' => 'Offres spéciales'],
                    'special_link_url' => ['type' => 'text', 'label' => 'Adresse du lien mis en avant', 'default' => '/best-deals'],
                    'footer_columns' => ['type' => 'list', 'label' => 'Colonnes du pied de page', 'help' => 'Un lien par ligne au format « Libellé | /adresse ». Le mot catégories seul liste les catégories actives.', 'default' => [
                        ['title' => 'Service client', 'links' => "Suivre ma commande | /track-order\nLivraison | /page/shipping\nConditions générales | /page/terms\nContact | /contact"],
                        ['title' => 'Entreprise', 'links' => "À propos | /page/about\nMarques | /brands\nNos sites | /nos-sites\nBlog | /blogs\nConfidentialité | /page/privacy"],
                    ], 'fields' => ['title' => ['type' => 'text', 'label' => 'Titre'], 'links' => ['type' => 'textarea', 'label' => 'Liens']]],
                    'footer_script' => ['type' => 'text', 'label' => 'Texte manuscrit du pied de page', 'default' => 'Maison propre, vie sereine'],
                    'newsletter_title' => ['type' => 'text', 'label' => 'Titre de la newsletter', 'default' => 'Restez propre. Restez informé.'],
                    'newsletter_text' => ['type' => 'textarea', 'label' => 'Texte de la newsletter', 'default' => 'Abonnez-vous pour recevoir nos dernières offres, les arrivages et des promotions exclusives.'],
                    'footer_credits' => ['type' => 'markdown', 'label' => 'Crédits (bas de page)', 'default' => ''],
                ],
            ],
            'documents' => [
                'label' => 'Documents imprimés',
                'icon' => 'orders',
                'fields' => [
                    'print_company_name' => ['type' => 'text', 'label' => 'Raison sociale sur les documents', 'help' => 'Vide = nom de la boutique.', 'default' => ''],
                    'print_company_details' => ['type' => 'textarea', 'label' => 'Informations légales', 'help' => 'RCCM, n° de compte contribuable, adresse du siège… une ligne par information.', 'default' => ''],
                    'print_logo_enabled' => ['type' => 'boolean', 'label' => 'Afficher le logo', 'default' => true],
                    'print_delivery_title' => ['type' => 'text', 'label' => 'Titre du bon de livraison', 'default' => 'Bon de livraison'],
                    'print_receipt_title' => ['type' => 'text', 'label' => 'Titre du reçu', 'default' => 'Reçu'],
                    'print_delivery_show_prices' => ['type' => 'boolean', 'label' => 'Afficher les prix sur le bon de livraison', 'default' => true],
                    'print_delivery_note' => ['type' => 'textarea', 'label' => 'Message sur le bon de livraison', 'default' => 'Merci de vérifier vos produits en présence du livreur avant de signer.'],
                    'print_signatures_enabled' => ['type' => 'boolean', 'label' => 'Cadres de signature', 'default' => true],
                    'print_signature_left' => ['type' => 'text', 'label' => 'Libellé de la signature de gauche', 'default' => 'Le livreur'],
                    'print_signature_right' => ['type' => 'text', 'label' => 'Libellé de la signature de droite', 'default' => 'Le client'],
                    'print_footer' => ['type' => 'textarea', 'label' => 'Pied de page', 'help' => 'Valeurs automatiques possibles : {return_days}, {contact_phone}, {contact_email}, {shop_name}.', 'default' => 'Merci de votre confiance ! · {contact_phone}'],
                    'print_ticket_width' => ['type' => 'select', 'label' => 'Largeur du ticket de caisse', 'default' => '80mm', 'options' => ['58mm' => '58 mm (petite imprimante)', '80mm' => '80 mm (standard)']],
                    'print_auto_open' => ['type' => 'boolean', 'label' => 'Ouvrir la fenêtre d’impression automatiquement', 'default' => true],
                ],
            ],
            'media' => [
                'label' => 'Médiathèque',
                'icon' => 'image',
                'fields' => [
                    'media_compress_enabled' => ['type' => 'boolean', 'label' => 'Compresser automatiquement les images envoyées', 'help' => 'Réduit le poids des photos (pages plus rapides, moins d’espace disque).', 'default' => true],
                    'media_max_dimension' => ['type' => 'number', 'label' => 'Taille maximale d’une image (pixels, côté le plus long)', 'help' => '1600 convient à l’écran et au zoom produit. Les images plus grandes sont réduites.', 'default' => 1600, 'rules' => ['required', 'integer', 'min:300', 'max:6000']],
                    'media_quality' => ['type' => 'number', 'label' => 'Qualité de compression (40 à 100)', 'help' => '80–85 : excellent compromis qualité / poids.', 'default' => 82, 'rules' => ['required', 'integer', 'min:40', 'max:100']],
                    'media_convert_webp' => ['type' => 'boolean', 'label' => 'Convertir les JPEG et PNG en WebP', 'help' => 'Format moderne, 25 à 35 % plus léger à qualité égale. Compatible avec tous les navigateurs récents.', 'default' => true],
                    'media_max_upload_mb' => ['type' => 'number', 'label' => 'Poids maximal d’un fichier envoyé (Mo)', 'help' => 'Limité aussi par la configuration PHP du serveur (upload_max_filesize).', 'default' => 8, 'rules' => ['required', 'integer', 'min:1', 'max:50']],
                    'media_allow_documents' => ['type' => 'boolean', 'label' => 'Accepter aussi les documents (PDF, Word, Excel, CSV, texte)', 'default' => true],
                    'media_product_folders' => ['type' => 'boolean', 'label' => 'Classer les photos des produits dans un dossier à leur nom', 'help' => 'Les photos envoyées depuis une fiche produit sont rangées automatiquement dans la médiathèque.', 'default' => true],
                    'photo_bg_auto' => ['type' => 'boolean', 'label' => 'Préparer automatiquement un fond neutre pour les nouvelles photos produit', 'help' => 'À chaque nouvelle photo, une proposition est créée dans « Fond des photos » : elle ne change rien sur le site tant que vous ne l’avez pas validée.', 'default' => true],
                    'photo_bg_color' => ['type' => 'color', 'label' => 'Couleur du fond neutre des photos produit', 'help' => 'Blanc ou gris très clair. Réglable ensuite produit par produit.', 'default' => '#FFFFFF', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                    'photo_bg_tolerance' => ['type' => 'number', 'label' => 'Tolérance de détection du fond (1 à 100)', 'help' => 'Plus la valeur est haute, plus de nuances proches du fond sont retirées. 24 convient aux photos de studio.', 'default' => 24, 'rules' => ['required', 'integer', 'min:1', 'max:100']],
                    'photo_bg_margin' => ['type' => 'number', 'label' => 'Marge autour du produit (% de la photo)', 'help' => 'Espace libre de chaque côté du produit, identique sur toutes les photos traitées.', 'default' => 8, 'rules' => ['required', 'integer', 'min:0', 'max:30']],
                ],
            ],
            'writer' => [
                'label' => 'Rédaction automatique',
                'icon' => 'sparkles',
                'fields' => [
                    'writer_enabled' => ['type' => 'boolean', 'label' => 'Activer la rédaction automatique', 'help' => 'Ajoute un bouton « Rédiger » aux descriptions de produits et aux articles. Chaque texte est unique : il dépend du nom saisi et n’est jamais identique à un texte déjà utilisé.', 'default' => true],
                    'writer_auto' => ['type' => 'boolean', 'label' => 'Rédiger dès que le nom est saisi', 'help' => 'Quand la description (ou l’article) est vide, elle est rédigée automatiquement après la saisie du nom. Rien n’est jamais écrasé si vous avez déjà écrit vous-même.', 'default' => true],
                    'writer_tone' => ['type' => 'select', 'label' => 'Ton des textes', 'default' => 'friendly', 'options' => ['friendly' => 'Chaleureux et convivial', 'professional' => 'Professionnel et sobre']],
                    'writer_use_ai' => ['type' => 'boolean', 'label' => 'Utiliser l’IA quand elle est configurée', 'help' => 'Si l’assistant est en mode « IA avec clé API » (Paramètres › Assistant IA), le modèle rédige les textes ; sinon, ou en cas de panne, la rédaction intégrée sans API prend le relais.', 'default' => true],
                    'writer_selling_points' => ['type' => 'list', 'label' => 'Arguments de vente de la boutique', 'help' => 'Un de ces arguments est glissé dans les points forts de chaque description. Placeholders : {shop_name}, {free_shipping_threshold}…', 'default' => [
                        ['text' => 'Livraison rapide chez vous'],
                        ['text' => 'Paiement à la livraison ou par Mobile Money'],
                        ['text' => 'Prix déstockage sur de grandes marques'],
                    ], 'fields' => ['text' => ['type' => 'text', 'label' => 'Argument']]],
                    'writer_closing' => ['type' => 'textarea', 'label' => 'Phrase de conclusion (facultatif)', 'help' => 'Terminée chaque description. Vide = phrases d’invitation variées.', 'default' => ''],
                ],
            ],
            'emails' => [
                'label' => 'E-mails',
                'icon' => 'mail',
                'fields' => [
                    'mail_enabled' => ['type' => 'boolean', 'label' => 'Envoyer les e-mails automatiques', 'help' => 'Interrupteur général : désactivé, plus aucun e-mail de la boutique ne part (sauf le test et la réinitialisation de mot de passe).', 'default' => true],
                    'mail_mode' => ['type' => 'select', 'label' => 'Serveur d’envoi', 'help' => 'Choisissez « Serveur SMTP » pour tout régler ici, ou conservez la configuration du fichier .env.', 'default' => 'smtp', 'options' => ['smtp' => 'Serveur SMTP (réglé ci-dessous)', 'env' => 'Configuration du fichier .env']],
                    'mail_provider' => ['show_when' => ['mail_mode' => 'smtp'], 'type' => 'select', 'label' => 'Votre messagerie', 'help' => 'Choisissez votre fournisseur : serveur, port et chiffrement sont réglés pour vous. Il suffit ensuite de saisir votre adresse et votre mot de passe. Gmail, Yahoo et iCloud demandent un « mot de passe d’application » (à créer dans la sécurité de votre compte), pas votre mot de passe habituel.', 'default' => 'custom', 'options' => MailSettings::providerOptions()],
                    'mail_host' => ['show_when' => ['mail_provider' => 'custom'], 'type' => 'text', 'label' => 'Serveur SMTP', 'help' => 'Ex. smtp.gmail.com, smtp.mailgun.org, mail.votredomaine.com.', 'default' => '', 'rules' => ['nullable', 'string', 'max:255']],
                    'mail_port' => ['show_when' => ['mail_provider' => 'custom'], 'type' => 'number', 'label' => 'Port', 'help' => '587 (TLS) ou 465 (SSL).', 'default' => 587, 'rules' => ['required', 'integer', 'min:1', 'max:65535']],
                    'mail_encryption' => ['show_when' => ['mail_provider' => 'custom'], 'type' => 'select', 'label' => 'Chiffrement', 'default' => 'tls', 'options' => ['tls' => 'TLS / STARTTLS (port 587)', 'ssl' => 'SSL (port 465)']],
                    'mail_username' => ['show_when' => ['mail_mode' => 'smtp'], 'type' => 'text', 'label' => 'Adresse e-mail / identifiant', 'help' => 'Votre adresse complète (ex. maboutique@gmail.com).', 'default' => '', 'rules' => ['nullable', 'string', 'max:255']],
                    'mail_password' => ['show_when' => ['mail_mode' => 'smtp'], 'type' => 'secret', 'label' => 'Mot de passe (ou mot de passe d’application)', 'help' => 'Stocké chiffré, jamais réaffiché.', 'default' => ''],
                    'mail_from_address' => ['type' => 'email', 'label' => 'Adresse d’expédition', 'help' => 'Souvent la même que l’identifiant SMTP. Vide = adresse du fichier .env.', 'default' => '', 'rules' => ['nullable', 'email']],
                    'mail_from_name' => ['type' => 'text', 'label' => 'Nom de l’expéditeur', 'default' => '{shop_name}', 'rules' => ['nullable', 'string', 'max:120']],
                    'mail_admin_address' => ['type' => 'email', 'label' => 'Adresse qui reçoit les alertes', 'help' => 'Vide = e-mail de contact de la boutique.', 'default' => '', 'rules' => ['nullable', 'email']],
                    'mail_admin_new_order' => ['type' => 'boolean', 'label' => 'Alerte : nouvelle commande', 'default' => true],
                    'mail_admin_payment_proof' => ['type' => 'boolean', 'label' => 'Alerte : preuve de paiement reçue', 'default' => true],
                    'mail_admin_contact' => ['type' => 'boolean', 'label' => 'Alerte : nouveau message de contact', 'default' => true],
                    'mail_customer_order' => ['type' => 'boolean', 'label' => 'Client : confirmation de commande', 'help' => 'Envoyée seulement si le client a laissé une adresse e-mail.', 'default' => true],
                    'mail_customer_order_subject' => ['type' => 'text', 'label' => 'Objet de la confirmation', 'help' => 'Valeurs : {order_number}, {customer_name}, {total}, {shop_name}.', 'default' => 'Votre commande {order_number} est bien enregistrée', 'rules' => ['nullable', 'string', 'max:200']],
                    'mail_customer_order_intro' => ['type' => 'textarea', 'label' => 'Texte de la confirmation', 'default' => 'Merci {customer_name} ! Nous avons bien reçu votre commande {order_number}. Nous vous appelons très vite pour confirmer la livraison.'],
                    'mail_customer_status' => ['type' => 'boolean', 'label' => 'Client : suivi de commande', 'help' => 'Un e-mail quand le statut de la commande change.', 'default' => true],
                    'mail_customer_status_statuses' => ['type' => 'checkboxes', 'label' => 'Statuts qui déclenchent un e-mail', 'default' => ['confirmed', 'shipped', 'delivered', 'cancelled'], 'options' => collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all()],
                    'mail_customer_status_subject' => ['type' => 'text', 'label' => 'Objet du suivi', 'help' => 'Valeurs : {order_number}, {status}, {customer_name}, {shop_name}.', 'default' => 'Commande {order_number} : {status}', 'rules' => ['nullable', 'string', 'max:200']],
                    'mail_customer_payment' => ['type' => 'boolean', 'label' => 'Client : décision sur son paiement', 'help' => 'Un e-mail quand le gestionnaire confirme ou refuse une preuve de paiement.', 'default' => true],
                    'mail_customer_payment_confirmed' => ['type' => 'textarea', 'label' => 'Texte : paiement confirmé', 'help' => 'Valeurs : {order_number}, {customer_name}, {amount} (montant confirmé), {due} (reste à payer), {shop_name}.', 'default' => 'Bonjour {customer_name}, nous avons bien reçu votre paiement de {amount} pour la commande {order_number}. Reste à payer : {due}.'],
                    'mail_customer_payment_rejected' => ['type' => 'textarea', 'label' => 'Texte : paiement refusé', 'help' => 'Valeurs : {order_number}, {customer_name}, {note} (motif saisi par le gestionnaire), {due}, {shop_name}.', 'default' => 'Bonjour {customer_name}, nous n’avons pas pu valider votre preuve de paiement pour la commande {order_number}. {note} Vous pouvez envoyer une nouvelle preuve depuis votre commande.'],
                    'mail_customer_status_intro' => ['type' => 'textarea', 'label' => 'Texte du suivi', 'default' => 'Bonjour {customer_name}, le statut de votre commande {order_number} a changé : {status}.'],
                    'mail_signature' => ['type' => 'text', 'label' => 'Signature', 'default' => 'À bientôt, l’équipe {shop_name}', 'rules' => ['nullable', 'string', 'max:200']],
                    'report_mail_enabled' => ['type' => 'boolean', 'label' => 'Rapport des ventes : envoi automatique par e-mail', 'help' => 'Envoie le rapport (chiffres, analyse, fichier Excel joint) sans que vous ayez à y penser.', 'default' => false],
                    'report_mail_frequency' => ['type' => 'select', 'label' => 'Rapport : fréquence', 'default' => 'weekly', 'options' => ReportMailer::FREQUENCIES],
                    'report_mail_weekday' => ['show_when' => ['report_mail_frequency' => 'weekly'], 'type' => 'select', 'label' => 'Rapport : jour d’envoi', 'default' => '1', 'options' => ['1' => 'Lundi', '2' => 'Mardi', '3' => 'Mercredi', '4' => 'Jeudi', '5' => 'Vendredi', '6' => 'Samedi', '7' => 'Dimanche']],
                    'report_mail_time' => ['type' => 'text', 'label' => 'Rapport : heure d’envoi (HH:MM)', 'help' => 'Heure du serveur. Exemple : 07:30.', 'default' => '07:00', 'rules' => ['required', 'regex:/^([01]?\\d|2[0-3]):[0-5]\\d$/']],
                    'report_mail_recipients' => ['type' => 'textarea', 'label' => 'Rapport : destinataires', 'help' => 'Une ou plusieurs adresses séparées par une virgule ou un retour à la ligne. Vide = adresse qui reçoit les alertes.', 'default' => '', 'rules' => ['nullable', 'string', 'max:1000']],
                    'report_mail_attach_excel' => ['type' => 'boolean', 'label' => 'Rapport : joindre le fichier Excel', 'default' => true],
                ],
            ],
            'sites' => [
                'label' => 'Nos sites',
                'icon' => 'globe',
                'fields' => [
                    'sites_enabled' => ['type' => 'boolean', 'label' => 'Activer la page « Nos sites »', 'help' => 'La page n’apparaît dans le menu et le pied de page que si au moins un site est renseigné.', 'default' => true],
                    'sites_header_link' => ['type' => 'boolean', 'label' => 'Ajouter « Nos sites » au menu du haut', 'default' => true],
                    'sites_menu_label' => ['type' => 'text', 'label' => 'Libellé du lien dans le menu', 'default' => 'Nos sites', 'rules' => ['required', 'max:40']],
                    'sites_title' => ['type' => 'text', 'label' => 'Titre de la page', 'default' => 'Nos sites', 'rules' => ['required', 'max:120']],
                    'sites_intro' => ['type' => 'textarea', 'label' => 'Texte d’introduction', 'default' => 'Retrouvez l’ensemble de nos boutiques et services en ligne.'],
                    'sites_button' => ['type' => 'text', 'label' => 'Texte du bouton', 'default' => 'Visiter le site', 'rules' => ['required', 'max:40']],
                    'sites_list' => ['type' => 'list', 'label' => 'Liste des sites', 'help' => 'Un bloc par site (boutique, entrepôt, point de retrait ou site web) : nom, emplacement, détails, adresse web facultative et image.', 'default' => [], 'fields' => [
                        'name' => ['type' => 'text', 'label' => 'Nom du site'],
                        'address' => ['type' => 'text', 'label' => 'Emplacement (adresse, repère)'],
                        'description' => ['type' => 'textarea', 'label' => 'Détails (horaires, téléphone, services…)'],
                        'url' => ['type' => 'url', 'label' => 'Adresse web ou lien de la carte (facultatif)'],
                        'image' => ['type' => 'image', 'label' => 'Image ou logo'],
                    ]],
                ],
            ],
            'inventory' => [
                'label' => 'Inventaires',
                'icon' => 'settings',
                'fields' => [
                    'inventory_access' => ['type' => 'select', 'label' => 'Qui peut utiliser les inventaires groupés', 'help' => 'Inventaire par catégorie, saisie en liste et quantités fictives. Cet onglet n’est visible que de l’administrateur principal.', 'default' => 'owner', 'options' => ['owner' => 'Réservé : administrateur principal et comptes autorisés ci-dessous', 'all' => 'Tous les utilisateurs de l’administration']],
                    'inventory_allowed_emails' => ['type' => 'textarea', 'label' => 'Comptes autorisés (une adresse e-mail par ligne)', 'help' => 'Ces utilisateurs pourront utiliser les inventaires même quand l’accès est réservé.', 'default' => ''],
                    'inventory_owner_email' => ['type' => 'email', 'label' => 'Administrateur principal (à contacter)', 'help' => 'Seul ce compte voit cet onglet. Son adresse est affichée aux utilisateurs refusés.', 'default' => 'sivatech.ci@gmail.com', 'rules' => ['required', 'email', 'max:255']],
                ],
            ],
            'maintenance' => [
                'label' => 'Maintenance',
                'icon' => 'settings',
                'fields' => [
                    'maintenance_enabled' => ['type' => 'boolean', 'label' => 'Activer la page de maintenance', 'help' => 'Activée : les visiteurs voient la page « bientôt disponible » à la place de la boutique. L’équipe connectée au back-office et les personnes qui saisissent le mot de passe d’accès voient le site normalement.', 'default' => false],
                    'maintenance_title' => ['type' => 'text', 'label' => 'Titre de la page', 'default' => 'Site en maintenance', 'rules' => ['required', 'max:120']],
                    'maintenance_message' => ['type' => 'textarea', 'label' => 'Message', 'default' => 'Nous mettons la boutique à jour : produits, prix et livraison. Elle sera bientôt de nouveau disponible. Merci de votre patience !', 'rules' => ['required', 'max:600']],
                    'maintenance_eta' => ['type' => 'text', 'label' => 'Retour prévu (facultatif)', 'help' => 'Ex. : Retour prévu lundi à 8h00. Laissez vide pour ne rien afficher.', 'default' => '', 'rules' => ['nullable', 'max:120']],
                    'maintenance_show_contact' => ['type' => 'boolean', 'label' => 'Afficher le téléphone et l’e-mail de la boutique', 'default' => true],
                    'maintenance_access_label' => ['type' => 'text', 'label' => 'Lien d’accès (en haut à droite)', 'default' => 'Accéder au site', 'rules' => ['required', 'max:40']],
                    'maintenance_password' => ['type' => 'secret', 'label' => 'Mot de passe d’accès au site', 'help' => 'Demandé quand on clique sur le lien d’accès. Stocké chiffré, jamais réaffiché. Sans mot de passe, le lien d’accès n’apparaît pas.', 'default' => ''],
                ],
            ],
            'security' => [
                'label' => 'Sécurité des comptes',
                'icon' => 'settings',
                'fields' => [
                    'password_require_mixed' => ['type' => 'boolean', 'label' => 'Mots de passe : majuscule et minuscule obligatoires', 'default' => false],
                    'password_require_numbers' => ['type' => 'boolean', 'label' => 'Mots de passe : au moins un chiffre', 'default' => false],
                    'password_require_symbols' => ['type' => 'boolean', 'label' => 'Mots de passe : au moins un symbole (@, #, !…)', 'default' => false],
                    'password_link_minutes' => ['type' => 'number', 'label' => 'Validité des liens de mot de passe (minutes)', 'help' => 'Liens « mot de passe oublié » et invitations envoyées aux utilisateurs. 4320 = 3 jours.', 'default' => 4320, 'rules' => ['required', 'integer', 'min:10', 'max:43200']],
                    'password_min_length' => ['type' => 'number', 'label' => 'Longueur minimale des mots de passe', 'help' => 'S’applique à tous les comptes (clients et équipe) à l’inscription, au changement et à la réinitialisation. Les mots de passe courts sont faciles à deviner : 8 ou plus est conseillé en production.', 'default' => 4, 'rules' => ['required', 'integer', 'min:1', 'max:64']],
                ],
            ],
            'analytics' => [
                'label' => 'Statistiques visiteurs',
                'icon' => 'pie',
                'fields' => [
                    'analytics_enabled' => ['type' => 'boolean', 'label' => 'Suivre les visites de la boutique', 'help' => 'Compte les visites, pages vues, recherches, ajouts au panier et commandes, de façon anonyme (aucune adresse IP, aucun nom ni numéro n’est enregistré). Le rapport est dans Ventes > Visiteurs.', 'default' => true],
                    'analytics_respect_dnt' => ['type' => 'boolean', 'label' => 'Respecter « Ne pas me suivre » du navigateur', 'help' => 'Les visiteurs qui l’activent ne sont pas comptés.', 'default' => true],
                    'analytics_session_minutes' => ['type' => 'number', 'label' => 'Une nouvelle visite commence après (minutes d’inactivité)', 'default' => 30, 'rules' => ['required', 'integer', 'min:5', 'max:240']],
                    'analytics_retention_days' => ['type' => 'number', 'label' => 'Conservation des visites (jours)', 'help' => '0 = illimitée. Les visites plus anciennes sont supprimées chaque nuit.', 'default' => 365, 'rules' => ['required', 'integer', 'min:0', 'max:3650']],
                ],
            ],
            'seo' => [
                'label' => 'Référencement (SEO)',
                'icon' => 'search',
                'fields' => [
                    'seo_indexing' => ['type' => 'boolean', 'label' => 'Autoriser les moteurs de recherche', 'help' => 'Décochez tant que le site est en test : Google ne l’indexera pas (balise noindex + robots.txt). À cocher au lancement officiel.', 'default' => true],
                    'seo_home_title' => ['type' => 'text', 'label' => 'Titre de la page d’accueil (onglet et Google)', 'help' => '60 caractères idéalement. Placeholders : {shop_name}, {delivery_zone}.', 'default' => '{shop_name} — Produits d’entretien et de bien-être à prix déstockés', 'rules' => ['required', 'max:120']],
                    'seo_product_title' => ['type' => 'text', 'label' => 'Titre des fiches produit', 'help' => 'Valeurs : {name}, {variant}, {brand}, {category}, {price}. Le nom de la boutique est ajouté automatiquement.', 'default' => '{name} {variant} — {brand}', 'rules' => ['required', 'max:120']],
                    'seo_product_description' => ['type' => 'textarea', 'label' => 'Description Google des fiches produit sans texte', 'help' => 'Utilisée si le produit n’a pas de description. Valeurs : {name}, {variant}, {brand}, {category}, {price}, {shop_name}, {delivery_zone}.', 'default' => 'Achetez {name} ({brand}) à {price} chez {shop_name}. Livraison rapide en {delivery_zone} et paiement à la livraison.'],
                    'seo_category_title' => ['type' => 'text', 'label' => 'Titre des pages catégorie', 'help' => 'Valeur : {category}.', 'default' => '{category} à prix déstockés', 'rules' => ['required', 'max:120']],
                    'seo_category_description' => ['type' => 'textarea', 'label' => 'Description Google des pages catégorie', 'help' => 'Valeurs : {category}, {shop_name}, {delivery_zone}.', 'default' => 'Découvrez notre sélection {category} : produits d’entretien et de bien-être à prix déstockés, livrés en {delivery_zone}. Paiement à la livraison.'],
                    'seo_default_image' => ['type' => 'image', 'label' => 'Image de partage (réseaux sociaux, WhatsApp, Google)', 'help' => '1200 × 630 px conseillé. Vide = logo de la boutique.', 'default' => ''],
                    'seo_twitter' => ['type' => 'text', 'label' => 'Compte X / Twitter', 'help' => 'Sans le @.', 'default' => '', 'rules' => ['nullable', 'max:40']],
                    'seo_google_verification' => ['type' => 'text', 'label' => 'Code de vérification Google Search Console', 'help' => 'La valeur « content » de la balise fournie par Google.', 'default' => '', 'rules' => ['nullable', 'max:120']],
                    'seo_bing_verification' => ['type' => 'text', 'label' => 'Code de vérification Bing Webmaster', 'default' => '', 'rules' => ['nullable', 'max:120']],
                ],
            ],
            'app' => [
                'label' => 'Application mobile',
                'icon' => 'phone',
                'fields' => [
                    'pwa_enabled' => ['type' => 'boolean', 'label' => 'Application installable (PWA)', 'help' => 'Le site peut être ajouté à l’écran d’accueil du téléphone et s’ouvre comme une application.', 'default' => true],
                    'pwa_short_name' => ['type' => 'text', 'label' => 'Nom sous l’icône', 'help' => '12 caractères conseillés. Vide = nom de la boutique.', 'default' => '', 'rules' => ['nullable', 'max:24']],
                    'pwa_background_color' => ['type' => 'color', 'label' => 'Couleur de l’écran de démarrage', 'default' => '#ffffff', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                    'pwa_install_prompt' => ['type' => 'boolean', 'label' => 'Proposer l’installation sur mobile', 'help' => 'Une fenêtre élégante s’affiche en bas de l’écran, au bon moment (jamais en pleine commande).', 'default' => true],
                    'pwa_install_delay' => ['type' => 'number', 'label' => 'Délai avant la proposition (secondes)', 'default' => 25, 'rules' => ['required', 'integer', 'min:3', 'max:600']],
                    'pwa_install_cooldown_days' => ['type' => 'number', 'label' => 'Jours avant de la reproposer après « Plus tard »', 'default' => 7, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
                    'pwa_install_title' => ['type' => 'text', 'label' => 'Titre de la proposition', 'default' => 'Installez {shop_name}', 'rules' => ['required', 'max:80']],
                    'pwa_install_text' => ['type' => 'textarea', 'label' => 'Texte de la proposition', 'default' => 'Accès en un geste, navigation plus rapide et alertes sur vos commandes et promotions.'],
                    'pwa_install_button' => ['type' => 'text', 'label' => 'Bouton d’installation', 'default' => 'Installer', 'rules' => ['required', 'max:30']],
                    'pwa_install_later' => ['type' => 'text', 'label' => 'Bouton « plus tard »', 'default' => 'Plus tard', 'rules' => ['required', 'max:30']],
                    'pwa_ios_text' => ['type' => 'textarea', 'label' => 'Aide iPhone / iPad', 'help' => 'Safari n’installe pas en un clic : ce texte explique le geste.', 'default' => 'Touchez le bouton Partager, puis « Sur l’écran d’accueil ».'],
                    'push_enabled' => ['type' => 'boolean', 'label' => 'Notifications (même site fermé)', 'help' => 'Alertes poussées sur le téléphone ou l’ordinateur, sans installation obligatoire.', 'default' => true],
                    'push_admin_payment_proof' => ['type' => 'boolean', 'label' => 'Équipe : alerte à chaque preuve de paiement reçue', 'default' => true],
                    'push_admin_new_order' => ['type' => 'boolean', 'label' => 'Équipe : alerte à chaque nouvelle commande', 'help' => 'Chaque membre active les alertes depuis son tableau de bord (icône cloche).', 'default' => true],
                    'push_admin_title' => ['type' => 'text', 'label' => 'Titre de l’alerte équipe', 'default' => 'Nouvelle commande', 'rules' => ['required', 'max:80']],
                    'push_customer_order' => ['type' => 'boolean', 'label' => 'Client : confirmation de commande', 'default' => true],
                    'push_customer_title' => ['type' => 'text', 'label' => 'Titre de la confirmation', 'help' => 'Valeurs : {number}, {total}, {name}, {shop_name}.', 'default' => 'Commande {number} reçue', 'rules' => ['required', 'max:80']],
                    'push_customer_body' => ['type' => 'textarea', 'label' => 'Texte de la confirmation', 'default' => 'Merci {name} ! Nous vous appelons très vite pour confirmer la livraison ({total}).'],
                    'push_customer_status' => ['type' => 'boolean', 'label' => 'Client : changement de statut', 'default' => true],
                    'push_customer_status_title' => ['type' => 'text', 'label' => 'Titre du suivi', 'help' => 'Valeurs : {number}, {status}, {name}.', 'default' => 'Commande {number} : {status}', 'rules' => ['required', 'max:80']],
                    'push_customer_payment' => ['type' => 'boolean', 'label' => 'Client : décision sur son paiement', 'default' => true],
                    'push_customer_payment_confirmed' => ['type' => 'text', 'label' => 'Notification : paiement confirmé', 'help' => 'Valeurs : {number}, {amount}, {due}, {name}.', 'default' => 'Paiement reçu : {amount} pour la commande {number}. Reste à payer : {due}.', 'rules' => ['required', 'max:120']],
                    'push_customer_payment_rejected' => ['type' => 'text', 'label' => 'Notification : paiement refusé', 'help' => 'Valeurs : {number}, {note}, {name}.', 'default' => 'Votre preuve de paiement de la commande {number} n’a pas pu être validée. Renvoyez-la depuis votre commande.', 'rules' => ['required', 'max:120']],
                    'push_customer_status_body' => ['type' => 'textarea', 'label' => 'Texte du suivi', 'default' => 'Bonjour {name}, le statut de votre commande est maintenant « {status} ».'],
                    'push_prompt_title' => ['type' => 'text', 'label' => 'Proposition d’alertes (après commande) : titre', 'default' => 'Suivre ma commande en direct', 'rules' => ['required', 'max:80']],
                    'push_prompt_text' => ['type' => 'textarea', 'label' => 'Proposition d’alertes : texte', 'default' => 'Recevez une notification dès que votre commande est confirmée, expédiée ou livrée.'],
                    'push_prompt_button' => ['type' => 'text', 'label' => 'Proposition d’alertes : bouton', 'default' => 'Activer les notifications', 'rules' => ['required', 'max:40']],
                ],
            ],
            'assistant' => [
                'label' => 'Assistant IA',
                'icon' => 'sparkles',
                'fields' => [
                    'ai_enabled' => ['type' => 'boolean', 'label' => 'Activer l’assistant sur la boutique', 'help' => 'Affiche le bouton de discussion aux visiteurs.', 'default' => true],
                    'ai_mode' => ['type' => 'select', 'label' => 'Type d’assistant', 'help' => 'Le robot intégré fonctionne sans API ni abonnement : il répond avec vos règles, votre catalogue, la livraison, les paiements et le suivi de commande. L’IA avec clé API comprend le langage libre mais est payante. Si l’IA est indisponible, le robot prend le relais.', 'default' => 'bot', 'options' => ['bot' => 'Robot intégré (sans API, gratuit)', 'llm' => 'IA avec clé API (Claude, OpenAI…)']],
                    'ai_provider' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'select', 'label' => 'Fournisseur d’IA (mode IA)', 'default' => 'anthropic', 'options' => ['anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI ou compatible (Mistral, Groq, Ollama…)']],
                    'ai_api_key' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'secret', 'label' => 'Clé API', 'help' => 'Stockée chiffrée, jamais réaffichée. Vous pouvez aussi la définir dans le fichier .env (AI_API_KEY).', 'default' => ''],
                    'ai_model' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'text', 'label' => 'Modèle', 'help' => 'Vide = modèle conseillé du fournisseur (claude-haiku-5-5 ou gpt-4o-mini).', 'default' => ''],
                    'ai_base_url' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'text', 'label' => 'Adresse de l’API (facultatif)', 'help' => 'Pour un fournisseur compatible OpenAI (ex. https://api.mistral.ai/v1). Vide = adresse officielle.', 'default' => '', 'rules' => ['nullable', 'url', 'max:255']],
                    'ai_temperature' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'number', 'label' => 'Créativité (0 = factuel, 1 = créatif)', 'default' => 0.4, 'rules' => ['required', 'numeric', 'min:0', 'max:1']],
                    'ai_max_tokens' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'number', 'label' => 'Longueur maximale d’une réponse (tokens)', 'default' => 500, 'rules' => ['required', 'integer', 'min:100', 'max:4000']],
                    'ai_name' => ['type' => 'text', 'label' => 'Prénom de l’assistant', 'default' => 'Léa', 'rules' => ['required', 'max:40']],
                    'ai_title' => ['type' => 'text', 'label' => 'Sous-titre dans la fenêtre', 'default' => 'Assistante {shop_name}'],
                    'ai_avatar' => ['type' => 'image', 'label' => 'Photo ou avatar', 'help' => 'Vide = icône par défaut.', 'default' => ''],
                    'ai_launcher_label' => ['type' => 'text', 'label' => 'Texte du bouton flottant', 'default' => 'Besoin d’aide ?'],
                    'ai_position' => ['type' => 'select', 'label' => 'Position du bouton', 'default' => 'right', 'options' => ['right' => 'En bas à droite', 'left' => 'En bas à gauche']],
                    'ai_welcome' => ['type' => 'textarea', 'label' => 'Message d’accueil', 'default' => 'Bonjour ! Je suis {ai_name}, l’assistante de {shop_name}. Je peux vous conseiller, vérifier un prix ou un stock, suivre une commande… Comment puis-je vous aider ?'],
                    'ai_suggestions' => ['type' => 'list', 'label' => 'Questions suggérées', 'help' => 'Boutons proposés à l’ouverture de la conversation.', 'default' => [
                        ['text' => 'Quelles sont vos promotions ?'],
                        ['text' => 'Que vendez-vous ? (catalogue)'],
                        ['text' => 'Quels sont vos délais de livraison ?'],
                        ['text' => 'Quels moyens de paiement acceptez-vous ?'],
                        ['text' => 'Pouvez-vous me conseiller un produit ?'],
                        ['text' => 'Où en est ma commande ?'],
                    ], 'fields' => ['text' => ['type' => 'text', 'label' => 'Question']]],
                    'ai_instructions' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'textarea', 'label' => 'Personnalité et consignes', 'help' => 'Ton, style, règles propres à votre boutique. L’assistant connaît déjà le catalogue, la livraison, les paiements et les pages du site.', 'default' => 'Tu es chaleureuse, claire et concise. Tu tutoies ou vouvoies comme le client. Tu proposes toujours une étape suivante (voir le produit, ajouter au panier, passer commande). Tu ne promets jamais de remise ni de délai qui ne figure pas dans les informations fournies.'],
                    'ai_site_guide' => ['type' => 'textarea', 'label' => 'Guide du site (comment le site fonctionne)', 'help' => 'Aide l’assistant à orienter les clients vers les bonnes pages. Adaptez-le si vous modifiez votre site.', 'default' => 'Boutique : /shop (tous les produits), /best-deals (bons plans), /new-arrivals (nouveautés), /brands (marques).
Panier et commande : /cart — le client ajoute des produits, saisit son téléphone (avec l’indicatif du pays), son adresse, choisit un moyen de paiement puis valide. Un code promo peut être saisi dans le panier.
Compte : /account — inscription et connexion avec le numéro de téléphone (l’e-mail est facultatif), historique des commandes, reçus imprimables.
Suivi de commande : /track-order — avec le numéro de commande et le téléphone.
Contact : /contact. Pages d’information : /page/returns (retours), /page/shipping (livraison), /page/terms (conditions).
Jeux et surprises : des codes promo, une roue de la chance et des offres peuvent apparaître en fenêtre sur le site.'],
                    'ai_extra_knowledge' => ['type' => 'textarea', 'label' => 'Connaissances supplémentaires (FAQ)', 'help' => 'Questions fréquentes, horaires, conseils d’utilisation des produits… tout ce que l’assistant doit savoir en plus.', 'default' => ''],
                    'bot_rules' => ['type' => 'list', 'label' => 'Questions / réponses du robot', 'help' => 'Mode robot : si le message contient un des mots-clés (séparés par des virgules), la réponse est envoyée. Vous pouvez utiliser {shop_name}. Plus il y a de règles, plus le robot est malin.', 'default' => [
                        ['keywords' => 'horaire, ouvert, ouverture, heure', 'reply' => 'Nous prenons les commandes en ligne 24h/24. Le service client répond {response_time}.'],
                        ['keywords' => 'promo, promotion, reduction, remise, code', 'reply' => 'Retrouvez nos bons plans sur la page /best-deals et tentez la roue de la chance sur le site !'],
                    ], 'fields' => [
                        'keywords' => ['type' => 'text', 'label' => 'Mots-clés (séparés par des virgules)'],
                        'reply' => ['type' => 'textarea', 'label' => 'Réponse'],
                    ]],
                    'bot_greeting_reply' => ['type' => 'textarea', 'label' => 'Réponse à « bonjour » (mode robot)', 'default' => 'Bonjour et bienvenue chez {shop_name} ! Je peux vous renseigner sur nos produits, la livraison, les paiements ou suivre votre commande.'],
                    'bot_thanks_reply' => ['type' => 'textarea', 'label' => 'Réponse à « merci » (mode robot)', 'default' => 'Avec plaisir ! N’hésitez pas si vous avez d’autres questions.'],
                    'bot_unknown_reply' => ['type' => 'textarea', 'label' => 'Réponse quand le robot ne comprend pas', 'default' => 'Je n’ai pas bien compris. Essayez avec le nom d’un produit, ou demandez-moi la livraison, les paiements, les retours ou le suivi de commande. Un conseiller peut aussi vous répondre.'],
                    'ai_know_catalog' => ['type' => 'boolean', 'label' => 'Connaît le catalogue (produits, prix, stock, variantes)', 'default' => true],
                    'ai_know_delivery' => ['type' => 'boolean', 'label' => 'Connaît la livraison et les moyens de paiement', 'default' => true],
                    'ai_know_pages' => ['type' => 'boolean', 'label' => 'Connaît les pages d’information (retours, conditions…)', 'default' => true],
                    'ai_know_blog' => ['type' => 'boolean', 'label' => 'Connaît le blog, les marques, les packs et offres spéciales', 'help' => 'Il peut citer un article (avec sa miniature), présenter une marque ou un pack et orienter vers la bonne page.', 'default' => true],
                    'ai_cancel_reply' => ['type' => 'textarea', 'label' => 'Réponse quand le client veut annuler ou hésite', 'help' => 'L’assistant n’aide pas à annuler : il rassure et ramène vers l’achat. Variables : {shop_name}.', 'default' => 'Je comprends votre hésitation, et c’est normal de vouloir être sûr(e). Sachez que vous pouvez payer à la réception, que la livraison est rapide et que nous sommes là en cas de souci. Qu’est-ce qui vous retient : le prix, le délai ou un doute sur le produit ? Dites-le-moi, je m’en occupe et on finalise ensemble en une minute.'],
                    'ai_know_orders' => ['type' => 'boolean', 'label' => 'Peut renseigner sur une commande', 'help' => 'Uniquement si le client donne son numéro de commande ET son téléphone, ou s’il est connecté à son compte.', 'default' => true],
                    'ai_products_in_context' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'number', 'label' => 'Produits transmis à l’IA à chaque question', 'default' => 8, 'rules' => ['required', 'integer', 'min:0', 'max:30']],
                    'ai_handoff_enabled' => ['type' => 'boolean', 'label' => 'Proposer de parler à un humain (WhatsApp)', 'help' => 'Utilise le numéro WhatsApp de l’onglet Contact.', 'default' => true],
                    'ai_handoff_label' => ['type' => 'text', 'label' => 'Texte du bouton « humain »', 'default' => 'Parler à un conseiller'],
                    'ai_fallback_message' => ['type' => 'textarea', 'label' => 'Message si l’assistant est indisponible', 'default' => 'Je rencontre un souci technique. Vous pouvez nous écrire depuis la page Contact ou sur WhatsApp : nous répondons très vite.'],
                    'ai_sales_enabled' => ['type' => 'boolean', 'label' => 'Mode vendeur : conseiller, rassurer et conclure la vente', 'help' => 'L’assistant écoute le besoin, recommande, répond aux hésitations (prix, confiance, livraison), propose un complément puis invite à commander.', 'default' => true],
                    'ai_sales_playbook' => ['type' => 'textarea', 'label' => 'Méthode de vente de l’assistant', 'help' => 'Consignes de vendeur transmises à l’IA (mode IA). Le robot intégré utilise les réponses ci-dessous.', 'default' => "1. Accueille chaleureusement, pose UNE question pour comprendre le besoin (usage, taille de la famille, budget).\n2. Recommande 1 à 3 produits précis du catalogue en expliquant le bénéfice concret pour CE client, pas des généralités.\n3. Rassure : paiement à la livraison possible, retours, livraison, avis de clients. N’invente jamais un chiffre ni une garantie.\n4. Traite les objections avec empathie : prix (rappelle les remises et le rapport qualité/prix), confiance (paiement à la livraison, contact humain), délai (rappelle le délai réel).\n5. Propose un complément utile (vente additionnelle) ou rappelle la livraison offerte à partir du seuil, sans insister plus d’une fois.\n6. Crée une urgence honnête uniquement si elle est réelle (stock faible, offre en cours).\n7. Dès que le client est décidé, invite-le à commander ici même : « Je prends votre commande maintenant, ça ne prend qu’une minute »."],
                    'bot_sales_closing' => ['type' => 'textarea', 'label' => 'Phrase de conclusion après une recommandation (mode robot)', 'help' => 'Ajoutée après les produits proposés pour pousser vers la commande.', 'default' => 'Dites-moi « je commande » et je prends votre commande ici, en une minute : paiement à la livraison possible.'],
                    'bot_sales_objections' => ['type' => 'list', 'label' => 'Réponses aux hésitations (mode robot)', 'help' => 'Si le client écrit un de ces mots-clés, le robot rassure comme un vendeur.', 'default' => [
                        ['keywords' => 'cher, trop cher, budget, moins cher, reduction', 'reply' => 'Je comprends, le budget compte. C’est justement l’intérêt du déstockage : des produits de qualité à prix réduits. Regardez les bons plans sur /best-deals, et la livraison est offerte dès {free_shipping_threshold}. Je peux vous orienter vers l’option la plus économique ?'],
                        ['keywords' => 'confiance, arnaque, fiable, securite, serieux, peur', 'reply' => 'Votre prudence est normale. Chez {shop_name}, vous pouvez payer à la livraison si ce moyen est proposé : vous ne payez qu’en recevant votre colis. Notre équipe vous répond sous {response_time}. Voulez-vous que je vous aide à commander en toute sérénité ?'],
                        ['keywords' => 'hesite, reflechir, plus tard, pas sur, pas encore', 'reply' => 'Prenez le temps qu’il faut. Sachez simplement que le stock de certains produits est limité. Je peux garder votre panier prêt : dites-moi ce qui vous retient (prix, délai, qualité ?) et je vous réponds franchement.'],
                    ], 'fields' => [
                        'keywords' => ['type' => 'text', 'label' => 'Mots-clés (séparés par des virgules)'],
                        'reply' => ['type' => 'textarea', 'label' => 'Réponse'],
                    ]],
                    'ai_order_enabled' => ['type' => 'boolean', 'label' => 'Prise de commande guidée dans la discussion', 'help' => 'Le visiteur peut passer sa commande directement dans le chat, étape par étape (nom, téléphone, ville, adresse, paiement). Prix et livraison sont recalculés par le serveur.', 'default' => true],
                    'ai_order_cta' => ['type' => 'text', 'label' => 'Bouton « commander »', 'default' => 'Commander maintenant'],
                    'ai_order_buy' => ['type' => 'text', 'label' => 'Bouton « commander » sur chaque fiche produit du chat', 'help' => 'Ajoute le produit au panier et lance la commande dans la discussion.', 'default' => 'Commander'],
                    'ai_order_empty' => ['type' => 'textarea', 'label' => 'Message si le panier est vide', 'default' => 'Avec plaisir ! Dites-moi ce dont vous avez besoin (ex. lessive, javel, savon) et je vous propose les meilleurs produits à ajouter au panier.'],
                    'ai_order_ask_name' => ['type' => 'text', 'label' => 'Question : nom', 'default' => 'Parfait ! Pour préparer votre commande, quel est votre nom complet ?'],
                    'ai_order_ask_phone' => ['type' => 'text', 'label' => 'Question : téléphone', 'default' => 'Merci {name} ! Quel est votre numéro de téléphone ? Le livreur vous appellera à l’arrivée.'],
                    'ai_order_ask_city' => ['type' => 'text', 'label' => 'Question : ville', 'default' => 'Dans quelle ville souhaitez-vous être livré(e) ?'],
                    'ai_order_ask_email' => ['type' => 'text', 'label' => 'Question : e-mail (facultatif)', 'default' => 'Voulez-vous recevoir la confirmation par e-mail ? Donnez-moi votre adresse, ou touchez « Passer ».'],
                    'ai_order_ask_address' => ['type' => 'text', 'label' => 'Question : adresse', 'default' => 'Quelle est votre adresse de livraison (quartier, rue, repère connu) ?'],
                    'ai_order_ask_payment' => ['type' => 'text', 'label' => 'Question : paiement', 'default' => 'Comment souhaitez-vous payer ?'],
                    'ai_order_reassurance' => ['type' => 'textarea', 'label' => 'Message de réassurance avant validation', 'default' => 'Vous ne payez que ce qui est indiqué ci-dessus. Notre équipe vous rappelle pour confirmer, et vous suivez votre colis avec votre numéro de commande.'],
                    'ai_order_done' => ['type' => 'textarea', 'label' => 'Message après la commande', 'help' => 'Variables : {number}, {total}.', 'default' => 'Merci ! Votre commande {number} est enregistrée (total {total}). Nous vous contactons très vite pour la livraison. Belle journée !'],
                    'ai_voice_enabled' => ['type' => 'boolean', 'label' => 'Dictée vocale et lecture des réponses à voix haute', 'help' => 'Utilise la voix du navigateur (gratuit, sans API). Micro pour dicter, haut-parleur pour écouter l’assistant. Fonctionne surtout sur Chrome, Edge et Safari.', 'default' => true],
                    'ai_voice_lang' => ['type' => 'text', 'label' => 'Langue de la voix', 'help' => 'Code de langue, ex. fr-FR, en-US.', 'default' => 'fr-FR'],
                    'ai_rate_limit' => ['type' => 'number', 'label' => 'Messages maximum par visiteur et par minute', 'default' => 10, 'rules' => ['required', 'integer', 'min:1', 'max:60']],
                    'ai_daily_limit' => ['show_when' => ['ai_mode' => 'llm'], 'type' => 'number', 'label' => 'Plafond de messages par jour (toute la boutique)', 'help' => '0 = illimité. Protège votre budget.', 'default' => 500, 'rules' => ['required', 'integer', 'min:0', 'max:100000']],
                    'ai_history_length' => ['type' => 'number', 'label' => 'Messages précédents retenus dans la conversation', 'default' => 12, 'rules' => ['required', 'integer', 'min:2', 'max:40']],
                    'ai_save_conversations' => ['type' => 'boolean', 'label' => 'Enregistrer les conversations (consultables dans l’administration)', 'default' => true],
                    'ai_retention_days' => ['type' => 'number', 'label' => 'Durée de conservation des conversations (jours)', 'help' => '0 = conservation illimitée.', 'default' => 90, 'rules' => ['required', 'integer', 'min:0', 'max:3650']],
                ],
            ],
            'marketing' => [
                'label' => 'Promotions et animations',
                'icon' => 'trend-up',
                'fields' => [
                    'wheel_max_per_ip_day' => ['type' => 'number', 'label' => 'Roue : tours maximum par appareil réseau et par jour', 'help' => 'Limite les tours depuis une même connexion (adresse IP), même avec des numéros différents. 0 = pas de limite.', 'default' => 3, 'rules' => ['required', 'integer', 'min:0', 'max:1000']],
                    'promotions_managers_can_edit' => ['type' => 'boolean', 'label' => 'Promotions : les gestionnaires peuvent les modifier', 'help' => 'Désactivé : seuls les administrateurs créent, modifient ou suppriment les promotions. Les gestionnaires peuvent les consulter.', 'default' => false],
                    'coupon_exclude_reduced' => ['type' => 'boolean', 'label' => 'Codes promo : exclure les produits déjà en promotion', 'help' => 'Activé : un code promo ne réduit pas une seconde fois les produits qui ont déjà un prix barré (la réduction ne se cumule pas).', 'default' => true],
                    'coupon_offer_rule' => ['type' => 'select', 'label' => 'Code promo et offres spéciales (packs, remises)', 'help' => 'Que se passe-t-il quand un panier contient une offre spéciale et que le client saisit un code promo ?', 'options' => ['after' => 'Le code s’applique sur le montant restant après les offres', 'block' => 'Pas de code avec les offres (le code est refusé)', 'free' => 'Cumul total : le code s’applique sur le prix normal'], 'default' => 'after'],
                    'coupon_personal_retention_days' => ['type' => 'number', 'label' => 'Codes promo personnels expirés : suppression après (jours)', 'help' => 'Les codes personnels (roue, bienvenue, newsletter) expirés et jamais utilisés sont supprimés chaque nuit après ce délai. 0 = on les garde.', 'default' => 30, 'rules' => ['required', 'integer', 'min:0', 'max:3650']],
                    'wheel_code_days' => ['type' => 'number', 'label' => 'Roue : durée de validité du code gagné (jours)', 'help' => 'Le gagnant reçoit un code personnel, à usage unique, lié à son numéro. Le code de la roue sert de modèle : sa limite d’utilisation plafonne le nombre de gains.', 'default' => 14, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
                    'announcement_enabled' => ['type' => 'boolean', 'label' => 'Afficher la barre d’annonces (haut du site)', 'default' => true],
                    'announcement_items' => ['type' => 'list', 'label' => 'Messages de la barre d’annonces', 'help' => 'Les messages défilent à tour de rôle. Valeurs automatiques possibles : {free_shipping_threshold}, {return_days}…', 'default' => [
                        ['icon' => 'truck', 'text' => 'Livraison offerte dès {free_shipping_threshold} d’achat', 'url' => '/shop'],
                        ['icon' => 'tag', 'text' => 'Jusqu’à -30 % sur nos bons plans', 'url' => '/best-deals'],
                        ['icon' => 'shield', 'text' => 'Paiement à la livraison ou Mobile Money', 'url' => ''],
                    ], 'fields' => ['icon' => ['type' => 'select', 'label' => 'Icône (animée)', 'options' => $icons], 'image' => ['type' => 'image', 'label' => 'Animation GIF (remplace l’icône)', 'help' => 'Un GIF ou une image animée de petite taille (environ 40 px de haut).'], 'text' => ['type' => 'text', 'label' => 'Message'], 'url' => ['type' => 'text', 'label' => 'Lien (facultatif)']]],
                    'announcement_effect' => ['type' => 'select', 'label' => 'Animation du texte de la barre', 'help' => 'Chaque message peut aussi porter un GIF ou une icône animée.', 'default' => 'fade', 'options' => ['fade' => 'Apparition douce', 'typing' => 'Machine à écrire', 'marquee' => 'Défilement continu', 'blink' => 'Clignotant', 'bounce' => 'Rebond', 'rainbow' => 'Couleurs qui défilent', 'shine' => 'Reflet brillant']],
                    'announcement_speed' => ['type' => 'number', 'label' => 'Durée d’affichage d’un message (secondes)', 'default' => 4, 'rules' => ['required', 'integer', 'min:2', 'max:30']],
                    'announcement_bg' => ['type' => 'color', 'label' => 'Couleur de fond de la barre', 'default' => '#0f4a1f'],
                    'announcement_color' => ['type' => 'color', 'label' => 'Couleur du texte de la barre', 'default' => '#ffffff'],
                    'announcement_ends_at' => ['type' => 'datetime', 'label' => 'Compte à rebours dans la barre (date de fin)', 'help' => 'Vide = pas de compte à rebours.', 'default' => ''],
                    'welcome_coupon_code' => ['type' => 'text', 'label' => 'Code promo offert à l’inscription d’un compte', 'help' => 'Créez le code dans Promotions, puis saisissez-le ici. Vide = aucun cadeau.', 'default' => ''],
                    'mobile_nav_enabled' => ['type' => 'boolean', 'label' => 'Barre de navigation fixe en bas sur mobile', 'help' => 'Désactivée par défaut : le compte et le panier restent en haut, dans l’en-tête.', 'default' => false],
                    'sticky_cta_enabled' => ['type' => 'boolean', 'label' => 'Bouton « Ajouter au panier » fixe sur les fiches produit (mobile)', 'default' => true],
                    'whatsapp_float_enabled' => ['type' => 'boolean', 'label' => 'Bouton WhatsApp flottant', 'help' => 'Utilise le numéro WhatsApp de l’onglet Contact.', 'default' => true],
                    'whatsapp_product_enabled' => ['type' => 'boolean', 'label' => 'WhatsApp : question sur un produit (chat et page Contact)', 'help' => 'Le client écrit à la boutique avec le nom, le prix, la photo et le lien du produit.', 'default' => true],
                    'whatsapp_product_message' => ['type' => 'textarea', 'label' => 'Message WhatsApp sur un produit', 'help' => 'Valeurs : {product}, {price}, {image} (lien de la photo), {link} (page du produit), {shop_name}.', 'default' => "Bonjour {shop_name}, je suis intéressé(e) par ce produit :\n{product} — {price}\nPhoto : {image}\nLien : {link}"],
                    'whatsapp_order_enabled' => ['type' => 'boolean', 'label' => 'WhatsApp : envoyer sa commande après validation', 'help' => 'Un bouton sur la page de confirmation (et dans le chat) envoie le détail de la commande à la boutique.', 'default' => true],
                    'button_add_label' => ['type' => 'text', 'label' => 'Bouton boutique : ajouter un produit', 'help' => 'Cartes produit et fiche produit. Ex. : Ajouter au panier, Acheter, Commander.', 'default' => 'Ajouter au panier', 'rules' => ['required', 'max:30']],
                    'button_add_short_label' => ['type' => 'text', 'label' => 'Bouton fixe de la fiche produit (mobile)', 'default' => 'Ajouter', 'rules' => ['required', 'max:20']],
                    'button_option_label' => ['type' => 'text', 'label' => 'Bouton boutique : produit à options', 'default' => 'Choisir une option', 'rules' => ['required', 'max:30']],
                    'button_soldout_label' => ['type' => 'text', 'label' => 'Bouton boutique : produit épuisé', 'default' => 'Indisponible', 'rules' => ['required', 'max:30']],
                    'button_pack_label' => ['type' => 'text', 'label' => 'Bouton page offre : pack', 'help' => 'Chaque offre peut aussi avoir son propre texte dans sa fiche.', 'default' => 'Ajouter le pack au panier', 'rules' => ['required', 'max:40']],
                    'button_offer_label' => ['type' => 'text', 'label' => 'Bouton page offre : remise', 'default' => 'Ajouter l’offre au panier', 'rules' => ['required', 'max:40']],
                    'button_details_label' => ['type' => 'text', 'label' => 'Lien page offre : voir le détail', 'default' => 'Voir la composition', 'rules' => ['required', 'max:30']],
                    'whatsapp_order_button' => ['type' => 'text', 'label' => 'Texte du bouton « commande sur WhatsApp »', 'default' => 'Envoyer ma commande sur WhatsApp'],
                    'whatsapp_order_message' => ['type' => 'textarea', 'label' => 'Message WhatsApp de la commande', 'help' => 'Valeurs : {number}, {items}, {shipping}, {total}, {payment}, {name}, {phone}, {address}, {shop_name}.', 'default' => "Bonjour {shop_name}, voici ma commande {number} :\n{items}\nLivraison : {shipping}\nTotal : {total}\nPaiement : {payment}\nNom : {name}\nTéléphone : {phone}\nAdresse : {address}"],
                    'whatsapp_message' => ['type' => 'text', 'label' => 'Message WhatsApp pré-rempli', 'default' => 'Bonjour {shop_name}, j’ai une question.'],
                    'confetti_enabled' => ['type' => 'boolean', 'label' => 'Confettis (commande validée, code appliqué, roue gagnante)', 'default' => true],
                    'recently_viewed_enabled' => ['type' => 'boolean', 'label' => 'Section « Récemment consultés »', 'default' => true],
                    'recent_sales_enabled' => ['type' => 'boolean', 'label' => 'Afficher les achats récents réels', 'help' => 'Ville et produit des dernières commandes, sans le nom du client.', 'default' => true],
                    'recent_sales_days' => ['type' => 'number', 'label' => 'Ancienneté maximale des achats affichés (jours)', 'default' => 7, 'rules' => ['required', 'integer', 'min:1', 'max:90']],
                    'social_proof_enabled' => ['type' => 'boolean', 'label' => 'Notifications de confiance (messages qui donnent envie de commander)', 'help' => 'Affichées en alternance avec les achats récents réels, et seules quand il n’y a pas encore de commande récente.', 'default' => true],
                    'social_proof_messages' => ['type' => 'list', 'label' => 'Messages des notifications de confiance', 'help' => 'Utilisez uniquement des informations vraies pour votre boutique.', 'default' => [
                        ['title' => 'Paiement à la livraison', 'text' => 'Vous payez uniquement à la réception de votre commande.'],
                        ['title' => 'Livraison rapide', 'text' => 'Commandez aujourd’hui, nous vous livrons dans votre ville.'],
                        ['title' => 'Produits de grandes marques', 'text' => 'Des articles authentiques à prix déstockage.'],
                    ], 'fields' => ['title' => ['type' => 'text', 'label' => 'Titre'], 'text' => ['type' => 'text', 'label' => 'Message'], 'url' => ['type' => 'text', 'label' => 'Lien (facultatif)']]],
                    'social_proof_interval' => ['type' => 'number', 'label' => 'Délai entre deux notifications (secondes)', 'default' => 18, 'rules' => ['required', 'integer', 'min:6', 'max:300']],
                    'low_stock_badge' => ['type' => 'number', 'label' => 'Afficher « plus que X en stock » à partir de', 'help' => '0 = jamais.', 'default' => 20, 'rules' => ['required', 'integer', 'min:0']],
                    'show_ratings' => ['type' => 'boolean', 'label' => 'Afficher les notes et avis des produits', 'default' => true],
                ],
            ],
        ];
    }

    /**
     * Every field indexed by key, across groups.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array
    {
        return once(fn (): array => collect(self::groups())->flatMap(fn (array $group): array => $group['fields'])->all());
    }

    public static function field(string $key): ?array
    {
        return self::fields()[$key] ?? null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    /**
     * Per payment method: public name, merchant number, account holder and instructions; then the proof-by-WhatsApp wording.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function paymentFields(): array
    {
        $fields = [];

        foreach (PaymentMethod::cases() as $method) {
            $name = $method->defaultLabel();
            $fields['pay_'.$method->value.'_label'] = ['type' => 'text', 'label' => $name.' : nom affiché', 'default' => $name];

            if ($method->isOnline()) {
                $fields['pay_'.$method->value.'_number'] = ['type' => 'text', 'label' => $name.' : numéro marchand', 'help' => 'Affiché au client quand il choisit ce moyen. Laissez vide pour ne rien afficher.', 'default' => ''];
                $fields['pay_'.$method->value.'_holder'] = ['type' => 'text', 'label' => $name.' : nom du compte marchand', 'default' => ''];
            }

            $fields['pay_'.$method->value.'_note'] = ['type' => 'textarea', 'label' => $name.' : instructions au client', 'help' => 'Texte libre affiché sous le moyen de paiement choisi (étapes, code USSD, délai…).', 'default' => ''];
        }

        $fields['payment_proof_enabled'] = ['type' => 'boolean', 'label' => 'Proposer d’envoyer la capture de paiement sur WhatsApp', 'default' => true];
        $fields['payment_proof_title'] = ['type' => 'text', 'label' => 'Titre du bloc de paiement (confirmation)', 'default' => 'Réglez votre commande'];
        $fields['payment_proof_text'] = ['type' => 'textarea', 'label' => 'Texte du bloc de paiement (confirmation)', 'help' => 'Valeurs : {total}, {method}, {merchant_number}.', 'default' => 'Envoyez {total} au numéro marchand {merchant_number}, puis transmettez-nous la capture du paiement sur WhatsApp : nous validerons votre commande.'];
        $fields['payment_proof_button'] = ['type' => 'text', 'label' => 'Bouton d’envoi de la capture', 'default' => 'Envoyer la capture sur WhatsApp'];
        $fields['payment_proof_message'] = ['type' => 'textarea', 'label' => 'Message WhatsApp de la capture', 'help' => 'Valeurs : {number}, {total}, {payment}, {name}, {phone}, {shop_name}.', 'default' => "Bonjour {shop_name}, je viens de payer la commande {number} ({total}) par {payment}.\nNom : {name}\nTéléphone : {phone}\nJe vous envoie la capture du paiement ci-dessous."];
        $fields['payment_form_enabled'] = ['type' => 'boolean', 'label' => 'Formulaire de preuve de paiement (numéro de transfert + capture)', 'help' => 'Le client déclare son transfert sur la page de paiement ; le gestionnaire le vérifie dans la commande.', 'default' => true];
        $fields['payment_form_title'] = ['type' => 'text', 'label' => 'Titre du formulaire de preuve', 'default' => 'J’ai payé : envoyer ma preuve'];
        $fields['payment_form_help'] = ['type' => 'textarea', 'label' => 'Aide du formulaire de preuve', 'default' => 'Après votre transfert, saisissez le numéro de transaction reçu par SMS et, si possible, joignez la capture d’écran.'];
        $fields['payment_form_done'] = ['type' => 'textarea', 'label' => 'Message après envoi de la preuve', 'default' => 'Merci ! Votre preuve de paiement a été transmise. Nous la vérifions et confirmons votre paiement rapidement.'];
        $fields['payment_proof_image_required'] = ['type' => 'boolean', 'label' => 'Capture d’écran obligatoire', 'default' => false];
        $fields['payment_proof_max_per_order'] = ['type' => 'number', 'label' => 'Preuves en attente maximum par commande', 'help' => 'Limite les envois répétés tant que le gestionnaire n’a pas vérifié.', 'default' => 3];

        return $fields;
    }

    private static function linkFields(): array
    {
        return ['label' => ['type' => 'text', 'label' => 'Libellé'], 'url' => ['type' => 'text', 'label' => 'Adresse']];
    }
}
