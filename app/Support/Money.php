<?php

namespace App\Support;

class Money
{
    public const CURRENCIES = [
        'XOF' => 'Franc CFA (XOF)',
        'EUR' => 'Euro (EUR)',
        'USD' => 'Dollar US (USD)',
    ];

    public static function format(float|int|string|null $amount, string $currency = 'XOF'): string
    {
        $amount = (float) $amount;
        $nbsp = "\u{202F}";

        return match ($currency) {
            'XOF' => number_format($amount, 0, ',', $nbsp)."\u{00A0}FCFA",
            'EUR' => number_format($amount, 2, ',', $nbsp)."\u{00A0}€",
            'USD' => '$'.number_format($amount, 2, '.', ','),
            default => number_format($amount, 2, ',', $nbsp)."\u{00A0}".$currency,
        };
    }

    public static function round(float $amount, string $currency): float
    {
        return $currency === 'XOF' ? round($amount) : round($amount, 2);
    }
}
