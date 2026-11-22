<?php

namespace App\Services\Analytics;

use App\Models\WebsiteVisit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VisitRecorder
{
    public static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    public function record(Request $request): void
    {
        $ip = $request->ip() ?? '0.0.0.0';
        $ua = Str::limit((string) $request->userAgent(), 1024, '');
        $client = app(ClientDetails::class)->parse($ua);
        $content = $request->attributes->get('analytics_content', []);
        $visitor = self::hash($ip.'|'.$ua);
        // Fixed UTC 30-minute windows; unique DB constraint makes concurrent refreshes safe.
        $countedKey = $content && ! $client['is_bot']
            ? self::hash($visitor.'|'.$content['content_type'].'|'.$content['content_id'].'|'.intdiv(now()->timestamp, 1800)) : null;
        $referer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        $data = array_merge($client, app(GeoLocation::class)->lookup($ip), $content, [
            'visited_at' => now('UTC'), 'path' => Str::limit('/'.$request->path(), 1024, ''),
            'route_name' => $request->route()->getName(), 'locale' => $request->route('locale'),
            'ip_address' => $ip, 'ip_hash' => self::hash($ip), 'visitor_hash' => $visitor,
            'counted_key' => $countedKey, 'is_counted' => $countedKey !== null,
            'user_agent' => $ua, 'accept_language' => Str::limit((string) $request->headers->get('accept-language'), 255, ''),
            // Never store query strings, fragments, credentials, contact bodies or cookie/session IDs.
            'referrer_host' => $referer ? Str::limit($referer, 255, '') : null,
        ]);
        try {
            DB::transaction(function () use ($data, $content) {
                WebsiteVisit::create($data);
                if ($data['is_counted']) {
                    DB::table($content['content_type'] === 'post' ? 'posts' : 'projects')
                        ->where('id', $content['content_id'])->increment('view_count');
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! $countedKey || ! WebsiteVisit::where('counted_key', $countedKey)->exists()) {
                throw $e;
            }
            WebsiteVisit::create(array_merge($data, ['counted_key' => null, 'is_counted' => false]));
        }
    }
}
