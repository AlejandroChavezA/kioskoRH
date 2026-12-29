<?php

namespace App\Support;

/**
 * Temas de "Te escuchamos" que se responden por escrito (folio TKT). Datos personales y Gafete tienen su propio proceso.
 * Las mismas claves y motivos están en TEMAS de kiosko.js.
 */
class Reportes
{
    public const TEMAS = [
        'pago' => ['Pago', ['Pago incompleto', 'Dudas sobre un descuento', 'Falta de pago de tiempo extra']],
        'transporte' => ['Transporte', ['El camión pasó tarde', 'El camión no pasó', 'Cambio de ruta o de parada', 'Problema con la unidad o el chofer']],
        'comedor' => ['Comedor', ['Calidad de la comida', 'No alcanzó la comida', 'Duda sobre el descuento del comedor']],
        'checadas' => ['Checadas', ['Falta un registro de checada', 'Registro con hora incorrecta', 'Falta registrada por error']],
        'quejas' => ['Quejas y sugerencias', ['Queja', 'Sugerencia']],
    ];

    public const CUANDO = ['Pago actual', 'Pago pasado'];

    /** temas que preguntan cuándo ocurrió */
    public const CON_CUANDO = ['pago', 'checadas'];

    /** motivos que piden la ruta del camión */
    public const CON_RUTA = ['El camión pasó tarde', 'El camión no pasó'];

    /** EJEMPLOS: el cliente va a mandar la lista de rutas actuales; se reemplaza aquí y en RUTAS_CAMION de kiosko.js */
    public const RUTAS = ['Ruta 1 · Norte', 'Ruta 2 · Sur', 'Ruta 3 · Oriente', 'Ruta 4 · Poniente', 'Ruta 5 · Centro', 'Ruta 6 · Periférico'];
}
