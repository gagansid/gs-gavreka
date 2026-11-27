<?php

namespace Tests\Feature;

use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as AdminClientProjectView;
use App\Filament\Resources\PaymentGatewayResource;
use App\Filament\Resources\SystemErrorLogHandlers\ListRecords as ErrorLogList;
use App\Models\BuyerProfile;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectStatus;
use App\Models\PaymentGateway;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TabPersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actingAsRole(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function makeClientProject(User $creator, User $buyerUser, string $code = 'GVR-2026-TAB1'): ClientProject
    {
        $buyerProfile = BuyerProfile::firstOrCreate(
            ['user_id' => $buyerUser->id],
            ['company_name' => 'PT Tab Test', 'job_title' => 'CTO'],
        );

        $project = ClientProject::create([
            'code' => $code,
            'title' => 'Project '.$code,
            'buyer_profile_id' => $buyerProfile->id,
            'client_project_status_id' => ClientProjectStatus::where('code', 'in_progress')->value('id'),
            'currency' => 'IDR',
            'initial_amount' => 10_000_000,
            'active_total_amount' => 10_000_000,
        ]);

        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyerUser->id,
            'is_primary_buyer' => true,
            'invited_by' => $creator->id,
            'accepted_at' => now('UTC'),
        ]);

        return $project;
    }

    public function test_filament_schema_tabs_persist_with_stable_keys_in_settings_and_payment_gateway(): void
    {
        $this->actingAsRole('Owner');

        // SiteSettings tabs emit Alpine $persist with locale-independent tab keys.
        $settingsHtml = $this->get(SiteSettingsPage::getUrl())->assertOk()->getContent();
        $this->assertStringContainsString('isTabPersisted: true', $settingsHtml);
        $this->assertStringContainsString('$persist(null).as(', $settingsHtml);
        $this->assertStringContainsString('filament:tabs:active:site-settings::', $settingsHtml);
        foreach (['general', 'appearance', 'security', 'email', 'client_billing'] as $key) {
            $this->assertStringContainsString('data-tab-key="'.$key.'"', $settingsHtml);
        }

        // PaymentGateway edit page tabs emit record-scoped $persist with stable sandbox/production keys.
        $gateway = PaymentGateway::create([
            'code' => 'midtrans-tab-test',
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'name' => ['id' => 'Midtrans', 'en' => 'Midtrans'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'supported_currencies' => ['IDR'],
        ]);

        $gatewayHtml = $this->get(PaymentGatewayResource::getUrl('edit', ['record' => $gateway]))->assertOk()->getContent();
        $this->assertStringContainsString('isTabPersisted: true', $gatewayHtml);
        $this->assertStringContainsString('filament:tabs:active:edit-record::'.$gateway->id.'::', $gatewayHtml);
        $this->assertStringContainsString('data-tab-key="sandbox"', $gatewayHtml);
        $this->assertStringContainsString('data-tab-key="production"', $gatewayHtml);
    }

    public function test_list_records_active_tab_persists_across_reloads_and_falls_back_on_invalid_saved_key(): void
    {
        $this->actingAsRole('Owner');

        // Switch tab on Error Logs list page.
        Livewire::test(ErrorLogList::class)
            ->assertSet('activeTab', 'all')
            ->set('activeTab', 'high_impact')
            ->assertSet('activeTab', 'high_impact');

        // Fresh mount (simulating full page reload) restores 'high_impact'.
        Livewire::test(ErrorLogList::class)
            ->assertSet('activeTab', 'high_impact');

        // Switching again updates persisted tab.
        Livewire::test(ErrorLogList::class)
            ->set('activeTab', 'resolved')
            ->assertSet('activeTab', 'resolved');

        Livewire::test(ErrorLogList::class)
            ->assertSet('activeTab', 'resolved');

        // Corrupted/removed tab key in session falls back cleanly to first tab ('all').
        session()->put('gavreka.active_tab.'.ErrorLogList::class, 'non_existent_tab');
        Livewire::test(ErrorLogList::class)
            ->assertSet('activeTab', 'all');
    }

    public function test_admin_client_project_workspace_tab_persists_per_project_and_enforces_rbac_on_reload(): void
    {
        $owner = $this->actingAsRole('Owner');
        $buyerUser = User::factory()->create();
        $buyerUser->assignRole('Buyer');

        $projectA = $this->makeClientProject($owner, $buyerUser, 'GVR-2026-TABA');
        $projectB = $this->makeClientProject($owner, $buyerUser, 'GVR-2026-TABB');

        // Switch project A to 'payments' and project B to 'team'.
        Livewire::test(AdminClientProjectView::class, ['record' => $projectA->getRouteKey()])
            ->call('setTab', 'payments')
            ->assertSet('activeTab', 'payments');

        Livewire::test(AdminClientProjectView::class, ['record' => $projectB->getRouteKey()])
            ->call('setTab', 'team')
            ->assertSet('activeTab', 'team');

        // Reloading project A stays on 'payments', project B stays on 'team'.
        Livewire::test(AdminClientProjectView::class, ['record' => $projectA->getRouteKey()])
            ->assertSet('activeTab', 'payments');

        Livewire::test(AdminClientProjectView::class, ['record' => $projectB->getRouteKey()])
            ->assertSet('activeTab', 'team');

        // RBAC check on reload: Developer assigned to project A cannot restore forbidden 'payments' tab.
        $developer = User::factory()->create();
        $developer->assignRole('Project Developer');
        $projectA->assignees()->sync([$developer->id]);
        $this->actingAs($developer);

        session()->put('gavreka.active_tab.'.AdminClientProjectView::class.':'.$projectA->id, 'payments');
        Livewire::test(AdminClientProjectView::class, ['record' => $projectA->getRouteKey()])
            ->assertSet('activeTab', 'overview');
    }

    public function test_buyer_portal_project_workspace_tab_persists_across_reloads(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $buyerUser = User::factory()->create();
        $buyerUser->assignRole('Buyer');
        $project = $this->makeClientProject($owner, $buyerUser, 'GVR-2026-BUY1');

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyerUser);

        Livewire::test(ViewClientProject::class, ['record' => $project->getRouteKey()])
            ->assertSet('activeTab', 'overview')
            ->call('setTab', 'files')
            ->assertSet('activeTab', 'files');

        // Reload restores 'files'.
        Livewire::test(ViewClientProject::class, ['record' => $project->getRouteKey()])
            ->assertSet('activeTab', 'files');
    }
}
