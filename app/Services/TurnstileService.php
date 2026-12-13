<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    public function isConfigured(): bool
    {
        return trim((string) config('services.turnstile.secret_key', '')) !== '';
    }

    public function getSiteKey(): string
    {
        return trim((string) config('services.turnstile.site_key', ''));
    }

    /**
     * Verifikasi token Cloudflare Turnstile di sisi server.
     * Jika TURNSTILE_SECRET_KEY dikonfigurasi, token wajib lolos siteverify Cloudflare.
     */
    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        $secret = trim((string) config('services.turnstile.secret_key', ''));
        if ($secret === '') {
            // Di environment non-production tanpa secret Turnstile, izinkan hanya jika bukan production.
            return !app()->environment('production');
        }

        $cleanToken = trim((string) $token);
        if ($cleanToken === '') {
            return false;
        }

        $verifyUrl = (string) config(
            'services.turnstile.verify_url',
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        );

        try {
            $payload = [
                'secret' => $secret,
                'response' => $cleanToken,
            ];
            if (!empty($remoteIp)) {
                $payload['remoteip'] = $remoteIp;
            }

            $response = Http::timeout(10)
                ->asForm()
                ->post($verifyUrl, $payload);

            if (!$response->successful()) {
                return false;
            }

            $json = $response->json();

            return is_array($json) && ($json['success'] ?? false) === true;
        } catch (\Throwable $e) {
            Log::error('Cloudflare Turnstile verification error', [
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
