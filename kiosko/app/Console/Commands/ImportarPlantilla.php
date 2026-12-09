<?php

namespace App\Console\Commands;

use App\Models\Importacion;
use App\Services\Importacion\Importaciones;
use App\Services\Importacion\ImportadorSaldos;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Importación manual (MVP) de la plantilla o del archivo de saldos de vacaciones; el tipo se reconoce solo.
 * El panel de admin usa los mismos servicios.
 *
 *   php artisan plantilla:importar ruta/plantilla.xlsx             carga, compara y pregunta si publicar
 *   php artisan plantilla:importar ruta/plantilla.xlsx --publicar  publica sin preguntar si no hay alertas
 *   php artisan plantilla:importar --publicar-id=5 --confirmar     publica una carga ya revisada
 */
class ImportarPlantilla extends Command
{
    protected $signature = 'plantilla:importar
        {archivo? : Ruta del .xlsx o .csv}
        {--publicar : Publicar sin preguntar}
        {--confirmar : Publicar aunque falten muchos empleados}
        {--publicar-id= : Publicar una carga ya revisada}
        {--descartar-id= : Descartar una carga revisada}';

    protected $description = 'Carga la plantilla o los saldos de vacaciones desde Excel/CSV, los compara con lo publicado y publica';

    public function handle(Importaciones $importador): int
    {
        try {
            if ($id = $this->option('descartar-id')) {
                $importador->descartar(Importacion::findOrFail($id));
                $this->info("Carga #{$id} descartada.");

                return self::SUCCESS;
            }
            if ($id = $this->option('publicar-id')) {
                return $this->publicar($importador, Importacion::findOrFail($id));
            }

            $archivo = $this->argument('archivo');
            if (! $archivo) {
                $this->error('Indica la ruta del archivo.');

                return self::INVALID;
            }

            $imp = $importador->cargar($archivo, basename($archivo));
            $this->resumen($imp);

            if ($imp->estado === Importacion::CON_ERRORES) {
                $this->error('No se publicó nada. Corrige el archivo y vuelve a cargarlo.');

                return self::FAILURE;
            }
            if ($imp->nuevos + $imp->cambios + $imp->faltantes === 0) {
                $importador->publicar($imp);
                $this->info('Todo está igual a lo publicado; no hubo cambios.');

                return self::SUCCESS;
            }
            if ($this->option('publicar') || ($this->input->isInteractive() && $this->confirm('¿Publicar estos cambios?', true))) {
                return $this->publicar($importador, $imp);
            }
            $this->line("La carga #{$imp->id} quedó revisada sin publicar. Publícala con: php artisan plantilla:importar --publicar-id={$imp->id}");

            return self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function publicar(Importaciones $importador, Importacion $imp): int
    {
        $confirmar = $this->option('confirmar');
        if ($imp->requiere_confirmacion && ! $confirmar && $this->input->isInteractive()) {
            $confirmar = $this->confirm("Faltan {$imp->faltantes} empleados de la plantilla. ¿Es el archivo correcto?", false);
        }
        $importador->publicar($imp, (bool) $confirmar);
        $this->info($imp->tipo === ImportadorSaldos::TIPO
            ? "Saldos #{$imp->id} publicados: {$imp->nuevos} nuevos, {$imp->cambios} cambiaron, {$imp->faltantes} sin saldo."
            : "Carga #{$imp->id} publicada: {$imp->nuevos} nuevos, {$imp->cambios} con cambios, {$imp->faltantes} marcados como faltantes.");

        return self::SUCCESS;
    }

    private function resumen(Importacion $imp): void
    {
        $this->newLine();
        $saldos = $imp->tipo === ImportadorSaldos::TIPO;
        $this->line("Carga #{$imp->id} · ".($saldos ? 'Saldos de vacaciones' : 'Plantilla')." · {$imp->archivo} · {$imp->total} renglones");
        if ($imp->estado !== Importacion::CON_ERRORES && $saldos) {
            $this->table(['Caso', 'Empleados', 'Qué pasa al publicar'], [
                ['Primera vez con saldo', $imp->nuevos, 'Se agrega su saldo'],
                ['Saldo distinto', $imp->cambios, 'Se reemplaza'],
                ['Sin cambios', $imp->sin_cambios, 'Queda igual'],
                ['Sin saldo en el archivo', $imp->faltantes, 'El kiosco mostrará "Saldo no disponible"'],
            ]);
        } elseif ($imp->estado !== Importacion::CON_ERRORES) {
            $this->table(['Caso', 'Empleados', 'Qué pasa al publicar'], [
                ['Nuevos', $imp->nuevos, 'Se agregan'],
                ['Con cambios', $imp->cambios, 'Se actualizan solo los campos que cambiaron'],
                ['Sin cambios', $imp->sin_cambios, 'No se tocan'],
                ['Ya no vienen', $imp->faltantes, 'No se borran: se marcan para que RH revise'],
            ]);
        }
        foreach ($imp->errores ?? [] as $e) {
            str_starts_with($e, 'Aviso:') ? $this->warn($e) : $this->error($e);
        }
        if ($imp->requiere_confirmacion) {
            $this->warn("Alerta: faltan {$imp->faltantes} empleados, más del ".config('importacion.umbral_faltantes').'% de la plantilla. ¿Es el archivo correcto?');
        }
    }
}
