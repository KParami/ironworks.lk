<?php

namespace App\Domain\Files\Support;

use App\Domain\Identity\Enums\OrgAbility;

/** Why a file is uploaded; decides allowed types, size and who may upload/download it. */
enum FilePurpose: string
{
    case JobAttachment = 'job_attachment';
    case Portfolio = 'portfolio';
    case VerificationDocument = 'verification_document';
    case ChatAttachment = 'chat_attachment';
    case Avatar = 'avatar';
    case SupportAttachment = 'support_attachment';
    case PaymentSlip = 'payment_slip';
    case AdCreative = 'ad_creative';

    /** @return list<string> */
    public function allowedMimes(): array
    {
        return match ($this) {
            self::Avatar, self::Portfolio, self::AdCreative => ['image/jpeg', 'image/png', 'image/webp'],
            default => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        };
    }

    public function maxBytes(): int
    {
        return $this === self::Avatar ? (int) config('ironworks.files.max_avatar_bytes') : (int) config('ironworks.files.max_bytes');
    }

    /** Business-profile ability needed to upload or download (personal profiles: the owner only). */
    public function ability(): OrgAbility
    {
        return match ($this) {
            self::VerificationDocument, self::Avatar, self::Portfolio => OrgAbility::EditProfile,
            self::PaymentSlip, self::AdCreative => OrgAbility::ManageBilling,
            default => OrgAbility::ViewActivity,
        };
    }

    /** Restricted documents: every download link is audited (TRUST5-04). */
    public function isRestricted(): bool
    {
        return in_array($this, [self::VerificationDocument, self::SupportAttachment, self::PaymentSlip], true);
    }
}
