<?php

namespace Modules\Auth\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Users\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates requests using either a Laravel Sanctum token or a Firebase ID JWT.
 */
class VerifyFirebaseOrSanctum
{
    private const GOOGLE_CERTS_URL =
        'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        if ($request->user() !== null) {
            return $next($request);
        }

        $sanctumUser = Auth::guard('sanctum')->user();
        if ($sanctumUser !== null) {
            Auth::setUser($sanctumUser);
            $request->setUserResolver(static fn () => $sanctumUser);

            return $next($request);
        }

        $bearer = $request->bearerToken();
        if ($bearer !== null && $bearer !== '') {
            $firebaseUser = $this->resolveFirebaseUser($bearer);
            if ($firebaseUser !== null) {
                Auth::setUser($firebaseUser);
                $request->setUserResolver(static fn () => $firebaseUser);

                return $next($request);
            }
        }

        if ($mode === 'optional') {
            return $next($request);
        }

        throw new AuthenticationException('Unauthenticated.');
    }

    private function resolveFirebaseUser(string $jwt): ?User
    {
        $claims = $this->verifyFirebaseJwt($jwt);
        if ($claims === null) {
            return null;
        }

        $uid = (string) ($claims['sub'] ?? '');
        if ($uid === '') {
            return null;
        }

        $user = User::query()->where('firebase_uid', $uid)->first();
        if ($user !== null) {
            return $user;
        }

        $email = isset($claims['email']) ? strtolower(trim((string) $claims['email'])) : null;
        if ($email !== null && $email !== '') {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($existing !== null) {
                $existing->forceFill([
                    'firebase_uid' => $uid,
                    'email_verified_at' => $existing->email_verified_at ?? (($claims['email_verified'] ?? false) ? now() : null),
                ])->save();

                return $existing;
            }
        }

        $displayName = trim((string) ($claims['name'] ?? ''));
        if ($displayName === '') {
            $displayName = $email ? Str::before($email, '@') : 'Pet Parent';
        }
        $displayName = Str::limit($displayName, 60, '');

        $baseHandle = Str::slug(
            $email ? Str::before($email, '@') : $displayName,
            '_',
        );
        if (strlen($baseHandle) < 3) {
            $baseHandle = 'pawsocial';
        }
        $baseHandle = substr($baseHandle, 0, 22);
        $username = $baseHandle . '_' . substr(md5($uid), 0, 6);

        return User::create([
            'firebase_uid' => $uid,
            'email' => $email ?: "{$uid}@firebase.pawsocial.local",
            'username' => $username,
            'display_name' => $displayName,
            'password' => Str::random(40),
            'birth_date' => '2000-01-01',
            'email_verified_at' => ($claims['email_verified'] ?? false) ? now() : null,
        ]);
    }

    private function verifyFirebaseJwt(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        $signature = $this->base64UrlDecode($signatureB64);

        if (!is_array($header) || !is_array($payload) || $signature === '') {
            return null;
        }

        if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            return null;
        }

        $projectId = (string) config('services.firebase.project_id', 'pawsocial-9acf9');
        $now = time();
        $exp = (int) ($payload['exp'] ?? 0);
        $iat = (int) ($payload['iat'] ?? 0);
        $sub = (string) ($payload['sub'] ?? '');

        if (
            $exp <= $now
            || $iat > ($now + 300)
            || ($payload['aud'] ?? '') !== $projectId
            || ($payload['iss'] ?? '') !== "https://securetoken.google.com/{$projectId}"
            || $sub === ''
        ) {
            return null;
        }

        $certs = $this->fetchGooglePublicCerts();
        $certPem = $certs[$header['kid']] ?? null;
        if (!is_string($certPem) || $certPem === '') {
            return null;
        }

        $publicKey = openssl_pkey_get_public($certPem);
        if ($publicKey === false) {
            return null;
        }

        $verified = openssl_verify(
            "{$headerB64}.{$payloadB64}",
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256,
        );

        return $verified === 1 ? $payload : null;
    }

    private function fetchGooglePublicCerts(): array
    {
        return Cache::remember('firebase_google_x509_certs', now()->addHours(6), function () {
            $response = Http::timeout(5)->get(self::GOOGLE_CERTS_URL);
            if (!$response->ok()) {
                return [];
            }

            $json = $response->json();

            return is_array($json) ? $json : [];
        });
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($value, '-_', '+/'), true) ?: '';
    }
}
