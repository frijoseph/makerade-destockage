<?php

namespace App;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Non payée',
            self::Partial => 'Partiellement payée',
            self::Paid => 'Payée',
            self::Refunded => 'Remboursée',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'amber',
            self::Partial => 'blue',
            self::Paid => 'green',
            self::Refunded => 'red',
        };
    }
}
