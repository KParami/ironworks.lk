<?php

namespace App\Domain\Identity\Enums;

/** Roles inside a business (FR-ID-04). */
enum OrgRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case QuotationStaff = 'quotation_staff';
    case Supervisor = 'supervisor';
    case DeliveryStaff = 'delivery_staff';
}
