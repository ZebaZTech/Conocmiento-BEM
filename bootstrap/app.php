<?php

use App\Exceptions\ApiColombiaException;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\LogApiRequests;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        $middleware->prependToPriorityList(SubstituteBindings::class, LogApiRequests::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ApiColombiaException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            Log::warning('El servicio de API Colombia no está disponible.', [
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'El servicio de API Colombia no está disponible. Intenta de nuevo más tarde.',
            ], 503);
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], $e->status);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json(['message' => 'No autenticado.'], 401);
            }

            if ($e instanceof AuthorizationException) {
                return response()->json(['message' => 'No tienes permiso para realizar esta acción.'], 403);
            }

            if ($e instanceof ModelNotFoundException) {
                return response()->json(['message' => 'Recurso no encontrado.'], 404);
            }

            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();

                $message = match ($status) {
                    401 => 'No autenticado.',
                    403 => 'No tienes permiso para realizar esta acción.',
                    404 => 'Recurso no encontrado.',
                    429 => 'Demasiadas peticiones. Inténtalo de nuevo en unos segundos.',
                    default => $status >= 500 ? 'Error interno del servidor.' : $e->getMessage(),
                };

                return response()->json(['message' => $message], $status)
                    ->withHeaders($e->getHeaders());
            }

            return response()->json(['message' => 'Error interno del servidor.'], 500);
        });

        $exceptions->stopIgnoring(HttpException::class);

        $exceptions->dontReportWhen(function (Throwable $e) {
            return $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof ValidationException
                || $e instanceof ModelNotFoundException
                || $e instanceof ApiColombiaException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);
        });
    })->create();
