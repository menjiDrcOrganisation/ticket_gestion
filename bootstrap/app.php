<?php

use App\Exceptions\PurchaseException;
use App\Http\Middleware\AuditTrail;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SuperAdminLectureSeule;
use App\Support\TypeFichier;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'audit' => AuditTrail::class,
        ]);
        $middleware->web(append: [EnsurePasswordIsChanged::class, SuperAdminLectureSeule::class]);
        // Limitation de débit sur toutes les routes api/* (limiteur « api », config/ratelimit.php)
        $middleware->throttleApi();
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeRoute() ?? '/');
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (PurchaseException $e) {
            return response()->json([
                'status' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->status);
        });
        // Requête plus lourde que post_max_size : PHP vide le formulaire avant toute validation.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $message = 'Le fichier envoyé est trop volumineux. Taille maximale : '.TypeFichier::get('affiche')->tailleLisible().'.';

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['success' => false, 'message' => $message], 413)
                : response()->view('errors.413', ['message' => $message], 413);
        });
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
