<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Resolves scheduled bilingual in-app announcement banners for `/admin` and `/client`
 * strictly from memoized SiteSettings (zero extra DB tables or per-request SQL queries).
 */
class SystemAnnouncement
{
    public const SURFACE_ADMIN = 'admin';

    public const SURFACE_CLIENT = 'client';

    public const TONE_INFO = 'info';

    public const TONE_WARNING = 'warning';

    public const TONE_SUCCESS = 'success';

    public function __construct(private SiteSettings $settings) {}

    /**
     * @return array{
     *   tone: string,
     *   icon: string,
     *   title: string,
     *   body: string,
     *   link_label: ?string,
     *   link_url: ?string,
     *   dismissible: bool,
     *   dismiss_key: string
     * }|null
     */
    public function activeForSurface(string $surface, ?string $locale = null): ?array
    {
        if (! (bool) $this->settings->get('announcement_enabled', false)) {
            return null;
        }

        $surfaces = $this->settings->get('announcement_surfaces', [self::SURFACE_ADMIN, self::SURFACE_CLIENT]);
        if (! is_array($surfaces) || ! in_array($surface, $surfaces, true)) {
            return null;
        }

        $nowUtc = CarbonImmutable::now('UTC');

        $startsRaw = trim((string) ($this->settings->get('announcement_starts_at') ?? ''));
        if ($startsRaw !== '') {
            try {
                if (CarbonImmutable::parse($startsRaw, 'UTC')->greaterThan($nowUtc)) {
                    return null;
                }
            } catch (\Throwable) {
                return null;
            }
        }

        $endsRaw = trim((string) ($this->settings->get('announcement_ends_at') ?? ''));
        if ($endsRaw !== '') {
            try {
                if (CarbonImmutable::parse($endsRaw, 'UTC')->lessThan($nowUtc)) {
                    return null;
                }
            } catch (\Throwable) {
                return null;
            }
        }

        $lang = strtolower((string) ($locale ?: app()->getLocale())) === 'en' ? 'en' : 'id';
        $fallbackLang = $lang === 'en' ? 'id' : 'en';

        $title = trim((string) ($this->settings->get('announcement_title_'.$lang) ?: $this->settings->get('announcement_title_'.$fallbackLang) ?: ''));
        $body = trim((string) ($this->settings->get('announcement_body_'.$lang) ?: $this->settings->get('announcement_body_'.$fallbackLang) ?: ''));

        if ($title === '' && $body === '') {
            return null;
        }

        $toneRaw = (string) $this->settings->get('announcement_tone', self::TONE_INFO);
        $tone = in_array($toneRaw, [self::TONE_INFO, self::TONE_WARNING, self::TONE_SUCCESS], true)
            ? $toneRaw
            : self::TONE_INFO;

        $linkUrl = $this->sanitizeActionUrl((string) ($this->settings->get('announcement_link_url') ?? ''));
        $linkLabel = null;
        if ($linkUrl !== null) {
            $resolvedLabel = trim((string) ($this->settings->get('announcement_link_label_'.$lang) ?: $this->settings->get('announcement_link_label_'.$fallbackLang) ?: ''));
            $linkLabel = $resolvedLabel !== '' ? $resolvedLabel : __('fields.announcement_default_cta');
        }

        $dismissible = (bool) $this->settings->get('announcement_dismissible', true);
        $dismissKey = 'gv_ann_'.substr(hash('sha256', json_encode([
            $surface,
            $tone,
            $title,
            $body,
            $startsRaw,
            $endsRaw,
            $linkUrl,
        ]) ?: ''), 0, 16);

        return [
            'tone' => $tone,
            'icon' => match ($tone) {
                self::TONE_WARNING => 'heroicon-o-exclamation-triangle',
                self::TONE_SUCCESS => 'heroicon-o-check-circle',
                default => 'heroicon-o-megaphone',
            },
            'title' => $title,
            'body' => $body,
            'link_label' => $linkLabel,
            'link_url' => $linkUrl,
            'dismissible' => $dismissible,
            'dismiss_key' => $dismissKey,
        ];
    }

    /**
     * Permits only explicit http(s) URLs or safe root-relative paths (`/admin/...`), blocking `javascript:` / `data:`.
     */
    public function sanitizeActionUrl(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        return $trimmed;
    }
}
