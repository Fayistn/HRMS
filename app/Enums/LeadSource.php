<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadSource: string
{
    case DigitalMarketing = 'digital_marketing';
    case Referral = 'referral';
    case SalesExecutive = 'sales_executive';
    case OrganicDirect = 'organic_direct';
    case Partner = 'partner';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DigitalMarketing => 'Digital marketing',
            self::Referral => 'Referral',
            self::SalesExecutive => 'Sales executive',
            self::OrganicDirect => 'Organic / direct enquiry',
            self::Partner => 'Business partner',
            self::Other => 'Other',
        };
    }

    public function requiresDetails(): bool
    {
        return in_array($this, [self::Referral, self::SalesExecutive, self::Partner, self::Other], true);
    }
}
