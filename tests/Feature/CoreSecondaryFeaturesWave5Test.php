<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Backup\OffsiteBackupReplicator;
use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use App\Services\SystemAnnouncement;
use App\Support\PrintableDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class CoreSecondaryFeaturesWave5Test extends TestCase
{
    use RefreshDatabase;

    public function test_printable_document_renders_a4_escapes_xss_embeds_local_qr_and_verifies_hmac_signatures(): void
    {
        $this->seed();
        $this->withoutVite();

        $settings = app(SiteSettings::class);
        $settings->put('client_billing_company_name', 'PT Nusantara Core Teknologi');
        $settings->put('client_billing_tax_id', '01.234.567.8-901.000');

        $doc = PrintableDocument::make('Purchase Order', 'ACM/PO/XII/2026/0009')
            ->locale('id')
            ->stamp('APPROVED', 'success')
            ->recipient('Kepada Vendor', 'PT Mitra Server <script>alert(1)</script>', [
                'Jl. Gatot Subroto Kav. 12, Jakarta',
            ])
            ->metadata('Informasi PO', [
                'Tanggal Terbit' => '11 Des 2026',
                'Gudang Tujuan' => 'DC Cibitung',
            ])
            ->table(
                columns: [
                    ['key' => 'item', 'label' => 'Uraian Barang', 'align' => 'left'],
                    ['key' => 'qty', 'label' => 'Qty', 'align' => 'right'],
                    ['key' => 'total', 'label' => 'Jumlah', 'align' => 'right'],
                ],
                rows: [
                    [
                        'item' => ['title' => 'Rack Server 2U <img src=x onerror=alert(1)>', 'subtitle' => 'Garansi 3 tahun'],
                        'qty' => '2 Unit',
                        'total' => 'Rp 48.000.000',
                    ],
                ],
                totals: [
                    ['label' => 'Total PO', 'value' => 'Rp 48.000.000', 'emphasis' => true],
                ],
            )
            ->signatures([
                ['role' => 'Dibuat Oleh', 'name' => 'Budi Santoso', 'title' => 'Procurement'],
                ['role' => 'Disetujui Oleh', 'name' => 'Siti Rahma', 'title' => 'Finance Director'],
            ])
            ->withSignedVerification('11 Des 2026', 'APPROVED');

        $response = $doc->toResponse();
        $html = (string) $response->getContent();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('noindex, nofollow', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('ACM/PO/XII/2026/0009', $html);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('local-fonts.css', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);

        $signedUrl = PrintableDocument::signedVerificationUrl(
            kind: 'Purchase Order',
            number: 'ACM/PO/XII/2026/0009',
            issuedDate: '11 Des 2026',
            issuer: 'PT Nusantara Core Teknologi',
            status: 'APPROVED',
        );

        // Signed verification works even when CMS is disabled and public maintenance is enabled!
        config(['platform.features.cms_website' => false]);
        $settings->put('maintenance', true);

        $this->get($signedUrl)
            ->assertOk()
            ->assertSee('Dokumen Terverifikasi Asli')
            ->assertSee('ACM/PO/XII/2026/0009');

        // Switching UI language via ?lang=en preserves signature validity.
        $this->get($signedUrl.'&lang=en')
            ->assertOk()
            ->assertSee('Authentic Document Verified');

        // Tampering with the document number invalidates HMAC signature -> 403 Forbidden.
        $tamperedUrl = str_replace('0009', '9999', $signedUrl);
        $this->get($tamperedUrl)
            ->assertForbidden()
            ->assertSee('Tanda Tangan Verifikasi Tidak Valid');
    }

    public function test_scheduled_system_announcement_banner_filters_surfaces_schedules_and_blocks_xss_urls(): void
    {
        $this->seed();
        $this->withoutVite();

        $settings = app(SiteSettings::class);
        $service = app(SystemAnnouncement::class);

        $this->assertNull($service->sanitizeActionUrl('javascript:alert(1)'));
        $this->assertNull($service->sanitizeActionUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertNull($service->sanitizeActionUrl('//evil.example.org/phish'));
        $this->assertSame('/admin/operations', $service->sanitizeActionUrl('/admin/operations'));
        $this->assertSame('https://status.example.test/incident-1', $service->sanitizeActionUrl('https://status.example.test/incident-1'));

        $owner = User::factory()->create(['locale' => 'id']);
        $owner->assignRole('Owner');

        $buyer = User::factory()->create(['locale' => 'id']);
        $buyer->assignRole('Buyer');

        $settings->put('announcement_enabled', true);
        $settings->put('announcement_tone', 'warning');
        $settings->put('announcement_surfaces', ['admin']);
        $settings->put('announcement_title_id', 'Pemeliharaan Malam Ini');
        $settings->put('announcement_body_id', 'Backup terjadwal pukul 23:00 WIB.');
        $settings->put('announcement_link_url', 'javascript:alert(1)');

        // Unauthenticated login screen never leaks internal announcements.
        $this->get('/admin/login')->assertOk()->assertDontSee('Pemeliharaan Malam Ini');

        // Authenticated Admin sees the banner, with malicious javascript: link stripped.
        $this->actingAs($owner);
        $adminHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('Pemeliharaan Malam Ini', $adminHtml);
        $this->assertStringContainsString('gv-announcement-warning', $adminHtml);
        $this->assertStringNotContainsString('javascript:alert', $adminHtml);

        // Buyer Portal does NOT see an admin-only announcement.
        $this->actingAs($buyer);
        $this->get('/client')->assertOk()->assertDontSee('Pemeliharaan Malam Ini');

        // Future start time hides announcement; expired end time hides announcement.
        $settings->put('announcement_starts_at', now('UTC')->addHours(2)->toDateTimeString());
        $this->assertNull($service->activeForSurface('admin'));

        $settings->put('announcement_starts_at', now('UTC')->subHours(2)->toDateTimeString());
        $settings->put('announcement_ends_at', now('UTC')->subMinute()->toDateTimeString());
        $this->assertNull($service->activeForSurface('admin'));

        $settings->put('announcement_ends_at', now('UTC')->addHours(2)->toDateTimeString());
        $activeA = $service->activeForSurface('admin');
        $this->assertNotNull($activeA);

        // Updating announcement copy rotates dismiss_key so previously dismissed users see new broadcast.
        $settings->put('announcement_body_id', 'Pemeliharaan diperpanjang hingga 23:30 WIB.');
        $activeB = $service->activeForSurface('admin');
        $this->assertNotNull($activeB);
        $this->assertNotSame($activeA['dismiss_key'], $activeB['dismiss_key']);
    }

    public function test_offsite_backup_replicator_aes256gcm_chunked_encryption_tamper_detection_and_s3_r2_sync(): void
    {
        $this->seed();

        $replicator = app(OffsiteBackupReplicator::class);

        $this->assertFalse(OffsiteBackupReplicator::isValidS3Endpoint('http://insecure.r2.example.com'));
        $this->assertFalse(OffsiteBackupReplicator::isValidS3Endpoint('https://user:secret@r2.example.com'));
        $this->assertFalse(OffsiteBackupReplicator::isValidS3Endpoint('https://localhost:9000'));
        $this->assertTrue(OffsiteBackupReplicator::isValidS3Endpoint('https://acct123.r2.cloudflarestorage.com'));

        $tempWork = sys_get_temp_dir().'/wave5-crypto-'.bin2hex(random_bytes(5));
        mkdir($tempWork, 0700, true);

        $testBackupDir = storage_path('backups/99991231-235959-wave5tst');
        $opsStateFile = storage_path('app/operations/offsite-backup.json');
        $hadOpsState = is_file($opsStateFile);
        $previousOpsState = $hadOpsState ? (string) file_get_contents($opsStateFile) : null;

        try {
            // 1) Multi-chunk AES-256-GCM encryption + decryption + truncation detection.
            $plainFile = $tempWork.'/plain.bin';
            $encFile = $tempWork.'/cipher.enc';
            $decFile = $tempWork.'/restored.bin';
            $payload = random_bytes(11000); // spans 3 chunks at 4096 bytes/chunk
            file_put_contents($plainFile, $payload);

            $replicator->encryptFile($plainFile, $encFile, 'strong-offsite-passphrase-2026', 4096);
            $replicator->decryptFile($encFile, $decFile, 'strong-offsite-passphrase-2026');
            $this->assertSame(hash('sha256', $payload), hash_file('sha256', $decFile));

            // Wrong key must fail authentication.
            $wrongKeyFailed = false;
            try {
                $replicator->decryptFile($encFile, $tempWork.'/bad.bin', 'wrong-passphrase');
            } catch (RuntimeException) {
                $wrongKeyFailed = true;
            }
            $this->assertTrue($wrongKeyFailed);

            // Truncating final bytes must fail GCM authentication.
            $truncatedFile = $tempWork.'/truncated.enc';
            $rawEnc = (string) file_get_contents($encFile);
            file_put_contents($truncatedFile, substr($rawEnc, 0, strlen($rawEnc) - 32));
            $truncationDetected = false;
            try {
                $replicator->decryptFile($truncatedFile, $tempWork.'/trunc-out.bin', 'strong-offsite-passphrase-2026');
            } catch (RuntimeException) {
                $truncationDetected = true;
            }
            $this->assertTrue($truncationDetected);

            // 2) Full S3 / Cloudflare R2 SigV4 PUT + ListObjectsV2 + DELETE rotation.
            if (! is_dir(storage_path('backups'))) {
                mkdir(storage_path('backups'), 0700, true);
            }
            mkdir($testBackupDir, 0700, true);
            file_put_contents($testBackupDir.'/database.sqlite', 'sqlite-snapshot-sample');
            file_put_contents($testBackupDir.'/manifest.json', json_encode(['version' => 1]));
            file_put_contents($testBackupDir.'/verification.json', json_encode(['verified_at' => now('UTC')->toIso8601String()]));
            file_put_contents($testBackupDir.'/recovery.json', json_encode(['key' => 'MUST_NOT_LEAVE_SERVER']));
            file_put_contents($testBackupDir.'/.env', 'APP_KEY=MUST_NOT_LEAVE_SERVER');

            config([
                'gavreka.backup.offsite' => [
                    'enabled' => true,
                    'endpoint' => 'https://acct123.r2.cloudflarestorage.com',
                    'region' => 'auto',
                    'bucket' => 'core-backups',
                    'prefix' => 'prod',
                    'access_key_id' => 'R2ACCESSKEY123',
                    'secret_access_key' => 'R2SECRETKEY987654321',
                    'path_style' => true,
                    'keep_count' => 2,
                    'include_recovery_key' => false,
                    'encryption_key' => 'dedicated-cloud-vault-secret',
                ],
            ]);

            $capturedPutBody = null;
            $deletedUrls = [];

            Http::fake(function (ClientRequest $request) use (&$capturedPutBody, &$deletedUrls) {
                $this->assertStringStartsWith('AWS4-HMAC-SHA256 Credential=R2ACCESSKEY123/', (string) $request->header('Authorization')[0]);

                if ($request->method() === 'PUT') {
                    $capturedPutBody = $request->body();

                    return Http::response('', 200);
                }

                if ($request->method() === 'GET') {
                    $listXml = '<?xml version="1.0" encoding="UTF-8"?>'
                        .'<ListBucketResult>'
                        .'<Contents><Key>prod/99991231-235959-wave5tst.zip.enc</Key></Contents>'
                        .'<Contents><Key>prod/20261210-120000-recent01.zip.enc</Key></Contents>'
                        .'<Contents><Key>prod/20261101-010000-oldest99.zip.enc</Key></Contents>'
                        .'</ListBucketResult>';

                    return Http::response($listXml, 200, ['Content-Type' => 'application/xml']);
                }

                if ($request->method() === 'DELETE') {
                    $deletedUrls[] = $request->url();

                    return Http::response('', 204);
                }

                return Http::response('', 404);
            });

            $summary = $replicator->syncVerifiedBackup($testBackupDir);

            $this->assertSame('prod/99991231-235959-wave5tst.zip.enc', $summary['object_key']);
            $this->assertSame(1, $summary['remote_pruned']);
            $this->assertCount(1, $deletedUrls);
            $this->assertStringContainsString('20261101-010000-oldest99.zip.enc', $deletedUrls[0]);

            // Verify uploaded ciphertext starts with GVRBK1 magic, contains zero plaintext secrets,
            // and decrypts to a valid ZIP excluding recovery.json and .env!
            $this->assertNotNull($capturedPutBody);
            $this->assertTrue(str_starts_with((string) $capturedPutBody, 'GVRBK1'));
            $this->assertStringNotContainsString('MUST_NOT_LEAVE_SERVER', (string) $capturedPutBody);

            $downloadedEnc = $tempWork.'/downloaded.zip.enc';
            $decryptedZip = $tempWork.'/decrypted.zip';
            file_put_contents($downloadedEnc, $capturedPutBody);
            $replicator->decryptFile($downloadedEnc, $decryptedZip, 'dedicated-cloud-vault-secret');

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($decryptedZip) === true);
            $this->assertNotFalse($zip->locateName('manifest.json'));
            $this->assertNotFalse($zip->locateName('database.sqlite'));
            $this->assertFalse($zip->locateName('recovery.json'));
            $this->assertFalse($zip->locateName('.env'));
            $zip->close();

            $health = app(OperationalHealth::class)->report();
            $this->assertSame('ok', $health['checks']['offsite_backup']['status'] ?? null);
        } finally {
            File::deleteDirectory($tempWork);
            File::deleteDirectory($testBackupDir);
            if ($hadOpsState && $previousOpsState !== null) {
                file_put_contents($opsStateFile, $previousOpsState, LOCK_EX);
            } else {
                @unlink($opsStateFile);
            }
        }
    }
}
