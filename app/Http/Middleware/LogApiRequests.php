<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Sentry\State\Scope;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LogApiRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->log($request, $this->statusFromException($exception), $startedAt);

            throw $exception;
        }

        $this->log($request, $response->getStatusCode(), $startedAt);

        return $response;
    }

    private function log(Request $request, int $status, int|float|false $startedAt): void
    {
        $client = $this->clientFrom($request);

        try {
            $context = [
                'method' => $request->getMethod(),
                'path' => $request->getPathInfo(),
                'status' => $status,
                'duration_ms' => is_numeric($startedAt)
                    ? round((hrtime(true) - $startedAt) / 1_000_000, 2)
                    : 0.0,
                'user_id' => $request->user()?->getAuthIdentifier(),
                'route' => $request->route()?->getName(),
                'client' => $client,
            ];

            if ($status >= 500) {
                Log::error('API request', $context);
            } elseif ($status >= 400) {
                Log::warning('API request', $context);
            } else {
                Log::info('API request', $context);
            }
        } catch (Throwable) {
            // El registro nunca debe interrumpir ni alterar la respuesta.
        }

        if ($client !== null) {
            try {
                \Sentry\configureScope(function (Scope $scope) use ($client): void {
                    $scope->setTag('cliente', $client);
                });
            } catch (Throwable) {
                // El etiquetado de Sentry nunca debe interrumpir ni alterar la respuesta.
            }
        }
    }

    private function clientFrom(Request $request): ?string
    {
        $client = $request->header('X-Cliente');

        if (! is_string($client) || preg_match('/^[a-z0-9_-]{1,20}$/', $client) !== 1) {
            return null;
        }

        return $client;
    }

    private function statusFromException(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof ValidationException => $exception->status,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException => 403,
            $exception instanceof ModelNotFoundException => 404,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
    }
}
