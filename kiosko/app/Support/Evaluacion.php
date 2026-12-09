<?php

namespace App\Support;

/**
 * Contenido del formato de evaluación de desempeño del cliente: escalas y los seis comportamientos Visteon.
 * En la escala, 1 es lo mejor y 5 lo peor, como en el formato.
 */
class Evaluacion
{
    /** Sección I: metas de desempeño */
    public const ESCALA_METAS = [
        1 => ['Excelente', 'Excelente desempeño en todos y cada uno de sus objetivos'],
        2 => ['Muy bueno', 'Muy buen desempeño, puede mejorar en ciertos objetivos'],
        3 => ['Bueno', 'Buen desempeño, promedio. Puede mejorar'],
        4 => ['Deficiente', 'Deficiencias en su desempeño'],
        5 => ['Malo', 'Mal desempeño'],
    ];

    /** Sección II: comportamientos */
    public const ESCALA_CONDUCTAS = [
        1 => ['Excelente', 'Excelencia en todos y cada uno de los aspectos de su desempeño'],
        2 => ['Muy bueno', 'Excelente desempeño, puede mejorar'],
        3 => ['Bueno', 'Buen desempeño, promedio'],
        4 => ['Deficiente', 'Deficiencias en su desempeño'],
        5 => ['Malo', 'Mal desempeño'],
    ];

    public const CONDUCTAS = [
        'A' => ['Actuar con integridad', 'Hacer lo que es correcto', [
            'Es honesto, justo y ético en prácticas de negocios',
            'Hacer lo que es correcto para los clientes, la comunidad y otros',
            'Sostener los estándares más altos de seguridad y ambientales',
        ]],
        'B' => ['Respetamos a los demás', 'Tratar a los demás como quieras ser tratado', [
            'Acoger a nuestra fuerza de trabajo diversa y ambiente multicultural',
            'Valorar todos los puntos de vista',
            'Reconocer las contribuciones individuales y en equipo',
            'Respetar las ideas y opiniones de los demás',
        ]],
        'C' => ['Ponemos al cliente primero', 'Esforzarnos para superar las expectativas del cliente', [
            'Aprender tanto como se pueda sobre nuestros clientes',
            'Reconocer que nuestros clientes son claves para nuestro éxito',
            'Continuamente buscar oportunidades para agregar valor al cliente',
            'Escuchar, anticiparse y responder proactivamente a las necesidades del cliente',
            'Respetar la importancia de nuestras relaciones comerciales y el dinamismo cultural',
        ]],
        'D' => ['Cumplimos con nuestros compromisos', 'Ser responsables de nuestras decisiones, acciones y resultados', [
            'Tener la iniciativa de ir más allá de los requerimientos del trabajo',
            'Hacer lo que dijiste que ibas a hacer',
            'Actuar rápido',
            'Ser responsable y lograr que los demás se responsabilicen de sus compromisos',
        ]],
        'E' => ['Trabajamos unidos y nos comunicamos', 'Trabajar con los demás para lograr los resultados', [
            'Trabajar proactivamente a través de culturas y países diferentes',
            'Colaborar para resolver los problemas',
            'Debatir constructivamente las diferencias de opinión',
            'Agradecer al equipo sus esfuerzos y celebrar los logros alcanzados',
            'Compartir percepciones, conocimientos, experiencia y lecciones aprendidas',
            'Buscar activamente respuestas y retroalimentación',
        ]],
        'F' => ['Mejoramos continuamente lo que hacemos', 'Buscar la excelencia en todo lo que hacemos', [
            'Buscar formas de ahorrar tiempo, reducir costos, eliminar desperdicios, promover la seguridad y mejorar productos y procesos sin comprometer la calidad',
            'Fomentar nuevas ideas de mejora',
            'Implementar las mejores prácticas dentro y afuera de la organización',
            'Encontrar y eliminar burocracias que impidan tomar decisiones o acciones',
        ]],
    ];

    /** Lo que necesita la pantalla para dibujar el formato */
    public static function formato(): array
    {
        $escala = fn (array $e) => collect($e)->map(fn ($v, $n) => ['n' => $n, 'corto' => $v[0], 'largo' => $v[1]])->values();

        return [
            'metas_ejemplo' => array_values(config('kiosko.evaluacion.metas_ejemplo', [])),
            'metas_max' => (int) config('kiosko.evaluacion.metas_max', 5),
            'escala_metas' => $escala(self::ESCALA_METAS),
            'escala_conductas' => $escala(self::ESCALA_CONDUCTAS),
            'conductas' => collect(self::CONDUCTAS)->map(fn ($c, $k) => ['clave' => $k, 'titulo' => $c[0], 'lema' => $c[1], 'puntos' => $c[2]])->values(),
        ];
    }
}
