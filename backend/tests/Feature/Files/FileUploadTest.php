<?php

namespace Tests\Feature\Files;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FileInspector;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Infrastructure\Scanning\MalwareScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** AT-SEC-07 / AT-SEC-08: private, scanned, metadata-stripped files with short user-bound links. */
class FileUploadTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('ironworks_files');
        config(['ironworks.files.scanner' => 'fake']);
        $this->app->forgetInstance(MalwareScanner::class);
        $this->setModule('file_uploads', true, true); // off by default until OD-12 (IW-026)
    }

    // ---------- helpers ----------

    /** @return array<string, string> */
    private function headers(User $user, ?string $actorId = null, bool $idem = false): array
    {
        return $this->as($user, $idem) + ['X-Actor-Id' => $actorId ?? $user->personalActor->id];
    }

    private function jpegWithGps(): string
    {
        $img = imagecreatetruecolor(32, 24);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0".'GPS-LATITUDE-6.9271-SECRET-HOME';
        $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private function pdf(string $body = 'BT /F1 12 Tf (Quotation) Tj ET'): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\n3 0 obj << /Length 40 >> stream\n{$body}\nendstream endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }

    /** @return array{0: string, 1: string} [file id, upload url] */
    private function intent(User $user, string $purpose, string $mime, int $size, ?string $actorId = null): array
    {
        $res = $this->postJson('/api/v1/files/upload-intents', ['purpose' => $purpose, 'mime' => $mime, 'size_bytes' => $size], $this->headers($user, $actorId, true))
            ->assertCreated()->assertJsonPath('method', 'PUT')->assertJsonPath('file.state', 'pending_upload');

        return [$res->json('file.id'), $res->json('upload_url')];
    }

    private function putBytes(string $url, string $bytes, User $user): TestResponse
    {
        return $this->call('PUT', $url, [], [], [], $this->transformHeadersToServerVars($this->as($user) + ['Content-Type' => 'application/octet-stream', 'Accept' => 'application/json']), $bytes);
    }

    // ---------- happy path ----------

    public function test_photo_upload_strips_location_data_scans_and_downloads_through_a_short_link(): void
    {
        $user = $this->person('+94700000101');
        $bytes = $this->jpegWithGps();
        [$id, $url] = $this->intent($user, 'portfolio', 'image/jpeg', strlen($bytes));

        $this->putBytes($url, $bytes, $user)->assertOk()->assertJsonPath('state', 'clean')->assertJsonPath('metadata_stripped', true);
        $stored = Storage::disk('ironworks_files')->get('clean/'.$id);
        $this->assertStringNotContainsString('GPS-LATITUDE', (string) $stored);
        $this->assertSame('image/jpeg', FileInspector::detect((string) $stored));

        $link = $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($user))->assertOk();
        $this->assertLessThanOrEqual(300, now()->diffInSeconds($link->json('expires_at')));
        $download = $this->get($link->json('url'), $this->as($user))->assertOk();
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', (string) $download->headers->get('Content-Security-Policy'));
        $this->assertSame($stored, $download->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'file.uploaded', 'subject_id' => $id]);
    }

    public function test_plain_pdf_is_accepted_and_sent_as_attachment(): void
    {
        $user = $this->person('+94700000102');
        [$id, $url] = $this->intent($user, 'job_attachment', 'application/pdf', strlen($this->pdf()));
        $this->putBytes($url, $this->pdf(), $user)->assertOk()->assertJsonPath('state', 'clean')->assertJsonPath('metadata_stripped', false);
        $link = $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($user))->json('url');
        $this->assertStringStartsWith('attachment', (string) $this->get($link, $this->as($user))->headers->get('Content-Disposition'));
    }

    // ---------- malicious content ----------

    public function test_script_disguised_as_photo_is_rejected_and_never_stored(): void
    {
        $user = $this->person('+94700000103');
        $payload = '<?php system($_GET["c"]); ?>';
        [$id, $url] = $this->intent($user, 'portfolio', 'image/jpeg', strlen($payload));
        $this->putBytes($url, $payload, $user)->assertOk()->assertJsonPath('state', 'rejected')->assertJsonPath('rejection_reason', 'file.type_mismatch');
        $this->assertSame([], Storage::disk('ironworks_files')->allFiles());
        $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($user))->assertStatus(409)->assertJsonPath('error.code', 'file.not_ready');
    }

    public function test_code_hidden_after_real_image_data_is_removed_by_re_encoding(): void
    {
        $user = $this->person('+94700000104');
        $bytes = $this->jpegWithGps().'<?php echo "polyglot"; ?>';
        [$id, $url] = $this->intent($user, 'portfolio', 'image/jpeg', strlen($bytes));
        $this->putBytes($url, $bytes, $user)->assertOk()->assertJsonPath('state', 'clean');
        $this->assertStringNotContainsString('<?php', (string) Storage::disk('ironworks_files')->get('clean/'.$id));
    }

    public function test_pdfs_with_scripts_or_embedded_files_are_rejected_even_when_disguised(): void
    {
        $user = $this->person('+94700000105');
        foreach (['/OpenAction << /S /JavaScript /JS (app.alert(1)) >>', '/J#61vaScript (x)', '/EmbeddedFiles << >>', '/Launch << /F (cmd.exe) >>'] as $danger) {
            $bytes = $this->pdf($danger);
            [, $url] = $this->intent($user, 'verification_document', 'application/pdf', strlen($bytes));
            $this->putBytes($url, $bytes, $user)->assertOk()->assertJsonPath('state', 'rejected')->assertJsonPath('rejection_reason', 'file.unsafe_pdf');
        }
    }

    public function test_infected_file_is_deleted_and_alerted(): void
    {
        Log::spy();
        $user = $this->person('+94700000106');
        $bytes = $this->pdf('('.implode('-', ['EICAR', 'STANDARD', 'ANTIVIRUS', 'TEST', 'FILE']).')');
        [$id, $url] = $this->intent($user, 'job_attachment', 'application/pdf', strlen($bytes));
        $this->putBytes($url, $bytes, $user)->assertOk();

        $file = StoredFile::query()->findOrFail($id);
        $this->assertSame('infected', $file->state);
        $this->assertNull($file->storage_key);
        $this->assertSame([], Storage::disk('ironworks_files')->allFiles());
        Log::shouldHaveReceived('critical')->withArgs(fn ($m) => $m === 'security_alert.infected_upload')->once();
        $this->assertDatabaseHas('audit_events', ['action' => 'file.infected', 'subject_id' => $id]);
    }

    public function test_without_a_scanner_files_stay_in_quarantine(): void
    {
        config(['ironworks.files.scanner' => 'null']);
        $this->app->forgetInstance(MalwareScanner::class);
        $user = $this->person('+94700000107');
        [$id, $url] = $this->intent($user, 'job_attachment', 'application/pdf', strlen($this->pdf()));
        $this->putBytes($url, $this->pdf(), $user)->assertOk()->assertJsonPath('state', 'quarantined');
        $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($user))->assertStatus(409);

        // When a scanner arrives (OD-12), maintenance re-queues quarantined files.
        config(['ironworks.files.scanner' => 'fake']);
        $this->app->forgetInstance(MalwareScanner::class);
        $this->artisan('ironworks:files-maintenance')->assertSuccessful();
        $this->assertSame('clean', StoredFile::query()->findOrFail($id)->state);
    }

    public function test_fake_scanner_is_refused_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        $this->app->forgetInstance(MalwareScanner::class);
        $this->expectException(InvalidArgumentException::class);
        app(MalwareScanner::class);
    }

    // ---------- limits ----------

    public function test_type_and_size_rules_per_purpose(): void
    {
        $user = $this->person('+94700000108');
        $h = fn () => $this->headers($user, null, true);
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'avatar', 'mime' => 'application/pdf', 'size_bytes' => 100], $h())
            ->assertStatus(422)->assertJsonPath('error.code', 'file.type_not_allowed');
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'avatar', 'mime' => 'image/png', 'size_bytes' => 6 * 1024 * 1024], $h())
            ->assertStatus(422)->assertJsonPath('error.code', 'file.too_large');
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'portfolio', 'mime' => 'image/gif', 'size_bytes' => 10], $h())->assertStatus(422);
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'portfolio', 'mime' => 'image/png', 'size_bytes' => 30 * 1024 * 1024], $h())->assertStatus(422);

        // Sending more bytes than declared is refused.
        [, $url] = $this->intent($user, 'job_attachment', 'application/pdf', 20);
        $this->putBytes($url, $this->pdf(), $user)->assertOk()->assertJsonPath('rejection_reason', 'file.too_large');
    }

    public function test_an_upload_link_works_once(): void
    {
        $user = $this->person('+94700000109');
        [, $url] = $this->intent($user, 'job_attachment', 'application/pdf', strlen($this->pdf()));
        $this->putBytes($url, $this->pdf(), $user)->assertOk();
        $this->putBytes($url, $this->pdf(), $user)->assertStatus(409)->assertJsonPath('error.code', 'file.already_uploaded');
    }

    // ---------- authorization (negative) ----------

    public function test_upload_link_is_bound_to_its_user_and_cannot_be_tampered_with_or_reused_late(): void
    {
        $owner = $this->person('+94700000110');
        $other = $this->person('+94700000111');
        [$id, $url] = $this->intent($owner, 'job_attachment', 'application/pdf', strlen($this->pdf()));

        $this->putBytes($url, $this->pdf(), $other)->assertNotFound();
        $this->putBytes(str_replace('u='.$owner->id, 'u='.$other->id, $url), $this->pdf(), $other)->assertForbidden(); // signature breaks
        $this->putBytes($url.'x', $this->pdf(), $owner)->assertForbidden();
        $this->call('PUT', $url, [], [], [], ['HTTP_ACCEPT' => 'application/json'], $this->pdf())->assertUnauthorized();

        $this->travel(16)->minutes();
        $this->putBytes($url, $this->pdf(), $owner)->assertForbidden(); // link expired
        $this->assertSame('pending_upload', StoredFile::query()->findOrFail($id)->state);
    }

    public function test_download_link_is_short_lived_and_bound_to_its_user(): void
    {
        $owner = $this->person('+94700000112');
        $other = $this->person('+94700000113');
        [$id, $url] = $this->intent($owner, 'job_attachment', 'application/pdf', strlen($this->pdf()));
        $this->putBytes($url, $this->pdf(), $owner)->assertOk();
        $link = $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($owner))->json('url');

        $this->get($link, $this->as($other) + ['Accept' => 'application/json'])->assertNotFound();
        $this->get($link, ['Accept' => 'application/json'])->assertUnauthorized();
        $this->travel(301)->seconds();
        $this->get($link, $this->as($owner) + ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_other_people_cannot_see_or_link_my_files(): void
    {
        $owner = $this->person('+94700000114');
        $other = $this->person('+94700000115');
        [$id, $url] = $this->intent($owner, 'verification_document', 'application/pdf', strlen($this->pdf()));
        $this->putBytes($url, $this->pdf(), $owner)->assertOk();

        $this->getJson("/api/v1/files/{$id}", $this->headers($other))->assertNotFound();
        $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($other))->assertNotFound();
        // Using someone else's profile in the header is refused by the actor check (looks unknown: 404).
        $this->getJson("/api/v1/files/{$id}", $this->headers($other, $owner->personalActor->id))->assertNotFound();
        $this->getJson("/api/v1/files/{$id}", $this->headers($owner))->assertOk()->assertJsonMissingPath('storage_key');
        // Restricted documents: every link issued is audited.
        $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($owner))->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'file.download_link_issued', 'subject_id' => $id]);
    }

    public function test_business_roles_decide_who_may_upload_documents_and_revoked_members_lose_access(): void
    {
        $owner = $this->person('+94700000116');
        $staff = $this->person('+94700000117');
        $orgId = $this->postJson('/api/v1/organizations', ['legal_name' => 'Files Test Steel', 'business_type' => 'private_company'], $this->as($owner, true))->json('id');
        $this->postJson("/api/v1/organizations/{$orgId}/members", ['phone' => '0700000117', 'org_role' => 'supervisor'], $this->as($owner, true))->assertStatus(202);
        $membership = $this->getJson('/api/v1/me/invitations', $this->as($staff))->json('data.0.membership_id');
        $this->postJson("/api/v1/memberships/{$membership}/accept", [], $this->as($staff))->assertOk();
        $orgActor = Organization::query()->findOrFail($orgId)->actor->id;

        // Supervisor: may add job attachments, may not upload verification documents.
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'verification_document', 'mime' => 'application/pdf', 'size_bytes' => 100], $this->headers($staff, $orgActor, true))->assertForbidden();
        [$id, $url] = $this->intent($staff, 'job_attachment', 'application/pdf', strlen($this->pdf()), $orgActor);
        $this->putBytes($url, $this->pdf(), $staff)->assertOk();
        $link = $this->getJson("/api/v1/files/{$id}/download-url", $this->headers($staff, $orgActor))->assertOk()->json('url');

        // After removal, the still-unexpired link stops working.
        $this->deleteJson("/api/v1/memberships/{$membership}", [], $this->as($owner))->assertNoContent();
        $this->get($link, $this->as($staff) + ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_upload_link_works_from_another_host_name_but_not_when_tampered(): void
    {
        $user = $this->person('+94700000111');
        $pdf = $this->pdf();
        [$id, $url] = $this->intent($user, 'job_attachment', 'application/pdf', strlen($pdf));
        // The phone may reach the API as 10.0.2.2 (emulator) or a LAN address: the signature covers path + query only.
        $parts = parse_url($url);
        $other = 'http://10.0.2.2:8000'.$parts['path'].'?'.$parts['query'];
        $tampered = preg_replace('/expires=(\d+)/', 'expires=9999999999', $other);
        $this->putBytes($tampered, $pdf, $user)->assertForbidden();
        $this->putBytes($other, $pdf, $user)->assertOk()->assertJsonPath('id', $id);
    }
}
