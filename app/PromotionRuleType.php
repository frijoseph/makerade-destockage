<?php

namespace App;

enum PromotionRuleType: string
{
    case Lot = 'lot';
    case Percent = 'percent';
    case Gift = 'gift';
    case Shipping = 'shipping';

    public function label(): string
    {
        return match ($this) {
            self::Lot => 'Prix de lot (ex. 4 pour 15 000)',
            self::Percent => 'Remise en % à partir d’une quantité',
            self::Gift => 'Produit offert (ex. 2 achetés = 1 offert)',
            self::Shipping => 'Livraison offerte à partir d’une quantité',
        };
    }
}
