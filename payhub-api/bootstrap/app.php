<?php

use App\Application\Http\Middleware\CheckPermission;
use App\Application\Http\Middleware\ConsoleShell;
use App\Application\Http\Middleware\EnsureApiTokenIsValid;
use App\Application\Http\Middleware\EnsurePlatformUser;
use App\Application\Http\Middleware\LogApiRequestMiddleware;
use App\Application\Http\Middleware\RateLimitMiddleware;
use App\Application\Http\Middleware\ResolveTenant;
use App\Application\Http\Middleware\VerifyApiKeyMiddleware;
use App\Application\Http\Middleware\VerifyWebhookSignatureMiddleware;
use App\Application\Providers\ConsoleServiceProvider;
use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Payment\Exceptions\PaymentAmountMismatchException;
use App\Shared\Exceptions\MoneyOverflowException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Application/Console/Commands',
    ])
    ->withProviders([
        ConsoleServiceProvider::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            LogApiRequestMiddleware::class,
        ]);

        $middleware->alias([
            'permission' => CheckPermission::class,
            'platform' => EnsurePlatformUser::class,
            'tenant' => ResolveTenant::class,
            'verify.api.key' => VerifyApiKeyMiddleware::class,
            'verify.webhook' => VerifyWebhookSignatureMiddleware::class,
            'log.request' => LogApiRequestMiddleware::class,
            'rate.limit' => RateLimitMiddleware::class,
            'api.token' => EnsureApiTokenIsValid::class,
            'console.shell' => ConsoleShell::class,
        ]);

        // Priorité : clés API → quota → authentification → résolution du tenant →
        // route model binding (scopé par tenant) → permissions / policies.
        $middleware->priority([
            LogApiRequestMiddleware::class,
            VerifyApiKeyMiddleware::class,
            ThrottleRequests::class,
            Authenticate::class,
            ResolveTenant::class,
            EnsurePlatformUser::class,
            SubstituteBindings::class,
            Authorize::class,
            CheckPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Non authentifié',
                    'request_id' => $request->attributes->get('request_id'),
                ], 401);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Les données fournies sont invalides.',
                    'errors' => $e->errors(),
                    'request_id' => $request->attributes->get('request_id'),
                ], 422);
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e instanceof NotFoundHttpException && ! $e->getPrevious()
                        ? 'Route introuvable.'
                        : 'Ressource introuvable.',
                    'request_id' => $request->attributes->get('request_id'),
                ], 404);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() && $e->getMessage() !== 'This action is unauthorized.'
                        ? $e->getMessage()
                        : 'Vous n\'êtes pas autorisé à effectuer cette action.',
                    'request_id' => $request->attributes->get('request_id'),
                ], 403);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = $e->getStatusCode();
                $message = $e->getMessage() ?: match ($status) {
                    403 => 'Accès interdit.',
                    404 => 'Ressource introuvable.',
                    429 => 'Trop de requêtes. Veuillez réessayer plus tard.',
                    default => 'Erreur HTTP.',
                };

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'request_id' => $request->attributes->get('request_id'),
                ], $status, $e->getHeaders());
            }
        });

        $exceptions->render(function (MoneyOverflowException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Montant hors limites (int64).',
                    'request_id' => $request->attributes->get('request_id'),
                ], 422);
            }
        });

        $exceptions->render(function (InvalidWebhookSignatureException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Signature de webhook invalide.',
                    'request_id' => $request->attributes->get('request_id'),
                ], 401);
            }
        });

        $exceptions->render(function (PaymentProviderException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = match ($e->httpCode) {
                    403 => 403,
                    422 => 422,
                    503 => 503,
                    default => $e->isIndeterminate() ? 504 : 502,
                };

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'provider' => $e->providerSlug,
                    'provider_code' => $e->providerCode,
                    'indeterminate' => $e->isIndeterminate(),
                    'request_id' => $request->attributes->get('request_id'),
                ], $status);
            }
        });

        $exceptions->render(function (PaymentAmountMismatchException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'request_id' => $request->attributes->get('request_id'),
                ], 409);
            }
        });

        $exceptions->render(function (InvalidArgumentException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'request_id' => $request->attributes->get('request_id'),
                ], 422);
            }
        });
    })->create();
