<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Jobs\BroadcastRateLimitUnlockedJob;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->appendToGroup('web', [
            EnsureUserIsActive::class,
            EnsurePasswordChanged::class,
        ]);
        $middleware->appendToGroup('api', [
            EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No autenticado. Iniciá sesión para acceder a este recurso.',
                    'error' => 'unauthenticated',
                    'status' => 401,
                ], 401);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No tenés permisos para acceder a este recurso.',
                    'error' => 'forbidden',
                    'status' => 403,
                ], 403);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            $headers = $exception->getHeaders();
            $retryAfter = max(1, (int) ($headers['Retry-After'] ?? 60));
            $channelId = substr(
                hash_hmac('sha256', (string) ($request->ip() ?? 'unknown'), (string) config('app.key')),
                0,
                24,
            );
            $redirectUrl = match (true) {
                $request->routeIs('two-factor.challenge*') => route('two-factor.challenge'),
                $request->routeIs('two-factor.setup*') => route('two-factor.setup'),
                default => route('login'),
            };
            $wsEnabled = config('broadcasting.default') === 'reverb'
                && filled(config('centinela.reverb_client.key'));

            if ($wsEnabled) {
                try {
                    if (Cache::add("centinela.rate_limit.unlock_job.{$channelId}", true, $retryAfter)) {
                        BroadcastRateLimitUnlockedJob::dispatch($channelId, $redirectUrl)
                            ->delay(now()->addSeconds($retryAfter));
                    }
                } catch (Throwable) {
                    // Degradación silenciosa: la vista 429 mantiene la cuenta regresiva sincronizada.
                }
            }

            return response()->view('errors.429', [
                'exception' => $exception,
                'retryAfter' => $retryAfter,
                'channelId' => $channelId,
                'redirectUrl' => $redirectUrl,
                'wsEnabled' => $wsEnabled,
                'reverbClient' => config('centinela.reverb_client', []),
            ], 429, $headers);
        });
    })->create();
