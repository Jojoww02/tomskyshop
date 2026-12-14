<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TurnstileService
{
    public function isConfigured(): bool
    {
        return trim((string) config('services.turnstile.secret_key', '')) !== ''
            && trim((string) config('services.turnstile.site_key', '')) !== '';
    }

    public function hasSecretKey(): bool
    {
        return trim((string) config('services.turnstile.secret_key', '')) !== '';
    }

    public function getSiteKey(): string
    {
        return trim((string) config('services.turnstile.site_key', ''));
    }

    /**
     * Buat tantangan anti-bot sekali pakai (single-use nonce) bila Cloudflare Turnstile belum diisi di .env.
     * Setiap token langsung hangus pada submit pertama (Cache::pull) sehingga mustahil di-replay / mass-click.
     *
     * @return array{challenge_id: string, question: string}
     */
    public function generateLocalChallenge(?string $remoteIp = null): array
    {
        $challengeId = Str::uuid()->toString();
        $a = random_int(4, 18);
        $b = random_int(3, 15);

        Cache::put("antibot:challenge:{$challengeId}", [
            'answer' => $a + $b,
            'ip' => $remoteIp,
            'issued_at' => microtime(true),
        ], now()->addMinutes(5));

        return [
            'challenge_id' => $challengeId,
            'question' => "Berapa hasil dari {$a} + {$b} ?",
        ];
    }

    /**
     * Verifikasi token Cloudflare Turnstile atau tantangan Anti-Bot sekali-pakai di sisi server.
     */
    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        $secret = trim((string) config('services.turnstile.secret_key', ''));
        $cleanToken = trim((string) $token);

        // Mode 1: Cloudflare Turnstile resmi aktif
        if ($secret !== '') {
            if ($cleanToken === '') {
                return false;
            }

            // Anti-replay: tolak bila token Turnstile yang sama dikirim berulang (mass-click / replay)
            $usedKey = 'turnstile:used:' . hash('sha256', $cleanToken);
            if (!Cache::add($usedKey, 1, now()->addMinutes(10))) {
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

        // Mode 2: Built-in Server-Signed Single-Use Anti-Bot Challenge (ketika TURNSTILE_SECRET_KEY kosong)
        $enforceLocal = (bool) config('services.turnstile.enforce_local_challenge', true);
        if (!$enforceLocal) {
            return true;
        }

        if (!str_starts_with($cleanToken, 'local:')) {
            return false;
        }

        $parts = explode(':', $cleanToken, 3);
        if (count($parts) !== 3) {
            return false;
        }

        [, $challengeId, $providedAnswer] = $parts;
        $challengeId = trim($challengeId);
        $providedAnswer = trim($providedAnswer);

        if ($challengeId === '' || $providedAnswer === '' || !preg_match('/^-?\d+$/', $providedAnswer)) {
            return false;
        }

        // Cache::pull membaca & menghapus token secara atomik -> request ke-2 dst langsung gagal!
        $stored = Cache::pull("antibot:challenge:{$challengeId}");
        if (!is_array($stored) || !isset($stored['answer'])) {
            return false;
        }

        // Tolak bot otomatis yang menembak kurang dari 250ms sejak challenge diterbitkan
        $issuedAt = (float) ($stored['issued_at'] ?? 0);
        if ($issuedAt > 0 && (microtime(true) - $issuedAt) < 0.25 && !app()->environment('testing')) {
            return false;
        }

        return (int) $providedAnswer === (int) $stored['answer'];
    }
}
