<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Middleware\EnsureStaffRole;
use Modules\Auth\Middleware\VerifyFirebaseOrSanctum;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: 'api',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'staff' => EnsureStaffRole::class,
            'auth.api' => VerifyFirebaseOrSanctum::class,
            'auth.optional' => VerifyFirebaseOrSanctum::class . ':optional',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        // Consistent machine-readable error bodies per PRD Section 8 API requirements.
        $exceptions->render(function (ValidationException $e, Request $request) {
            return response()->json([
                'code' => 'validation_error',
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json([
                'code' => 'unauthenticated',
                'message' => 'Authentication is required for this endpoint.',
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            return response()->json([
                'code' => 'forbidden',
                'message' => $e->getMessage() ?: 'You do not have permission to access this resource.',
            ], 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            return response()->json([
                'code' => 'not_found',
                'message' => 'Requested resource was not found.',
            ], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            return response()->json([
                'code' => 'rate_limited',
                'message' => 'Too many requests. Please slow down and try again shortly.',
            ], 429);
        });
    })
    ->create();
