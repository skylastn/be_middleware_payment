<?php

namespace App\Services\System;

use App\Repository\System\UserRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class GoogleAuthService
{
    private const GOOGLE_AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const GOOGLE_TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    private const STATE_PREFIX = 'oauth_google_state:';

    private const EXCHANGE_PREFIX = 'oauth_google_exchange:';

    private const STATE_TTL_SECONDS = 300;

    private const EXCHANGE_TTL_SECONDS = 60;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AdminAuthService $authService,
        private readonly RedisService $redis,
    ) {}

    public function isEnabled(): bool
    {
        return trim((string) config('services.google.client_id', '')) !== ''
            && trim((string) config('services.google.client_secret', '')) !== '';
    }

    public function redirectUri(): string
    {
        $configured = trim((string) config('services.google.redirect_uri', ''));
        if ($configured !== '') {
            return $configured;
        }

        return rtrim((string) config('app.url', 'http://localhost'), '/').'/api/auth/google/callback';
    }

    /**
     * @return list<string>
     */
    public function allowedDomains(): array
    {
        $domains = config('services.google.allowed_domains', []);
        if (! is_array($domains)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($domain): string => strtolower(ltrim(trim((string) $domain), '@')),
            $domains
        )));
    }

    public function beginLogin(): string
    {
        [$clientId] = $this->requireCredentials();
        $redirectUri = $this->redirectUri();

        $state = bin2hex(random_bytes(32));
        $codeVerifier = self::base64UrlEncode(random_bytes(48));
        $codeChallenge = self::pkceCodeChallenge($codeVerifier);

        $this->redis->set(self::STATE_PREFIX.$state, [
            'code_verifier' => $codeVerifier,
            'created_at' => time(),
        ], self::STATE_TTL_SECONDS);

        return self::buildAuthorizeUrl(
            $clientId,
            $redirectUri,
            $state,
            $codeChallenge,
            $this->allowedDomains()
        );
    }

    public function handleCallback(string $code, string $state): string
    {
        [$clientId, $clientSecret] = $this->requireCredentials();
        $redirectUri = $this->redirectUri();

        $code = trim($code);
        $state = trim($state);
        if ($code === '' || $state === '' || ! self::isSafeToken($state)) {
            throw new InvalidArgumentException('Invalid Google login response.');
        }

        $stateKey = self::STATE_PREFIX.$state;
        $storedState = $this->redis->get($stateKey);
        $this->redis->del($stateKey);

        if (! is_array($storedState) || empty($storedState['code_verifier'])) {
            throw new InvalidArgumentException('Google login session expired or invalid. Please try again.');
        }

        $idToken = $this->exchangeCodeForIdToken(
            $code,
            $clientId,
            $clientSecret,
            $redirectUri,
            (string) $storedState['code_verifier']
        );

        $claims = $this->fetchTokeninfo($idToken);
        $email = self::validateGoogleClaims($claims, $clientId, $this->allowedDomains(), time());

        $user = $this->userRepository->findByEmail($email);
        if (! $user || ! $user->canAccessBackoffice()) {
            throw new RuntimeException('This Google account is not authorized to access the backoffice.', 403);
        }

        $exchangeCode = bin2hex(random_bytes(32));
        $this->redis->set(self::EXCHANGE_PREFIX.$exchangeCode, [
            'user_id' => $user->id,
            'email' => $user->email,
        ], self::EXCHANGE_TTL_SECONDS);

        return $exchangeCode;
    }

    /**
     * @return array{user: \App\Model\Entity\User, token: string, expires_at: CarbonInterface, ttl_minutes: int}
     */
    public function exchangeLoginCode(string $exchangeCode): array
    {
        $code = trim($exchangeCode);
        if ($code === '' || ! self::isSafeToken($code)) {
            throw new InvalidArgumentException('Invalid or expired Google login code.');
        }

        $exchangeKey = self::EXCHANGE_PREFIX.$code;
        $stored = $this->redis->get($exchangeKey);
        $this->redis->del($exchangeKey);

        if (! is_array($stored) || empty($stored['user_id']) || empty($stored['email'])) {
            throw new InvalidArgumentException('Invalid or expired Google login code.');
        }

        $user = $this->userRepository->find((int) $stored['user_id']);
        if (! $user || strcasecmp($user->email, (string) $stored['email']) !== 0 || ! $user->canAccessBackoffice()) {
            throw new RuntimeException('This account is not authorized to access the backoffice.', 403);
        }

        return $this->authService->issueToken($user);
    }

    public static function pkceCodeChallenge(string $verifier): string
    {
        return self::base64UrlEncode(hash('sha256', $verifier, true));
    }

    /**
     * @param  list<string>  $allowedDomains
     */
    public static function buildAuthorizeUrl(
        string $clientId,
        string $redirectUri,
        string $state,
        string $codeChallenge,
        array $allowedDomains = [],
    ): string {
        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];
        if (count($allowedDomains) === 1) {
            $params['hd'] = $allowedDomains[0];
        }

        return self::GOOGLE_AUTH_URL.'?'.http_build_query($params);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  list<string>  $allowedDomains
     */
    public static function validateGoogleClaims(
        array $claims,
        string $expectedClientId,
        array $allowedDomains,
        int $nowUnix,
    ): string {
        $aud = (string) ($claims['aud'] ?? '');
        if ($aud !== $expectedClientId) {
            throw new InvalidArgumentException('Google token audience mismatch.');
        }

        $iss = (string) ($claims['iss'] ?? '');
        if (! in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new InvalidArgumentException('Google token issuer mismatch.');
        }

        $exp = (int) ($claims['exp'] ?? 0);
        if ($exp <= $nowUnix) {
            throw new InvalidArgumentException('Google token has expired.');
        }

        $rawVerified = $claims['email_verified'] ?? false;
        $verified = $rawVerified === true || (is_string($rawVerified) && strtolower($rawVerified) === 'true');
        if (! $verified) {
            throw new RuntimeException('Google account email is not verified.', 403);
        }

        $email = strtolower(trim((string) ($claims['email'] ?? '')));
        if ($email === '' || ! str_contains($email, '@')) {
            throw new InvalidArgumentException('Google account did not return an email address.');
        }

        if (! empty($allowedDomains)) {
            $parts = explode('@', $email);
            $domain = end($parts);
            if (! in_array($domain, $allowedDomains, true)) {
                throw new RuntimeException('This Google account domain is not allowed.', 403);
            }
        }

        return $email;
    }

    public static function loginErrorRedirect(string $message): string
    {
        return '/login?'.http_build_query(['google_error' => $message]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function requireCredentials(): array
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));

        if ($clientId === '' || $clientSecret === '') {
            throw new InvalidArgumentException('Google login is not configured.');
        }

        return [$clientId, $clientSecret];
    }

    private function exchangeCodeForIdToken(
        string $code,
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        string $codeVerifier,
    ): string {
        $response = Http::asForm()
            ->acceptJson()
            ->timeout(10)
            ->post(self::GOOGLE_TOKEN_URL, [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
                'code_verifier' => $codeVerifier,
            ]);

        if (! $response->successful()) {
            Log::error('Google token endpoint rejected code exchange.', [
                'status' => $response->status(),
            ]);

            throw new InvalidArgumentException('Google rejected the login request. Please try again.');
        }

        $idToken = (string) ($response->json('id_token') ?? '');
        if ($idToken === '') {
            throw new InvalidArgumentException('Google did not return an ID token.');
        }

        return $idToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchTokeninfo(string $idToken): array
    {
        $response = Http::acceptJson()
            ->timeout(10)
            ->get(self::GOOGLE_TOKENINFO_URL, ['id_token' => $idToken]);

        if (! $response->successful()) {
            throw new InvalidArgumentException('Invalid Google ID token.');
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Google returned invalid token info.');
        }

        return $decoded;
    }

    private static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function isSafeToken(string $token): bool
    {
        $len = strlen($token);

        return $len >= 16 && $len <= 128 && (bool) preg_match('/^[A-Za-z0-9_-]+$/', $token);
    }
}
