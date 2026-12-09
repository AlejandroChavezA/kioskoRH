<?php

namespace App\Support;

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
        'alta' => ['Carta para alta', 'para su trámite de alta', 'laboral'],
        'vac-guarderia' => ['Carta para vacaciones de guardería', 'para presentarla en la guardería', 'guarderia'],
        'visa' => ['Carta para VISA', 'para su trámite de VISA', 'salario'],
        'salario' => ['Carta con salario', 'para los fines que le convengan', 'salario'],
    ];

    public static function existe(string $tramite): bool
    {
        return isset(self::TRAMITES[$tramite]);
    }

    public static function nombre(string $tramite): string
    {
        return self::TRAMITES[$tramite][0] ?? $tramite;
    }

    public static function para(string $tramite): string
    {
        return self::TRAMITES[$tramite][1] ?? $tramite;
    }

    public static function constancia(string $tramite): string
    {
        return self::TRAMITES[$tramite][2] ?? 'laboral';
    }
}
