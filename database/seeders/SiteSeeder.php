<?php

namespace Database\Seeders;

use App\Models\NavigationItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\PublicationStatus;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SiteSeeder extends Seeder
{
    public function run(): void
    {
        $publishedStatusId = PublicationStatus::where('code', 'published')->value('id');
        $systemPages = [
            'about' => ['Tentang Gavreka', 'About Gavreka'],
            'privacy' => ['Kebijakan Privasi', 'Privacy Policy'],
            'terms' => ['Syarat & Ketentuan', 'Terms of Service'],
            'refund' => ['Kebijakan Pengembalian Dana', 'Refund Policy'],
        ];

        foreach ($systemPages as $code => $titles) {
            $page = Page::firstOrCreate(['code' => $code]);
            foreach (['id', 'en'] as $i => $locale) {
                $body = match ($code) {
                    'about' => $locale === 'id'
                        ? "Gavreka adalah ruang untuk berbagi gagasan dan menampilkan karya.\n\nKami mendokumentasikan pemikiran, proses belajar, dan proyek yang dibuat sendiri maupun bersama kontributor.\n\n## Gagasan dan karya\n\nJelajahi tulisan untuk melihat perspektif dan prosesnya. Temukan proyek untuk mengenal apa yang sedang dibangun.\n\nPunya ide untuk berkolaborasi? Hubungi kami melalui halaman Kontak."
                        : "Gavreka is a space for sharing ideas and showcasing work.\n\nWe document perspectives, learning, and projects built independently and with contributors.\n\n## Ideas and work\n\nExplore our insights for the thinking behind the process, and our projects to see what is taking shape.\n\nHave an idea for a collaboration? Get in touch through our Contact page.",
                    'terms' => ContentDefaults::terms($locale),
                    'refund' => ContentDefaults::refund($locale),
                    default => ContentDefaults::privacy($locale),
                };

                PageTranslation::firstOrCreate(
                    ['page_id' => $page->id, 'locale' => $locale],
                    ['title' => $titles[$i], 'slug' => $code, 'publication_status_id' => $publishedStatusId, 'body' => $body],
                );
            }
        }
        // Default menu for new installations (existing ones were backfilled by the navigation migration).
        if (! NavigationItem::withTrashed()->exists()) {
            $about = Page::where('code', 'about')->value('id');
            foreach ([['header', 'route', 'home'], ['header', 'page', null], ['header', 'route', 'projects'], ['header', 'route', 'blog'],
                ['footer', 'page', null], ['footer', 'route', 'projects'], ['footer', 'route', 'blog'], ['footer', 'route', 'search'], ['footer', 'route', 'feed']] as [$location, $type, $route]) {
                $order[$location] = ($order[$location] ?? 0) + 10;
                NavigationItem::create(['location' => $location, 'link_type' => $type, 'route_name' => $route, 'page_id' => $type === 'page' ? $about : null,
                    'label' => $type === 'page' ? ['id' => 'Tentang', 'en' => 'About'] : null, 'sort_order' => $order[$location]]);
            }
        }
        foreach (['site_name' => 'Gavreka', 'tagline_id' => 'Gagasan dirangkai. Karya diwujudkan.', 'tagline_en' => 'Ideas connected. Work brought to life.', 'primary_color' => '#2d4282', 'sidebar_color' => '#2d4282', 'accent_color' => '#b8c0d4', 'timezone' => 'Asia/Jakarta', 'posts_per_page' => 9, 'upload_max_kb' => 5120, 'search_indexing' => false, 'maintenance' => false] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['group' => 'general', 'value' => $value]);
        }
    }
}
