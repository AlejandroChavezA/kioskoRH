<?php

/*
|--------------------------------------------------------------------------
| Importación de la plantilla de empleados
|--------------------------------------------------------------------------
|
| El kiosco no es la fuente de verdad de la plantilla: guarda una copia de
| solo lectura que se actualiza con el Excel (o la exportación de A3).
| Aquí se define cómo se leen las columnas del archivo.
|
*/

return [

    /*
     * Columnas de datos del empleado, en el orden en que se calcula la huella.
     * Agregar una columna aquí también requiere una migración.
     */
    'columnas' => [
        'planta', 'numero_nomina', 'nombre', 'fecha_ingreso', 'turno', 'categoria', 'puesto',
        'clave_supervisor', 'nombre_supervisor', 'centro_costos', 'product_line', 'seccion',
        'rfc', 'fecha_nacimiento', 'genero', 'telefono', 'telefono_2', 'nss',
        'calle', 'numero_exterior', 'colonia', 'codigo_postal',
    ],

    // Columnas que se leen como fecha (celda de fecha de Excel, número de serie o texto dd/mm/aaaa)
    'fechas' => ['fecha_ingreso', 'fecha_nacimiento'],

    // Sin estas columnas en el encabezado, el archivo se rechaza completo
    'obligatorias' => ['numero_nomina', 'nombre', 'fecha_ingreso'],

    /*
     * Encabezados del archivo → columna. El encabezado se normaliza antes de buscarlo:
     * minúsculas, sin acentos y sin signos ("R.F.C." → "rfc", "# de Seguro Social" → "de seguro social").
     * Si un encabezado se repite (por ejemplo "Teléfono" dos veces), la segunda vez se busca como "telefono 2".
     */
    'encabezados' => [
        'planta' => 'planta',
        'numeronom' => 'numero_nomina',
        'numero nom' => 'numero_nomina',
        'numero de nomina' => 'numero_nomina',
        'no nomina' => 'numero_nomina',
        'nomina' => 'numero_nomina',
        'nombre' => 'nombre',
        'ingreso' => 'fecha_ingreso',
        'fecha ingreso' => 'fecha_ingreso',
        'fecha de ingreso' => 'fecha_ingreso',
        'turno' => 'turno',
        'categoria' => 'categoria',
        'puesto' => 'puesto',
        'clave supervisor' => 'clave_supervisor',
        'nombre supervisor' => 'nombre_supervisor',
        'centro de costos' => 'centro_costos',
        'centro costos' => 'centro_costos',
        'product line' => 'product_line',
        'seccion' => 'seccion',
        'rfc' => 'rfc',
        'nacimiento' => 'fecha_nacimiento',
        'fecha de nacimiento' => 'fecha_nacimiento',
        'genero' => 'genero',
        'sexo' => 'genero',
        'telefono' => 'telefono',
        'telefono 2' => 'telefono_2',
        'de seguro social' => 'nss',
        'numero de seguro social' => 'nss',
        'seguro social' => 'nss',
        'nss' => 'nss',
        'calle' => 'calle',
        'numero exterior' => 'numero_exterior',
        'num exterior' => 'numero_exterior',
        'no exterior' => 'numero_exterior',
        'colonia' => 'colonia',
        'c postal' => 'codigo_postal',
        'c posta' => 'codigo_postal',
        'codigo postal' => 'codigo_postal',
        'cp' => 'codigo_postal',
    ],

    // Si el archivo no trae columna de planta, se usa esta
    'planta_predeterminada' => env('KIOSKO_PLANTA', 'PLANTA1'),

    // Excel suele quitar los ceros a la izquierda: los números de nómina se rellenan a este largo (0 = no rellenar)
    'digitos_numero_nomina' => (int) env('KIOSKO_DIGITOS_NOMINA', 6),

    // Si faltan más de este porcentaje de empleados publicados, la carga pide confirmación (¿archivo equivocado?)
    'umbral_faltantes' => (float) env('KIOSKO_UMBRAL_FALTANTES', 5),

    // Máximo de errores que se guardan por carga
    'max_errores' => 200,

    /*
     * Archivo de saldos de vacaciones (otro Excel, aparte de la plantilla). Se reconoce porque trae
     * la columna de saldo. Columnas en el orden en que llegan:
     * Planta, Número, Nombre, Ingreso, Puesto, Categoria, Turno, Tabla Prestaciones, Nombre Supervisor,
     * Numero Departamento, Nombre Departamento, Saldo Total sumando Proporcion.
     * Ingreso, Puesto, Categoria, Turno y Nombre Supervisor se reconocen pero no se guardan:
     * los datos del empleado solo cambian con la plantilla.
     */
    'saldos' => [
        // se guardan; la huella usa las últimas cuatro (planta y número son la llave, el nombre solo se revisa)
        'columnas' => ['planta', 'numero_nomina', 'nombre', 'tabla_prestaciones', 'numero_departamento', 'nombre_departamento', 'saldo'],
        'huella' => ['tabla_prestaciones', 'numero_departamento', 'nombre_departamento', 'saldo'],
        'ignoradas' => ['fecha_ingreso', 'puesto', 'categoria', 'turno', 'nombre_supervisor'],
        'fechas' => [],
        'obligatorias' => ['numero_nomina', 'saldo'],
        'encabezados' => [
            'planta' => 'planta',
            'numero' => 'numero_nomina',
            'numeronom' => 'numero_nomina',
            'numero nom' => 'numero_nomina',
            'numero de nomina' => 'numero_nomina',
            'no nomina' => 'numero_nomina',
            'nomina' => 'numero_nomina',
            'nombre' => 'nombre',
            'ingreso' => 'fecha_ingreso',
            'fecha ingreso' => 'fecha_ingreso',
            'fecha de ingreso' => 'fecha_ingreso',
            'puesto' => 'puesto',
            'categoria' => 'categoria',
            'turno' => 'turno',
            'tabla prestaciones' => 'tabla_prestaciones',
            'tabla de prestaciones' => 'tabla_prestaciones',
            'nombre supervisor' => 'nombre_supervisor',
            'numero departamento' => 'numero_departamento',
            'numero de departamento' => 'numero_departamento',
            'nombre departamento' => 'nombre_departamento',
            'nombre de departamento' => 'nombre_departamento',
            'saldo total sumando proporcion' => 'saldo',
            'saldo total' => 'saldo',
            'saldo' => 'saldo',
        ],
    ],

];
