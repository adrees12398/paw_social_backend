<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Controllers\AdminModerationController;
use Modules\Auth\Controllers\AuthController;
use Modules\Comments\Controllers\EngagementController;
use Modules\Discovery\Controllers\DiscoveryController;
use Modules\Feed\Controllers\FeedController;
use Modules\Follows\Controllers\FollowController;
use Modules\Media\Controllers\MediaController;
use Modules\Moderation\Controllers\SafetyController;
use Modules\Notifications\Controllers\NotificationController;
use Modules\Pets\Controllers\PetController;
use Modules\Posts\Controllers\PostController;
use Modules\Users\Controllers\UserController;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $driver = (string) config('database.default', 'pgsql');
        $conn = (array) config("database.connections.{$driver}", []);
        $dbConfigured = $driver === 'sqlite'
            ? !empty($conn['database'])
            : (!empty($conn['url']) || (!empty($conn['host']) && !in_array($conn['host'], ['127.0.0.1', 'localhost'], true)));

        $dbConnected = false;
        $migrationsReady = false;
        $dbStatus = $dbConfigured || app()->environment('local', 'testing') ? 'unknown' : 'not_configured';

        if ($dbStatus !== 'not_configured') {
            try {
                DB::connection()->getPdo();
                $dbConnected = true;
                $migrationsReady = Schema::hasTable('users') && Schema::hasTable('species_taxonomy');
                $dbStatus = $migrationsReady ? 'ok' : 'migrations_missing';
            } catch (\Throwable $e) {
                $msg = strtolower($e->getMessage());
                $dbStatus = match (true) {
                    str_contains($msg, 'could not find driver') => 'driver_missing',
                    str_contains($msg, 'connection refused') => 'connection_refused',
                    str_contains($msg, 'password authentication') || str_contains($msg, 'access denied') => 'auth_failed',
                    str_contains($msg, 'does not exist') || str_contains($msg, 'unknown database') => 'unknown_database',
                    str_contains($msg, 'ssl') => 'ssl_required',
                    str_contains($msg, 'timed out') || str_contains($msg, 'timeout') => 'timeout',
                    default => 'connection_error',
                };
            }
        }

        $appKeySet = filled(config('app.key'));

        return response()->json([
            'status' => 'ok',
            'service' => 'pawsocial-api',
            'ready' => $appKeySet && $dbConnected && $migrationsReady,
            'checks' => [
                'app_key_set' => $appKeySet,
                'db_driver' => $driver,
                'db_configured' => $dbConfigured,
                'db_connected' => $dbConnected,
                'db_status' => $dbStatus,
                'migrations_ready' => $migrationsReady,
                'extensions' => [
                    'openssl' => extension_loaded('openssl'),
                    'curl' => extension_loaded('curl'),
                    'pdo_pgsql' => extension_loaded('pdo_pgsql'),
                    'pdo_mysql' => extension_loaded('pdo_mysql'),
                    'pdo_sqlite' => extension_loaded('pdo_sqlite'),
                ],
            ],
        ]);
    });

    // Auth endpoints
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('/register', [AuthController::class, 'register']);
            Route::post('/login', [AuthController::class, 'login']);
            Route::post('/password-reset', [AuthController::class, 'passwordReset']);
            Route::post('/verification/resend', [AuthController::class, 'resendVerification']);
        });

        Route::middleware('auth.api')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/refresh', [AuthController::class, 'refresh']);
            Route::post('/verification/verify', [AuthController::class, 'verifyEmail']);
            Route::post('/verification/email', [AuthController::class, 'changePendingEmail']);
        });
    });

    // Public discovery & guest-readable resources (auth optional for Firebase/Sanctum viewer context)
    Route::middleware('auth.optional')->group(function () {
        Route::get('/species', [DiscoveryController::class, 'species']);
        Route::get('/explore', [DiscoveryController::class, 'explore']);
        Route::get('/search', [DiscoveryController::class, 'search']);
        Route::get('/hashtags/{tag}', [DiscoveryController::class, 'hashtag']);
        Route::get('/feed', [FeedController::class, 'index']);

        Route::get('/users/{id}', [UserController::class, 'show'])->whereUuid('id');
        Route::get('/users/{id}/followers', [FollowController::class, 'followers'])->whereUuid('id');
        Route::get('/pets/{id}', [PetController::class, 'show']);
        Route::get('/posts/{id}', [PostController::class, 'show']);
        Route::get('/posts/{id}/comments', [EngagementController::class, 'commentsIndex']);
        Route::get('/media/{id}/file', [MediaController::class, 'serveFile']);
    });

    // Protected authenticated routes (Firebase ID token or Sanctum token)
    Route::middleware('auth.api')->group(function () {
        Route::get('/users/me', [UserController::class, 'me']);
        Route::patch('/users/me', [UserController::class, 'updateMe']);
        Route::delete('/users/me', [UserController::class, 'destroyMe']);
        Route::post('/users/me/export', [UserController::class, 'requestExport']);

        Route::get('/pets', [PetController::class, 'index']);
        Route::post('/pets', [PetController::class, 'store'])->middleware('throttle:social-write');
        Route::patch('/pets/{id}', [PetController::class, 'update']);
        Route::delete('/pets/{id}', [PetController::class, 'destroy']);
        Route::post('/pets/{id}/milestones', [PetController::class, 'addMilestone'])->middleware('throttle:social-write');

        Route::prefix('media')->middleware('throttle:media-upload')->group(function () {
            Route::post('/upload', [MediaController::class, 'uploadDirect']);
            Route::post('/upload-sessions', [MediaController::class, 'createUploadSession']);
            Route::post('/{id}/complete', [MediaController::class, 'complete']);
            Route::get('/{id}/status', [MediaController::class, 'status']);
        });

        Route::post('/posts', [PostController::class, 'store'])->middleware('throttle:social-write');
        Route::delete('/posts/{id}', [PostController::class, 'destroy']);

        Route::middleware('throttle:social-write')->group(function () {
            Route::post('/posts/{id}/like', [EngagementController::class, 'like']);
            Route::delete('/posts/{id}/like', [EngagementController::class, 'unlike']);
            Route::post('/posts/{id}/save', [EngagementController::class, 'save']);
            Route::delete('/posts/{id}/save', [EngagementController::class, 'unsave']);
            Route::post('/posts/{id}/share', [EngagementController::class, 'share']);

            Route::post('/posts/{id}/comments', [EngagementController::class, 'commentStore']);
            Route::patch('/posts/{id}/comments/{commentId}', [EngagementController::class, 'commentUpdate']);
            Route::delete('/posts/{id}/comments/{commentId}', [EngagementController::class, 'commentDestroy']);
            Route::post('/posts/{id}/comments/{commentId}/react', [EngagementController::class, 'commentReact']);
            Route::delete('/posts/{id}/comments/{commentId}/react', [EngagementController::class, 'commentUnreact']);
            Route::post('/posts/{id}/comments/{commentId}/pin', [EngagementController::class, 'commentPin']);

            Route::get('/follows', [FollowController::class, 'index']);
            Route::post('/follows', [FollowController::class, 'follow']);
            Route::delete('/follows/{targetType}/{targetId}', [FollowController::class, 'unfollow']);
        });

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('/notifications/device-tokens', [NotificationController::class, 'registerDeviceToken']);
        Route::delete('/notifications/device-tokens', [NotificationController::class, 'unregisterDeviceToken']);

        Route::prefix('safety')->group(function () {
            Route::post('/reports', [SafetyController::class, 'report'])->middleware('throttle:safety-report');
            Route::get('/blocks', [SafetyController::class, 'blockedList']);
            Route::post('/blocks', [SafetyController::class, 'block']);
            Route::delete('/blocks/{userId}', [SafetyController::class, 'unblock']);
        });

        // Staff-only moderation & audit routes
        Route::prefix('admin')->middleware('staff')->group(function () {
            Route::get('/reports', [AdminModerationController::class, 'reports']);
            Route::post('/reports/{id}/actions', [AdminModerationController::class, 'applyAction']);
            Route::get('/audit-logs', [AdminModerationController::class, 'auditLogs']);
        });
    });
});
