<?php

namespace App\Support;

use App\Models\Empleado;
use Carbon\CarbonInterface;

/**
 * Cartas del kiosco. El empleado elige el trámite ("Carta para la VISA") y cada trámite cae en una
 * de las tres constancias del cliente. La lista de botones del kiosco (CARTAS en kiosko.js) usa las mismas claves.
 */
class Cartas
{
    public const CONSTANCIAS = [
        'laboral' => 'Constancia laboral',
        'guarderia' => 'Constancia de vacaciones para guardería',
        'salario' => 'Constancia con salario',
    ];

    /** clave => [como lo lee el empleado, cierre del texto de la carta ("…a solicitud del interesado, para…"), constancia] */
    public const TRAMITES = [
        'fonacot' => ['Carta para Fonacot', 'para su trámite ante Fonacot', 'laboral'],
        'infonavit' => ['Carta para Infonavit', 'para su trámite ante Infonavit', 'laboral'],
        'guarderia' => ['Carta para guardería', 'para su trámite ante la guardería', 'laboral'],
        'imss' => ['Carta para IMSS', 'para su trámite ante el IMSS', 'laboral'],
        'escuela' => ['Carta para escuela', 'para su trámite ante la escuela', 'laboral'],
        'viaje' => ['Carta para permiso de viaje', 'para su trámite de permiso de viaje', 'laboral'],
        'vac-guarderia' => ['Carta para vacaciones de guardería', 'para presentarla en la guardería', 'guarderia'],
        'visa' => ['Carta para VISA', 'para su trámite de VISA', 'salario'],
        'salario' => ['Carta con salario', 'para los fines que le convengan', 'salario'],
    ];

    /** A quién va dirigida cada carta (usuario, dic. 2026). Mismos nombres en CARTAS de kiosko.js. Las que no están: "A quien corresponda" */
    public const DESTINOS = [
        'fonacot' => 'Instituto Fonacot',
        'infonavit' => 'Infonavit',
        'imss' => 'Instituto Mexicano del Seguro Social',
        'visa' => 'Consulado General de los Estados Unidos de América en Ciudad Juárez',
    ];

    /** El empleado escribe en el kiosco el nombre de la guardería o de la escuela (si lo deja vacío: "A quien corresponda") */
    public const ESCRIBE_DESTINO = ['guarderia', 'vac-guarderia', 'escuela'];

    public const SIN_DESTINO = 'A quien corresponda';

    /** Trámites que ya no se ofrecen en el kiosco (la carta para alta, quitada en dic. 2026). Las solicitudes viejas se siguen viendo e imprimiendo con su nombre. */
    private const RETIRADOS = [
        'alta' => ['Carta para alta', 'para su trámite de alta', 'laboral'],
    ];

    /** Cómo se escribe el turno en la carta ("HORARIO DE TRABAJO: PRIMER TURNO"), por clave de App\Support\Turnos */
    public const TURNO_EN_CARTA = ['1' => 'Primer turno', '2' => 'Segundo turno', '3' => 'Tercer turno', '4' => 'Cuarto turno', '5' => 'Quinto turno', '6' => 'Administrativo'];

    private const DIAS = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

    private const MESES_CORTOS = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];

    /**
     * Los datos de la constancia del cliente ("Constancia Normal"), en grupos como van en la hoja.
     * Un valor null sale como línea en blanco para que RH lo escriba a mano.
     *
     * @return list<list<array{0: string, 1: ?string}>>
     */
    public static function datos(Empleado $e): array
    {
        $turno = Turnos::de($e->turno);
        $descanso = array_values(array_diff(array_keys(self::DIAS), $turno['dias']));
        $mayus = fn (?string $v) => filled($v) ? mb_strtoupper(trim($v)) : null;

        return [
            [['Nombre', $mayus($e->nombre)]],
            [
                ['Posición', $mayus($e->puesto)],
                ['Fecha de antigüedad', $e->fecha_ingreso ? $e->fecha_ingreso->format('d').'-'.self::MESES_CORTOS[$e->fecha_ingreso->month - 1].'-'.$e->fecha_ingreso->format('Y') : null],
                ['No. IMSS', $e->nss ?: null],
                ['RFC', $mayus($e->rfc)],
            ],
            [['Horario de trabajo', $turno['clave'] !== null ? $mayus(self::TURNO_EN_CARTA[$turno['clave']] ?? $turno['nombre']) : null]],
            [['Descanso', $turno['clave'] !== null && $descanso ? $mayus(self::lista(array_map(fn ($d) => self::DIAS[$d], $descanso))) : null]],
        ];
    }

    /**
     * Los datos de la empresa que van arriba a la derecha de la carta (los traía la "Constancia Normal" en su franja
     * naranja; el membrete nuevo no). Vacío si no se configuraron.
     *
     * @return list<string>
     */
    public static function remitente(): array
    {
        $c = config('kiosko.cartas');
        $registros = array_filter([
            filled($c['registro_imss'] ?? null) ? 'Reg. IMSS '.$c['registro_imss'] : null,
            filled($c['infonavit'] ?? null) ? 'No. Exp. INFONAVIT '.$c['infonavit'] : null,
        ]);
        $lineas = array_values(array_filter([
            $c['domicilio'] ?? null,
            $registros ? implode(' · ', $registros) : null,
            filled($c['rfc'] ?? null) ? 'RFC '.$c['rfc'] : null,
        ], 'filled'));

        return $lineas ? [mb_strtoupper((string) $c['empresa']), ...$lineas] : [];
    }

    /** "Chihuahua, Chih., 14 de Diciembre del 2026", como en la constancia del cliente */
    public static function fecha(CarbonInterface $d): string
    {
        return config('kiosko.cartas.ciudad').', '.$d->day.' de '.mb_convert_case($d->locale('es')->translatedFormat('F'), MB_CASE_TITLE).' del '.$d->year;
    }

    /** ["sábado", "domingo"] → "sábado y domingo" */
    private static function lista(array $cosas): string
    {
        $ultimo = array_pop($cosas);

        return $cosas ? implode(', ', $cosas).' y '.$ultimo : (string) $ultimo;
    }

    public static function existe(string $tramite): bool
    {
        return isset(self::TRAMITES[$tramite]);
    }

    public static function nombre(string $tramite): string
    {
        return (self::TRAMITES[$tramite] ?? self::RETIRADOS[$tramite] ?? null)[0] ?? $tramite;
    }

    public static function para(string $tramite): string
    {
        return (self::TRAMITES[$tramite] ?? self::RETIRADOS[$tramite] ?? null)[1] ?? $tramite;
    }

    /** Lo que escribió el empleado o corrigió RH; si no hay, la institución del trámite */
    public static function destino(string $tramite, ?string $dirigida): string
    {
        return filled($dirigida) ? $dirigida : (self::DESTINOS[$tramite] ?? self::SIN_DESTINO);
    }

    public static function constancia(string $tramite): string
    {
        return (self::TRAMITES[$tramite] ?? self::RETIRADOS[$tramite] ?? null)[2] ?? 'laboral';
    }
}
