<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

#[Group(name: 'Autenticación', description: 'Inicio y cierre de sesión, y consulta del usuario autenticado.', weight: 1)]
class AuthController extends Controller
{
    #[Endpoint(
        title: 'Iniciar sesión',
        description: 'Valida las credenciales y devuelve un token Bearer junto con los datos del usuario. El token se envía en la cabecera Authorization. Este endpoint no requiere autenticación previa y tiene un límite de 5 intentos por minuto.',
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales proporcionadas no son correctas.'],
            ]);
        }

        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));
        $token = $user->createToken($request->device_name, ['*'], $expiresAt);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toISOString(),
                'user' => new UserResource($user),
            ],
        ]);
    }

    #[Endpoint(
        title: 'Cerrar sesión',
        description: 'Revoca el token Bearer usado en la petición actual. Los demás tokens del usuario permanecen activos.',
    )]
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    #[Endpoint(
        title: 'Obtener usuario autenticado',
        description: 'Devuelve el identificador, nombre, correo, rol, plan y fecha de creación del usuario asociado al token.',
    )]
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
