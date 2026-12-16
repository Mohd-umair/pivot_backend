<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Identity documents kept for each employee (one table for all of them). */
enum IdentityDocumentType: string
{
    use HasValues;

    case Passport = 'passport';
    case ResidenceVisa = 'residence_visa';
    case EmiratesId = 'emirates_id';
    case MedicalInsurance = 'medical_insurance';

    public function label(): string
    {
        return match ($this) {
            self::Passport => 'Passport',
            self::ResidenceVisa => 'Residence visa',
            self::EmiratesId => 'Emirates ID',
            self::MedicalInsurance => 'Medical insurance',
        };
    }
}
