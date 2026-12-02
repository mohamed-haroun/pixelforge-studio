<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_parses_pixelforge_decimal_strings_exactly(): void
    {
        $this->assertSame(46_125_000, Money::fromUsdString('0.046125000'));
        $this->assertSame(373_875_000, Money::fromUsdString('0.373875000'));
        $this->assertSame(5_000_000_000, Money::fromUsdString('5.00'));
        $this->assertSame(1, Money::fromUsdString('0.000000001'));
    }

    public function test_it_round_trips_without_float_drift(): void
    {
        foreach (['0.000000001', '0.046125000', '12.345678900', '999.999999999'] as $value) {
            $this->assertSame($value, Money::toUsdString(Money::fromUsdString($value)));
        }
    }

    public function test_markup_is_exactly_twenty_five_percent_rounded_half_up(): void
    {
        // 0.046125000 * 1.25 = 0.05765625 exactly.
        $this->assertSame(57_656_250, Money::withMarkup(46_125_000));
        $this->assertSame(0, Money::withMarkup(0));
        // 1 nano * 1.25 = 1.25 -> rounds to 1; 2 nano -> 2.5 -> rounds to 3.
        $this->assertSame(1, Money::withMarkup(1));
        $this->assertSame(3, Money::withMarkup(2));
    }

    public function test_formatting_keeps_exact_cents_and_trims_padding(): void
    {
        $this->assertSame('$0.046125', Money::format(46_125_000));
        $this->assertSame('$0.373875', Money::format(373_875_000));
        $this->assertSame('$25.00', Money::format(25_000_000_000));
        $this->assertSame('-$0.10', Money::format(-100_000_000));
    }
}
