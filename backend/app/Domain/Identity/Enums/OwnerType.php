<?php

namespace App\Domain\Identity\Enums;

enum OwnerType: string
{
    case Individual = 'individual';
    case Organization = 'organization';
}
