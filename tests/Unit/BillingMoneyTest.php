<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Landlord\BillingMoney;
use App\Services\Landlord\PerUserPricing;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillingMoneyTest extends TestCase
{
    public function test_integer_currency_conversion_and_large_quantities(): void
    {
        $this->assertSame(1234, BillingMoney::minor('12.34', 'INR'));
        $this->assertSame(12345, BillingMoney::minor('12.345', 'BHD'));
        $this->assertSame('0.001', BillingMoney::decimal(1, 'BHD'));
        $this->assertSame('123400.000', (new PerUserPricing)->total('1.234', 100000, 'BHD'));
        $this->assertSame('100000000.00', (new PerUserPricing)->total('1000.00', 100000, 'INR'));
    }

    public function test_half_up_rounding_and_formatting(): void
    {
        $this->assertSame(3, BillingMoney::divide(5, 2));
        $this->assertSame(2, BillingMoney::divide(4, 2));
        $this->assertSame('BHD 1.005', BillingMoney::format('1.005', 'BHD'));
        $this->assertSame('INR Not configured', BillingMoney::format(null, 'INR'));
    }

    public function test_excess_currency_precision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BillingMoney::minor('1.005', 'INR');
    }
}
