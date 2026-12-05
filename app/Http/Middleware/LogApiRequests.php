<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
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
