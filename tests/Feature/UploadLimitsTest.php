<?php

namespace Tests\Feature;

use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use App\Support\UploadLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_limit_never_exceeds_php_limit_and_is_reported(): void
    {
        $this->seed();
        $this->assertSame(2 * 1024 * 1024, UploadLimits::bytes('2M'));
        $this->assertSame(512 * 1024, UploadLimits::bytes('512K'));
        $this->assertSame(1024 ** 3, UploadLimits::bytes('1G'));

        app(SiteSettings::class)->put('upload_max_kb', 999999);
        $this->assertSame(UploadLimits::serverKb(), UploadLimits::effectiveKb());
        $this->assertSame('warn', app(OperationalHealth::class)->report()['checks']['upload_limit']['status']);

        app(SiteSettings::class)->put('upload_max_kb', 100);
        $this->assertSame(100, UploadLimits::effectiveKb());
        $this->assertSame('ok', app(OperationalHealth::class)->report()['checks']['upload_limit']['status']);
    }
}
