<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_exact_cents_both_ways(): void
    {
        $this->assertSame(150050, Money::toCents('1500.5'));
        $this->assertSame(10, Money::toCents('0.10'));
        $this->assertSame(-99999999999999, Money::toCents('-999999999999.99'));
        $this->assertSame('0.30', Money::fromCents(Money::toCents('0.1') + Money::toCents('0.2'))); // no float drift
        $this->assertSame('-12.05', Money::fromCents(-1205));
        $this->assertSame('1,234,567.50', Money::format('1234567.5'));
    }

    public function test_rejects_non_amounts(): void
    {
        foreach (['', '1.234', '1e3', '12,00', 'abc', '1 000'] as $bad) {
            try {
                Money::toCents($bad);
                $this->fail("accepted {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
