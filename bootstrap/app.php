<?php

require_once __DIR__.'/temp-dir.php';

ensure_application_storage_directories(dirname(__DIR__));
configure_phpword_temp_dir(dirname(__DIR__));

use App\Http\Middleware\AbortCrmOnPlatformHost;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureCanManageSalesScripts;
use App\Http\Middleware\EnsureCompanyPlanningAccess;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureLegacyAaIntegrationsEnabled;
use App\Http\Middleware\EnsureOnboardingComplete;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureSettingsVisibilityAccess;
use App\Http\Middleware\EnsureTenantWritable;
use App\Http\Middleware\EnsureVisibilityAnyAreaAccess;
use App\Http\Middleware\EnsureVisibilityAreaAccess;
use App\Http\Middleware\ForceLabHttpSessionCookies;
use App\Http\Middleware\ForcePlatformRootUrl;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\ReconnectOnPreparedStatementError;
use App\Http\Middleware\RejectExternalFromInternalRoutes;
use App\Http\Middleware\SetTenantFromAuthenticatedUser;
use App\Http\Middleware\VerifyAstralEpdWebhookSignature;
use App\Http\Middleware\VerifyOneCFreshToken;
use App\Support\PlatformHost;
use App\Support\UserFacingDatabaseMessageResolver;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/platform.php',
            __DIR__.'/../routes/web.php',
        ],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        // Set guests + users together: redirectUsersTo() alone re-enters redirectTo(guests: null)
        // and overwrites Authenticate::$redirectTo with fn () => null → 401 instead of /login.
        $middleware->redirectTo(
            guests: function (Request $request): string {
                if (PlatformHost::matchesRequest($request)) {
                    return PlatformHost::url('/login');
                }

                return $request->is('mobile/*') ? '/mobile/login' : '/login';
            },
            users: function (Request $request): string {
                // Guest middleware defaults to route('dashboard') (CRM). On the platform host
                // that path is aborted by AbortCrmOnPlatformHost → 404 after login / when already authed.
                if (PlatformHost::matchesRequest($request)) {
                    return route('platform.dashboard');
                }

                return route('dashboard');
            },
        );

        $middleware->alias([
            'visibility.area' => EnsureVisibilityAreaAccess::class,
            'visibility.area.any' => EnsureVisibilityAnyAreaAccess::class,
            'company.planning' => EnsureCompanyPlanningAccess::class,
            'visibility.settings' => EnsureSettingsVisibilityAccess::class,
            'can.manage.sales.scripts' => EnsureCanManageSalesScripts::class,
            'verify.astral.epd.signature' => VerifyAstralEpdWebhookSignature::class,
            'verify.onec.token' => VerifyOneCFreshToken::class,
            'legacy.aa.integrations' => EnsureLegacyAaIntegrationsEnabled::class,
            'feature' => EnsureFeatureEnabled::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);

        $middleware->web(prepend: [
            ForceLabHttpSessionCookies::class,
            IdentifyTenant::class,
            ForcePlatformRootUrl::class,
        ]);

        $middleware->web(append: [
            AbortCrmOnPlatformHost::class,
            SetTenantFromAuthenticatedUser::class,
            EnsureTenantWritable::class,
            EnsureOnboardingComplete::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddSecurityHeaders::class,
        ]);

        $middleware->api(prepend: [
            IdentifyTenant::class,
        ]);

        $middleware->api(append: [
            SetTenantFromAuthenticatedUser::class,
            EnsureTenantWritable::class,
            AddSecurityHeaders::class,
        ]);

        $middleware->priority([
            ForceLabHttpSessionCookies::class,
            IdentifyTenant::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            SetTenantFromAuthenticatedUser::class,
            EnsureTenantWritable::class,
            EnsureOnboardingComplete::class,
            HandleInertiaRequests::class,
        ]);

        // Добавляем глобальный middleware для обработки ошибки 1615 Prepared statement
        $middleware->appendToGroup('web', ReconnectOnPreparedStatementError::class);
        $middleware->appendToGroup('web', RejectExternalFromInternalRoutes::class);
        $middleware->appendToGroup('api', ReconnectOnPreparedStatementError::class);
        $middleware->validateCsrfTokens(except: [
            'integrations/astral/epd/webhook',
            'integrations/1c-fresh/etrn-status',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->renderable(function (PostTooLargeException $e, Request $request): ?Response {
            $message = 'Размер отправленных данных слишком большой для текущих настроек PHP (post_max_size / upload_max_filesize). '
                .'Увеличьте их в php.ini для вашего сайта (например upload_max_filesize=128M и post_max_size=128M; post_max_size должен быть не меньше upload_max_filesize). '
                .'В OSPanel: настройки модуля PHP → php.ini. После изменения перезапустите веб-сервер.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            if ($request->header('X-Inertia')) {
                $fallback = $request->fullUrl() !== '' ? $request->fullUrl() : url('/');

                return redirect()->back(fallback: $fallback)->with('flash', [
                    'type' => 'error',
                    'message' => $message,
                ]);
            }

            return response($message, 413)->header('Content-Type', 'text/plain; charset=UTF-8');
        });

        $exceptions->renderable(function (Throwable $e, Request $request): ?Response {
            if ($request->is('up')) {
                return null;
            }

            $message = app(UserFacingDatabaseMessageResolver::class)->resolve($e);

            if ($message === null) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            // GET + DB error: never redirect — back()/fallback to same URL causes ERR_TOO_MANY_REDIRECTS.
            if ($request->isMethodSafe()) {
                $hint = app()->environment('local')
                    ? ' Lab: pwsh -File scripts/repair-lab-after-pull.ps1 -Full'
                    : '';

                return response($message.$hint, 503)
                    ->header('Content-Type', 'text/plain; charset=UTF-8');
            }

            $flash = [
                'type' => 'error',
                'message' => $message,
            ];

            $fallback = $request->fullUrl() !== '' ? $request->fullUrl() : url('/');

            return redirect()->back(fallback: $fallback)->with('flash', $flash);
        });
    })->create();
