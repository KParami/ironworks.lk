<?php

namespace App\Domain\Identity\Enums;

/** Marketplace roles an actor can activate (FR-ID-03, P3-01, WORK5-01). Machine codes, never translated. */
enum Role: string
{
    case Customer = 'CUSTOMER';
    case ServiceProvider = 'SERVICE_PROVIDER';
    case ToolRentalProvider = 'TOOL_RENTAL_PROVIDER';
    case LabourProvider = 'LABOUR_PROVIDER';
    case MaterialSupplier = 'MATERIAL_SUPPLIER';
    case PropertyProvider = 'PROPERTY_PROVIDER';
    case Advertiser = 'ADVERTISER';
    case Employer = 'EMPLOYER';
    case Worker = 'WORKER';

    /**
     * Roles that may publish offers to the public or handle other people's work start as
     * "pending_verification" and are usable only after approval (FR-ID-05, TRUST5-01, WH-01).
     */
    public function requiresVerification(): bool
    {
        return match ($this) {
            self::Customer, self::Worker, self::Advertiser => false,
            default => true,
        };
    }

    /** Roles that open Service Provider Mode in the app (ADR-017). */
    public function isProviderFamily(): bool
    {
        return in_array($this, [self::ServiceProvider, self::ToolRentalProvider, self::LabourProvider, self::MaterialSupplier, self::PropertyProvider, self::Worker], true);
    }

    /** Organizations act as businesses; a WORKER profile belongs to a person. */
    public function allowedFor(OwnerType $owner): bool
    {
        return ! ($this === self::Worker && $owner === OwnerType::Organization);
    }
}
