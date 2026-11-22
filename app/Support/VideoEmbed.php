<?php

namespace App\Support;

/**
 * Whitelisted video links (YouTube, Vimeo). Embed URLs are always rebuilt here from a validated id, so a stored
 * or Markdown URL never reaches an iframe as-is. Privacy-friendly hosts: youtube-nocookie and Vimeo dnt=1.
 */
final class VideoEmbed
{
    private const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'];

    private const VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    /** @return array{provider: string, id: string, embed: string, watch: string}|null */
    public static function parse(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            $id = match (true) {
                $host === 'youtu.be' => trim($path, '/'),
                $path === '/watch' => is_string($query['v'] ?? null) ? $query['v'] : '',
                default => preg_match('~^/(?:shorts|embed|live)/([^/]+)/?$~', $path, $m) ? $m[1] : '',
            };

            return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? [
                'provider' => 'youtube', 'id' => $id,
                'embed' => 'https://www.youtube-nocookie.com/embed/'.$id.'?autoplay=1&rel=0&modestbranding=1&playsinline=1',
                'watch' => 'https://www.youtube.com/watch?v='.$id,
            ] : null;
        }

        if (in_array($host, self::VIMEO_HOSTS, true)) {
            $id = preg_match('~^/(?:video/)?(\d{6,12})/?$~', $path, $m) ? $m[1] : '';

            return $id !== '' ? [
                'provider' => 'vimeo', 'id' => $id,
                'embed' => 'https://player.vimeo.com/video/'.$id.'?autoplay=1&dnt=1',
                'watch' => 'https://vimeo.com/'.$id,
            ] : null;
        }

        return null;
    }

    public static function valid(?string $url): bool
    {
        return self::parse($url) !== null;
    }
}
