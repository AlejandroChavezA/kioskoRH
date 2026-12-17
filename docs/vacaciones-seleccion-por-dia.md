# Vacaciones: elegir los días uno por uno

Cambio pedido en diciembre de 2026. Este documento explica qué cambió y cómo regresar a la forma anterior si el cliente no la quiere.

## Qué cambió

| | Antes ("periodo") | Ahora ("días", la que está activa) |
|---|---|---|
| Cómo se eligen | Se toca el primer día y luego el último. Cuentan los días que trabaja entre los dos. | Se toca cada día que quiere. Si lo vuelve a tocar, se quita. |
| Días sueltos | No se puede. Para un lunes y un jueves hacían falta dos solicitudes. | Sí se puede: un lunes y un jueves van en la misma solicitud. |
| Qué días se pueden tocar | Cualquiera desde mañana; los descansos y festivos no se descuentan. | Solo los días que trabaja según su turno. Descansos, festivos y días bloqueados no se pueden tocar. |
| Mensaje en el kiosco | "Selecciona el primer día de vacaciones / Después selecciona el último." | "Toca cada día que quieras de vacaciones / Pueden ser días seguidos o sueltos. Para quitar un día, tócalo otra vez." |
| Cómo se muestran | "2–6 feb" | "2–6 feb" si van seguidos; "2, 4 y 9 feb" si no. |

Lo demás no cambia:
- Saldo, permiso sin goce, firma con NSS, aprobación del jefe, cancelación y reporte de RH.
- Los turnos de fin de semana (4to y 5to) funcionan igual en los dos modos, porque los días que se pueden tocar salen del turno de cada persona.

## Cómo regresar a la forma anterior (1 minuto)

Es un interruptor y no hay que tocar código.

1. En el servidor, abre el archivo `kiosko/.env` y agrega esta línea, o cámbiala si ya existe:
   ```
   KIOSKO_VAC_SELECCION=periodo
   ```
2. Si el servidor tiene la configuración en caché, refréscala:
   ```
   php artisan config:cache
   ```
   En desarrollo con `php artisan serve` no hace falta: se reinicia solo al cambiar `.env`.
3. Recarga el kiosco.

Para volver a día por día, cambia la línea a `KIOSKO_VAC_SELECCION=dias` o bórrala; `dias` es el valor por omisión.

### Qué pasa con lo que ya se pidió

- Nada se pierde ni se rompe. Las solicitudes con días sueltos que ya existan se siguen mostrando con sus días exactos ("2, 4 y 9 feb") al empleado, al jefe y a RH.
- El servidor acepta las dos formas en cualquier modo: una lista de días o un periodo de inicio y fin. El interruptor solo cambia cómo se toca el calendario.
- La columna `fechas` de la base de datos se queda. No estorba y la siguen usando las solicitudes ya hechas.

### El demo de GitHub Pages

El demo toma el modo de la configuración al construirse. Para publicarlo por periodo, el workflow tiene que construirlo con `KIOSKO_VAC_SELECCION=periodo`.

## Dónde está en el código

Por si algún día se quiere quitar del todo, o cambiar algo:

**Interruptor**
- `kiosko/config/kiosko.php` → `vacaciones.seleccion`, que sale de `KIOSKO_VAC_SELECCION`.
- `App\Services\Vacaciones::calendario()` lo manda al kiosco como `calendario.seleccion`.

**Kiosco** (`kiosko/public/js/kiosko.js`)
- `porDia()` dice en qué modo está.
- `seleccion()` y `tocarDia()` tienen una rama para cada modo.
- La pintura de las celdas del calendario (`pintarVac`) también tiene las dos ramas.
- `textoDias()` y `diasSol()` escriben "2, 4 y 9 feb" o "2–6 feb".

**Servidor**
- `Kiosko\VacacionesController::store` acepta `fechas` (lista) o `inicio`/`fin`.
- `Vacaciones::contarDias()` revisa los días sueltos: que sean días que trabaja, ni festivos ni bloqueados.
- El empalme con otra solicitud se revisa día por día, así que un día puede quedar entre los días de otra solicitud.

**Modelo** (`SolicitudVacaciones`)
- `diasPedidos()` devuelve los días de la solicitud. Las solicitudes viejas no tienen la columna llena, así que da los días que trabaja entre el primero y el último.
- `seguidos()` y `partes()` mandan `fechas` y `seguidos` a todas las pantallas.

**Base de datos**
- Migración `2026_12_14_000001_add_fechas_to_solicitudes_vacaciones_table` (columna JSON `fechas`).

**Panel de RH**
- `admin.js`: `rangoVac`/`diasVac` muestran los días sueltos.
- `Admin\VacacionController`: "Se cruza" compara días exactos.

**Demo**
- `kiosko/resources/demo/demo-api.js` repite las mismas reglas.

**Pruebas** en `tests/Feature/VacacionesTest.php`
- `test_se_toca_cada_dia_y_pueden_ser_sueltos`
- `test_dias_sueltos_que_no_alcanzan_usan_primero_sus_vacaciones`
- `test_dias_sueltos_respetan_el_turno_de_fin_de_semana`
- `test_se_puede_regresar_a_elegir_por_periodo`
