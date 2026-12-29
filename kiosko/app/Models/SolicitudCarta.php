<?php

namespace App\Models;

use App\Support\Cartas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudCarta extends Model
{
    protected $table = 'solicitudes_cartas';

    public const POR_IMPRIMIR = 'por_imprimir';

    public const IMPRESA = 'impresa';

    /** Como lo lee el empleado en el kiosco */
    public const PARA_EMPLEADO = [
        self::POR_IMPRIMIR => 'En RH, por imprimir',
        self::IMPRESA => 'Lista para recoger en RH',
    ];

    protected $fillable = ['empleado_id', 'tramite', 'constancia', 'estado', 'dirigida'];

    protected function casts(): array
    {
        return ['impresa_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function impresor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impresa_por');
    }

    /** Para el kiosco: lo que el empleado ve de su propia carta */
    public function paraEmpleado(): array
    {
        return [
            'folio' => $this->folio,
            'tramite' => $this->tramite,
            'carta' => Cartas::nombre($this->tramite),
            'dirigida' => Cartas::destino($this->tramite, $this->dirigida),
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'pedida' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
