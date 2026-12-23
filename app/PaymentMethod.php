<?php

namespace App;

use App\Models\Setting;

enum PaymentMethod: string
{
    case CashOnDelivery = 'cash_on_delivery';
    case OrangeMoney = 'orange_money';
    case MtnMomo = 'mtn_momo';
    case Wave = 'wave';
    case MoovMoney = 'moov_money';
    case Card = 'card';

    /**
     * Name shown to customers: the shop's own wording (settings) or the default one.
     */
    public function label(): string
    {
        return trim((string) Setting::get('pay_'.$this->value.'_label')) ?: $this->defaultLabel();
    }

    /**
     * Mobile-money style methods: the customer pays first, then sends the proof.
     */
    public function isOnline(): bool
    {
        return $this !== self::CashOnDelivery;
    }

    public function defaultLabel(): string
    {
        return match ($this) {
            self::CashOnDelivery => 'Paiement à la livraison',
            self::OrangeMoney => 'Orange Money',
            self::MtnMomo => 'MTN MoMo',
            self::Wave => 'Wave',
            self::MoovMoney => 'Moov Money',
            self::Card => 'Carte bancaire',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::CashOnDelivery => 'slate',
            self::OrangeMoney => 'orange',
            self::MtnMomo => 'amber',
            self::Wave => 'cyan',
            self::MoovMoney => 'blue',
            self::Card => 'violet',
        };
    }
}
