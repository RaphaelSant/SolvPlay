<?php

namespace App\Support;

final class Money
{
    public static function brl(?int $cents): string
    {
        return 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    }

    public static function toCents(float|int|string|null $value): int
    {
        if (is_string($value)) {
            $value = str_replace(['R$', ' ', '.'], '', $value);
            $value = str_replace(',', '.', $value);
        }

        return (int) round(((float) $value) * 100);
    }
}
