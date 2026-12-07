<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-072: admin-controlled payment methods for Sri Lanka (bank transfer, cash deposit, LankaQR). */
class PaymentMethodsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private StaffUser $prep;

    private StaffUser $appr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('ironworks.files.disk'));
        Mail::fake();
        $this->prep = $this->staff('prep@example.test', [StaffRole::FinancePreparer]);
        $this->appr = $this->staff('appr@example.test', [StaffRole::FinanceApprover]);
    }

    private function staff(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function invoice(User $u): Invoice
    {
        return app(BillingService::class)->issue($this->prep, $u->personalActor, 'advertising', [['description' => 'Banner', 'quantity' => 1, 'unit_price' => '3000.00']]);
    }

    private function qrPng(): UploadedFile
    {
        $img = imagecreatetruecolor(300, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 20, 20, 120, 120, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent('qr.png', $png);
    }

    private function pay(User $u, Invoice $inv, string $method, string $channel = 'app'): TestResponse
    {
        return $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => $method, 'amount' => '3000.00', 'paid_on' => now()->toDateString(), 'reference' => 'REF-'.$method.'-'.$channel, 'channel' => $channel], $this->h($u, true));
    }

    public function test_methods_are_hidden_until_ready_and_follow_the_admin_switches(): void
    {
        $this->publishConfig(['billing.invoicing_enabled' => true]);
        $u = $this->person('+94700000951');
        $inv = $this->invoice($u);
        // Bank details missing: bank transfer is switched on by default but not offered.
        $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->assertJsonPath('payment_methods', []);
        $this->pay($u, $inv, 'bank_transfer')->assertStatus(409)->assertJsonPath('error.code', 'billing.method_unavailable');

        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.bank_account_number' => '0001112223', 'billing.bank_name' => 'Example Bank',
            'payments.cash_deposit.app' => false, 'payments.bank_transfer.web' => false]);
        $app = $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->json('payment_methods');
        $this->assertSame(['bank_transfer'], array_column($app, 'code'));
        $this->assertSame('0001112223', $app[0]['extra']['account_number']);
        $web = $this->getJson("/api/v1/billing/invoices/{$inv->id}?channel=web", $this->h($u))->json('payment_methods');
        $this->assertSame(['cash_deposit'], array_column($web, 'code'));
        $this->pay($u, $inv, 'cash_deposit', 'app')->assertStatus(409);
        $this->pay($u, $inv, 'bank_transfer', 'web')->assertStatus(409);
        $this->pay($u, $inv, 'bank_transfer', 'app')->assertCreated();
        // Card or foreign gateways are not offered at all.
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'paypal', 'amount' => '1.00', 'paid_on' => now()->toDateString(), 'reference' => 'X-1'], $this->h($u, true))->assertStatus(422);
    }

    public function test_lankaqr_needs_an_approved_qr_from_a_second_person(): void
    {
        $this->publishConfig(['billing.invoicing_enabled' => true, 'payments.lankaqr.app' => true, 'payments.lankaqr.merchant_name' => 'IRONWORKS LK']);
        $u = $this->person('+94700000952');
        $inv = $this->invoice($u);
        $this->assertSame([], array_column($this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->json('payment_methods'), 'code'));
        $this->get('/api/v1/billing/lankaqr.png', $this->h($u))->assertNotFound();

        // Bad file is refused; good one waits for approval; only one waiting at a time.
        $this->asStaff($this->prep)->post(self::ADMIN.'/billing/methods/qr', ['qr' => UploadedFile::fake()->createWithContent('qr.png', 'not an image')])
            ->assertSessionHasErrors();
        $this->asStaff($this->prep)->post(self::ADMIN.'/billing/methods/qr', ['qr' => $this->qrPng(), 'note' => 'Bank letter 2026-12-01'])->assertSessionHas('status', __('admin.billing.qr_uploaded'));
        $this->asStaff($this->prep)->post(self::ADMIN.'/billing/methods/qr', ['qr' => $this->qrPng()])->assertSessionHasErrors(['action' => __('errors.billing.qr_pending_exists')]);
        $qr = PaymentQrCode::query()->sole();
        $this->assertSame('pending', $qr->status);

        // The uploader cannot approve, even with both roles.
        $both = $this->staff('both@example.test', [StaffRole::FinancePreparer, StaffRole::FinanceApprover]);
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/methods/qr/{$qr->id}/decide", ['approve' => '1'])->assertForbidden();
        $this->asStaff($this->appr)->get(self::ADMIN.'/billing/methods')->assertOk()->assertSee(__('admin.billing.qr_pending'));
        $this->asStaff($this->appr)->post(self::ADMIN."/billing/methods/qr/{$qr->id}/decide", ['approve' => '1'])->assertSessionHas('status', __('admin.billing.qr_approved'));
        $this->assertDatabaseHas('audit_events', ['action' => 'payment_qr.approved', 'actor_id' => $this->appr->id]);

        $methods = $this->getJson("/api/v1/billing/invoices/{$inv->id}", $this->h($u))->json('payment_methods');
        $this->assertSame(['lankaqr'], array_column($methods, 'code'));
        $this->assertSame('IRONWORKS LK', $methods[0]['extra']['merchant_name']);
        $png = $this->get('/api/v1/billing/lankaqr.png', $this->h($u))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", (string) $png->getContent());
        $this->get('/api/v1/billing/lankaqr.png')->assertUnauthorized(); // not public
        $this->pay($u, $inv, 'lankaqr')->assertCreated()->assertJsonPath('method', 'lankaqr');

        // A replacement retires the old QR only when approved by someone other than its uploader.
        $this->asStaff($both)->post(self::ADMIN.'/billing/methods/qr', ['qr' => $this->qrPng()]);
        $new = PaymentQrCode::query()->where('status', 'pending')->sole();
        $this->asStaff($both)->post(self::ADMIN."/billing/methods/qr/{$new->id}/decide", ['approve' => '1'])->assertSessionHasErrors(['action' => __('errors.billing.same_person')]);
        $this->asStaff($this->appr)->post(self::ADMIN."/billing/methods/qr/{$new->id}/decide", ['approve' => '1']);
        $this->assertSame(['retired', 'active'], [$qr->fresh()->status, $new->fresh()->status]);
    }

    public function test_overview_permissions_and_languages(): void
    {
        $support = $this->staff('support@example.test', [StaffRole::SupportAgent]);
        $this->asStaff($support)->get(self::ADMIN.'/billing/methods')->assertForbidden();
        $this->asStaff($this->prep)->get(self::ADMIN.'/billing/methods')->assertOk()
            ->assertSee(__('admin.billing.method_lankaqr'))->assertSee(__('admin.billing.state_no_bank_details'))->assertSee(__('admin.billing.state_no_qr'))
            ->assertDontSee('PayPal')->assertDontSee('PayHere');
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->asStaff($this->prep)->get(self::ADMIN.'/billing/methods?lang='.$loc)->assertOk()->assertSee(__('admin.billing.methods_title'));
        }
    }
}
