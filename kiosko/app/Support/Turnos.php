<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Turnos de la plantilla (columna "Turno"): qué días trabaja cada uno y su horario.
 * La definición vive en config('kiosko.turnos').
 */
class Turnos
{
    private const PALABRAS = [
        'primer' => '1', 'segundo' => '2', 'tercer' => '3', 'cuarto' => '4', 'quinto' => '5', 'sexto' => '6', 'admin' => '6',
    ];

    /** "1er turno", "Turno 3", "3", "TERCER TURNO", "Administrativo"… → clave de config('kiosko.turnos'), o null si no se reconoce. */
    public static function clave(?string $turno): ?string
    {
        $t = Str::lower(Str::ascii(trim((string) $turno)));
        if ($t === '') {
            return null;
        }
        $turnos = config('kiosko.turnos', []);
        if (preg_match('/\d+/', $t, $m)) {
            $k = (string) (int) $m[0];

            return isset($turnos[$k]) ? $k : null;
        }
        foreach (self::PALABRAS as $palabra => $k) {
            if (str_contains($t, $palabra) && isset($turnos[$k])) {
                return $k;
            }
        }

        return null;
    }

    /**
     * Datos del turno; si no se reconoce, los días de config('kiosko.turno_sin_dato').
     *
     * @return array{clave: ?string, nombre: ?string, horario: ?string, dias: list<int>, dias_texto: string}
     */
    public static function de(?string $turno): array
    {
        $k = self::clave($turno);
        $def = $k !== null ? config("kiosko.turnos.{$k}") : config('kiosko.turno_sin_dato');

        return [
            'clave' => $k,
            'nombre' => $k !== null ? $def['nombre'] : null,
            'horario' => $k !== null ? $def['horario'] : null,
            'dias' => array_map('intval', $def['dias']),
            'dias_texto' => $def['dias_texto'],
        ];
    }
}
