<?php

namespace App\Support\Messaging;

/**
 * The automatic messages the shop can send, with their default wording. {prenom}, {boutique}, {commande},
 * {panier} and {code} are replaced when the message is sent.
 */
class AutomationCatalog
{
    /**
     * @return array<string, array{label: string, description: string, unit: string, delay: int, channels: list<string>, subject: string, body: string, button_label: string, url: string}>
     */
    public static function definitions(): array
    {
        return [
            'welcome' => [
                'label' => 'Bienvenue',
                'description' => 'Un nouveau client reçoit un message de bienvenue (une seule fois).',
                'unit' => 'heure(s) après l’inscription',
                'delay' => 1,
                'channels' => ['inbox', 'mail'],
                'subject' => 'Bienvenue chez {boutique} !',
                'body' => "Bonjour {prenom},\n\nMerci d’avoir rejoint {boutique}. Retrouvez nos produits d’entretien et de bien-être à prix déstockés, avec paiement à la livraison.\n\n{code}",
                'button_label' => 'Découvrir la boutique',
                'url' => '/shop',
            ],
            'abandoned_cart' => [
                'label' => 'Panier abandonné',
                'description' => 'Rappelle son panier à un client connecté qui n’a pas commandé.',
                'unit' => 'heure(s) après le dernier ajout',
                'delay' => 3,
                'channels' => ['inbox', 'mail', 'push'],
                'subject' => 'Votre panier vous attend',
                'body' => "Bonjour {prenom},\n\nVous avez laissé ces articles dans votre panier :\n{panier}\n\nLes stocks sont limités : finalisez votre commande quand vous voulez.\n\n{code}",
                'button_label' => 'Reprendre mon panier',
                'url' => '/cart',
            ],
            'pending_order' => [
                'label' => 'Commande en attente',
                'description' => 'Relance un client dont la commande n’est toujours pas confirmée.',
                'unit' => 'heure(s) après la commande',
                'delay' => 24,
                'channels' => ['inbox', 'mail'],
                'subject' => 'Votre commande {commande} est en attente',
                'body' => "Bonjour {prenom},\n\nVotre commande {commande} est bien enregistrée. Notre équipe va vous contacter pour la confirmer. Vous pouvez aussi nous écrire sur WhatsApp pour aller plus vite.",
                'button_label' => 'Suivre ma commande',
                'url' => '/account',
            ],
            'after_delivery' => [
                'label' => 'Merci après livraison',
                'description' => 'Remercie le client après la livraison et l’invite à recommander.',
                'unit' => 'heure(s) après la livraison',
                'delay' => 48,
                'channels' => ['inbox', 'mail'],
                'subject' => 'Merci pour votre commande {commande}',
                'body' => "Bonjour {prenom},\n\nVotre commande {commande} a été livrée. Merci de votre confiance ! Un souci ou une remarque ? Répondez-nous, nous sommes là.\n\n{code}",
                'button_label' => 'Commander à nouveau',
                'url' => '/shop',
            ],
            'reactivation' => [
                'label' => 'Clients inactifs',
                'description' => 'Relance un client qui n’a pas commandé depuis longtemps (au plus une fois par trimestre).',
                'unit' => 'jour(s) sans commande',
                'delay' => 60,
                'channels' => ['inbox', 'mail', 'push'],
                'subject' => 'Vous nous manquez, {prenom} !',
                'body' => "Bonjour {prenom},\n\nCela fait un moment ! De nouvelles promotions sont arrivées chez {boutique}.\n\n{code}",
                'button_label' => 'Voir les promotions',
                'url' => '/best-deals',
            ],
            'anniversary' => [
                'label' => 'Anniversaire de client',
                'description' => 'Le jour anniversaire de la première commande, chaque année.',
                'unit' => 'jour(s) (laisser 0)',
                'delay' => 0,
                'channels' => ['inbox', 'mail'],
                'subject' => 'Déjà un an avec {boutique} !',
                'body' => "Bonjour {prenom},\n\nIl y a un an, vous passiez votre première commande chez {boutique}. Merci pour votre fidélité !\n\n{code}",
                'button_label' => 'Voir les offres',
                'url' => '/shop',
            ],
        ];
    }
}
