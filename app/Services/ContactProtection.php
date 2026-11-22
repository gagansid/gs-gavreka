<?php

namespace App\Services;

use App\Services\Analytics\VisitRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ContactProtection
{
    public function token(Request $request): string
    {
        return Crypt::encryptString(json_encode(['issued' => now()->timestamp, 'nonce' => Str::random(40), 'session' => VisitRecorder::hash($request->session()->getId())]));
    }

    public function validateToken(Request $request): array
    {
        try {
            $token = json_decode(Crypt::decryptString((string) $request->input('form_token')), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->reject('contact_expired');
        }
        if (! is_array($token) || ! isset($token['issued'], $token['nonce'], $token['session'])
            || ! hash_equals(VisitRecorder::hash($request->session()->getId()), (string) $token['session'])
            || now()->timestamp - $token['issued'] > 7200 || $token['issued'] > now()->timestamp) {
            $this->reject('contact_expired');
        }
        if (now()->timestamp - $token['issued'] < 3) {
            $this->reject('contact_too_fast');
        }

        return $token;
    }

    public function submit(Request $request, array $data, callable $save): void
    {
        $token = $this->validateToken($request);
        $emailKey = 'contact:email:'.VisitRecorder::hash(strtolower($data['email']));
        if (RateLimiter::tooManyAttempts($emailKey, 3)) {
            $this->reject('contact_rate');
        }
        $fingerprint = 'contact:duplicate:'.VisitRecorder::hash(strtolower(trim($data['email'])).'|'.Str::squish($data['subject']).'|'.Str::squish($data['message']));
        $nonce = 'contact:nonce:'.VisitRecorder::hash($token['nonce']);
        if (! Cache::add($nonce, true, 7200)) {
            $this->reject('contact_duplicate');
        }
        if (! Cache::add($fingerprint, true, 86400)) {
            $this->reject('contact_duplicate');
        }
        try {
            $save();
        } catch (Throwable $e) {
            Cache::forget($fingerprint);
            Cache::forget($nonce);
            throw $e;
        }
        RateLimiter::hit($emailKey, 3600);
    }

    private function reject(string $key): never
    {
        throw ValidationException::withMessages(['form' => __('site.'.$key)]);
    }
}
