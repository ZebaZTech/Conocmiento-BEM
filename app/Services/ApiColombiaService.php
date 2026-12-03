<?php

namespace App\Services;

use App\Exceptions\ApiColombiaException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class ApiColombiaService
{
    public function departamentos(): array
    {
        return Cache::remember(
            'api_colombia.departamentos',
            $this->cacheTtl(),
            fn (): array => $this->get('Department'),
        );
    }

    public function departamento(int $id): array
    {
        return Cache::remember(
            "api_colombia.departamento.{$id}",
            $this->cacheTtl(),
            fn (): array => $this->get("Department/{$id}"),
        );
    }

    public function ciudades(int $departmentId): array
    {
        return Cache::remember(
            "api_colombia.departamento.{$departmentId}.ciudades",
            $this->cacheTtl(),
            fn (): array => $this->get("Department/{$departmentId}/cities"),
        );
    }

    private function get(string $path): array
    {
        try {
            $response = $this->client()->get($path);
        } catch (ConnectionException $e) {
            throw new ApiColombiaException('No fue posible conectar con API Colombia.', 0, $e);
        } catch (Throwable $e) {
            throw new ApiColombiaException('API Colombia devolvió una respuesta no válida.', 0, $e);
        }

        $this->ensureResponseIsValid($response, $path);

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    private function ensureResponseIsValid(Response $response, string $path): void
    {
        if ($response->notFound()) {
            throw (new ModelNotFoundException)->setModel(static::class, [$path]);
        }

        if ($response->failed()) {
            throw new ApiColombiaException('API Colombia devolvió el estado HTTP '.$response->status().'.');
        }
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('services.api_colombia.base_url'))
            ->timeout((int) config('services.api_colombia.timeout'))
            ->retry(2, 200, throw: false);
    }

    private function cacheTtl(): int
    {
        return (int) config('services.api_colombia.cache_ttl');
    }
}
