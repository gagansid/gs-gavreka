<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Shared\AdminNavigation;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    /** @return array<string, list<string>> */
    private function sidebar(string $locale, ?string $role = 'Owner'): array
    {
        app()->setLocale($locale);
        $user = User::factory()->create(['locale' => $locale]);
        $user->assignRole($role);
        $this->actingAs($user);
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);

        $tree = [];
        foreach ($panel->getNavigation() as $group) {
            $tree[(string) ($group->getLabel() ?? '')] = array_map(fn ($item) => (string) $item->getLabel(), array_values($group->getItems()->all()));
        }

        return $tree;
    }

    public function test_owner_sidebar_follows_the_central_group_and_item_order(): void
    {
        $this->assertSame([
            '' => ['Beranda'],
            'Konten' => ['Artikel', 'Proyek', 'Halaman', 'Terjadwal', 'Media', 'Menu Navigasi'],
            'Taksonomi' => ['Kategori', 'Tag'],
            'Proyek Klien' => ['Proyek Klien', 'Buyer / Klien', 'Undangan Buyer', 'Pembayaran & Tagihan', 'Review & Penilaian'],
            'Pesan & Pengunjung' => ['Pesan Masuk', 'Histori Kunjungan'],
            'Pengguna & Akses' => ['Pengguna', 'Role & Permission', 'Matriks Permission'],
            'Master Data' => ['Status Penerbitan', 'Transisi Penerbitan', 'Status Proyek', 'Status Pesan', 'Status Proyek Klien', 'Transisi Proyek Klien', 'Status Pembayaran', 'Channel Antrean'],
            'Sistem' => ['Pengaturan', 'Pengirim Email', 'Payment Gateway', 'Operasional', 'Antrean', 'Log Error', 'Log Aktivitas'],
        ], $this->sidebar('id'));
    }

    public function test_group_labels_are_translated_in_english(): void
    {
        $this->assertSame(
            ['', 'Content', 'Taxonomy', 'Client Projects', 'Messages & Visitors', 'Users & Access', 'Master Data', 'System'],
            array_keys($this->sidebar('en')),
        );
    }

    public function test_every_registered_menu_has_an_explicit_placement(): void
    {
        $this->sidebar('id');
        $panel = Filament::getPanel('admin');
        foreach (array_merge($panel->getResources(), $panel->getPages()) as $class) {
            if ($class::shouldRegisterNavigation() && ! is_a($class, Dashboard::class, true) && (is_subclass_of($class, Page::class) || method_exists($class, 'getModel'))) {
                $this->assertTrue(AdminNavigation::has($class), $class.' belum dipetakan di AdminNavigation.');
            }
        }
    }

    public function test_groups_without_permitted_items_stay_hidden(): void
    {
        $tree = $this->sidebar('id', 'Content Writer');

        $this->assertArrayNotHasKey('Sistem', $tree);
        $this->assertArrayNotHasKey('Pengguna & Akses', $tree);
        $this->assertArrayNotHasKey('Master Data', $tree);
        $this->assertContains('Artikel', $tree['Konten']);
    }
}
