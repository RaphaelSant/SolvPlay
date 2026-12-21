<?php

namespace App\Support;

/**
 * Utilitários de CPF/CNPJ: normalização, validação, máscara e hash de busca (HMAC
 * com a APP_KEY), permitindo pesquisar por documento sem guardá-lo em texto puro.
 */
final class Document
{
    public static function digits(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value);
    }

    public static function hash(string $digits): string
    {
        return hash_hmac('sha256', self::digits($digits), (string) config('app.key'));
    }

    public static function mask(?string $value): ?string
    {
        $d = self::digits($value);
        if (strlen($d) === 11) {
            return '***.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-**';
        }
        if (strlen($d) === 14) {
            return '**.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-**';
        }

        return $d ? '***' : null;
    }

    public static function format(?string $value): ?string
    {
        $d = self::digits($value);

        return match (strlen($d)) {
            11 => vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($d)),
            14 => vsprintf('%s%s.%s%s%s.%s%s%s/%s%s%s%s-%s%s', str_split($d)),
            default => $value,
        };
    }

    public static function isValid(?string $value): bool
    {
        $d = self::digits($value);

        return match (strlen($d)) {
            11 => self::validCpf($d),
            14 => self::validCnpj($d),
            default => false,
        };
    }

    private static function validCpf(string $c): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $c[$i] * (($t + 1) - $i);
            }
            $digit = ((10 * $sum) % 11) % 10;
            if ((int) $c[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    private static function validCnpj(string $c): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        $weights = [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]];
        foreach ([12, 13] as $k => $len) {
            $sum = 0;
            for ($i = 0; $i < $len; $i++) {
                $sum += (int) $c[$i] * $weights[$k][$i];
            }
            $r = $sum % 11;
            $digit = $r < 2 ? 0 : 11 - $r;
            if ((int) $c[$len] !== $digit) {
                return false;
            }
        }

        return true;
    }
}
