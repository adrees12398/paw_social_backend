<?php

namespace Modules\Notifications\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class FcmPushService
{
    public static function createAndSend(
        string $recipientUserId,
        string $actorUserId,
        string $type,
        string $entityType,
        string $entityId,
        string $title,
        string $body,
    ): void {
        if ($recipientUserId === '' || $recipientUserId === $actorUserId) {
            return;
        }

        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'recipient_user_id' => $recipientUserId,
            'actor_user_id' => $actorUserId,
            'type' => $type,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'created_at' => now(),
        ]);

        self::sendToUser($recipientUserId, $actorUserId, $type, $entityType, $entityId, $title, $body);
    }

    public static function sendToUser(
        string $recipientUserId,
        string $actorUserId,
        string $type,
        string $entityType,
        string $entityId,
        string $title,
        string $body,
    ): void {
        if (!config('services.firebase.fcm_enabled', false)) {
            return;
        }

        $tokens = DB::table('device_tokens')
            ->where('user_id', $recipientUserId)
            ->pluck('token')
            ->all();

        if (empty($tokens)) {
            return;
        }

        $credentials = self::loadServiceAccountCredentials();
        if ($credentials === null) {
            return;
        }

        $accessToken = self::fetchAccessToken($credentials);
        if ($accessToken === null) {
            return;
        }

        $projectId = $credentials['project_id'] ?: config('services.firebase.project_id');
        if (empty($projectId)) {
            return;
        }

        $actor = DB::table('users')
            ->where('id', $actorUserId)
            ->first(['display_name', 'username']);

        $dataPayload = [
            'type' => $type,
            'actor_id' => $actorUserId,
            'actor_name' => $actor?->display_name ?? $title,
            'actor_handle' => '@' . ($actor?->username ?? 'pawsocial'),
            'title' => $body,
        ];
        if ($entityType === 'post') {
            $dataPayload['post_id'] = $entityId;
        } elseif ($entityType === 'pet') {
            $dataPayload['pet_id'] = $entityId;
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        foreach ($tokens as $token) {
            try {
                $response = Http::withToken($accessToken)
                    ->timeout(6)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $dataPayload,
                            'android' => [
                                'priority' => 'HIGH',
                                'notification' => [
                                    'channel_id' => 'pawsocial_activity',
                                    'sound' => 'default',
                                ],
                            ],
                        ],
                    ]);

                if ($response->status() === 404 || str_contains($response->body(), 'UNREGISTERED')) {
                    DB::table('device_tokens')->where('token', $token)->delete();
                }
            } catch (Throwable $e) {
                Log::warning('FCM push failed', ['error' => $e->getMessage()]);
            }
        }
    }

    private static function loadServiceAccountCredentials(): ?array
    {
        $path = (string) config('services.firebase.credentials_path', '');
        if ($path === '') {
            return null;
        }
        if (!str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\\/]/', $path)) {
            $path = base_path($path);
        }
        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            return null;
        }

        return $decoded;
    }

    private static function fetchAccessToken(array $credentials): ?string
    {
        return Cache::remember('fcm_oauth_access_token', now()->addMinutes(50), function () use ($credentials): ?string {
            if (!function_exists('openssl_sign')) {
                return null;
            }

            $now = time();
            $header = self::base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = self::base64UrlEncode((string) json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signature = '';
            $signed = openssl_sign("{$header}.{$claims}", $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
            if (!$signed) {
                return null;
            }

            $jwt = "{$header}.{$claims}." . self::base64UrlEncode($signature);

            try {
                $res = Http::asForm()->timeout(6)->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);
                if (!$res->successful()) {
                    return null;
                }

                return $res->json('access_token');
            } catch (Throwable $e) {
                Log::warning('FCM OAuth token request failed', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
