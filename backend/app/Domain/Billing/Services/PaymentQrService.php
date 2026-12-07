<?php

namespace App\Domain\Billing\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * LankaQR image under maker-checker (IW-072). A finance preparer uploads the QR from the bank; a different
 * finance approver compares it with the bank's letter and approves. The image is decoded and re-drawn as a
 * fresh PNG (drops any hidden content), max 1000 px, kept on the private files disk.
 */
class PaymentQrService
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly AuditLog $audit) {}

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('ironworks.files.disk'));
    }

    public function upload(StaffUser $staff, UploadedFile $file, ?string $note): PaymentQrCode
    {
        if (! $staff->hasPermission(StaffPermission::FinancePrepare)) {
            throw new DomainException('auth.forbidden', 403);
        }
        if ($file->getSize() === false || $file->getSize() > self::MAX_BYTES) {
            throw new DomainException('billing.qr_invalid', 422);
        }
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] < 100 || $info[1] < 100 || $info[0] > 6000 || $info[1] > 6000) {
            throw new DomainException('billing.qr_invalid', 422);
        }
        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            throw new DomainException('billing.qr_invalid', 422);
        }
        $scale = min(1, 1000 / max($info[0], $info[1]));
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        ob_start();
        imagepng($dst, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return DB::transaction(function () use ($staff, $png, $w, $h, $note) {
            if (PaymentQrCode::query()->where('status', 'pending')->lockForUpdate()->exists()) {
                throw new DomainException('billing.qr_pending_exists', 409);
            }
            $key = 'payments/qr/'.Str::uuid().'.png';
            $this->disk()->put($key, $png);
            $qr = new PaymentQrCode;
            $qr->forceFill(['storage_key' => $key, 'sha256' => hash('sha256', $png), 'width' => $w, 'height' => $h, 'status' => 'pending',
                'note' => $note === null ? null : (trim($note) ?: null), 'uploaded_by_staff_id' => $staff->id])->save();
            $this->audit->record('payment_qr.uploaded', $staff, $qr, ['sha256' => $qr->sha256]);

            return $qr;
        });
    }

    public function decide(StaffUser $staff, string $id, bool $approve, ?string $note): PaymentQrCode
    {
        if (! $staff->hasPermission(StaffPermission::FinanceApprove)) {
            throw new DomainException('auth.forbidden', 403);
        }

        return DB::transaction(function () use ($staff, $id, $approve, $note) {
            $qr = PaymentQrCode::query()->lockForUpdate()->find($id) ?? throw new DomainException('not_found', 404);
            if ($qr->status !== 'pending') {
                throw new DomainException('billing.qr_not_pending', 409);
            }
            if ($qr->uploaded_by_staff_id === $staff->id) {
                throw new DomainException('billing.same_person', 403);
            }
            if ($approve) {
                PaymentQrCode::query()->where('status', 'active')->update(['status' => 'retired', 'updated_at' => now()]);
            }
            $qr->forceFill(['status' => $approve ? 'active' : 'rejected', 'decided_by_staff_id' => $staff->id, 'decided_at' => now(),
                'note' => trim(($qr->note ? $qr->note."\n" : '').(string) $note) ?: null])->save();
            $this->audit->record($approve ? 'payment_qr.approved' : 'payment_qr.rejected', $staff, $qr, ['sha256' => $qr->sha256]);

            return $qr;
        });
    }

    public function png(PaymentQrCode $qr): string
    {
        return (string) $this->disk()->get($qr->storage_key);
    }
}
