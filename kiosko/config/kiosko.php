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
    /*
     * Prenómina (cliente, dic. 2026): el sistema de nómina deja en una carpeta el PDF semanal de asistencia
     * ("Prenómina P50 del 30 de nov al 06 de Dic…"), con todos los empleados. El kiosco lo lee ahí mismo y a cada
     * quien le muestra solo sus días (App\Services\Prenomina). El PDF nunca se manda al kiosco.
     */
    'prenomina' => [
        'carpeta' => env('KIOSKO_PRENOMINA_CARPETA') ?: storage_path('app/prenomina'),
        // cuántas semanas puede consultar. El cliente solo quiere la prenómina en curso (nómina deja un solo PDF);
        // con más de 1 aparecen botones para ver las anteriores que sigan en la carpeta
        'semanas' => (int) env('KIOSKO_PRENOMINA_SEMANAS', 1),
        // claves de incidencia del reporte. POR CONFIRMAR con el cliente; la que no esté aquí se muestra tal cual.
        'incidencias' => [
            'RE' => 'Retardo',
            'FI' => 'Falta injustificada',
            'FJ' => 'Falta justificada',
            'VAC' => 'Vacaciones',
            'INC' => 'Incapacidad',
            'BAJ' => 'Baja',
        ],
    ],

    // Permisos por horas (llegar tarde, salir temprano): cada cuánto se elige la hora, hasta cuántas horas,
    // cuántos días adelante y cuántos días se ofrecen como máximo
    'permisos' => [
        'paso_minutos' => 30,
        'horas_max' => (int) env('KIOSKO_PERMISOS_HORAS_MAX', 4),
        'dias_adelante' => 14,
        'max_dias' => 10,
    ],

    // Permisos especiales (cliente, dic. 2026). SUPUESTO por confirmar con RH: un día y solo familia directa; la ley
    // federal no los fija. `dias`: días de trabajo seguidos desde el que elige; `atras` y `adelante`: qué días puede
    // elegir, contados desde hoy; `dias_documento`: días hábiles para llevar el acta a RH, desde el último día del permiso.
    'permisos_especiales' => [
        'matrimonio' => ['dias' => (int) env('KIOSKO_MATRIMONIO_DIAS', 1), 'atras' => 0, 'adelante' => 60, 'documento' => 'acta de matrimonio', 'dias_documento' => 3],
        'fallecimiento' => ['dias' => (int) env('KIOSKO_FALLECIMIENTO_DIAS', 1), 'atras' => 7, 'adelante' => 14, 'documento' => 'acta de defunción', 'dias_documento' => 10],
    ],

    // Licencia de maternidad: seis semanas antes y seis después del parto (Ley Federal del Trabajo, art. 170). El kiosco solo
    // estima; las fechas buenas son las de la incapacidad del IMSS. `aviso_dias`: desde cuándo se le recuerda llevarla a RH.
    'maternidad' => ['dias_antes' => 42, 'dias_despues' => 42, 'aviso_dias' => 14],

    // Perfil caseta: ve los gafetes perdidos que siguen en trámite y, por cuántos días, los ya entregados
    'caseta' => [
        'dias_entregados' => (int) env('KIOSKO_CASETA_DIAS_ENTREGADOS', 15),
    ],

    // Cambios de datos personales (domicilio, teléfono, hijos): días hábiles de su turno para llevar el documento a RH
    'datos' => [
        'dias_para_documentos' => (int) env('KIOSKO_DATOS_DIAS', 3),
    ],

    // Cartas: membrete "Visteon Letterhead" (public/assets/membrete/, no va al repo) y texto de la "Constancia Normal"
    'cartas' => [
        // razón social tal como va en el texto ("…es empleada de {razón social},"); va solo en el .env del servidor
        'empresa' => env('KIOSKO_CARTAS_EMPRESA', 'Visteon'),
        // datos de la empresa arriba a la derecha de la carta (vacíos: no sale ese bloque)
        'domicilio' => env('KIOSKO_CARTAS_DOMICILIO'),
        'registro_imss' => env('KIOSKO_CARTAS_REG_IMSS'),
        'infonavit' => env('KIOSKO_CARTAS_INFONAVIT'),
        'rfc' => env('KIOSKO_CARTAS_RFC'),
        'ciudad' => env('KIOSKO_CARTAS_CIUDAD', 'Chihuahua, Chih.'),
        'firma' => env('KIOSKO_CARTAS_FIRMA', 'Recursos Humanos'),
    ],

    // Calendario de vacaciones. Festivos: no se descuentan. Bloqueados: no se pueden pedir.
    // TODO: que RH los capture en Parámetros; por ahora viven aquí y hay que agregarlos cada año.
    'vacaciones' => [
        'anticipacion_dias' => (int) env('KIOSKO_VAC_ANTICIPACION', 1), // desde cuándo se puede pedir (1 = a partir de mañana)
        'meses_adelante' => (int) env('KIOSKO_VAC_MESES', 4),          // hasta qué mes muestra el calendario
        // Cómo se eligen las fechas en el calendario del kiosco (ver docs/vacaciones-seleccion-por-dia.md):
        //   'dias'    = se toca cada día, uno por uno; pueden no ser seguidos (cliente, diciembre 2026)
        //   'periodo' = como antes: se toca el primer día y el último, y cuentan los días laborables entre los dos
        'seleccion' => env('KIOSKO_VAC_SELECCION', 'dias') === 'periodo' ? 'periodo' : 'dias',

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
