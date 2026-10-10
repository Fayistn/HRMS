<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Tenant\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_exact_decimal_and_half_up_rounding(): void
    {
        $this->assertSame(10010, Money::minor('100.10'));
        $this->assertSame('100.10', Money::decimal(10010));
        $this->assertSame(484, Money::divide(15000, 31));
        $this->assertSame(1, Money::divide(1, 2));
        $this->expectException(\InvalidArgumentException::class);
        Money::minor('1.001');
    }
}
