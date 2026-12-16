<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Policies\CategoryPolicy;
use App\Policies\FocusSessionPolicy;
use App\Policies\TaskPolicy;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Example as OpenApiExample;
use Dedoc\Scramble\Support\Generator\MediaType;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response as OpenApiResponse;
use Dedoc\Scramble\Support\Generator\Schema as OpenApiSchema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(FocusSession::class, FocusSessionPolicy::class);

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        // La documentación es pública porque no expone datos sensibles. Para restringirla,
        // cambia este gate por una comprobación de rol, por ejemplo: $user?->is_admin === true.
        Gate::define('viewApiDocs', fn ($user = null) => true);

        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
            $openApi->secure(
                SecurityScheme::http('bearer')
                    ->as('bearerAuth')
                    ->setDescription('Token Bearer obtenido en POST /api/v1/login.'),
            );

            foreach ($openApi->paths as $path) {
                $pathString = '/'.ltrim($path->path, '/');

                foreach ($path->operations as $operation) {
                    $this->configureApiOperation($operation, $pathString);
                }
            }
        });

        Scramble::registerApi('v2', [
            'info' => [
                'title' => 'Focus Work API v2',
                'version' => '2.0.0',
                'description' => "Documentación de la API v2 de Focus Work.\n\n## Autenticación\n\nLa API v2 reutiliza los tokens Bearer emitidos por `POST /api/v1/login`. Envía el token en la cabecera `Authorization` de todas las peticiones autenticadas.\n\n## Paginación\n\nEl listado de tareas devuelve `items` y `pagination` con `current_page`, `per_page`, `total`, `has_more` y `next_page`.\n\n## Errores\n\nLos errores usan JSON con el campo `message`. Los códigos habituales son 401, 403, 404, 422 y 429.",
            ],
            'ui' => [
                'title' => 'Focus Work API v2',
            ],
        ])
            ->expose(ui: 'docs/api/v2', document: 'docs/api/v2.json')
            ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/v2'))
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                foreach ($openApi->paths as $path) {
                    $pathString = '/'.ltrim($path->path, '/');

                    foreach ($path->operations as $operation) {
                        $this->configureV2Operation($operation, $pathString);
                    }
                }
            });
    }

    private function configureApiOperation(Operation $operation, string $path): void
    {
        $method = strtolower($operation->method);

        $operation->security = $path === '/v1/login'
            ? []
            : [new SecurityRequirement('bearerAuth')];

        $errorStatuses = $this->errorStatusesFor($path, $method);

        if ($path !== '/v1/login') {
            $errorStatuses[] = 401;
        }

        $errorStatuses[] = 429;

        foreach (array_unique($errorStatuses) as $status) {
            $this->addErrorResponse($operation, $status);
        }

        if ($path === '/v1/login' && $method === 'post') {
            $this->addRequestExample($operation, 'login', 'Credenciales válidas', [
                'email' => 'demo@example.com',
                'password' => 'password',
                'device_name' => 'postman',
            ]);

            $this->addResponseExample($operation, 200, 'login', 'Inicio de sesión exitoso', [
                'data' => [
                    'token' => '1|token-de-ejemplo',
                    'token_type' => 'Bearer',
                    'expires_at' => '2026-01-01T00:00:00.000000Z',
                    'user' => [
                        'id' => 1,
                        'name' => 'Usuario Demo',
                        'email' => 'demo@example.com',
                        'role' => 'usuario',
                        'plan' => 'Gratis',
                        'created_at' => '2025-01-01T00:00:00.000000Z',
                    ],
                ],
            ]);
        }

        if ($path === '/v1/tareas' && $method === 'post') {
            $this->addRequestExample($operation, 'crear-tarea', 'Nueva tarea', [
                'title' => 'Estudiar Laravel',
                'category_id' => 1,
                'notes' => 'Repasar controladores y recursos',
                'status' => 'pendiente',
                'estimated_cycles' => 4,
            ]);

            $this->addResponseExample($operation, 201, 'crear-tarea', 'Tarea creada', [
                'data' => [
                    'id' => 10,
                    'title' => 'Estudiar Laravel',
                    'notes' => 'Repasar controladores y recursos',
                    'status' => 'pendiente',
                    'estimated_cycles' => 4,
                    'completed_cycles' => 0,
                    'category' => [
                        'id' => 1,
                        'name' => 'Estudio',
                        'color' => '#2563eb',
                        'tasks_count' => 1,
                    ],
                    'created_at' => '2026-01-01T00:00:00.000000Z',
                    'updated_at' => '2026-01-01T00:00:00.000000Z',
                ],
            ]);
        }

        if ($path === '/v1/sesiones-enfoque' && $method === 'post') {
            $this->addRequestExample($operation, 'crear-sesion', 'Sesión completada', [
                'task_id' => 10,
                'minutes' => 25,
                'completed' => true,
            ]);

            $this->addResponseExample($operation, 201, 'crear-sesion', 'Sesión registrada', [
                'data' => [
                    'id' => 20,
                    'minutes' => 25,
                    'completed' => true,
                    'started_at' => '2026-01-01T00:00:00.000000Z',
                    'task' => [
                        'id' => 10,
                        'title' => 'Estudiar Laravel',
                    ],
                ],
            ]);
        }
    }

    private function configureV2Operation(Operation $operation, string $path): void
    {
        $method = strtolower($operation->method);

        $statuses = match (true) {
            $path === '/v2/tareas' && $method === 'get' => [422],
            $path === '/v2/tareas/{task}' && $method === 'get' => [403, 404],
            $path === '/v2/reportes/tareas.xlsx' && $method === 'get' => [422],
            $path === '/v2/reportes/tareas.pdf' && $method === 'get' => [422],
            default => [],
        };

        foreach ($statuses as $status) {
            $this->addErrorResponse($operation, $status);
        }
    }

    private function errorStatusesFor(string $path, string $method): array
    {
        return match (true) {
            $path === '/v1/login' => [422, 429],
            $path === '/v1/categorias' && $method === 'post' => [403, 422],
            $path === '/v1/categorias/{category}' && in_array($method, ['put', 'patch'], true) => [403, 404, 422],
            $path === '/v1/categorias/{category}' && $method === 'delete' => [403, 404],
            $path === '/v1/tareas' && $method === 'get' => [422],
            $path === '/v1/tareas' && $method === 'post' => [422],
            $path === '/v1/tareas/{task}' && $method === 'get' => [403, 404],
            $path === '/v1/tareas/{task}' && in_array($method, ['put', 'patch'], true) => [403, 404, 422],
            $path === '/v1/tareas/{task}' && $method === 'delete' => [403, 404],
            $path === '/v1/tareas/{task}/completar' => [403, 404],
            $path === '/v1/sesiones-enfoque' && $method === 'get' => [422],
            $path === '/v1/sesiones-enfoque' && $method === 'post' => [403, 422],
            $path === '/v1/sesiones-enfoque/{focusSession}' && $method === 'get' => [403, 404],
            $path === '/v1/sesiones-enfoque/{focusSession}' && in_array($method, ['put', 'patch'], true) => [403, 404, 422],
            $path === '/v1/sesiones-enfoque/{focusSession}' && $method === 'delete' => [403, 404],
            $path === '/v1/colombia/departamentos' => [422, 503],
            $path === '/v1/colombia/departamentos/{id}' => [404, 503],
            $path === '/v1/colombia/departamentos/{id}/ciudades' => [404, 422, 503],
            default => [],
        };
    }

    private function addErrorResponse(Operation $operation, int $status): void
    {
        $schema = $status === 422 ? $this->validationErrorSchema() : $this->messageErrorSchema();

        $operation->responses = array_values(array_filter(
            $operation->responses ?? [],
            fn ($response) => ! ($response instanceof OpenApiResponse && $response->code === $status),
        ));

        $operation->addResponse(
            OpenApiResponse::make($status)
                ->setDescription($this->errorDescription($status))
                ->setContent('application/json', $schema),
        );
    }

    private function messageErrorSchema(): OpenApiSchema
    {
        return OpenApiSchema::fromType(
            (new ObjectType)
                ->addProperty('message', new StringType)
                ->setRequired(['message']),
        );
    }

    private function validationErrorSchema(): OpenApiSchema
    {
        $errors = (new ObjectType)->additionalProperties((new ArrayType)->setItems(new StringType));

        return OpenApiSchema::fromType(
            (new ObjectType)
                ->addProperty('message', new StringType)
                ->addProperty('errors', $errors)
                ->setRequired(['message', 'errors']),
        );
    }

    private function errorDescription(int $status): string
    {
        return match ($status) {
            401 => 'No autenticado. Envía un token Bearer válido.',
            403 => 'No tienes permiso para realizar esta acción.',
            404 => 'Recurso no encontrado.',
            422 => 'Los datos enviados no son válidos.',
            429 => 'Demasiadas peticiones. Inténtalo de nuevo en unos segundos.',
            503 => 'El servicio de API Colombia no está disponible. Intenta de nuevo más tarde.',
            default => 'Error.',
        };
    }

    private function addRequestExample(Operation $operation, string $name, string $summary, array $value): void
    {
        if (! $operation->requestBodyObject) {
            return;
        }

        $mediaType = $operation->requestBodyObject->getContent('application/json');

        if (! $mediaType instanceof MediaType) {
            return;
        }

        $examples = $mediaType->examples;
        $examples[$name] = new OpenApiExample(value: $value, summary: $summary);
        $mediaType->setExamples($examples);

        $operation->requestBodyObject->content['application/json'] = $mediaType;
    }

    private function addResponseExample(Operation $operation, int $status, string $name, string $summary, array $value): void
    {
        foreach ($operation->responses ?? [] as $response) {
            if (! $response instanceof OpenApiResponse || $response->code !== $status) {
                continue;
            }

            $mediaType = $response->getMediaType('application/json');

            if (! $mediaType instanceof MediaType) {
                return;
            }

            $examples = $mediaType->examples;
            $examples[$name] = new OpenApiExample(value: $value, summary: $summary);
            $mediaType->setExamples($examples);

            $response->content['application/json'] = $mediaType;

            return;
        }
    }
}
