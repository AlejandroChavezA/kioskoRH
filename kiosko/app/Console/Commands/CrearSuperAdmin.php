<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Panel;
use Illuminate\Console\Command;

/** Crea (o restablece) la cuenta de super admin del panel. Se corre en la terminal del servidor. */
class CrearSuperAdmin extends Command
{
    protected $signature = 'panel:super-admin';

    protected $description = 'Crea la cuenta de super admin del panel (pide nombre, usuario y contraseña)';

    public function handle(): int
    {
        $nombre = $this->ask('Nombre completo');
        $usuario = $this->ask('Usuario para entrar al panel');
        if (! preg_match('/^[a-zA-Z0-9._-]+$/', (string) $usuario)) {
            $this->error('El usuario solo puede tener letras, números, punto, guion y guion bajo.');

            return self::FAILURE;
        }
        $password = $this->secret('Contraseña (mínimo 8 caracteres, no se muestra al escribir)');
        if (strlen((string) $password) < 8 || $password !== $this->secret('Escríbela otra vez')) {
            $this->error('La contraseña es muy corta o no coincide.');

            return self::FAILURE;
        }

        User::updateOrCreate(['usuario' => $usuario], [
            'name' => $nombre, 'password' => $password, 'rol' => Panel::SUPER_ADMIN, 'secciones' => null, 'activo' => true,
        ]);
        $this->info("Listo. Entra al panel en /admin con el usuario \"{$usuario}\".");

        return self::SUCCESS;
    }
}
