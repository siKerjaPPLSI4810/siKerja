<?php

namespace Tests\Unit;

use App\Support\SalaryComplianceMoneyFormatter;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SalaryComplianceMoneyFormatterTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_formats_canonical_amounts_without_rounding(?string $amount, bool $signed, string $formatted): void
    {
        $this->assertSame($formatted, SalaryComplianceMoneyFormatter::format($amount, 'IDR', $signed));
    }

    public static function amounts(): iterable
    {
        yield ['4500000.00', false, 'Rp4.500.000,00'];
        yield ['-500000.00', true, '−Rp500.000,00'];
        yield ['500000.00', true, '+Rp500.000,00'];
        yield ['-0.01', true, '−Rp0,01'];
        yield ['0.01', true, '+Rp0,01'];
        yield ['0.00', true, 'Rp0,00'];
        yield ['999999999999.99', false, 'Rp999.999.999.999,99'];
        yield ['9999999999999.99', false, 'Rp9.999.999.999.999,99'];
        yield ['-9000000000000.00', true, '−Rp9.000.000.000.000,00'];
        yield [null, true, '—'];
    }

    #[DataProvider('invalidAmounts')]
    public function test_rejects_invalid_representation_or_currency(mixed $amount, string $currency = 'IDR'): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid salary presentation input.');
        SalaryComplianceMoneyFormatter::format($amount, $currency);
    }

    public static function invalidAmounts(): iterable
    {
        foreach (['-0.00', '1.00 ', 'Rp1.00', '1.0', '1.001', 1, 1.0, '1e2', '1,000.00', '01.00', 'malformed', '10000000000000.00'] as $amount) {
            yield [$amount];
        }
        yield ['1.00', 'USD'];
    }
}
