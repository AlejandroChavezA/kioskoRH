<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gafete o tarjeta de acceso perdidos, reportados en el kiosco (cliente, diciembre 2026). El camino:
 * pendiente → RH hace la solicitud de pago → RH (Laborales) marca que ya se pagó → caseta avisa que está listo
 * (a la persona le sale el aviso en cada inicio de sesión) → caseta lo entrega.
 */
class ReporteGafete extends Model
{
    protected $table = 'reportes_gafete';

    public const PENDIENTE = 'pendiente';

    public const PAGO_SOLICITADO = 'pago_solicitado';

    public const PAGADO = 'pagado';

    public const LISTO = 'listo';

    public const ENTREGADO = 'entregado';

    /** todavía no se entrega: la persona viene sin gafete */
    public const ABIERTOS = [self::PENDIENTE, self::PAGO_SOLICITADO, self::PAGADO, self::LISTO];

    /** clave => [motivo en el kiosco, cómo se lee en listas] */
    public const QUE = [
        'gafete' => ['Perdí mi gafete', 'Gafete'],
        'acceso' => ['Perdí mi tarjeta de acceso', 'Tarjeta de acceso'],
        'ambos' => ['Perdí los dos', 'Gafete y tarjeta de acceso'],
    ];

    public const PARA_EMPLEADO = [
        self::PENDIENTE => 'En RH',
        self::PAGO_SOLICITADO => 'Pago solicitado',
        self::PAGADO => 'Pagado',
        self::LISTO => 'Listo en caseta',
        self::ENTREGADO => 'Entregado',
    ];

    protected $fillable = ['empleado_id', 'que', 'estado'];

    protected function casts(): array
    {
        return ['rh_resuelto_en' => 'datetime', 'pagado_en' => 'datetime', 'listo_en' => 'datetime', 'entregado_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function rh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rh_user_id');
    }

    public function pagadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pagado_user_id');
    }

    public function listoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'listo_empleado_id');
    }

    public function entregadoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'entregado_empleado_id');
    }

    /** Los que siguen abiertos y los entregados en los últimos $dias días */
    public function scopeVigentes(Builder $q, int $dias): Builder
    {
        return $q->where(fn ($w) => $w->whereIn('estado', self::ABIERTOS)->orWhere('entregado_en', '>=', now()->subDays($dias)->startOfDay()));
    }

    /** Lo que le aparece a la persona al entrar: su reposición ya está lista en caseta */
    public static function listosDe(Empleado $e): array
    {
        return self::where('empleado_id', $e->id)->where('estado', self::LISTO)->orderBy('id')->get()
            ->map(fn (self $r) => ['folio' => $r->folio, 'que' => $r->que, 'que_nombre' => self::QUE[$r->que][1] ?? $r->que, 'listo' => $r->listo_en?->toIso8601String()])
            ->values()->all();
    }

    public function paraEmpleado(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'que' => $this->que,
            'que_nombre' => self::QUE[$this->que][1] ?? $this->que,
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'reportado' => $this->created_at?->format('Y-m-d'),
            'creado' => $this->created_at?->toIso8601String(),   // para ordenar "Mis reportes"
            'listo' => $this->listo_en?->format('Y-m-d'),
            'entregado' => $this->entregado_en?->format('Y-m-d'),
        ];
    }
}
