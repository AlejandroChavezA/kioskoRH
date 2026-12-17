<?php

namespace App\Support;

/** Secciones del panel de administración y quién las puede ver. */
class Panel
{
    public const SUPER_ADMIN = 'super_admin';

    public const ADMIN_RH = 'admin_rh';

    public const ROLES = [self::SUPER_ADMIN => 'Super admin', self::ADMIN_RH => 'Admin RH'];

    /** Secciones que el super admin puede darle a un Admin RH (Inicio siempre está). */
    public const SECCIONES = [
        'vacaciones' => 'Vacaciones',
        'reportes' => 'Reportes',
        'cartas' => 'Cartas por imprimir',
        'datos' => 'Datos personales',
        'gafetes' => 'Gafetes y accesos',
        'comunicados' => 'Comunicados',
        'votos' => 'Votaciones',
        'evaluaciones' => 'Evaluaciones de desempeño',
        'empleados' => 'Empleados',
        'integraciones' => 'Importar datos',
        'bitacora' => 'Bitácora',
        'caseta' => 'Perfil caseta',
    ];

    /** Solo el super admin. */
    public const SOLO_SUPER = ['usuarios', 'equipos', 'campos', 'parametros', 'caseta'];

    /** @return list<string> */
    public static function limpiarSecciones(?array $secciones): array
    {
        return array_values(array_intersect(array_keys(self::SECCIONES), $secciones ?? []));
    }
}
