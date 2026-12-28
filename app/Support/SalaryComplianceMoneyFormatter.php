<?php

namespace App\Support;

use LogicException;

final class SalaryComplianceMoneyFormatter
{
    public static function format(mixed $amount, string $currency, bool $showPositiveSign = false): string
    {
        if ($currency !== 'IDR') {
            throw new LogicException('Invalid salary presentation input.');
        }

        if ($amount === null) {
            return '—';
        }

        if (! is_string($amount) || ! preg_match('/\A(-?)(0|[1-9][0-9]{0,12})\.([0-9]{2})\z/', $amount, $parts)
            || $amount === '-0.00') {
            throw new LogicException('Invalid salary presentation input.');
        }

        [, $sign, $integer, $fraction] = $parts;
        $prefix = $sign === '-' ? '−' : ($showPositiveSign && $amount !== '0.00' ? '+' : '');
        $grouped = preg_replace('/\B(?=(?:[0-9]{3})+\z)/', '.', $integer);

        return $prefix.'Rp'.$grouped.','.$fraction;
    }
}
