<?php

use App\Helpers\ApiResponseHelper;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Auth\Access\AuthorizationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => \App\Http\Middleware\CheckAdminRole::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // Validation Error - 422
        $exceptions->render(function (ValidationException $e) {
            return ApiResponseHelper::error(
                'Validation failed',
                $e->errors(),
                422
            );
        });

        // Resource Not Found - 404
        $exceptions->render(function (NotFoundHttpException $e) {
            return ApiResponseHelper::error(
                'Requested resource not found',
                null,
                404
            );
        });

        $exceptions->render(function (AuthenticationException $e) {
            return ApiResponseHelper::error(
                'Unauthenticated. Please login as customer',
                null,
                401
            );
        });

        // Authorization Error - 403
        $exceptions->render(function (AccessDeniedHttpException|AuthorizationException $e) {
            return ApiResponseHelper::error(
                'You are not authorized to perform this action. Please login as customer',
                null,
                403
            );
        });

    })->create();