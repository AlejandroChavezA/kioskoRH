<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\User;
use App\Support\Panel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Usuarios del panel. Solo el super admin los administra. */
class UsuarioController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'usuarios' => User::orderBy('name')->get()->map(fn (User $u) => $this->json($u)),
            'secciones' => Panel::SECCIONES,
            'roles' => Panel::ROLES,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request);
        $u = User::create([
            'name' => $datos['nombre'],
            'usuario' => $datos['usuario'],
            'password' => $datos['password'],
            'rol' => $datos['rol'],
            'secciones' => $datos['rol'] === Panel::ADMIN_RH ? Panel::limpiarSecciones($datos['secciones'] ?? []) : null,
            'activo' => true,
        ]);
        Bitacora::registrar('config', 'Dio de alta un usuario del panel', "{$u->name} ({$u->usuario}), ".Panel::ROLES[$u->rol], null, $request->user()->id);

        return response()->json($this->json($u), 201);
    }

    public function update(Request $request, User $usuario): JsonResponse
    {
        $datos = $this->validar($request, $usuario);
        $yo = $request->user();

        // nadie se quita a sí mismo el acceso ni el rol de super admin (para no quedarse sin administrador)
        if ($usuario->is($yo) && ((isset($datos['activo']) && ! $datos['activo']) || (isset($datos['rol']) && $datos['rol'] !== Panel::SUPER_ADMIN))) {
            return response()->json(['message' => 'No puedes quitarte tu propio acceso ni tu rol de super admin.'], 422);
        }

        $cambios = [];
        if (isset($datos['nombre'])) {
            $usuario->name = $datos['nombre'];
        }
        if (isset($datos['usuario'])) {
            $usuario->usuario = $datos['usuario'];
        }
        if (isset($datos['rol']) && $datos['rol'] !== $usuario->rol) {
            $usuario->rol = $datos['rol'];
            $cambios[] = 'rol: '.Panel::ROLES[$datos['rol']];
        }
        if (array_key_exists('secciones', $datos)) {
            $usuario->secciones = Panel::limpiarSecciones($datos['secciones']);
            $cambios[] = 'secciones: '.(implode(', ', array_map(fn ($s) => Panel::SECCIONES[$s], $usuario->secciones)) ?: 'ninguna');
        }
        if ($usuario->rol === Panel::SUPER_ADMIN) {
            $usuario->secciones = null;
        }
        if (isset($datos['activo']) && $datos['activo'] !== $usuario->activo) {
            $usuario->activo = $datos['activo'];
            $cambios[] = $datos['activo'] ? 'dio acceso' : 'quitó acceso';
        }
        if (! empty($datos['password'])) {
            $usuario->password = $datos['password'];
            $cambios[] = 'cambió la contraseña';
        }
        $usuario->save();

        if ($cambios) {
            Bitacora::registrar('config', 'Cambió un usuario del panel', "{$usuario->name}: ".implode('; ', $cambios), null, $yo->id);
        }

        return response()->json($this->json($usuario));
    }

    private function validar(Request $request, ?User $u = null): array
    {
        $nuevo = $u === null;

        return $request->validate([
            'nombre' => [$nuevo ? 'required' : 'sometimes', 'string', 'max:120'],
            'usuario' => [$nuevo ? 'required' : 'sometimes', 'string', 'max:60', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique('users', 'usuario')->ignore($u?->id)],
            'password' => [$nuevo ? 'required' : 'nullable', 'string', 'min:8'],
            'rol' => [$nuevo ? 'required' : 'sometimes', Rule::in(array_keys(Panel::ROLES))],
            'secciones' => ['sometimes', 'array'],
            'secciones.*' => ['string'],
            'activo' => ['sometimes', 'boolean'],
        ], [
            'nombre.required' => 'Escribe el nombre.',
            'usuario.required' => 'Escribe el usuario.',
            'usuario.regex' => 'El usuario solo puede tener letras, números, punto, guion y guion bajo.',
            'usuario.unique' => 'Ese usuario ya existe.',
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);
    }

    private function json(User $u): array
    {
        return $u->paraPanel() + [
            'activo' => $u->activo,
            'ultimo_acceso' => $u->ultimo_acceso?->toIso8601String(),
        ];
    }
}
