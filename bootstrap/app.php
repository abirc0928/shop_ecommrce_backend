<?php

use App\Helpers\ApiResponseHelper;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

    })->create();