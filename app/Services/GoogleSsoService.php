<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleSsoService
{
    public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    public const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function isConfigured(): bool
    {
        return trim((string) config('services.google.client_id', '')) !== ''
            && trim((string) config('services.google.client_secret', '')) !== '';
    }

    public function redirectUri(): string
    {
        $configured = trim((string) config('services.google.redirect', ''));
        $uri = $configured !== '' ? $configured : url('/auth/google/callback');

        // Google OAuth 2.0 wajib menggunakan HTTPS untuk seluruh domain non-localhost
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            $uri = preg_replace('/^http:\/\//i', 'https://', $uri) ?? $uri;
        }

        return $uri;
    }

    public function buildAuthorizationUrl(string $state): string
    {
        $query = http_build_query([
            'client_id' => (string) config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return self::AUTH_ENDPOINT . '?' . $query;
    }

    /**
     * Tukar authorization code dengan access token Google dan ambil profil OpenID Connect terverifikasi.
     *
     * @return array{sub: string, email: string, email_verified: bool, name: string, picture: ?string}
     */
    public function fetchProfileFromCode(string $code): array
    {
        $tokenResponse = Http::timeout(15)
            ->asForm()
            ->post(self::TOKEN_ENDPOINT, [
                'code' => $code,
                'client_id' => (string) config('services.google.client_id'),
                'client_secret' => (string) config('services.google.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

        if (!$tokenResponse->successful()) {
            throw new RuntimeException('Gagal menukar kode otorisasi Google OAuth.');
        }

        $accessToken = (string) ($tokenResponse->json('access_token') ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Access token Google tidak ditemukan.');
        }

        $profileResponse = Http::timeout(15)
            ->withToken($accessToken)
            ->acceptJson()
            ->get(self::USERINFO_ENDPOINT);

        if (!$profileResponse->successful()) {
            throw new RuntimeException('Gagal mengambil profil akun Google.');
        }

        $profile = $profileResponse->json();
        if (!is_array($profile) || empty($profile['sub']) || empty($profile['email'])) {
            throw new RuntimeException('Data profil Google tidak lengkap.');
        }

        $emailVerified = (bool) ($profile['email_verified'] ?? false);
        if (!$emailVerified) {
            throw new RuntimeException('Email akun Google belum terverifikasi.');
        }

        return [
            'sub' => (string) $profile['sub'],
            'email' => strtolower(trim((string) $profile['email'])),
            'email_verified' => true,
            'name' => trim((string) ($profile['name'] ?? explode('@', (string) $profile['email'])[0])),
            'picture' => !empty($profile['picture']) ? (string) $profile['picture'] : null,
        ];
    }

    /**
     * Flow F: Cari atau buat User + Buyer secara atomik dari profil Google SSO tanpa menimpa saldo existing.
     */
    public function resolveOrCreateUserAndBuyer(
        array $googleProfile,
        ?string $ip = null,
        ?string $userAgent = null,
    ): User {
        return DB::transaction(function () use ($googleProfile, $ip, $userAgent): User {
            $googleId = $googleProfile['sub'];
            $email = $googleProfile['email'];
            $name = $googleProfile['name'];
            $picture = $googleProfile['picture'] ?? null;

            $user = User::query()
                ->where('google_id', $googleId)
                ->orWhere('email', $email)
                ->lockForUpdate()
                ->first();

            if ($user) {
                $updates = [];
                if (empty($user->google_id)) {
                    $updates['google_id'] = $googleId;
                }
                if ($picture && empty($user->avatar_url)) {
                    $updates['avatar_url'] = $picture;
                }
                if ($user->email_verified_at === null) {
                    $updates['email_verified_at'] = now();
                }
                if (!empty($updates)) {
                    $user->update($updates);
                }
            } else {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $googleId,
                    'avatar_url' => $picture,
                    'password' => Hash::make(Str::random(40)),
                    'role' => User::ROLE_USER,
                    'balance' => 0,
                    'is_active' => true,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $buyer = Buyer::query()
                ->where('user_id', $user->id)
                ->orWhere('google_id', $googleId)
                ->orWhere('email', $email)
                ->lockForUpdate()
                ->first();

            if ($buyer) {
                $buyer->update([
                    'user_id' => $user->id,
                    'google_id' => $buyer->google_id ?: $googleId,
                    'avatar_url' => $buyer->avatar_url ?: $picture,
                    'name' => $buyer->name ?: $name,
                ]);
            } else {
                $buyer = Buyer::create([
                    'user_id' => $user->id,
                    'google_id' => $googleId,
                    'name' => $name,
                    'email' => $email,
                    'phone' => $user->phone,
                    'avatar_url' => $picture,
                    'balance' => (int) round((float) ($user->balance ?? 0)),
                    'status' => Buyer::STATUS_ACTIVE,
                ]);
            }

            AuditLog::create([
                'actor_user_id' => $user->id,
                'buyer_id' => $buyer->id,
                'action' => 'GOOGLE_SSO_LOGIN',
                'target_type' => 'buyer',
                'target_id' => $buyer->id,
                'amount' => null,
                'balance_before' => (int) $buyer->balance,
                'balance_after' => (int) $buyer->balance,
                'reason' => 'Login via Google OAuth 2.0 SSO',
                'new_values' => [
                    'email' => $email,
                    'google_id' => $googleId,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            return $user;
        });
    }
}
