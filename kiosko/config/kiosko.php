<?php

return [
    // Intentos fallidos de NSS (al entrar o al firmar) antes de bloquear el acceso de ese empleado
    'intentos' => (int) env('KIOSKO_INTENTOS', 3),

    // Minutos que dura el bloqueo
    'bloqueo_minutos' => (int) env('KIOSKO_BLOQUEO_MINUTOS', 5),

    // Minutos sin actividad antes de cerrar la sesión (el kiosco muestra la cuenta regresiva)
    'sesion_minutos' => (int) env('KIOSKO_SESION_MINUTOS', 2),

    /*
     * Turnos (columna "Turno" de la plantilla). Se reconocen por su número ("1er turno", "Turno 3", "3")
     * o por la palabra ("Tercer turno", "Administrativo"). `dias` son los días que trabaja, en ISO:
     * 1 = lunes … 7 = domingo. En vacaciones solo se descuentan esos días (menos festivos).
     *
     * 3er turno: en el sistema de nómina aparece de martes a sábado porque entra a las 24:00, pero
     * aquí va de lunes a viernes, como lo vive el empleado (decisión del cliente, diciembre 2026).
     * RH ve el turno en cada solicitud para pasarla al sistema.
     */
    'turnos' => [
        '1' => ['nombre' => '1er turno', 'dias' => [1, 2, 3, 4, 5], 'dias_texto' => 'lunes a viernes', 'horario' => '6:00 a 15:00'],
        '2' => ['nombre' => '2do turno', 'dias' => [1, 2, 3, 4, 5], 'dias_texto' => 'lunes a viernes', 'horario' => '15:30 a 24:00'],
        '3' => ['nombre' => '3er turno', 'dias' => [1, 2, 3, 4, 5], 'dias_texto' => 'lunes a viernes', 'horario' => '24:00 a 6:00; el viernes, 24:00 a 12:00'],
        '4' => ['nombre' => '4to turno', 'dias' => [5, 6, 7], 'dias_texto' => 'viernes, sábado y domingo', 'horario' => '18:00 a 6:00'],
        '5' => ['nombre' => '5to turno', 'dias' => [1, 5, 6, 7], 'dias_texto' => 'viernes, sábado, domingo y lunes', 'horario' => '18:00 a 6:00'],
        '6' => ['nombre' => 'Administrativo', 'dias' => [1, 2, 3, 4, 5], 'dias_texto' => 'lunes a viernes', 'horario' => '7:30 a 17:00'],
    ],

    // Días de trabajo de quien no trae turno o trae uno que no se reconoce (la importación lo avisa)
    'turno_sin_dato' => ['dias' => [1, 2, 3, 4, 5], 'dias_texto' => 'lunes a viernes'],

    /*
     * Evaluación de desempeño, una vez al año (formato del cliente "Evaluación desempeño 2025").
     * El jefe directo evalúa a su gente que no es administrativa, el empleado la lee y la confirma
     * en el kiosco, y RH la imprime ya llena para firmarla. Ver App\Services\Evaluaciones.
     */
    'evaluacion' => [
        'anio' => env('KIOSKO_EVAL_ANIO'),                // año que se evalúa; vacío = el año en curso
        'excluir_turnos' => ['6'],                        // claves de 'turnos' que no se evalúan (Administrativo)
        // Sección I: el jefe escribe hasta cinco métricos alineados al puesto (el formato tiene cinco renglones).
        // "Cumplir BTS" y "Calidad 100" vienen en el formato solo como ejemplo: se ofrecen como atajo, no son obligatorias.
        'metas_ejemplo' => ['Cumplir BTS', 'Calidad 100'],
        'metas_max' => 5,
        // el Word del cliente que se llena para firmar (fuera de git: es material interno y el repo es público).
        // Sin él, RH imprime la hoja HTML equivalente.
        'plantilla_word' => env('KIOSKO_EVAL_PLANTILLA', storage_path('app/plantillas/evaluacion-desempeno.docx')),
    ],

    // Cartas que RH imprime (formato provisional hasta recibir la plantilla del cliente)
    'cartas' => [
        'empresa' => env('KIOSKO_CARTAS_EMPRESA', 'Visteon'),
        'firma' => env('KIOSKO_CARTAS_FIRMA', 'Recursos Humanos'),
    ],

    // Calendario de vacaciones. Festivos: no se descuentan. Bloqueados: no se pueden pedir.
    // TODO: que RH los capture en Parámetros; por ahora viven aquí y hay que agregarlos cada año.
    'vacaciones' => [
        'anticipacion_dias' => (int) env('KIOSKO_VAC_ANTICIPACION', 1), // desde cuándo se puede pedir (1 = a partir de mañana)
        'meses_adelante' => (int) env('KIOSKO_VAC_MESES', 4),          // hasta qué mes muestra el calendario

        // Calendario Visteon 2027 (trae también diciembre 2026 y enero 2028): festivos de ley y festivos Visteon.
        // Los festivos de EUA del calendario no van: en la planta son días laborales.
        // Nombre corto porque se ve dentro del cuadro del día.
        'festivos' => [
            '2026-12-23' => 'Por Jueves Santo',
            '2026-12-24' => 'Nochebuena',
            '2026-12-25' => 'Navidad',
            '2026-12-31' => 'Fin de año',
            '2027-01-01' => 'Año Nuevo',
            '2027-02-01' => 'Constitución',
            '2027-03-15' => 'Benito Juárez',
            '2027-03-26' => 'Viernes Santo',
            '2027-05-01' => 'Día del Trabajo',
            '2027-09-16' => 'Independencia',
            '2027-11-15' => 'Revolución',
            '2027-12-23' => 'Por Jueves Santo',
            '2027-12-24' => 'Nochebuena',
            '2027-12-25' => 'Navidad',
            '2027-12-31' => 'Fin de año',
            '2028-01-01' => 'Año Nuevo',
        ],

        // Días en que no se autorizan vacaciones (inventario, paros…). Vacío hasta que el cliente los confirme.
        'bloqueados' => [],
    ],
];
