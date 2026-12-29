<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permiso por matrimonio o fallecimiento. No usa vacaciones; lo aprueba el jefe directo y el acta se lleva a RH. */
class PermisoEspecial extends Model
{
    protected $table = 'permisos_especiales';

    public const CON_JEFE = 'con_jefe';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    public const VIGENTES = [self::CON_JEFE, self::APROBADO];

    public const TIPOS = ['matrimonio' => 'Matrimonio', 'fallecimiento' => 'Fallecimiento'];

    /** familia directa; por confirmar con RH */
    public const FAMILIARES = ['Papá o mamá', 'Esposo o esposa', 'Hijo o hija', 'Hermano o hermana'];

    protected $fillable = ['empleado_id', 'tipo', 'fechas', 'fecha_inicio', 'fecha_fin', 'familiar', 'estado', 'jefe_empleado_id', 'documento', 'limite'];

    protected function casts(): array
    {
        return ['fechas' => 'array', 'fecha_inicio' => 'date', 'fecha_fin' => 'date', 'limite' => 'date', 'jefe_resuelto_en' => 'datetime', 'documento_recibido_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function jefe(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'jefe_empleado_id');
    }

    public function rh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rh_user_id');
    }

    /** Aprobado y RH todavía no recibe el acta */
    public function faltaDocumento(): bool
    {
        return $this->estado === self::APROBADO && ! $this->documento_recibido_en;
    }

    public function vencida(): bool
    {
        return $this->faltaDocumento() && $this->limite->lt(today());
    }

    /**
     * Las actas que debe llevar a RH: de permisos aprobados y desde el día del permiso (antes el acta aún no existe),
     * hasta que RH marca que la recibió. Mismo formato que los documentos de Datos personales.
     */
    public static function documentosPorEntregar(Empleado $e): array
    {
        return self::where('empleado_id', $e->id)->where('estado', self::APROBADO)->whereNull('documento_recibido_en')
            ->whereDate('fecha_inicio', '<=', today())->orderBy('limite')->get()
            ->map(fn (self $p) => ['folio' => $p->folio, 'dato_nombre' => 'Permiso por '.mb_strtolower(self::TIPOS[$p->tipo]), 'documento' => $p->documento, 'limite' => $p->limite->format('Y-m-d'), 'vencida' => $p->vencida(), 'permiso' => true])
            ->values()->all();
    }

    public function datos(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'tipo' => $this->tipo,
            'tipo_nombre' => self::TIPOS[$this->tipo] ?? $this->tipo,
            'fechas' => $this->fechas,
            'dias' => count($this->fechas),
            'familiar' => $this->familiar,
            'estado' => $this->estado,
            'estado_nombre' => PermisoHoras::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'jefe' => $this->jefe?->nombre,
            'jefe_motivo' => $this->jefe_motivo,
            'documento' => $this->documento,
            'limite' => $this->limite->format('Y-m-d'),
            'documento_recibido' => $this->documento_recibido_en !== null,
            'enviado' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
