<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404, 419, 500, 503], true)) {
                return $response;
            }

            // Em desenvolvimento local, preserva a página de debug para erros 500.
            if ($status === 500 && app()->environment('local') && config('app.debug')) {
                return $response;
            }

            // Requisições JSON/API mantêm o tratamento padrão do Laravel.
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return $response;
            }

            $appearance = $request->cookie('appearance');

            if (! in_array($appearance, ['light', 'dark', 'system'], true)) {
                $appearance = 'dark';
            }

            View::share('appearance', $appearance);

            $errorResponse = Inertia::render('error', [
                'status' => $status,
                'appearance' => $appearance,
            ])
                ->toResponse($request)
                ->setStatusCode($status);

            foreach ([
                'Retry-After',
                'Allow',
                'Vary',
                'Cache-Control',
                'Content-Language',
                'X-Frame-Options',
                'Content-Security-Policy',
                'X-Content-Type-Options',
                'Referrer-Policy',
                'Permissions-Policy',
            ] as $header) {
                if ($response->headers->has($header)) {
                    $errorResponse->headers->set(
                        $header,
                        $response->headers->get($header),
                    );
                }
            }

            return $errorResponse;
        });
    })->create();
