<?php

declare(strict_types=1);

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NotImpersonating;
use App\Http\Middleware\PlatformAdmin;
use App\Http\Middleware\ResolveCurrentOrganisation;
use App\Http\Middleware\ResolvePublicOrganisation;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTenantFromRouteOrganisation;
use App\Http\Middleware\ShareImpersonationStatus;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Spatie\Multitenancy\Exceptions\NoCurrentTenant;
// use Spatie\Multitenancy\Http\Middleware\EnsureValidTenantSession;
use Spatie\Multitenancy\Http\Middleware\NeedsTenant;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ShareImpersonationStatus::class,
            // ResolveCurrentOrganisation::class,
        ]);

        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->preventRequestForgery(except: [
            'stripe/webhook',
            'c/u/*',
        ]);

        $middleware->alias([
            'platform_admin' => PlatformAdmin::class,
            'not.impersonating' => NotImpersonating::class,
            'organisation.route' => SetTenantFromRouteOrganisation::class,
            'public.organisation' => ResolvePublicOrganisation::class,

        ]);

        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCurrentOrganisation::class,
        );

        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: NeedsTenant::class,
        );

        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetTenantFromRouteOrganisation::class,
        );

        $middleware->group('tenant', [
            ResolveCurrentOrganisation::class,
            NeedsTenant::class,
            // EnsureValidTenantSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if (
                $request->is('stripe/webhook')
                || $request->is('api/*')
                || $request->routeIs('help.feedback')
            ) {
                return $response;
            }

            $status = $response->getStatusCode();

            $renderableStatuses = [
                400, 401, 402, 403, 404, 405, 406, 407, 408,
                409, 410, 429, 500, 501, 502, 503, 504, 505, 508,
            ];

            if (in_array($status, $renderableStatuses, true)) {
                return Inertia::render('Errors/Error', [
                    'status' => $status,
                ])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });

        $exceptions->render(function (NoCurrentTenant $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'No organisation is currently selected.',
                ], 409);
            }

            return redirect()->route('organisations.select');
        });
    })->create();
