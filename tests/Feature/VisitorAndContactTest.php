<?php

namespace Tests\Feature;

use App\Filament\Resources\PostHandlers\ListRecords as ListPosts;
use App\Filament\Resources\WebsiteVisitHandlers\ListRecords;
use App\Filament\Resources\WebsiteVisitResource;
use App\Filament\Widgets\VisitorStats;
use App\Models\Post;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Models\WebsiteVisit;
use App\Services\Analytics\ClientDetails;
use App\Services\Analytics\GeoLocation;
use App\Services\Analytics\VisitRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class VisitorAndContactTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $this->withHeaders(['User-Agent' => self::UA]);
        config(['analytics.geoip_database' => '/nonexistent/geoip.mmdb']);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Owner');

        return $user;
    }

    private function article(string $status = 'published'): Post
    {
        $user = $this->owner();
        $this->actingAs($user);
        $post = Post::create(['author_id' => $user->id]);
        $post->translations()->create(['locale' => 'id', 'title' => 'Measured article', 'slug' => 'measured', 'body' => 'A published article.', 'publication_status_id' => PublicationStatus::where('code', $status)->value('id')]);
        auth()->logout();

        return $post;
    }

    private function payload(): array
    {
        $response = $this->get('/id/contact')->assertOk();
        if (! str_contains($response->getContent(), 'name="form_token"')) {
            // After a successful send the page shows the confirmation panel once; the next visit has the form again.
            $response = $this->get('/id/contact')->assertOk();
        }
        $this->withCookie(config('session.cookie'), session()->getId());
        $html = $response->getContent();
        preg_match('/name="form_token" value="([^"]+)"/', $html, $match);

        return ['form_token' => html_entity_decode($match[1]), 'website' => '', 'name' => 'Test visitor', 'email' => 'qa@example.test', 'subject' => 'Project question', 'message' => 'An original project question.'];
    }

    public function test_visits_are_encrypted_and_content_views_deduplicated_without_changing_editorial_timestamp(): void
    {
        $this->travelTo(now()->startOfHour()->addMinute());
        $post = $this->article();
        $updated = $post->updated_at;
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->withHeaders(['Referer' => 'https://example.test/private?token=secret', 'X-Forwarded-For' => '1.1.1.1']);
        $this->get('/id/blog/measured?token=must-not-be-recorded')->assertOk()->assertDontSee('Total baca');
        $this->get('/id/blog/measured')->assertOk();
        $this->assertDatabaseCount('website_visits', 2);
        $this->assertSame(1, (int) $post->fresh()->view_count);
        $visit = WebsiteVisit::first();
        $this->assertSame('8.8.8.8', $visit->ip_address);
        $this->assertNotSame('8.8.8.8', DB::table('website_visits')->value('ip_address'));
        $this->assertSame('example.test', $visit->referrer_host);
        $this->assertSame('/id/blog/measured', $visit->path);
        $this->assertSame('Chrome', $visit->browser);
        $this->assertSame('Windows', $visit->os);
        $this->assertSame('unavailable', $visit->geo_status);
        $this->assertSame(1, WebsiteVisit::where('is_counted', true)->count());
        $this->assertEquals($updated, $post->fresh()->updated_at);
        $this->travel(31)->minutes();
        $this->get('/id/blog/measured')->assertOk();
        $this->assertSame(2, (int) $post->fresh()->view_count);
        $this->assertSame(1, $post->visits()->distinct()->count('visitor_hash'));
        $this->assertArrayNotHasKey('ip_address', $visit->toArray());
    }

    public function test_bots_are_marked_and_never_increment_views(): void
    {
        $post = $this->article();
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/id/blog/measured')->assertOk();
        $this->assertDatabaseHas('website_visits', ['is_bot' => 1, 'is_counted' => 0]);
        $this->assertSame(0, (int) $post->fresh()->view_count);
    }

    public function test_drafts_errors_json_head_prefetch_and_logged_in_requests_are_not_recorded(): void
    {
        $this->article('draft');
        $this->get('/id/blog/measured')->assertNotFound();
        $this->get('/en/no-such-page')->assertNotFound();
        $this->head('/id')->assertOk();
        $this->getJson('/id')->assertOk();
        $this->withHeaders(['Purpose' => 'prefetch'])->get('/id')->assertOk();
        $this->flushHeaders();
        $this->actingAs($this->owner())->get('/id')->assertOk();
        $this->assertDatabaseCount('website_visits', 0);
    }

    public function test_analytics_failure_does_not_break_public_response(): void
    {
        $this->mock(VisitRecorder::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Recorder unavailable')));
        $this->get('/id')->assertOk();
        $this->assertDatabaseCount('website_visits', 0);
    }

    public function test_geoip_local_missing_corrupt_and_client_detection(): void
    {
        $geo = app(GeoLocation::class);
        $this->assertSame('local', $geo->lookup('127.0.0.1')['geo_status']);
        $this->assertSame('local', $geo->lookup('::1')['geo_status']);
        $this->assertSame('unavailable', $geo->lookup('8.8.8.8')['geo_status']);
        config(['analytics.geoip_database' => base_path('composer.json')]);
        $this->assertSame('unavailable', $geo->lookup('8.8.8.8')['geo_status']);
        $client = app(ClientDetails::class)->parse('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1');
        $this->assertSame('mobile', $client['device']);
        $this->assertSame('Safari', $client['browser']);
        $this->assertSame('iOS', $client['os']);
        $this->assertSame('Edge', app(ClientDetails::class)->parse(self::UA.' Edg/130.0.0.0')['browser']);
    }

    public function test_history_and_widget_are_permission_protected_and_content_counts_render(): void
    {
        $post = $this->article();
        $this->get('/id/blog/measured')->assertOk();
        $visit = WebsiteVisit::first();
        $owner = $this->owner();
        $this->actingAs($owner);
        $this->assertTrue(Gate::allows('viewAny', WebsiteVisit::class));
        $this->assertFalse(Gate::allows('delete', $visit));
        Livewire::test(VisitorStats::class)->assertSee('Pengunjung unik')->assertSee('Baca konten');
        Livewire::test(ListRecords::class)->assertSuccessful()->assertCanSeeTableRecords([$visit])->searchTable('8.8.8.8')->assertCanNotSeeTableRecords([$visit]);
        Livewire::test(ListRecords::class)->filterTable('content_type', 'post')->assertCanSeeTableRecords([$visit])->filterTable('content_type', 'project')->assertCanNotSeeTableRecords([$visit]);
        Livewire::test(ListRecords::class)->mountTableAction('details', $visit)->assertSee('Measured article');
        Livewire::test(ListPosts::class)->assertCanSeeTableRecords([$post])->assertTableColumnStateSet('view_count', 1, $post)->assertTableColumnStateSet('unique_visitors', 1, $post);
        $editor = User::factory()->create();
        $editor->assignRole('Editor');
        $this->actingAs($editor);
        $this->assertFalse(WebsiteVisitResource::canViewAny());
        $this->assertFalse(Gate::allows('view', $visit));
        Livewire::test(ListRecords::class)->assertForbidden();
        $this->get('/admin/website-visits')->assertForbidden();
    }

    public function test_contact_rejects_fast_honeypot_replay_and_duplicate_but_accepts_legitimate_message(): void
    {
        $data = $this->payload();
        $this->post('/id/contact', $data)->assertSessionHasErrors('form');
        $this->travel(4)->seconds();
        $this->post('/id/contact', array_merge($data, ['website' => 'https://spam.test']))->assertSessionHasErrors('website');
        $this->assertDatabaseCount('contact_messages', 0);
        $this->post('/id/contact', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post('/id/contact', $data)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 1);
        $this->travel(61)->seconds();
        $copy = $this->payload();
        $this->travel(4)->seconds();
        $this->post('/id/contact', $copy)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_contact_tokens_expire_and_are_bound_to_the_session(): void
    {
        $data = $this->payload();
        $this->travel(121)->minutes();
        $this->post('/id/contact', $data)->assertSessionHasErrors('form');
        $data = $this->payload();
        $this->app['session']->driver()->regenerate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->travel(4)->seconds();
        $this->post('/id/contact', $data)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_contact_rate_limit_and_link_limit_return_safe_errors(): void
    {
        $data = $this->payload();
        $this->travel(4)->seconds();
        $this->post('/id/contact', array_merge($data, ['message' => str_repeat('https://spam.test ', 6)]))->assertSessionHasErrors('message');
        for ($i = 0; $i < 4; $i++) {
            $this->post('/id/contact', []);
        }
        $this->post('/id/contact', $data)->assertStatus(429)->assertSee('Mari beri jeda')->assertHeader('Retry-After');
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_email_rate_limit_applies_across_ip_addresses(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $data = $this->payload();
            $this->travel(4)->seconds();
            $data['subject'] .= $i;
            $this->post('/id/contact', $data)->assertSessionHasNoErrors();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4']);
        $data = $this->payload();
        $this->travel(4)->seconds();
        $data['subject'] = 'Fourth original question';
        $this->post('/id/contact', $data)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 3);
    }

    public function test_custom_errors_keep_status_headers_locale_and_hide_exception_details(): void
    {
        config(['app.debug' => true]);
        foreach ([403, 404, 405, 410, 419, 422, 429, 500, 503] as $status) {
            // Underscore keeps the test route outside the custom page slug pattern registered earlier.
            Route::get('/en/test_error_'.$status, fn () => abort($status, 'SECRET SQL password', ['Retry-After' => '60']));
            $this->get('/en/test_error_'.$status)->assertStatus($status)->assertSee('Gavreka')->assertSee('lang="en"', false)->assertDontSee('SECRET SQL password')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Retry-After', '60');
        }
        $this->get('/id/not-a-page')->assertNotFound()->assertSee('Halaman ini belum ditemukan');
        $this->getJson('/en/test_error_404')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }

    public function test_retention_is_dry_run_by_default_and_preserves_lifetime_counts(): void
    {
        $post = $this->article();
        $this->get('/id/blog/measured');
        WebsiteVisit::query()->update(['visited_at' => now()->subDays(100)]);
        $this->artisan('gavreka:prune-visits')->assertSuccessful();
        $this->assertDatabaseCount('website_visits', 1);
        $this->artisan('gavreka:prune-visits', ['--execute' => true])->assertSuccessful();
        $this->assertDatabaseCount('website_visits', 0);
        $this->assertSame(1, (int) $post->fresh()->view_count);
    }
}
