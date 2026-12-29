/*
 * Demo sin servidor (GitHub Pages). Contesta en el navegador lo mismo que contestaría Laravel en
 * /kiosko/api y /admin/api, con las mismas reglas, y guarda todo en localStorage de quien la abre.
 * Solo trae a los cuatro usuarios de prueba. Lo arma `php artisan demo:construir`; window.DEMO_DATOS viene de js/demo-datos.js.
 * Si cambia una regla del servidor, hay que cambiarla también aquí.
 */
(() => {
  "use strict";
  const D = window.DEMO_DATOS;
  const K = D.kiosko;
  const LLAVE = "kiosko-demo-v1";

  // ================= Fechas =================
  const dos = n => String(n).padStart(2, "0");
  const ymd = d => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const dia = s => new Date(s + "T12:00");
  const masDias = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
  const hoy12 = () => { const d = new Date(); d.setHours(12, 0, 0, 0); return d; };
  const ahora = () => new Date().toISOString();
  const haceDias = (n, h = 10) => { const d = masDias(new Date(), -n); d.setHours(h, 15, 0, 0); return d.toISOString(); };
  const isoDia = d => d.getDay() || 7;   // 1 = lunes … 7 = domingo
  const MESES = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto", "septiembre", "octubre", "noviembre", "diciembre"];
  const periodo = () => ymd(new Date()).slice(0, 7);
  const nombreMes = p => `${MESES[+p.slice(5, 7) - 1]} de ${p.slice(0, 4)}`;
  const fechaLarga = iso => { if (!iso) return ""; const d = new Date(iso); return `${d.getDate()} de ${MESES[d.getMonth()]} de ${d.getFullYear()}`; };

  // ================= Texto =================
  const ascii = s => String(s ?? "").normalize("NFD").replace(/[̀-ͯ]/g, "");
  const normalizar = s => ascii(s).toLowerCase().replace(/[^a-z0-9 ]+/g, " ").replace(/\s+/g, " ").trim();
  const esc = s => String(s ?? "").replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  const folio = (pre, id) => `${pre}-${String(id).padStart(5, "0")}`;
  const mascara = v => v == null ? null : "•".repeat(Math.max(0, v.length - 4)) + v.slice(-4);
  const redondear = n => Math.round(n * 100) / 100;
  const diasTexto = n => String(redondear(n)).replace(".", ",");
  const rellenar = (t, n) => n > 0 ? (t.replace(/^0+/, "") || "0").padStart(n, "0") : t;
  const numNomina = t => rellenar(String(t), D.importacion.digitos_numero_nomina);

  // ================= Respuestas =================
  class Respuesta { constructor(status, cuerpo) { this.status = status; this.cuerpo = cuerpo; } }
  const falla = (status, message, extra = {}) => { throw new Respuesta(status, { message, ...extra }); };
  const invalido = message => falla(422, message, { errors: { campo: [message] } });

  // ================= Datos =================
  let memoria = null;   // si el navegador no deja guardar, la demo vive mientras la pestaña esté abierta
  function cargar() {
    try { const g = JSON.parse(localStorage.getItem(LLAVE)); if (g && g.v === 1 && g.construida === D.construida) return g; } catch (e) { /* sin almacenamiento */ }
    if (memoria) return memoria;
    const db = sembrar(); guardar(db); return db;
  }
  function guardar(db) {
    memoria = db;
    try { localStorage.setItem(LLAVE, JSON.stringify(db)); } catch (e) { /* sin almacenamiento: se queda en memoria */ }
  }
  const sigue = (db, tabla) => (db.seq[tabla] = (db.seq[tabla] || 0) + 1);

  const empleado = (db, id) => db.empleados.find(e => e.id === +id);
  const porNumero = (db, n) => db.empleados.find(e => e.numero_nomina === n && !e.no_vino);
  const activos = db => db.empleados.filter(e => !e.no_vino);
  const esCaseta = (db, e) => (db.caseta || []).some(c => c.empleado_id === e.id);
  // gafetes: abiertos hasta que caseta los entrega; los entregados se ven unos días
  const GAF_ABIERTOS = ["pendiente", "pago_solicitado", "pagado", "listo"];
  const gafVigentes = (db, dias) => { const desde = haceDias(dias, 0); return (db.gafetes || []).filter(r => GAF_ABIERTOS.includes(r.estado) || (r.entregado && r.entregado >= desde)); };
  function aCargo(db) {
    const m = {};
    for (const e of activos(db)) if (e.clave_supervisor) m[e.clave_supervisor] = (m[e.clave_supervisor] || 0) + 1;
    return m;
  }
  const aCargoDe = (db, e) => aCargo(db)[e.numero_nomina] || 0;
  const usuario = (db, id) => db.usuarios.find(u => u.id === +id);

  // ================= Turnos y calendario (App\Support\Turnos, App\Services\Vacaciones) =================
  const PALABRAS = { primer: "1", segundo: "2", tercer: "3", cuarto: "4", quinto: "5", sexto: "6", admin: "6" };
  function claveTurno(turno) {
    const t = ascii(turno).trim().toLowerCase();
    if (!t) return null;
    const m = t.match(/\d+/);
    if (m) { const k = String(+m[0]); return K.turnos[k] ? k : null; }
    for (const [p, k] of Object.entries(PALABRAS)) if (t.includes(p) && K.turnos[k]) return k;
    return null;
  }
  function turno(t) {
    const k = claveTurno(t);
    const def = k !== null ? K.turnos[k] : K.turno_sin_dato;
    return { clave: k, nombre: k !== null ? def.nombre : null, horario: k !== null ? def.horario : null, dias: def.dias.map(Number), dias_texto: def.dias_texto };
  }
  const festivos = () => K.vacaciones.festivos || {};
  const bloqueados = () => Array.isArray(K.vacaciones.bloqueados) ? {} : (K.vacaciones.bloqueados || {});
  function calendario(e) {
    const h = hoy12(), t = turno(e?.turno);
    const meses = +K.vacaciones.meses_adelante || 4;
    return {
      seleccion: K.vacaciones.seleccion === "periodo" ? "periodo" : "dias",
      laborables: t.dias,
      turno: { nombre: t.nombre, dias: t.dias_texto },
      festivos: K.vacaciones.festivos || {},
      bloqueados: K.vacaciones.bloqueados || [],
      hoy: ymd(h),
      primer_dia: ymd(masDias(h, Math.max(1, +K.vacaciones.anticipacion_dias || 1))),
      ultimo_dia: ymd(new Date(h.getFullYear(), h.getMonth() + meses + 1, 0, 12)),
    };
  }
  function contar(inicio, fin, laborables) {
    const desc = d => !laborables.includes(isoDia(d));
    const fest = festivos(), bloq = bloqueados();
    let dias = 0; const bloqs = [], fechas = [];
    for (let d = dia(inicio); ymd(d) <= fin; d = masDias(d, 1)) {
      const k = ymd(d);
      if (bloq[k]) bloqs.push(k); else if (!desc(d) && !fest[k]) { dias++; fechas.push(k); }
    }
    let r = masDias(dia(fin), 1);
    while (desc(r) || fest[ymd(r)] || bloq[ymd(r)]) r = masDias(r, 1);
    return { dias, fechas, bloqueados: bloqs, regreso: ymd(r) };
  }
  // n días hábiles de su turno después de `desde` (sin festivos ni bloqueados): plazo para llevar el documento a RH
  function habilesDespues(desde, n, laborables) {
    let d = new Date(desde), c = 0;
    for (let i = 0; c < n && i < 366; i++) { d = masDias(d, 1); if (contar(ymd(d), ymd(d), laborables).dias === 1) c++; }
    return ymd(d);
  }
  const DATOS = D.datos;
  // ================= Permisos por horas (App\Services\PermisosHoras) =================
  // llegar tarde o salir temprano: cada media hora después de su entrada o antes de su salida, hasta horas_max
  const PH_TIPOS = { llegar_tarde: "Llegar tarde", salir_temprano: "Salir temprano" };
  const PH_MOTIVOS = ["Cita médica", "Trámite personal", "Asunto familiar", "Otro motivo"];
  const PH_ESTADO = { con_jefe: "Con tu jefe", aprobado: "Aprobado", rechazado: "No aprobado" };
  function horarioPh(t) {
    const m = (turno(t).horario || "").match(/(\d{1,2}):(\d{2})\s*a\s*(\d{1,2}):(\d{2})/);
    return m ? { entrada: [+m[1], +m[2]], salida: [+m[3], +m[4]] } : null;
  }
  // fecha y hora reales (los turnos de noche cruzan la medianoche; 24:00 = medianoche del día siguiente)
  function momentoPh(h, tipo, fecha, min) {
    if (!h) return null;
    const a = hm => { const d = new Date(fecha + "T00:00"); d.setHours(hm[0], hm[1], 0, 0); return d; };
    const entrada = a(h.entrada); let salida = a(h.salida);
    if (salida <= entrada) salida = masDias(salida, 1);
    return new Date(tipo === "llegar_tarde" ? entrada.getTime() + min * 60000 : salida.getTime() - min * 60000);
  }
  const horaPh = d => `${d.getHours()}:${dos(d.getMinutes())}`;
  const momentoTxt = d => `${ymd(d)} ${dos(d.getHours())}:${dos(d.getMinutes())}`;
  function opcionesPh(db, e) {
    const cfg = K.permisos, t = turno(e.turno), h = horarioPh(e.turno), fest = festivos(), ya_ = new Date(), hoy = ymd(ya_);
    const pasos = []; for (let m = cfg.paso_minutos; m <= cfg.horas_max * 60; m += cfg.paso_minutos) pasos.push(m);
    const ya = {};
    for (const p of db.permisos || []) if (p.empleado_id === e.id && ["con_jefe", "aprobado"].includes(p.estado) && p.fecha >= hoy) ya[`${p.tipo}|${p.fecha}`] = p.folio;
    const res = {};
    for (const tipo of Object.keys(PH_TIPOS)) {
      const dias = [];
      let d = hoy12();
      for (let i = 0; i <= cfg.dias_adelante && dias.length < cfg.max_dias; i++, d = masDias(d, 1)) {
        const f = ymd(d);
        if (!t.dias.includes(isoDia(d)) || fest[f]) continue;
        const horas = [];
        for (const min of pasos) { const m = momentoPh(h, tipo, f, min); if (m && m <= ya_) continue; horas.push({ minutos: min, hora: m ? horaPh(m) : null }); }
        if (horas.length) dias.push({ fecha: f, ocupado: ya[`${tipo}|${f}`] || null, horas });
      }
      res[tipo] = dias;
    }
    return res;
  }
  const permisoDatos = (db, p) => ({ id: p.id, folio: p.folio, tipo: p.tipo, tipo_nombre: PH_TIPOS[p.tipo], fecha: p.fecha, minutos: p.minutos, hora: p.hora,
    motivo: p.motivo, estado: p.estado, estado_nombre: PH_ESTADO[p.estado], jefe: p.jefe_empleado_id ? empleado(db, p.jefe_empleado_id)?.nombre ?? null : null,
    jefe_motivo: p.jefe_motivo || null, enviado: p.creada.slice(0, 10) });
  // permisos por matrimonio y fallecimiento, como App\Services\PermisosEspeciales
  const PE_VIG = ["con_jefe", "aprobado"];
  const especialDatos = (db, p) => ({ id: p.id, folio: p.folio, tipo: p.tipo, tipo_nombre: D.especiales.tipos[p.tipo], fechas: p.fechas, dias: p.fechas.length, familiar: p.familiar ?? null,
    estado: p.estado, estado_nombre: PH_ESTADO[p.estado], jefe: p.jefe_empleado_id ? empleado(db, p.jefe_empleado_id)?.nombre ?? null : null, jefe_motivo: p.jefe_motivo || null,
    documento: K.permisos_especiales[p.tipo].documento, limite: p.limite, documento_recibido: !!p.recibida, enviado: p.creada.slice(0, 10) });
  const actaVencida = p => p.estado === "aprobado" && !p.recibida && p.limite < ymd(new Date());
  function opcionesPe(db, e) {
    const dias = turno(e.turno).dias, fest = festivos(), trabaja = d => dias.includes(isoDia(d)) && !fest[ymd(d)], ocup = {};
    for (const s of db.vacaciones) if (s.empleado_id === e.id && ["con_jefe", "con_rh", "aprobada"].includes(s.estado)) for (const f of s.fechas) ocup[f] ??= s.folio;
    for (const p of db.especiales || []) if (p.empleado_id === e.id && PE_VIG.includes(p.estado)) for (const f of p.fechas) ocup[f] ??= p.folio;
    const res = {};
    for (const tipo of Object.keys(D.especiales.tipos)) {
      const cfg = K.permisos_especiales[tipo], lista = [];
      for (let i = -cfg.atras; i <= cfg.adelante; i++) {
        const d = masDias(hoy12(), i); if (!trabaja(d)) continue;
        const fechas = []; for (let x = d, n = 0; fechas.length < Math.max(1, cfg.dias) && n < 120; n++, x = masDias(x, 1)) if (trabaja(x)) fechas.push(ymd(x));
        lista.push({ fecha: ymd(d), fechas, ocupado: fechas.map(f => ocup[f]).find(Boolean) || null });
      }
      res[tipo] = lista;
    }
    return res;
  }
  // licencia de maternidad, como App\Models\LicenciaMaternidad
  const matDatos = (db, m) => ({ id: m.id, folio: m.folio, fecha_parto: m.fecha_parto, inicio: m.inicio, fin: m.fin,
    regreso: habilesDespues(new Date(m.fin + "T12:00"), 1, turno(empleado(db, m.empleado_id).turno).dias),
    estado: m.estado, estado_nombre: { en_rh: "En RH", registrada: "Registrada", cancelada: "Cancelada" }[m.estado], enviada: m.creada });
  const matAbierta = (db, e) => (db.maternidad || []).filter(m => m.empleado_id === e.id && (m.estado === "en_rh" || (m.estado === "registrada" && m.fin >= ymd(new Date())))).at(-1);
  // Te escuchamos, como App\Models\Reporte
  const repDatos = (db, r) => ({ id: r.id, folio: r.folio, tema: r.tema, tema_nombre: D.reportes.temas[r.tema][0], motivo: r.motivo, cuando: r.cuando ?? null, ruta: r.ruta ?? null,
    comentario: r.comentario ?? null, estado: r.estado, estado_nombre: D.reportes.para_empleado[r.estado], sin_leer: !!r.sin_leer, creado: r.creada,
    respuestas: r.respuestas.map(x => ({ de: usuario(db, x.user_id)?.nombre ?? "RH", texto: x.texto, cuando: x.creada })) });
  const repVigentes = (db, dias) => (db.reportes || []).filter(r => r.estado !== "cerrado" || r.sin_leer || r.cerrado >= haceDias(dias)).sort((a, b) => b.id - a.id);
  const destino = c => c.dirigida || D.cartas.destinos[c.tramite] || D.cartas.sin_destino;
  const diasDocs = () => +(K.datos?.dias_para_documentos ?? 3);
  const datoVencida = s => s.estado === "pendiente" && !!s.documento && !!s.limite && s.limite < ymd(new Date());
  const domicilioDe = e => { const p = [[e.calle, e.numero_exterior].filter(Boolean).join(" "), e.colonia, e.codigo_postal ? `C.P. ${e.codigo_postal}` : null].filter(Boolean); return p.length ? p.join(", ") : null; };
  const datoEmpleado = s => ({ id: s.id, folio: s.folio, dato: s.dato, dato_nombre: DATOS.datos[s.dato].nombre, valor_nuevo: s.valor_nuevo, documento: s.documento,
    limite: s.limite, vencida: datoVencida(s), estado: s.estado, estado_nombre: DATOS.para_empleado[s.estado], motivo: s.estado === "rechazada" ? s.rh_motivo ?? null : null, pedida: s.creada.slice(0, 10), creado: s.creada });
  function jefeDe(db, e) {
    if (!e.clave_supervisor || e.clave_supervisor === e.numero_nomina) return null;
    const c = activos(db).filter(j => j.numero_nomina === e.clave_supervisor && j.id !== e.id);
    return c.find(j => j.planta === e.planta) || c[0] || null;
  }
  function saldoDe(db, e) {
    const fila = db.saldos[`${e.planta}|${e.numero_nomina}`];
    if (!fila) return null;
    // los permisos sin goce de sueldo no usan días; las aprobadas cuentan desde que las aprobó el jefe (o RH, si no tenía jefe)
    const mias = db.vacaciones.filter(s => s.empleado_id === e.id), conGoce = s => s.dias - (s.dias_sin_goce || 0);
    const enProceso = mias.filter(s => s.estado === "con_jefe" || s.estado === "con_rh").reduce((a, s) => a + conGoce(s), 0);
    const aprobadas = mias.filter(s => s.estado === "aprobada" && (s.rh_resuelto || s.jefe_resuelto) > fila.al).reduce((a, s) => a + conGoce(s), 0);
    const nomina = redondear(fila.saldo);
    return { nomina, al: fila.al.slice(0, 10), en_proceso: enProceso, aprobadas_sin_reflejar: aprobadas, disponibles: redondear(nomina - enProceso - aprobadas) };
  }
  const VAC = D.vacaciones;
  const TIPOS_VAC = VAC.tipos;
  // como SolicitudVacaciones::partes(): vacaciones pagadas primero y luego los días sin goce de sueldo
  const partes = s => {
    const sg = s.dias_sin_goce || 0, tipo = sg <= 0 ? "vacaciones" : sg >= s.dias ? "sin_goce" : "mixta";
    return { fechas: s.fechas, seguidos: s.seguidos !== false, tipo, tipo_nombre: TIPOS_VAC[tipo], dias_vacaciones: s.dias - sg, dias_sin_goce: sg, vacaciones_hasta: s.vacaciones_hasta ?? null, sin_goce_desde: s.sin_goce_desde ?? null };
  };
  const vacEmpleado = (db, s) => ({
    id: s.id, folio: s.folio, ...partes(s), inicio: s.inicio, fin: s.fin, dias: s.dias, estado: s.estado,
    estado_nombre: VAC.para_empleado[s.estado] || s.estado, regreso: s.regreso, enviada: s.creada.slice(0, 10),
    jefe: s.jefe_empleado_id ? empleado(db, s.jefe_empleado_id)?.nombre ?? null : null,
    jefe_resuelto: s.jefe_resuelto?.slice(0, 10) ?? null, rh_resuelto: s.rh_resuelto?.slice(0, 10) ?? null,
    motivo: s.estado === "rechazada_jefe" ? s.jefe_motivo : s.estado === "rechazada_rh" ? s.rh_motivo : null,
  });

  // ================= Evaluaciones (App\Services\Evaluaciones) =================
  const EV = D.evaluacion;
  const CONDUCTAS = Object.keys(EV.conductas);
  const anioEv = () => +(K.evaluacion.anio || new Date().getFullYear());
  const VISIBLES = ["enviada", "confirmada", "impresa"];
  const seEvalua = e => !e.no_vino && !(K.evaluacion.excluir_turnos || []).map(String).includes(claveTurno(e.turno));
  const equipoDe = (db, jefe) => activos(db).filter(e => e.clave_supervisor === jefe.numero_nomina && e.id !== jefe.id && seEvalua(e))
    .sort((a, b) => a.nombre < b.nombre ? -1 : a.nombre > b.nombre ? 1 : 0);
  const jefeEv = (db, e) => !e.clave_supervisor || e.clave_supervisor === e.numero_nomina ? null : porNumero(db, e.clave_supervisor) || null;
  const deSuEquipo = (jefe, e) => e.clave_supervisor != null && e.clave_supervisor === jefe.numero_nomina && e.id !== jefe.id && seEvalua(e);
  const evDe = (db, empId) => db.evaluaciones.find(v => v.empleado_id === empId && v.anio === anioEv());
  function limpiarEv(datos) {
    const max = +K.evaluacion.metas_max || 5;
    let rec = datos.metas || [];
    if (!Array.isArray(rec)) rec = Object.keys(rec).sort((a, b) => a - b).map(k => rec[k]);
    const metas = [];
    for (const m of rec) {
      const nombre = String(m?.nombre ?? "").trim();
      const calif = m?.calif != null && m.calif !== "" ? +m.calif : null;
      const comentario = String(m?.comentario ?? "").trim() || null;
      if (nombre === "" && calif === null && comentario === null) continue;
      if (metas.length < max) metas.push({ nombre, calif, comentario });
    }
    const conductas = {};
    for (const k of CONDUCTAS) {
      const c = datos.conductas?.[k] || {};
      conductas[k] = { calif: c.calif != null && c.calif !== "" ? +c.calif : null, comentario: String(c.comentario ?? "").trim() || null };
    }
    return { metas, conductas, desarrollo: String(datos.desarrollo ?? "").trim() || null, comentario_final: String(datos.comentario_final ?? "").trim() || null };
  }
  function validarEv(datos) {
    const largo = (v, n) => v != null && String(v).length > n;
    const metas = datos.metas || [];
    if ((Array.isArray(metas) ? metas.length : Object.keys(metas).length) > (+K.evaluacion.metas_max || 5)) invalido("El texto es demasiado largo.");
    for (const m of Object.values(metas)) {
      if (largo(m?.nombre, 80) || largo(m?.comentario, 600)) invalido("El texto es demasiado largo.");
      if (m?.calif != null && m.calif !== "" && !(Number.isInteger(+m.calif) && +m.calif >= 1 && +m.calif <= 5)) invalido("La calificación va del 1 al 5.");
    }
    for (const c of Object.values(datos.conductas || {})) {
      if (largo(c?.comentario, 600)) invalido("El texto es demasiado largo.");
      if (c?.calif != null && c.calif !== "" && !(Number.isInteger(+c.calif) && +c.calif >= 1 && +c.calif <= 5)) invalido("La calificación va del 1 al 5.");
    }
    if (largo(datos.desarrollo, 1500) || largo(datos.comentario_final, 1000)) invalido("El texto es demasiado largo.");
  }
  function faltantesEv(ev) {
    const f = [];
    if (!ev.metas.length) f.push("Escribir al menos una meta de su puesto");
    for (const m of ev.metas) {
      if (m.calif === null) f.push(`Calificar la meta "${m.nombre || "sin nombre"}"`);
      else if (m.nombre === "") f.push(`Ponerle nombre a la meta con calificación ${m.calif}`);
    }
    for (const k of CONDUCTAS) if ((ev.conductas[k]?.calif ?? null) === null) f.push(`Calificar "${EV.conductas[k][0]}"`);
    return f;
  }
  function promedios(ev) {
    const prom = v => v.length ? redondear(v.reduce((a, b) => a + b, 0) / v.length) : null;
    const m = prom(ev.metas.map(x => x.calif).filter(c => c !== null));
    const c = prom(Object.values(ev.conductas).map(x => x.calif).filter(x => x !== null));
    ev.promedio_metas = m; ev.promedio_conductas = c;
    ev.promedio_final = m !== null && c !== null ? redondear((m + c) / 2) : (m ?? c);
  }
  const nivel = p => p ? EV.escala[Math.round(p)][0] : null;
  const respuestas = (db, ev) => ({
    folio: ev.folio ?? null, estado: ev.estado, metas: ev.metas || [], conductas: ev.conductas || {},
    desarrollo: ev.desarrollo ?? null, comentario_final: ev.comentario_final ?? null,
    promedio_metas: ev.promedio_metas ?? null, promedio_conductas: ev.promedio_conductas ?? null, promedio_final: ev.promedio_final ?? null,
    final_nivel: nivel(ev.promedio_final), enviada: ev.enviada?.slice(0, 10) ?? null, confirmada: ev.confirmada?.slice(0, 10) ?? null,
    evaluador: ev.evaluador_id ? empleado(db, ev.evaluador_id)?.nombre ?? null : null,
  });
  function guardarBorrador(db, jefe, e, datos) {
    validarEv(datos);
    let ev = evDe(db, e.id);
    if (!ev) { ev = { id: sigue(db, "eva"), empleado_id: e.id, anio: anioEv(), estado: "borrador" }; db.evaluaciones.push(ev); }
    if (ev.estado !== "borrador") return null;
    Object.assign(ev, limpiarEv(datos), { evaluador_id: jefe.id });
    promedios(ev);
    return ev;
  }

  // ================= Kiosco: /kiosko/api =================
  const VOTO_CAT = D.votos.categorias;
  function buscarEmpleado(db, numero) {
    const n = numNomina(numero);
    const e = db.empleados.find(x => x.numero_nomina === n);
    if (!e) falla(404, "No encontramos ese número. Revisa tu gafete.");
    if (e.no_vino) falla(403, "Tu acceso está en revisión. Acude a RH.");
    if (!e.nss) falla(403, "No tenemos registrado tu número de seguro social. Acude a RH.");
    const a = db.accesos[e.id];
    if (a?.hasta && new Date(a.hasta) > new Date()) {
      const min = Math.max(1, Math.ceil((new Date(a.hasta) - new Date()) / 60000));
      falla(423, `Acceso bloqueado por intentos fallidos. Intenta en ${min} ${min === 1 ? "minuto" : "minutos"} o acude a RH.`);
    }
    return e;
  }
  function registrarFallo(db, e) {
    const a = db.accesos[e.id] = db.accesos[e.id] || { fallos: 0, hasta: null };
    a.fallos++;
    if (a.fallos >= K.intentos) { a.fallos = 0; a.hasta = new Date(Date.now() + K.bloqueo_minutos * 60000).toISOString(); return 0; }
    return K.intentos - a.fallos;
  }
  const quedanTexto = q => q === 1 ? "queda 1 intento." : `quedan ${q} intentos.`;
  function antiguedad(ingreso) {
    const a = dia(ingreso), h = hoy12();
    let y = h.getFullYear() - a.getFullYear(), m = h.getMonth() - a.getMonth();
    if (h.getDate() < a.getDate()) m--;
    if (m < 0) { y--; m += 12; }
    const p = [];
    if (y) p.push(`${y} ${y === 1 ? "año" : "años"}`);
    if (m) p.push(`${m} ${m === 1 ? "mes" : "meses"}`);
    return p.length ? p.join(" y ") : "Menos de un mes";
  }
  const nombreDePila = n => n.trim().split(" ")[0];

  // Una semana de asistencia inventada: los días de su turno de 06:00 a 15:30 (9 h), un retardo, tiempo extra
  // un jueves y, la semana anterior, dos días de vacaciones. Mismo formato que App\Services\Prenomina::de().
  function prenominaDemo(e, semana, semanas) {
    const laborables = turno(e.turno).dias, semilla = +e.numero_nomina % 7, anterior = semana.inicio !== semanas[0].inicio;
    const dias = [0, 1, 2, 3, 4, 5, 6].map(i => {
      const f = masDias(dia(semana.inicio), i), iso = i + 1, trabaja = laborables.includes(iso);
      const d = { fecha: ymd(f), descanso: !trabaja, entrada: null, salida: null, incidencia: null, ordinarias: null, extra: null, extra_pago: null, dobles: null, triples: null };
      if (!trabaja) return d;
      if (anterior && (i === semilla % 5 || i === semilla % 5 + 1)) return { ...d, incidencia: "VAC" };
      Object.assign(d, { entrada: "06:00", salida: "15:30", ordinarias: 9 });
      if (!anterior && i === (semilla + 1) % 5) Object.assign(d, { entrada: "06:14", incidencia: "RE", ordinarias: 8.77 });
      if (!anterior && i === 3) Object.assign(d, { salida: "19:00", extra: 3.5, extra_pago: 3, dobles: 3 });
      return d;
    });
    const HORAS = ["ordinarias", "extra", "extra_pago", "dobles", "triples"];
    const totales = Object.fromEntries(HORAS.map(h => [h, Math.round(dias.reduce((a, d) => a + (d[h] || 0), 0) * 100) / 100]));
    const nombres = K.prenomina?.incidencias || {};
    const incidencias = Object.fromEntries([...new Set(dias.map(d => d.incidencia).filter(Boolean))].filter(c => nombres[c]).map(c => [c, nombres[c]]));
    return { semanas, semana, encontrado: true, dias, totales, incidencias };
  }

  function kiosko(db, metodo, ruta, datos, q) {
    const R = `${metodo} ${ruta}`;
    if (R === "POST identificar") {
      if (!/^\d{1,12}$/.test(datos.numero || "")) invalido("Ingresa tu número de empleado.");
      const e = buscarEmpleado(db, datos.numero);
      return { paso: "nss", nombre: nombreDePila(e.nombre) };
    }
    if (R === "POST entrar") {
      if (!/^\d{1,12}$/.test(datos.numero || "")) invalido("Ingresa tu número de empleado.");
      if (!/^\d{11}$/.test(datos.nss || "")) invalido("El número de seguro social tiene 11 dígitos.");
      const e = buscarEmpleado(db, datos.numero);
      if (e.nss !== datos.nss) {
        const quedan = registrarFallo(db, e);
        if (quedan === 0) falla(423, `Demasiados intentos. Tu acceso se bloqueó ${K.bloqueo_minutos} minutos. Si tu número de seguro social no coincide, acude a RH.`);
        falla(422, `El número de seguro social no coincide con el registrado en RH. Te ${quedanTexto(quedan)}`);
      }
      db.accesos[e.id] = { fallos: 0, hasta: null };
      db.sesionKiosko = e.id;
      return { ok: true, csrf: "demo" };
    }
    if (R === "POST salir") { db.sesionKiosko = null; return { ok: true, csrf: "demo" }; }

    const yo = db.sesionKiosko ? empleado(db, db.sesionKiosko) : null;
    if (!yo || yo.no_vino) { db.sesionKiosko = null; falla(401, "Unauthenticated."); }
    const anio = anioEv();

    if (R === "GET yo") {
      const equipo = equipoDe(db, yo);
      const enviadas = equipo.filter(e => VISIBLES.includes(evDe(db, e.id)?.estado)).length;
      const propia = evDe(db, yo.id);
      return {
        numero: yo.numero_nomina, nombre: yo.nombre, nombre_corto: nombreDePila(yo.nombre), puesto: yo.puesto, categoria: yo.categoria,
        seccion: yo.seccion, turno: yo.turno, horario: turno(yo.turno).horario, supervisor: yo.nombre_supervisor,
        ingreso: yo.fecha_ingreso, antiguedad: yo.fecha_ingreso ? antiguedad(yo.fecha_ingreso) : null, nss: mascara(yo.nss),
        a_cargo: aCargoDe(db, yo),
        por_autorizar: db.vacaciones.filter(s => s.jefe_empleado_id === yo.id && s.estado === "con_jefe").length
          + (db.permisos || []).filter(p => p.jefe_empleado_id === yo.id && p.estado === "con_jefe").length
          + (db.especiales || []).filter(p => p.jefe_empleado_id === yo.id && p.estado === "con_jefe").length,
        evaluacion: VISIBLES.includes(propia?.estado) ? propia.estado : (seEvalua(yo) && jefeEv(db, yo) ? "pendiente" : null),
        por_evaluar: equipo.length ? equipo.length - enviadas : null,
        // desde que lo pide hasta que RH lo valida o lo rechaza
        documentos_pendientes: (db.datos || []).filter(s => s.empleado_id === yo.id && s.estado === "pendiente" && s.documento).sort((a, b) => a.limite.localeCompare(b.limite))
          .map(s => ({ folio: s.folio, dato_nombre: DATOS.datos[s.dato].nombre, documento: s.documento, limite: s.limite, vencida: datoVencida(s) }))
          .concat((db.especiales || []).filter(p => p.empleado_id === yo.id && p.estado === "aprobado" && !p.recibida && p.fechas[0] <= ymd(new Date()))
            .map(p => ({ folio: p.folio, dato_nombre: `Permiso por ${D.especiales.tipos[p.tipo].toLowerCase()}`, documento: K.permisos_especiales[p.tipo].documento, limite: p.limite, vencida: actaVencida(p), permiso: true })))
          .concat((db.maternidad || []).filter(m => m.empleado_id === yo.id && m.estado === "en_rh" && m.inicio <= ymd(masDias(hoy12(), K.maternidad.aviso_dias)))
            .map(m => ({ folio: m.folio, dato_nombre: "Licencia de maternidad", documento: "incapacidad del IMSS", limite: m.inicio, vencida: m.inicio < ymd(new Date()), permiso: true }))),
        reportes_abiertos: (db.reportes || []).filter(r => r.empleado_id === yo.id && r.estado !== "cerrado").length,
        reportes_sin_leer: (db.reportes || []).filter(r => r.empleado_id === yo.id && r.sin_leer).length,
        caseta: esCaseta(db, yo),
        caseta_por_avisar: esCaseta(db, yo) ? (db.gafetes || []).filter(r => r.estado === "pagado").length : null,
        gafetes_listos: (db.gafetes || []).filter(r => r.empleado_id === yo.id && r.estado === "listo").sort((a, b) => a.id - b.id)
          .map(r => ({ folio: r.folio, que: r.que, que_nombre: D.gafetes.que[r.que][1], listo: r.listo })),
        sesion_segundos: K.sesion_minutos * 60,
      };
    }
    if (R === "POST sigo") return { ok: true };

    // ---- Vacaciones
    if (R === "GET vacaciones") {
      const mias = db.vacaciones.filter(s => s.empleado_id === yo.id).sort((a, b) => b.id - a.id).slice(0, 30);
      return { calendario: calendario(yo), solicitudes: mias.map(s => vacEmpleado(db, s)), jefe: jefeDe(db, yo)?.nombre ?? null, saldo: saldoDe(db, yo) };
    }
    if (R === "POST vacaciones") {
      // como el servidor: los días se tocan uno por uno (fechas); también acepta un periodo (inicio y fin)
      const f = /^\d{4}-\d{2}-\d{2}$/, porDia = Array.isArray(datos.fechas);
      if (porDia) {
        if (!datos.fechas.length) invalido("Selecciona en el calendario los días que quieres.");
        if (datos.fechas.length > 60) invalido("Puedes solicitar hasta 60 días a la vez.");
        if (!datos.fechas.every(x => f.test(String(x)))) invalido("Selecciona las fechas en el calendario.");
        if (new Set(datos.fechas).size !== datos.fechas.length) invalido("Seleccionaste el mismo día dos veces.");
      } else {
        if (!f.test(datos.inicio || "") || !f.test(datos.fin || "")) invalido("Selecciona las fechas en el calendario.");
        if (datos.fin < datos.inicio) invalido("El último día no puede ser antes del primero.");
      }
      if (!/^\d{11}$/.test(datos.nss || "")) invalido("Firma con tu número de seguro social (11 dígitos).");
      if (datos.sin_goce != null && typeof datos.sin_goce !== "boolean") invalido("El tipo de solicitud no es válido.");
      if (datos.tipo != null && !["vacaciones", "sin_goce"].includes(datos.tipo)) invalido("El tipo de solicitud no es válido.");
      const sinGoce = !!datos.sin_goce, soloSinGoce = datos.tipo === "sin_goce";   // permiso sin goce: no usa sus vacaciones
      if (yo.nss !== datos.nss) {
        const quedan = registrarFallo(db, yo);
        if (quedan === 0) { db.sesionKiosko = null; falla(423, `Demasiados intentos. Tu acceso se bloqueó ${K.bloqueo_minutos} minutos.`, { csrf: "demo" }); }
        falla(422, `El número de seguro social no coincide. Te ${quedanTexto(quedan)}`);
      }
      db.accesos[yo.id] = { ...(db.accesos[yo.id] || {}), fallos: 0 };
      const cal = calendario(yo);
      let c;
      if (porDia) {
        const ds = [...datos.fechas].sort(), una = ds.map(k => contar(k, k, cal.laborables));
        const bloqs = ds.filter((k, i) => una[i].bloqueados.length), buenas = ds.filter((k, i) => una[i].dias === 1);
        c = { dias: buenas.length, fechas: buenas, bloqueados: bloqs, noLaborables: ds.length - buenas.length - bloqs.length, regreso: una.at(-1).regreso };
      } else c = contar(datos.inicio, datos.fin, cal.laborables);
      if (c.bloqueados.length) invalido(`En esas fechas no se autorizan vacaciones (${String(bloqueados()[c.bloqueados[0]]).toLowerCase()}). Selecciona otras.`);
      if (c.noLaborables) invalido("Seleccionaste un día de descanso o festivo. Selecciona solo días que trabajas.");
      if (c.dias === 0) invalido("Las fechas seleccionadas son días de descanso. Selecciona al menos un día laboral.");
      const ini = c.fechas[0], fin = c.fechas.at(-1);
      if (ini < cal.primer_dia || fin > cal.ultimo_dia) invalido("Esas fechas ya no se pueden solicitar. Selecciona otras en el calendario.");
      const seguidos = contar(ini, fin, cal.laborables).fechas.join() === c.fechas.join();
      let con = 0;
      if (!soloSinGoce) {
        const saldo = saldoDe(db, yo);
        const alcanza = !saldo || c.dias <= saldo.disponibles;
        if (!alcanza && !sinGoce) invalido(`Solicitaste ${c.dias} días y tienes ${diasTexto(Math.max(0, saldo.disponibles))} disponibles. Selecciona menos días o solicita los que faltan sin goce de sueldo.`);
        if (sinGoce && !saldo) invalido("Tu saldo no está disponible por ahora. Solicita esas fechas como vacaciones.");
        if (sinGoce && alcanza) invalido("Te alcanzan tus días de vacaciones para esas fechas. Solicítalas como vacaciones.");
        con = alcanza ? c.dias : Math.floor(Math.round(Math.max(0, saldo.disponibles) * 100) / 100);
      }
      const reparto = { dias_sin_goce: c.dias - con, vacaciones_hasta: con > 0 ? c.fechas[con - 1] : null, sin_goce_desde: con < c.dias ? c.fechas[con] : null };
      const empalme = db.vacaciones.find(s => s.empleado_id === yo.id && ["con_jefe", "con_rh", "aprobada"].includes(s.estado) && s.fechas.some(x => c.fechas.includes(x)));
      if (empalme) invalido(`Ya tienes una solicitud en esas fechas (folio ${empalme.folio}).`);
      const especial = (db.especiales || []).find(p => p.empleado_id === yo.id && PE_VIG.includes(p.estado) && p.fechas.some(x => c.fechas.includes(x)));
      if (especial) invalido(`Ya tienes un permiso en esas fechas (folio ${especial.folio}).`);
      const jefe = jefeDe(db, yo);
      const id = sigue(db, "vac");
      const s = { id, folio: folio("VAC", id), empleado_id: yo.id, ...reparto, inicio: ini, fin, fechas: c.fechas, seguidos, dias: c.dias, regreso: c.regreso,
        estado: jefe ? "con_jefe" : "con_rh", jefe_empleado_id: jefe?.id ?? null, creada: ahora() };
      db.vacaciones.push(s);
      return new Respuesta(201, { ...vacEmpleado(db, s), jefe: jefe?.nombre ?? null });
    }
    let mc = ruta.match(/^vacaciones\/(\d+)\/cancelar$/);
    if (metodo === "POST" && mc) {   // como VacacionesController::cancelar: solo la propia y mientras nadie la aprueba
      const s = db.vacaciones.find(x => x.id === +mc[1]);
      if (!s) falla(404, "No se encontró.");
      if (s.empleado_id !== yo.id) falla(403, "Esta solicitud no es tuya.");
      if (!["con_jefe", "con_rh"].includes(s.estado)) falla(409, s.estado === "aprobada" ? "Esta solicitud ya está aprobada y ya no se puede cancelar aquí. Habla con tu supervisor o con RH." : "Esta solicitud ya no está en proceso.");
      s.estado = "cancelada";
      return { ok: true, estado: s.estado };
    }
    if (R === "GET equipo/vacaciones") {
      if (!(aCargoDe(db, yo) > 0 || db.vacaciones.some(s => s.jefe_empleado_id === yo.id))) falla(403, "Esta opción es para quien tiene personal a cargo.");
      const base = db.vacaciones.filter(s => s.jefe_empleado_id === yo.id);
      const NOMBRE = { con_rh: "En RH", rechazada_jefe: "Rechazaste", rechazada_rh: "Rechazada por RH" };
      const fila = s => { const e = empleado(db, s.empleado_id); return {
        id: s.id, folio: s.folio, ...partes(s), nombre: e.nombre, numero: e.numero_nomina, puesto: e.puesto, inicio: s.inicio, fin: s.fin, regreso: s.regreso,
        dias: s.dias, enviada: s.creada.slice(0, 10), estado: s.estado,
        estado_nombre: s.estado === "aprobada" ? (s.rh_resuelto ? "Aprobada por RH" : "Aprobaste") : NOMBRE[s.estado] || VAC.para_empleado[s.estado] || s.estado }; };
      return {
        pendientes: base.filter(s => s.estado === "con_jefe").sort((a, b) => a.inicio.localeCompare(b.inicio)).map(fila),
        resueltas: base.filter(s => s.estado !== "con_jefe").sort((a, b) => (b.jefe_resuelto || "").localeCompare(a.jefe_resuelto || "") || b.id - a.id).slice(0, 10).map(fila),
      };
    }
    let m = ruta.match(/^equipo\/vacaciones\/(\d+)\/(autorizar|rechazar)$/);
    if (metodo === "POST" && m) {
      if (m[2] === "rechazar" && !String(datos.motivo || "").trim()) invalido("Elige el motivo del rechazo.");
      const s = db.vacaciones.find(x => x.id === +m[1]);
      if (!s) falla(404, "No se encontró.");
      if (s.jefe_empleado_id !== yo.id) falla(403, "Esta solicitud no es de tu equipo.");
      if (s.estado !== "con_jefe") falla(409, "Esta solicitud ya se resolvió.");
      // la aprobación del jefe es la final; RH la ve en su reporte
      Object.assign(s, m[2] === "autorizar" ? { estado: "aprobada", jefe_resuelto: ahora() } : { estado: "rechazada_jefe", jefe_resuelto: ahora(), jefe_motivo: String(datos.motivo).slice(0, 300) });
      return { ok: true, estado: s.estado };
    }

    // ---- Permisos por horas: llegar tarde o salir temprano; los aprueba el jefe directo
    if (R === "GET permisos") {
      const desde = ymd(masDias(hoy12(), -30));
      return { opciones: opcionesPh(db, yo), horario: turno(yo.turno).horario, jefe: jefeDe(db, yo)?.nombre ?? null, motivos: PH_MOTIVOS,
        permisos: (db.permisos || []).filter(p => p.empleado_id === yo.id && (p.estado === "con_jefe" || p.fecha >= desde)).sort((a, b) => b.id - a.id).slice(0, 10).map(p => permisoDatos(db, p)) };
    }
    if (R === "POST permisos") {
      if (!PH_TIPOS[datos.tipo]) invalido("Elige el permiso.");
      if (!/^\d{4}-\d{2}-\d{2}$/.test(datos.fecha || "")) invalido("Elige el día.");
      if (!Number.isInteger(datos.minutos)) invalido("Elige la hora.");
      if (!PH_MOTIVOS.includes(datos.motivo)) invalido("Elige el motivo.");
      const jefe = jefeDe(db, yo);
      if (!jefe) falla(422, "No encontramos a tu jefe en la plantilla. Pide este permiso en RH.");
      const d = opcionesPh(db, yo)[datos.tipo].find(x => x.fecha === datos.fecha);
      if (!d) falla(422, "Ese día ya no se puede elegir. Elige otro.");
      if (d.ocupado) falla(422, `Ya pediste ${PH_TIPOS[datos.tipo].toLowerCase()} ese día (folio ${d.ocupado}).`);
      const h = d.horas.find(x => x.minutos === datos.minutos);
      if (!h) falla(422, "Esa hora ya pasó o no se puede elegir. Elige otra.");
      const id = sigue(db, "per"), mo = momentoPh(horarioPh(yo.turno), datos.tipo, datos.fecha, h.minutos);
      const p = { id, folio: folio("PER", id), empleado_id: yo.id, tipo: datos.tipo, fecha: datos.fecha, minutos: h.minutos, hora: h.hora,
        momento: mo ? momentoTxt(mo) : null, motivo: datos.motivo, estado: "con_jefe", jefe_empleado_id: jefe.id, creada: ahora() };
      (db.permisos = db.permisos || []).push(p);
      return new Respuesta(201, permisoDatos(db, p));
    }
    if (R === "GET equipo/permisos") {
      if (!(aCargoDe(db, yo) > 0 || (db.permisos || []).some(p => p.jefe_empleado_id === yo.id))) falla(403, "Esta opción es para quien tiene personal a cargo.");
      const base = (db.permisos || []).filter(p => p.jefe_empleado_id === yo.id);
      const fila = p => { const e = empleado(db, p.empleado_id); return { ...permisoDatos(db, p), nombre: e.nombre, numero: e.numero_nomina, puesto: e.puesto,
        estado_jefe: p.estado === "aprobado" ? "Aprobaste" : p.estado === "rechazado" ? "Rechazaste" : "Por aprobar" }; };
      return {
        pendientes: base.filter(p => p.estado === "con_jefe").sort((a, b) => a.fecha.localeCompare(b.fecha) || (a.momento || "").localeCompare(b.momento || "")).map(fila),
        resueltas: base.filter(p => p.estado !== "con_jefe").sort((a, b) => (b.jefe_resuelto || "").localeCompare(a.jefe_resuelto || "") || b.id - a.id).slice(0, 10).map(fila),
      };
    }
    if ((m = R.match(/^POST equipo\/permisos\/(\d+)\/(autorizar|rechazar)$/))) {
      if (m[2] === "rechazar" && !String(datos.motivo || "").trim()) invalido("Elige el motivo del rechazo.");
      const p = (db.permisos || []).find(x => x.id === +m[1]);
      if (!p) falla(404, "No se encontró.");
      if (p.jefe_empleado_id !== yo.id) falla(403, "Este permiso no es de tu equipo.");
      if (p.estado !== "con_jefe") falla(409, "Este permiso ya se resolvió.");
      Object.assign(p, m[2] === "autorizar" ? { estado: "aprobado", jefe_resuelto: ahora() } : { estado: "rechazado", jefe_resuelto: ahora(), jefe_motivo: String(datos.motivo).slice(0, 300) });
      return { ok: true, estado: p.estado };
    }

    // ---- Te escuchamos
    if (R === "GET reportes") return { reportes: repVigentes(db, 30).filter(r => r.empleado_id === yo.id).slice(0, 30).map(r => repDatos(db, r)) };
    if (R === "POST reportes") {
      const X = D.reportes, com = String(datos.comentario || "").trim();
      if (!X.temas[datos.tema]) invalido("Selecciona el tema.");
      if (!X.temas[datos.tema][1].includes(datos.motivo)) invalido("Selecciona el motivo.");
      const conCuando = X.con_cuando.includes(datos.tema), conRuta = X.con_ruta.includes(datos.motivo);
      if (conCuando && !X.cuando.includes(datos.cuando)) invalido("Selecciona cuándo ocurrió.");
      if (conRuta && !X.rutas.includes(datos.ruta)) invalido("Selecciona tu ruta.");
      if (datos.tema === "quejas" && !com) invalido("Cuéntanos qué pasó.");
      if (com.length > 500) invalido("El texto es demasiado largo.");
      const id = sigue(db, "tkt");
      const r = { id, folio: folio("TKT", id), empleado_id: yo.id, tema: datos.tema, motivo: datos.motivo, cuando: conCuando ? datos.cuando : null, ruta: conRuta ? datos.ruta : null,
        comentario: com || null, estado: "nuevo", respuestas: [], creada: ahora() };
      (db.reportes = db.reportes || []).push(r);
      return new Respuesta(201, repDatos(db, r));
    }
    if ((m = R.match(/^POST reportes\/(\d+)\/leido$/))) {
      const r = (db.reportes || []).find(x => x.id === +m[1] && x.empleado_id === yo.id);
      if (!r) falla(404, "No se encontró.");
      r.sin_leer = false;
      return { ok: true };
    }

    // ---- Licencia de maternidad: directo a RH
    if (R === "GET maternidad") {
      const a = matAbierta(db, yo);
      return { abierta: a ? matDatos(db, a) : null, desde: ymd(hoy12()), hasta: ymd(masDias(hoy12(), 290)), dias_antes: K.maternidad.dias_antes, dias_despues: K.maternidad.dias_despues };
    }
    if (R === "POST maternidad") {
      const f = String(datos.fecha_parto || "");
      if (!/^\d{4}-\d{2}-\d{2}$/.test(f) || f < ymd(hoy12()) || f > ymd(masDias(hoy12(), 290))) invalido("Elige en el calendario tu fecha probable de parto.");
      const ya = matAbierta(db, yo); if (ya) falla(422, `Ya tienes una licencia de maternidad (folio ${ya.folio}).`);
      const id = sigue(db, "mat"), parto = new Date(f + "T12:00");
      const m = { id, folio: folio("MAT", id), empleado_id: yo.id, fecha_parto: f, inicio: ymd(masDias(parto, -K.maternidad.dias_antes)), fin: ymd(masDias(parto, K.maternidad.dias_despues - 1)), estado: "en_rh", creada: ahora() };
      (db.maternidad = db.maternidad || []).push(m);
      return new Respuesta(201, matDatos(db, m));
    }
    if ((m = R.match(/^POST maternidad\/(\d+)\/cancelar$/))) {
      const l = (db.maternidad || []).find(x => x.id === +m[1] && x.empleado_id === yo.id);
      if (!l) falla(404, "No se encontró.");
      if (l.estado !== "en_rh") falla(409, "RH ya la registró. Si hay un cambio, acude a RH.");
      l.estado = "cancelada";
      return { ok: true };
    }

    // ---- Permisos especiales: matrimonio y fallecimiento
    if (R === "GET especiales") {
      const desde = ymd(masDias(hoy12(), -30));
      return { opciones: opcionesPe(db, yo), tipos: K.permisos_especiales, familiares: D.especiales.familiares, jefe: jefeDe(db, yo)?.nombre ?? null,
        permisos: (db.especiales || []).filter(p => p.empleado_id === yo.id && (p.estado === "con_jefe" || (p.estado === "aprobado" && !p.recibida) || p.fechas.at(-1) >= desde)).sort((a, b) => b.id - a.id).slice(0, 10).map(p => especialDatos(db, p)) };
    }
    if (R === "POST especiales") {
      const cfg = K.permisos_especiales[datos.tipo];
      if (!D.especiales.tipos[datos.tipo]) invalido("Elige el permiso.");
      if (datos.tipo === "fallecimiento" && !D.especiales.familiares.includes(datos.familiar)) invalido("Elige quién falleció.");
      const jefe = jefeDe(db, yo);
      if (!jefe) falla(422, "No encontramos a tu jefe en la plantilla. Pide este permiso en RH.");
      const d = opcionesPe(db, yo)[datos.tipo].find(x => x.fecha === datos.fecha);
      if (!d) falla(422, "Ese día no se puede elegir. Elige otro.");
      if (d.ocupado) falla(422, `Ya tienes una solicitud ese día (folio ${d.ocupado}).`);
      const id = sigue(db, "esp"), ultimo = new Date(d.fechas.at(-1) + "T12:00"), hoy = hoy12();
      const p = { id, folio: folio("ESP", id), empleado_id: yo.id, tipo: datos.tipo, fechas: d.fechas, familiar: datos.tipo === "fallecimiento" ? datos.familiar : null, estado: "con_jefe",
        jefe_empleado_id: jefe.id, limite: habilesDespues(ultimo > hoy ? ultimo : hoy, cfg.dias_documento, turno(yo.turno).dias), creada: ahora() };
      (db.especiales = db.especiales || []).push(p);
      return new Respuesta(201, especialDatos(db, p));
    }
    if (R === "GET equipo/especiales") {
      const base = (db.especiales || []).filter(p => p.jefe_empleado_id === yo.id);
      if (!(aCargoDe(db, yo) > 0 || base.length)) falla(403, "Esta opción es para quien tiene personal a cargo.");
      const fila = p => { const e = empleado(db, p.empleado_id); return { ...especialDatos(db, p), nombre: e.nombre, numero: e.numero_nomina, puesto: e.puesto }; };
      return { pendientes: base.filter(p => p.estado === "con_jefe").sort((a, b) => a.fechas[0].localeCompare(b.fechas[0])).map(fila),
        resueltas: base.filter(p => p.estado !== "con_jefe").sort((a, b) => (b.jefe_resuelto || "").localeCompare(a.jefe_resuelto || "") || b.id - a.id).slice(0, 10).map(fila) };
    }
    if ((m = R.match(/^POST equipo\/especiales\/(\d+)\/(autorizar|rechazar)$/))) {
      if (m[2] === "rechazar" && !String(datos.motivo || "").trim()) invalido("Elige el motivo del rechazo.");
      const p = (db.especiales || []).find(x => x.id === +m[1]);
      if (!p) falla(404, "No se encontró.");
      if (p.jefe_empleado_id !== yo.id) falla(403, "Este permiso no es de tu equipo.");
      if (p.estado !== "con_jefe") falla(409, "Este permiso ya se resolvió.");
      Object.assign(p, { estado: m[2] === "autorizar" ? "aprobado" : "rechazado", jefe_resuelto: ahora(), ...(m[2] === "rechazar" ? { jefe_motivo: String(datos.motivo).slice(0, 300) } : {}) });
      return { ok: true, estado: p.estado };
    }

    // ---- Cartas
    const CARTAS = D.cartas;
    const cartaEmpleado = c => ({ id: c.id, folio: c.folio, tramite: c.tramite, carta: CARTAS.tramites[c.tramite][0], dirigida: destino(c), estado: c.estado, estado_nombre: CARTAS.para_empleado[c.estado], pedida: c.creada.slice(0, 10) });
    if (R === "GET cartas") {
      const desde = haceDias(15, 0);
      return { cartas: db.cartas.filter(c => c.empleado_id === yo.id && (c.estado === "por_imprimir" || c.creada >= desde)).sort((a, b) => b.id - a.id).slice(0, 10).map(cartaEmpleado) };
    }
    if (R === "POST cartas") {
      if (!CARTAS.tramites[datos.tramite]) invalido("Selecciona el trámite de tu carta.");
      const p = db.cartas.find(c => c.empleado_id === yo.id && c.tramite === datos.tramite && c.estado === "por_imprimir");
      if (p) invalido(`Ya pediste esta carta y RH aún no la imprime (folio ${p.folio}). Recógela en la oficina de RH.`);
      const id = sigue(db, "car");
      const c = { id, folio: folio("CAR", id), empleado_id: yo.id, tramite: datos.tramite, constancia: CARTAS.tramites[datos.tramite][2], dirigida: CARTAS.escribe.includes(datos.tramite) ? String(datos.dirigida || "").replace(/\s+/g, " ").trim().slice(0, 120) || null : null, estado: "por_imprimir", creada: ahora() };
      db.cartas.push(c);
      return new Respuesta(201, cartaEmpleado(c));
    }

    // ---- Prenómina: en el servidor sale del PDF semanal de nómina; aquí se inventa la última semana cerrada
    // (y las anteriores si kiosko.prenomina.semanas > 1), siempre igual (depende del número y de la fecha)
    if (R === "GET prenomina") {
      if (q.semana && !/^\d{4}-\d{2}-\d{2}$/.test(q.semana)) invalido("La semana no es válida.");
      const lunes = masDias(hoy12(), -(isoDia(hoy12()) - 1) - 7);
      const semanas = Array.from({ length: Math.max(1, K.prenomina?.semanas || 1) }, (_, i) => ({ inicio: ymd(masDias(lunes, -7 * i)), fin: ymd(masDias(lunes, -7 * i + 6)) }));
      const semana = q.semana ? semanas.find(s => s.inicio === q.semana) || null : semanas[0];
      if (!semana) return { semanas, semana: null, encontrado: false, dias: [], totales: null, incidencias: {} };
      return prenominaDemo(yo, semana, semanas);
    }

    // ---- Datos personales (domicilio, teléfono, hijos): los valida RH
    if (R === "GET datos") {
      const desde = haceDias(30, 0);
      return {
        solicitudes: (db.datos || []).filter(s => s.empleado_id === yo.id && (s.estado === "pendiente" || s.rh_resuelto >= desde)).sort((a, b) => b.id - a.id).slice(0, 20).map(datoEmpleado),
        actuales: { domicilio: domicilioDe(yo), telefono: yo.telefono ?? null },
        dias_para_documentos: diasDocs(),
        limite_si_pide_hoy: habilesDespues(hoy12(), diasDocs(), turno(yo.turno).dias),
      };
    }
    if (R === "POST datos") {
      const dato = datos.dato, v = datos.valor;
      if (!DATOS.datos[dato]) invalido("Selecciona qué dato quieres cambiar.");
      if (v == null || v === "") invalido("Escribe el dato nuevo.");
      if (dato === "telefono" && !/^\d{10}$/.test(String(v))) invalido("El teléfono debe tener 10 dígitos.");
      if (dato === "domicilio" && String(v).trim().length < 10) invalido("Escribe tu domicilio completo: calle, número, colonia y código postal.");
      if (dato === "domicilio" && String(v).length > 300) invalido("El domicilio es demasiado largo.");
      if (dato === "hijos" && !(Number.isInteger(v) && v >= 0 && v <= 20)) invalido("Selecciona cuántos hijos tienes.");
      db.datos = db.datos || [];
      const p = db.datos.find(s => s.empleado_id === yo.id && s.dato === dato && s.estado === "pendiente");
      if (p) invalido(`Ya pediste cambiar este dato y RH aún no lo valida (folio ${p.folio}).`);
      const documento = DATOS.datos[dato].documento, id = sigue(db, "dat");
      const s = { id, folio: folio("DAT", id), empleado_id: yo.id, dato, documento,
        valor_anterior: dato === "domicilio" ? domicilioDe(yo) : dato === "telefono" ? yo.telefono ?? null : null,
        valor_nuevo: dato === "domicilio" ? String(v).replace(/\s+/g, " ").trim() : String(v),
        limite: documento ? habilesDespues(hoy12(), diasDocs(), turno(yo.turno).dias) : null, estado: "pendiente", creada: ahora() };
      db.datos.push(s);
      return new Respuesta(201, datoEmpleado(s));
    }

    // ---- Gafete y acceso perdidos: RH hace la solicitud de pago y caseta lo ve
    const gafeteEmpleado = r => ({ id: r.id, folio: r.folio, que: r.que, que_nombre: D.gafetes.que[r.que][1], estado: r.estado, estado_nombre: D.gafetes.para_empleado[r.estado],
      reportado: ymd(new Date(r.creada)), creado: r.creada, listo: r.listo ? ymd(new Date(r.listo)) : null, entregado: r.entregado ? ymd(new Date(r.entregado)) : null });
    if (R === "GET gafetes") {
      return { reportes: gafVigentes(db, 30).filter(r => r.empleado_id === yo.id).sort((a, b) => b.id - a.id).slice(0, 10).map(gafeteEmpleado) };
    }
    if (R === "POST gafetes") {
      if (!D.gafetes.que[datos.que]) invalido("Selecciona qué perdiste.");
      db.gafetes = db.gafetes || [];
      const p = db.gafetes.find(r => r.empleado_id === yo.id && GAF_ABIERTOS.includes(r.estado));
      if (p) invalido(p.estado === "pendiente" ? `Ya lo reportaste y RH aún no lo atiende (folio ${p.folio}).`
        : p.estado === "listo" ? `Tu reposición ya está lista: pasa a caseta por ella (folio ${p.folio}).` : `Ya lo reportaste y sigue en trámite (folio ${p.folio}).`);
      const id = sigue(db, "gaf"), r = { id, folio: folio("GAF", id), empleado_id: yo.id, que: datos.que, estado: "pendiente", creada: ahora() };
      db.gafetes.push(r);
      return new Respuesta(201, gafeteEmpleado(r));
    }

    // ---- Perfil caseta: quién perdió su gafete; avisa que el nuevo está listo y lo entrega
    if (R === "GET caseta" || R.startsWith("POST caseta/")) { if (!esCaseta(db, yo)) falla(403, "Esta opción es solo para el personal de caseta."); }
    if (R === "GET caseta") {
      const dias = K.caseta.dias_entregados;
      // permisos aprobados de hoy y de la madrugada siguiente (turnos de noche)
      const hoy = ymd(new Date()), man = ymd(masDias(new Date(), 1));
      const permisos = (db.permisos || []).filter(p => p.estado === "aprobado" && (p.momento ? p.momento >= `${hoy} 00:00` && p.momento <= `${man} 06:00` : p.fecha === hoy))
        .sort((a, b) => (a.momento || "").localeCompare(b.momento || "")).map(p => { const e = empleado(db, p.empleado_id);
          return { ...permisoDatos(db, p), momento: p.momento, empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: turno(e.turno).nombre } }; });
      return { permisos, dias_entregados: dias, gafetes: gafVigentes(db, dias).sort((a, b) => b.id - a.id).map(r => {
        const e = empleado(db, r.empleado_id);
        return { id: r.id, folio: r.folio, que: r.que, que_nombre: D.gafetes.que[r.que][1], estado: r.estado, reportado: r.creada, pagado: r.pagado || null,
          listo: r.listo || null, listo_quien: r.listo_por ? empleado(db, r.listo_por)?.nombre ?? null : null,
          entregado: r.entregado || null, entregado_quien: r.entregado_por ? empleado(db, r.entregado_por)?.nombre ?? null : null,
          empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: turno(e.turno).nombre } };
      }) };
    }
    if ((m = R.match(/^POST caseta\/gafetes\/(\d+)\/(listo|entregado)$/))) {
      const r = (db.gafetes || []).find(x => x.id === +m[1]);
      if (!r) falla(404, "No se encontró.");
      const puede = m[2] === "listo" ? r.estado === "pagado" : r.estado === "pagado" || r.estado === "listo";
      if (!puede) falla(409, r.estado === "pendiente" || r.estado === "pago_solicitado" ? "Todavía no está pagado en Laborales." : r.estado === "entregado" ? "Ya se había entregado." : "Ya se había avisado que está listo.");
      if (m[2] === "listo") Object.assign(r, { estado: "listo", listo: ahora(), listo_por: yo.id });
      else Object.assign(r, { estado: "entregado", entregado: ahora(), entregado_por: yo.id });
      return { ok: true };
    }

    // ---- Votos
    if (R === "GET votos") {
      const p = periodo();
      const votos = {};
      for (const cat of Object.keys(VOTO_CAT)) {
        const v = db.votos.find(x => x.empleado_id === yo.id && x.periodo === p && x.categoria === cat);
        votos[cat] = v ? { folio: v.folio, nombre: empleado(db, v.nominado_id)?.nombre ?? null } : null;
      }
      return { periodo: p, mes: nombreMes(p), votos };
    }
    if (R === "GET votos/buscar") {
      if (!VOTO_CAT[q.categoria]) invalido("Selecciona la categoría.");
      const texto = normalizar(q.q || "");
      if (texto.length < 2) return { personas: [] };
      const palabras = texto.split(" "), sup = q.categoria === "supervisor", jefes = aCargo(db);
      const res = activos(db).filter(e => e.nombre && e.id !== yo.id && !!jefes[e.numero_nomina] === sup)
        .map(e => ({ e, clave: normalizar(e.nombre) })).filter(x => palabras.every(w => x.clave.includes(w)))
        .sort((a, b) => (a.clave.startsWith(texto) ? 0 : 1) - (b.clave.startsWith(texto) ? 0 : 1) || a.clave.localeCompare(b.clave));
      return { personas: res.slice(0, 8).map(x => ({ id: x.e.id, nombre: x.e.nombre })) };
    }
    if (R === "POST votos") {
      const cat = datos.categoria;
      if (!VOTO_CAT[cat]) invalido("Selecciona la categoría.");
      if (!Number.isInteger(+datos.nominado_id)) invalido("Selecciona a la persona.");
      const n = empleado(db, datos.nominado_id);
      if (!n || n.no_vino) invalido("Esa persona no aparece en la plantilla. Búscala de nuevo.");
      if (n.id === yo.id) invalido("No puedes votar por ti.");
      const esSup = aCargoDe(db, n) > 0;
      if (cat === "supervisor" ? !esSup : esSup) invalido(cat === "supervisor" ? "Esa persona no tiene gente a cargo: vota por ella como compañero destacado." : "Esa persona tiene gente a cargo: vota por ella como supervisor destacado.");
      const p = periodo();
      const ya = db.votos.find(v => v.empleado_id === yo.id && v.categoria === cat && v.periodo === p);
      if (ya) invalido(`Ya votaste este mes por ${empleado(db, ya.nominado_id)?.nombre} como ${VOTO_CAT[cat].toLowerCase()}.`);
      const id = sigue(db, "vot");
      const v = { id, folio: folio("VOT", id), periodo: p, categoria: cat, empleado_id: yo.id, nominado_id: n.id, creada: ahora() };
      db.votos.push(v);
      return new Respuesta(201, { folio: v.folio, categoria: cat, nombre: n.nombre });
    }

    // ---- Evaluaciones
    if (R === "GET evaluaciones/equipo") {
      return {
        anio, formato: EV.formato,
        personas: equipoDe(db, yo).map(e => { const ev = evDe(db, e.id); return { id: e.id, nombre: e.nombre, puesto: e.puesto, estado: ev?.estado ?? "sin_iniciar", folio: ev?.folio ?? null, promedio_final: ev?.promedio_final ?? null }; }),
      };
    }
    m = ruta.match(/^evaluaciones\/equipo\/(\d+)(\/enviar)?$/);
    if (m) {
      const e = empleado(db, m[1]);
      if (!e) falla(404, "No se encontró.");
      if (!deSuEquipo(yo, e)) falla(403, "Esta persona no está en tu equipo.");
      if (metodo === "GET" && !m[2]) {
        const ev = evDe(db, e.id) || { ...limpiarEv({}), estado: "borrador" };
        return { anio, persona: { id: e.id, nombre: e.nombre, puesto: e.puesto, numero: e.numero_nomina }, evaluacion: { ...respuestas(db, ev), faltantes: faltantesEv(ev) } };
      }
      if (metodo === "PUT" && !m[2]) {
        const ev = guardarBorrador(db, yo, e, datos);
        if (!ev) invalido("Esta evaluación ya se envió y no se puede cambiar.");
        return { evaluacion: { ...respuestas(db, ev), faltantes: faltantesEv(ev) } };
      }
      if (metodo === "POST" && m[2]) {
        const ev = guardarBorrador(db, yo, e, datos);
        if (!ev) invalido("Esta evaluación ya se envió.");
        const f = faltantesEv(ev);
        if (f.length) falla(422, `Falta: ${f.join("; ")}.`, { faltantes: f });
        Object.assign(ev, { estado: "enviada", enviada: ahora(), folio: ev.folio || folio("EVA", ev.id) });
        return { evaluacion: respuestas(db, ev) };
      }
    }
    if (R === "GET evaluaciones/mia") {
      const ev = evDe(db, yo.id);
      const visible = VISIBLES.includes(ev?.estado) ? ev : null;
      return { anio, formato: EV.formato, evaluacion: visible ? respuestas(db, visible) : null, jefe: visible ? null : (seEvalua(yo) ? jefeEv(db, yo)?.nombre ?? null : null) };
    }
    if (R === "POST evaluaciones/mia/confirmar") {
      const ev = evDe(db, yo.id);
      if (!ev || ev.estado !== "enviada") invalido("No tienes una evaluación por confirmar.");
      Object.assign(ev, { estado: "confirmada", confirmada: ahora() });
      return { evaluacion: respuestas(db, ev) };
    }
    falla(404, "No se encontró.");
  }

  // ================= Panel: /admin/api =================
  const PANEL = D.panel;
  const paraPanel = u => ({
    id: u.id, nombre: u.nombre, usuario: u.usuario, rol: u.rol, rol_nombre: PANEL.roles[u.rol] || u.rol,
    secciones: u.rol === "super_admin" ? Object.keys(PANEL.secciones) : Object.keys(PANEL.secciones).filter(s => (u.secciones || []).includes(s)),
  });
  const puede = (u, s) => u.rol === "super_admin" || (!PANEL.solo_super.includes(s) && (u.secciones || []).includes(s));
  const SECCION_DE = { empleados: "empleados", importaciones: "integraciones", vacaciones: "vacaciones", reportes: "reportes", cartas: "cartas", datos: "datos", gafetes: "gafetes", votos: "votos", evaluaciones: "evaluaciones", usuarios: "usuarios", equipos: "equipos", caseta: "caseta" };
  const COLS = D.importacion.columnas;
  const datosEmp = e => { const d = {}; for (const c of COLS) d[c] = e[c] ?? null; d.rfc = mascara(d.rfc); d.nss = mascara(d.nss); return d; };

  async function admin(db, metodo, ruta, datos, q) {
    const u = db.sesionPanel ? usuario(db, db.sesionPanel) : null;
    if (!u || !u.activo) { db.sesionPanel = null; setTimeout(() => location.replace("entrar.html"), 50); falla(401, "Unauthenticated."); }
    const seccion = SECCION_DE[ruta.split("/")[0]];
    if (seccion && !puede(u, seccion)) falla(403, "No tienes permiso para esta sección.");
    const R = `${metodo} ${ruta}`;
    let m;

    // ---- Empleados
    if (R === "GET empleados") {
      const t = String(q.q || "").trim().toLowerCase();
      const lista = db.empleados.filter(e => !t || [e.numero_nomina, e.nombre, e.puesto, e.seccion].some(v => String(v ?? "").toLowerCase().includes(t)))
        .sort((a, b) => a.nombre < b.nombre ? -1 : a.nombre > b.nombre ? 1 : 0);
      const paginas = Math.max(1, Math.ceil(lista.length / 50)), pagina = Math.min(Math.max(1, +q.page || 1), paginas);
      const jefes = aCargo(db);
      return { total_plantilla: db.empleados.length, total: lista.length, pagina, paginas,
        empleados: lista.slice((pagina - 1) * 50, pagina * 50).map(e => ({ id: e.id, datos: datosEmp(e), a_cargo: jefes[e.numero_nomina] || 0, no_vino: !!e.no_vino })) };
    }
    if ((m = ruta.match(/^empleados\/(\d+)$/)) && metodo === "GET") {
      const e = empleado(db, m[1]);
      if (!e) falla(404, "No se encontró.");
      return { id: e.id, datos: datosEmp(e), no_vino: !!e.no_vino, actualizado: e.actualizado,
        cambios: (e.cambios || []).slice(-10).reverse().map(c => { const o = ["rfc", "nss"].includes(c.campo); return { campo: c.campo, antes: o ? null : c.antes, despues: o ? null : c.despues, oculto: o, fecha: c.fecha }; }) };
    }

    // ---- Vacaciones
    if (R === "GET vacaciones") {
      const todas = [...db.vacaciones].sort((a, b) => b.id - a.id).slice(0, 500);
      const act = todas.filter(s => ["con_jefe", "con_rh", "aprobada"].includes(s.estado));
      return {
        estados: VAC.para_rh,
        solicitudes: todas.map(s => {
          const e = empleado(db, s.empleado_id);
          const cruces = ["con_jefe", "con_rh"].includes(s.estado) && e.seccion
            ? act.filter(o => o.id !== s.id && o.empleado_id !== s.empleado_id && empleado(db, o.empleado_id).seccion === e.seccion && o.fechas.some(x => s.fechas.includes(x)))
              .map(o => ({ nombre: empleado(db, o.empleado_id).nombre, inicio: o.inicio, fin: o.fin, fechas: o.fechas, estado: VAC.para_rh[o.estado] }))
            : [];
          return {
            id: s.id, folio: s.folio, estado: s.estado, ...partes(s),
            empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: e.turno },
            inicio: s.inicio, fin: s.fin, regreso: s.regreso, dias: s.dias, enviada: s.creada,
            jefe: s.jefe_empleado_id ? empleado(db, s.jefe_empleado_id)?.nombre ?? null : null,
            jefe_resuelto_en: s.jefe_resuelto ?? null, jefe_motivo: s.jefe_motivo ?? null,
            rh_quien: s.rh_user_id ? usuario(db, s.rh_user_id)?.nombre ?? null : null, rh_resuelto_en: s.rh_resuelto ?? null, rh_motivo: s.rh_motivo ?? null,
            cruces,
          };
        }),
      };
    }
    if ((m = ruta.match(/^vacaciones\/(\d+)\/(aprobar|rechazar)$/)) && metodo === "POST") {
      if (m[2] === "rechazar" && !String(datos.motivo || "").trim()) invalido("Escribe el motivo para que el empleado sepa qué cambiar.");
      const s = db.vacaciones.find(x => x.id === +m[1]);
      if (!s) falla(404, "No se encontró.");
      if (s.estado === "con_jefe") falla(409, "Primero la tiene que autorizar su jefe directo.");
      if (s.estado !== "con_rh") falla(409, "Esta solicitud ya se resolvió.");
      Object.assign(s, { estado: m[2] === "aprobar" ? "aprobada" : "rechazada_rh", rh_user_id: u.id, rh_resuelto: ahora() }, m[2] === "rechazar" ? { rh_motivo: String(datos.motivo).slice(0, 500) } : {});
      return { ok: true };
    }

    // ---- Cartas
    if (R === "GET cartas") {
      const desde = haceDias(7, 0);
      return { cartas: db.cartas.filter(c => c.estado === "por_imprimir" || (c.impresa && c.impresa >= desde)).sort((a, b) => a.id - b.id).map(c => {
        const e = empleado(db, c.empleado_id);
        return { id: c.id, folio: c.folio, estado: c.estado, carta: D.cartas.tramites[c.tramite][0], dirigida: destino(c), constancia: D.cartas.constancias[c.constancia],
          empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion }, pedida: c.creada, impresa: c.impresa ?? null,
          impresa_por: c.impresa_por ? usuario(db, c.impresa_por)?.nombre ?? null : null };
      }) };
    }
    if ((m = R.match(/^POST cartas\/(\d+)\/dirigida$/))) {
      const c = db.cartas.find(x => x.id === +m[1]);
      if (!c) falla(404, "No se encontró.");
      if (c.estado !== "por_imprimir") falla(409, "Esta carta ya se imprimió.");
      c.dirigida = String(datos.dirigida || "").replace(/\s+/g, " ").trim().slice(0, 120) || null;
      return { ok: true, dirigida: destino(c) };
    }
    if (R === "POST cartas/impresas") {
      const ids = (datos.ids || []).map(Number);
      const cs = db.cartas.filter(c => ids.includes(c.id) && c.estado === "por_imprimir");
      for (const c of cs) Object.assign(c, { estado: "impresa", impresa: ahora(), impresa_por: u.id });
      return { impresas: cs.length };
    }

    // ---- Datos personales
    if (R === "GET datos") {
      const desde = haceDias(30, 0);
      return { datos: Object.fromEntries(Object.entries(DATOS.datos).map(([k, d]) => [k, d.nombre])),
        maternidad: (db.maternidad || []).filter(x => x.estado === "en_rh" || (x.estado === "registrada" && x.fin >= desde.slice(0, 10))).sort((a, b) => a.inicio.localeCompare(b.inicio)).map(x => {
          const e = empleado(db, x.empleado_id);
          return { ...matDatos(db, x), empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto }, registrada: x.registrada ?? null, rh_quien: x.rh_user_id ? usuario(db, x.rh_user_id)?.nombre ?? null : null };
        }),
        actas: (db.especiales || []).filter(p => p.estado === "aprobado" && (!p.recibida || p.recibida >= desde)).sort((a, b) => a.limite.localeCompare(b.limite)).map(p => {
          const e = empleado(db, p.empleado_id);
          return { ...especialDatos(db, p), vencida: actaVencida(p), empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto },
            recibida: p.recibida ?? null, rh_quien: p.rh_user_id ? usuario(db, p.rh_user_id)?.nombre ?? null : null };
        }),
        solicitudes: (db.datos || []).filter(s => s.estado === "pendiente" || s.rh_resuelto >= desde).sort((a, b) => a.id - b.id).map(s => {
          const e = empleado(db, s.empleado_id);
          return { id: s.id, folio: s.folio, estado: s.estado, dato: s.dato, dato_nombre: DATOS.datos[s.dato].nombre, valor_anterior: s.valor_anterior, valor_nuevo: s.valor_nuevo,
            documento: s.documento, limite: s.limite, vencida: datoVencida(s),
            empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: e.turno },
            pedida: s.creada, rh_quien: s.rh_user_id ? usuario(db, s.rh_user_id)?.nombre ?? null : null, rh_resuelto_en: s.rh_resuelto ?? null, rh_motivo: s.rh_motivo ?? null };
        }) };
    }
    if (R === "GET reportes") {
      const mes = ymd(new Date()).slice(0, 7), n = {};
      for (const r of db.reportes || []) if (ymd(new Date(r.creada)).startsWith(mes)) n[r.tema] = (n[r.tema] || 0) + 1;
      return { reportes: repVigentes(db, 60).map(r => {
        const e = empleado(db, r.empleado_id);
        return { ...repDatos(db, r), dias: Math.round((new Date(ymd(new Date()) + "T12:00") - new Date(ymd(new Date(r.creada)) + "T12:00")) / 864e5),
          empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: e.turno } };
      }), por_tema: Object.entries(n).map(([k, v]) => [D.reportes.temas[k][0], v]).sort((a, b) => b[1] - a[1]) };
    }
    if ((m = R.match(/^POST reportes\/(\d+)\/(responder|resolver)$/))) {
      const r = (db.reportes || []).find(x => x.id === +m[1]), txt = String(datos.texto || "").trim();
      if (!r) falla(404, "No se encontró.");
      if (m[2] === "responder" && !txt) invalido("Escribe la respuesta antes de enviarla.");
      if (r.estado === "cerrado") falla(409, "Este reporte ya está resuelto.");
      if (m[2] === "responder") { r.respuestas.push({ user_id: u.id, texto: txt.slice(0, 1000), creada: ahora() }); r.estado = "proceso"; r.sin_leer = true; }
      else { r.estado = "cerrado"; r.cerrado = ahora(); r.cerrado_por = u.id; }
      return { ok: true };
    }
    if ((m = R.match(/^POST datos\/maternidad\/(\d+)\/registrar$/))) {
      const l = (db.maternidad || []).find(x => x.id === +m[1]), f = /^\d{4}-\d{2}-\d{2}$/;
      if (!l) falla(404, "No se encontró.");
      if (!f.test(datos.inicio || "")) invalido("Escribe la fecha de inicio de la incapacidad.");
      if (!f.test(datos.fin || "")) invalido("Escribe la fecha en que termina la incapacidad.");
      if (datos.fin <= datos.inicio) invalido("La fecha en que termina debe ser después del inicio.");
      if (l.estado === "cancelada") falla(409, "La empleada canceló esta solicitud.");
      Object.assign(l, { inicio: datos.inicio, fin: datos.fin, estado: "registrada", registrada: ahora(), rh_user_id: u.id });
      return { ok: true };
    }
    if ((m = R.match(/^POST datos\/permisos\/(\d+)\/acta$/))) {
      const p = (db.especiales || []).find(x => x.id === +m[1]);
      if (!p) falla(404, "No se encontró.");
      if (p.estado !== "aprobado" || p.recibida) falla(409, "Esa acta ya se recibió o el permiso no está aprobado.");
      Object.assign(p, { recibida: ahora(), rh_user_id: u.id });
      return { ok: true };
    }
    if ((m = R.match(/^POST datos\/(\d+)\/(validar|rechazar)$/))) {
      const s = (db.datos || []).find(x => x.id === +m[1]);
      if (!s) falla(404, "No se encontró.");
      if (m[2] === "rechazar" && !String(datos.motivo || "").trim()) invalido("Escribe el motivo; la persona lo verá en el kiosco.");
      if (s.estado !== "pendiente") falla(409, "Esta solicitud ya se resolvió.");
      Object.assign(s, { estado: m[2] === "validar" ? "validada" : "rechazada", rh_user_id: u.id, rh_resuelto: ahora() }, m[2] === "rechazar" ? { rh_motivo: String(datos.motivo).slice(0, 500) } : {});
      return { ok: true };
    }

    // ---- Gafetes y accesos perdidos
    if (R === "GET gafetes") {
      const quien = id => id ? empleado(db, id)?.nombre ?? null : null, rhQuien = id => id ? usuario(db, id)?.nombre ?? null : null;
      return { reportes: gafVigentes(db, 30).sort((a, b) => a.id - b.id).map(r => {
        const e = empleado(db, r.empleado_id);
        return { id: r.id, folio: r.folio, estado: r.estado, que: r.que, que_nombre: D.gafetes.que[r.que][1],
          empleado: { numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, seccion: e.seccion, turno: e.turno },
          reportado: r.creada, rh_quien: rhQuien(r.rh_user_id), rh_resuelto_en: r.rh_resuelto ?? null,
          pagado_en: r.pagado ?? null, pagado_quien: rhQuien(r.pagado_user_id), listo_en: r.listo ?? null, listo_quien: quien(r.listo_por),
          entregado_en: r.entregado ?? null, entregado_quien: quien(r.entregado_por) };
      }) };
    }
    if ((m = R.match(/^POST gafetes\/(\d+)\/pago-solicitado$/))) {
      const r = (db.gafetes || []).find(x => x.id === +m[1]);
      if (!r) falla(404, "No se encontró.");
      if (r.estado !== "pendiente") falla(409, "Este reporte ya se atendió.");
      Object.assign(r, { estado: "pago_solicitado", rh_user_id: u.id, rh_resuelto: ahora() });
      return { ok: true };
    }
    if ((m = R.match(/^POST gafetes\/(\d+)\/pagado$/))) {
      const r = (db.gafetes || []).find(x => x.id === +m[1]);
      if (!r) falla(404, "No se encontró.");
      if (r.estado !== "pago_solicitado") falla(409, r.estado === "pendiente" ? "Primero haz la solicitud de pago." : "Este reporte ya se marcó como pagado.");
      Object.assign(r, { estado: "pagado", pagado_user_id: u.id, pagado: ahora() });
      return { ok: true };
    }

    // ---- Perfil caseta (solo el super admin)
    if (R === "GET caseta") {
      return { personal: (db.caseta || []).map(c => {
        const e = empleado(db, c.empleado_id);
        return { id: c.id, numero: e.numero_nomina, nombre: e.nombre, puesto: e.puesto, activo: !e.no_vino, asignado: c.asignado, asignado_por: c.asignado_por ? usuario(db, c.asignado_por)?.nombre ?? null : null };
      }) };
    }
    if (R === "POST caseta") {
      if (!/^\d{1,12}$/.test(String(datos.numero || ""))) invalido("Escribe el número de empleado.");
      const e = porNumero(db, numNomina(datos.numero));
      if (!e) invalido("No hay un empleado activo con ese número en la plantilla.");
      if (esCaseta(db, e)) invalido(`${e.nombre} ya tiene el perfil caseta.`);
      db.caseta = db.caseta || [];
      db.caseta.push({ id: sigue(db, "cas"), empleado_id: e.id, asignado: ahora(), asignado_por: u.id });
      return new Respuesta(201, { ok: true });
    }
    if ((m = R.match(/^DELETE caseta\/(\d+)$/))) {
      const i = (db.caseta || []).findIndex(c => c.id === +m[1]);
      if (i < 0) falla(404, "No se encontró.");
      db.caseta.splice(i, 1);
      return { ok: true };
    }

    // ---- Votaciones
    if (R === "GET votos") {
      const p = /^\d{4}-\d{2}$/.test(q.periodo || "") ? q.periodo : periodo();
      const del = db.votos.filter(v => v.periodo === p);
      const periodos = [...new Set([...db.votos.map(v => v.periodo), periodo()])].sort().reverse();
      const categorias = {};
      for (const [cat, nombre] of Object.entries(VOTO_CAT)) {
        const cuenta = {};
        for (const v of del.filter(v => v.categoria === cat)) { const c = cuenta[v.nominado_id] = cuenta[v.nominado_id] || { votos: 0, ultimo: "" }; c.votos++; if (v.creada > c.ultimo) c.ultimo = v.creada; }
        const personas = Object.entries(cuenta).sort((a, b) => b[1].votos - a[1].votos || a[1].ultimo.localeCompare(b[1].ultimo)).slice(0, 20)
          .map(([id, c]) => { const e = empleado(db, id); return { numero: e?.numero_nomina, nombre: e?.nombre, puesto: e?.puesto, seccion: e?.seccion, votos: c.votos }; });
        categorias[cat] = { nombre, total: del.filter(v => v.categoria === cat).length, personas };
      }
      return { periodo: p, mes: nombreMes(p), periodos: periodos.map(x => ({ periodo: x, mes: nombreMes(x) })), votantes: new Set(del.map(v => v.empleado_id)).size, categorias };
    }

    // ---- Evaluaciones
    if (R === "GET evaluaciones") {
      const anio = anioEv(), todos = activos(db), nums = new Map(todos.map(e => [e.numero_nomina, e]));
      const tocan = todos.filter(seEvalua);
      const evs = db.evaluaciones.filter(v => v.anio === anio);
      const estadoDe = id => evs.find(v => v.empleado_id === id)?.estado || "sin_iniciar";
      const grupos = {};
      for (const e of tocan) if (e.clave_supervisor && nums.has(e.clave_supervisor)) (grupos[e.clave_supervisor] = grupos[e.clave_supervisor] || []).push(e);
      const porJefe = Object.entries(grupos).map(([clave, gente]) => {
        const est = gente.map(e => estadoDe(e.id));
        return { jefe: nums.get(clave).nombre, numero: clave, total: gente.length, pendientes: est.filter(s => s === "sin_iniciar" || s === "borrador").length, enviadas: est.filter(s => VISIBLES.includes(s)).length };
      }).sort((a, b) => b.pendientes - a.pendientes);
      const cuenta = estados => tocan.filter(e => estados.includes(estadoDe(e.id))).length;
      return {
        anio, word: false,
        resumen: { tocan: tocan.length, pendientes: cuenta(["sin_iniciar", "borrador"]), por_confirmar: cuenta(["enviada"]), por_imprimir: cuenta(["confirmada"]), impresas: cuenta(["impresa"]),
          sin_jefe: tocan.filter(e => !e.clave_supervisor || !nums.has(e.clave_supervisor)).length },
        por_jefe: porJefe,
        evaluaciones: evs.filter(v => VISIBLES.includes(v.estado)).sort((a, b) => a.id - b.id).map(v => { const e = empleado(db, v.empleado_id); return {
          id: v.id, folio: v.folio, estado: v.estado, empleado: { numero: e?.numero_nomina, nombre: e?.nombre, puesto: e?.puesto },
          evaluador: empleado(db, v.evaluador_id)?.nombre ?? null, promedio_final: v.promedio_final, enviada: v.enviada ?? null, confirmada: v.confirmada ?? null,
          impresa: v.impresa ?? null, impresa_por: v.impresa_por ? usuario(db, v.impresa_por)?.nombre ?? null : null }; }),
      };
    }
    if (R === "POST evaluaciones/impresas") {
      const ids = (datos.ids || []).map(Number);
      const evs = db.evaluaciones.filter(v => ids.includes(v.id) && v.estado === "confirmada");
      for (const v of evs) Object.assign(v, { estado: "impresa", impresa: ahora(), impresa_por: u.id });
      return { impresas: evs.length };
    }

    // ---- Usuarios del panel
    const usuarioJson = x => ({ ...paraPanel(x), activo: x.activo, ultimo_acceso: x.ultimo_acceso ?? null });
    if (R === "GET usuarios") return { usuarios: [...db.usuarios].sort((a, b) => a.nombre.localeCompare(b.nombre)).map(usuarioJson), secciones: PANEL.secciones, roles: PANEL.roles };
    if (R === "POST usuarios" || ((m = ruta.match(/^usuarios\/(\d+)$/)) && metodo === "PATCH")) {
      const nuevo = metodo === "POST";
      const x = nuevo ? null : usuario(db, m[1]);
      if (!nuevo && !x) falla(404, "No se encontró.");
      const tiene = k => k in datos && datos[k] !== undefined;
      if (nuevo && !String(datos.nombre || "").trim()) invalido("Escribe el nombre.");
      if (nuevo && !String(datos.usuario || "").trim()) invalido("Escribe el usuario.");
      if (tiene("usuario") && !/^[a-zA-Z0-9._-]+$/.test(datos.usuario)) invalido("El usuario solo puede tener letras, números, punto, guion y guion bajo.");
      if (tiene("usuario") && db.usuarios.some(o => o.usuario.toLowerCase() === String(datos.usuario).toLowerCase() && o.id !== x?.id)) invalido("Ese usuario ya existe.");
      if (nuevo && !datos.password) invalido("Escribe una contraseña.");
      if (datos.password && String(datos.password).length < 8) invalido("La contraseña debe tener al menos 8 caracteres.");
      if (tiene("rol") && !PANEL.roles[datos.rol]) invalido("Elige un rol.");
      const limpiar = s => Object.keys(PANEL.secciones).filter(k => (s || []).includes(k));
      if (nuevo) {
        const n = { id: sigue(db, "usr"), nombre: datos.nombre, usuario: datos.usuario, password: datos.password, rol: datos.rol, secciones: datos.rol === "admin_rh" ? limpiar(datos.secciones) : null, activo: true };
        db.usuarios.push(n);
        return new Respuesta(201, usuarioJson(n));
      }
      if (x.id === u.id && ((tiene("activo") && !datos.activo) || (tiene("rol") && datos.rol !== "super_admin"))) invalido("No puedes quitarte tu propio acceso ni tu rol de super admin.");
      if (tiene("nombre")) x.nombre = datos.nombre;
      if (tiene("usuario")) x.usuario = datos.usuario;
      if (tiene("rol")) x.rol = datos.rol;
      if (tiene("secciones")) x.secciones = limpiar(datos.secciones);
      if (x.rol === "super_admin") x.secciones = null;
      if (tiene("activo")) x.activo = !!datos.activo;
      if (datos.password) x.password = datos.password;
      return usuarioJson(x);
    }

    // ---- Jefes y equipos (en la demo también cuenta la planta PRUEBA: es la única que hay)
    if (R === "GET equipos") {
      const emps = activos(db), nums = new Map(emps.map(e => [e.numero_nomina, e]));
      const grupos = {};
      for (const e of emps) if (e.clave_supervisor && nums.has(e.clave_supervisor)) grupos[e.clave_supervisor] = (grupos[e.clave_supervisor] || 0) + 1;
      const jefes = Object.entries(grupos).map(([k, n]) => { const j = nums.get(k); return { id: j.id, numero: j.numero_nomina, nombre: j.nombre, puesto: j.puesto, seccion: j.seccion, a_cargo: n }; }).sort((a, b) => b.a_cargo - a.a_cargo);
      const noEnc = emps.filter(e => e.clave_supervisor && !nums.has(e.clave_supervisor));
      const claves = {};
      for (const e of noEnc) claves[e.clave_supervisor] = (claves[e.clave_supervisor] || 0) + 1;
      return { total: emps.length, con_gente: jefes.length, sin_gente: emps.length - jefes.length, sin_supervisor: emps.filter(e => !e.clave_supervisor).length,
        supervisor_no_encontrado: noEnc.length, claves_no_encontradas: Object.entries(claves).sort((a, b) => b[1] - a[1]).slice(0, 20).map(([clave, n]) => ({ clave, empleados: n })), jefes };
    }

    // ---- Importar datos
    if (R === "GET importaciones") return [...db.importaciones].sort((a, b) => b.id - a.id).slice(0, 30).map(i => impJson(db, i));
    if (R === "POST importaciones") return new Respuesta(201, impJson(db, await importar(db, datos.get("archivo"), u), true));
    if ((m = ruta.match(/^importaciones\/(\d+)(?:\/(publicar|descartar))?$/))) {
      const i = db.importaciones.find(x => x.id === +m[1]);
      if (!i) falla(404, "No se encontró.");
      if (!m[2] && metodo === "GET") return impJson(db, i, true);
      if (i.estado !== "revisada") invalido("Esta carga ya no se puede publicar ni descartar.");
      if (m[2] === "descartar") { i.estado = "descartada"; i.filas = null; return impJson(db, i); }
      if (i.requiere_confirmacion && !datos.confirmar) invalido("Faltan muchos empleados en este archivo. Revisa que sea el correcto y confírmalo para publicar.");
      publicar(db, i);
      return impJson(db, i);
    }
    falla(404, "No se encontró.");
  }

  // ================= Importación (App\Services\Importacion, versión corta para la demo) =================
  const IMP = D.importacion;
  const encabezado = t => ascii(String(t ?? "").trim()).toLowerCase().replace(/\./g, "").replace(/[^a-z0-9]+/g, " ").replace(/\s+/g, " ").trim();
  function mapear(celdas, alias) {
    const mapa = {}, vistos = {};
    celdas.forEach((c, i) => {
      const k = encabezado(c); if (!k) return;
      vistos[k] = (vistos[k] || 0) + 1;
      const col = alias[vistos[k] > 1 ? `${k} ${vistos[k]}` : k];
      if (col && !Object.values(mapa).includes(col)) mapa[i] = col;
    });
    return mapa;
  }
  function leerCsv(texto) {
    texto = texto.replace(/^﻿/, "");
    const primera = texto.split(/\r?\n/, 1)[0];
    const sep = (primera.match(/;/g) || []).length > (primera.match(/,/g) || []).length ? ";" : ",";
    const filas = []; let fila = [], campo = "", comillas = false;
    for (let i = 0; i < texto.length; i++) {
      const ch = texto[i];
      if (comillas) { if (ch === '"') { if (texto[i + 1] === '"') { campo += '"'; i++; } else comillas = false; } else campo += ch; continue; }
      if (ch === '"') comillas = true;
      else if (ch === sep) { fila.push(campo); campo = ""; }
      else if (ch === "\n" || ch === "\r") { if (ch === "\r" && texto[i + 1] === "\n") i++; fila.push(campo); filas.push(fila); fila = []; campo = ""; }
      else campo += ch;
    }
    if (campo !== "" || fila.length) { fila.push(campo); filas.push(fila); }
    return filas.filter(f => f.some(c => c.trim() !== ""));
  }
  function fechaCsv(t) {
    let m = t.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (m) { const s = `${m[3]}-${dos(m[2])}-${dos(m[1])}`; return ymd(dia(s)) === s ? s : undefined; }
    m = t.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return m && ymd(dia(t)) === t ? t : undefined;
  }
  function valorCsv(col, t) {
    t = String(t ?? "").trim();
    if (t === "") return null;
    switch (col) {
      case "numero_nomina": case "clave_supervisor": return numNomina(t);
      case "planta": case "rfc": return t.replace(/ /g, "").toUpperCase();
      case "nss": return rellenar(t.replace(/\D/g, ""), 11);
      case "codigo_postal": return rellenar(t.replace(/\D/g, ""), 5);
      case "telefono": case "telefono_2": return t.replace(/[^\d+]/g, "") || null;
      default: return t;
    }
  }
  async function textoDe(archivo) {
    const buf = await archivo.arrayBuffer();
    try { return new TextDecoder("utf-8", { fatal: true }).decode(buf); } catch (e) { return new TextDecoder("windows-1252").decode(buf); }
  }
  async function importar(db, archivo, u) {
    if (!archivo) invalido("Elige un archivo.");
    const ext = (archivo.name.split(".").pop() || "").toLowerCase();
    if (ext === "xlsx") invalido("En la demo solo se pueden revisar archivos .csv (por ejemplo, los de muestra). El sistema real también acepta .xlsx.");
    if (ext !== "csv") invalido("El archivo debe ser .xlsx o .csv.");
    if (archivo.size > 20 * 1024 * 1024) invalido("El archivo pesa más de 20 MB.");
    const filas = leerCsv(await textoDe(archivo));
    const i = { id: sigue(db, "imp"), archivo: archivo.name, creada: ahora(), publicada: null, errores: [], total: 0, nuevos: 0, cambios: 0, sin_cambios: 0, faltantes: 0, requiere_confirmacion: false, filas: null };
    db.importaciones.push(i);
    if (!filas.length) { Object.assign(i, { tipo: "plantilla", estado: "con_errores", errores: ["El archivo está vacío."] }); return i; }
    const saldos = Object.values(mapear(filas[0], IMP.saldos.encabezados)).includes("saldo");
    i.tipo = saldos ? "saldos_vacaciones" : "plantilla";
    const conf = saldos ? IMP.saldos : IMP;
    const mapa = mapear(filas[0], conf.encabezados);
    const faltan = conf.obligatorias.filter(c => !Object.values(mapa).includes(c));
    if (faltan.length) { Object.assign(i, { estado: "con_errores", errores: [`Faltan columnas obligatorias: ${faltan.join(", ")}.`] }); return i; }
    const errores = [], datos = [], vistos = new Set();
    filas.slice(1).forEach((celdas, n) => {
      const v = {};
      for (const [pos, col] of Object.entries(mapa)) {
        if (!saldos && IMP.fechas.includes(col)) {
          const t = String(celdas[pos] ?? "").trim();
          v[col] = t === "" ? null : fechaCsv(t);
          if (v[col] === undefined) { errores.push(`Fila ${n + 2}: ${col}: fecha no válida "${t}"`); v[col] = null; }
        } else v[col] = valorCsv(col, celdas[pos]);
      }
      v.planta = v.planta || IMP.planta_predeterminada;
      for (const c of conf.obligatorias) if (v[c] == null) errores.push(`Fila ${n + 2}: falta ${c}`);
      if (saldos && v.saldo != null) {
        const t = String(v.saldo).replace(/ /g, "");
        const num = t.includes(",") && !t.includes(".") ? +t.replace(",", ".") : +t;
        if (Number.isNaN(num)) errores.push(`Fila ${n + 2}: saldo no válido "${v.saldo}"`); else v.saldo = redondear(num);
      }
      const k = `${v.planta}|${v.numero_nomina}`;
      if (v.numero_nomina && vistos.has(k)) errores.push(`Fila ${n + 2}: el número ${v.numero_nomina} se repite`);
      vistos.add(k); datos.push(v);
    });
    i.total = datos.length;
    if (errores.length) { Object.assign(i, { estado: "con_errores", errores: errores.slice(0, 200) }); return i; }
    Object.assign(i, { estado: "revisada", filas: datos });
    const d = diferencias(db, i);
    Object.assign(i, { nuevos: d.nuevos.length, cambios: d.cambios.length, sin_cambios: d.sin_cambios, faltantes: d.faltantes.length });
    const base = saldos ? activos(db).filter(e => e.planta !== "PRUEBA").length : activos(db).filter(e => e.planta !== "PRUEBA").length;
    i.requiere_confirmacion = base > 0 && d.faltantes.length > 0 && d.faltantes.length / base * 100 > IMP.umbral_faltantes;
    return i;
  }
  function diferencias(db, i) {
    const nuevos = [], cambios = [], enArchivo = new Set();
    let sin = 0;
    if (i.tipo === "saldos_vacaciones") {
      for (const r of i.filas) {
        const k = `${r.planta}|${r.numero_nomina}`; enArchivo.add(k);
        const a = db.saldos[k];
        if (!a) nuevos.push(r); else if (redondear(a.saldo) !== r.saldo) cambios.push([a, r]); else sin++;
      }
    } else {
      const actuales = new Map(db.empleados.filter(e => e.planta !== "PRUEBA").map(e => [`${e.planta}|${e.numero_nomina}`, e]));
      for (const r of i.filas) {
        const k = `${r.planta}|${r.numero_nomina}`; enArchivo.add(k);
        const a = actuales.get(k);
        if (!a) { nuevos.push(r); continue; }
        const campos = COLS.filter(c => (a[c] ?? null) !== (r[c] ?? null));
        if (campos.length || a.no_vino) cambios.push([a, r, campos]); else sin++;
      }
    }
    const faltantes = activos(db).filter(e => e.planta !== "PRUEBA" && !enArchivo.has(`${e.planta}|${e.numero_nomina}`));
    return { nuevos, cambios, sin_cambios: sin, faltantes };
  }
  function vistaPrevia(db, i) {
    if (i.estado !== "revisada") return { nuevos: [], cambios: [], faltantes: [] };
    const d = diferencias(db, i), L = 8;
    const persona = r => ({ numero: r.numero_nomina, nombre: r.nombre, puesto: r.puesto ?? null });
    if (i.tipo === "saldos_vacaciones") {
      const nombre = r => db.empleados.find(e => e.planta === r.planta && e.numero_nomina === r.numero_nomina)?.nombre || r.nombre;
      return { nuevos: d.nuevos.slice(0, L).map(r => ({ numero: r.numero_nomina, nombre: nombre(r), saldo: diasTexto(r.saldo) })),
        cambios: d.cambios.slice(0, L).map(([a, r]) => ({ numero: r.numero_nomina, nombre: nombre(r), antes: diasTexto(a.saldo), despues: diasTexto(r.saldo) })),
        faltantes: d.faltantes.slice(0, L).map(persona) };
    }
    return { nuevos: d.nuevos.slice(0, L).map(persona),
      cambios: d.cambios.slice(0, L).map(([a, r, campos]) => ({ ...persona(r), campos: campos.map(c => { const o = ["rfc", "nss"].includes(c); return { campo: c, antes: o ? null : a[c] ?? null, despues: o ? null : r[c] ?? null, oculto: o }; }) })),
      faltantes: d.faltantes.slice(0, L).map(persona) };
  }
  function publicar(db, i) {
    const d = diferencias(db, i), t = ahora();
    if (i.tipo === "saldos_vacaciones") {
      const plantas = new Set(i.filas.map(r => r.planta));
      for (const k of Object.keys(db.saldos)) if (plantas.has(k.split("|")[0])) delete db.saldos[k];
      for (const r of i.filas) db.saldos[`${r.planta}|${r.numero_nomina}`] = { saldo: r.saldo, al: t };
    } else {
      for (const r of d.nuevos) { const e = { id: sigue(db, "emp"), actualizado: t, cambios: [] }; for (const c of COLS) e[c] = r[c] ?? null; db.empleados.push(e); }
      for (const [a, r, campos] of d.cambios) {
        for (const c of campos) { a.cambios = a.cambios || []; a.cambios.push({ campo: c, antes: a[c] ?? null, despues: r[c] ?? null, fecha: t }); a[c] = r[c] ?? null; }
        a.no_vino = false; a.actualizado = t;
      }
      for (const e of d.faltantes) { e.no_vino = true; e.actualizado = t; }
    }
    Object.assign(i, { estado: "publicada", publicada: t, filas: null });
  }
  const impJson = (db, i, vista = false) => ({
    id: i.id, tipo: i.tipo, archivo: i.archivo, estado: i.estado, total: i.total, nuevos: i.nuevos, cambios: i.cambios, sin_cambios: i.sin_cambios,
    faltantes: i.faltantes, requiere_confirmacion: i.requiere_confirmacion, avisos: [], errores: i.errores || [], creada: i.creada, publicada: i.publicada,
    vista_previa: vista ? vistaPrevia(db, i) : null,
  });

  // ================= Datos de arranque: los cuatro usuarios de prueba =================
  function sembrar() {
    const db = { v: 1, construida: D.construida, seq: {}, empleados: [], saldos: {}, vacaciones: [], permisos: [], cartas: [], datos: [], votos: [], evaluaciones: [], usuarios: [], importaciones: [], accesos: {}, sesionKiosko: null, sesionPanel: null };
    for (const r of D.empleados) db.empleados.push({ ...r, id: sigue(db, "emp"), no_vino: false, actualizado: haceDias(5), cambios: [] });
    const alSaldos = haceDias(3);
    for (const s of D.saldos) db.saldos[`${s.planta}|${s.numero_nomina}`] = { saldo: s.saldo, al: alSaldos };
    db.usuarios.push(
      { id: sigue(db, "usr"), nombre: "Super Admin Prueba", usuario: "prueba", password: "11111111", rol: "super_admin", secciones: null, activo: true },
      { id: sigue(db, "usr"), nombre: "Admin RH Prueba", usuario: "rh.prueba", password: "11111111", rol: "admin_rh", secciones: ["vacaciones", "reportes", "cartas", "datos", "gafetes", "empleados", "comunicados", "votos", "evaluaciones"], activo: true },
    );
    const rh = db.usuarios[1].id;
    const n = num => db.empleados.find(e => e.numero_nomina === num);
    const emp1 = n("111111"), emp2 = n("222222"), jefe1 = n("333333"), jefe2 = n("444444");

    // vacaciones: días laborales a cierta distancia, con su conteo real
    const laboral = (e, desde) => { const t = turno(e.turno).dias; let d = masDias(hoy12(), desde); while (!t.includes(isoDia(d)) || festivos()[ymd(d)]) d = masDias(d, 1); return d; };
    const vac = (e, desde, largo, estado, extra = {}) => {
      const ini = laboral(e, desde), t = turno(e.turno).dias;
      let fin = ini, cuenta = 1;
      while (cuenta < largo) { fin = masDias(fin, 1); if (t.includes(isoDia(fin)) && !festivos()[ymd(fin)]) cuenta++; }
      const c = contar(ymd(ini), ymd(fin), t), jefe = jefeDe(db, e), id = sigue(db, "vac");
      // sinGoce: los últimos n días van sin goce de sueldo
      const { sinGoce = 0, ...resto } = extra, con = c.dias - sinGoce;
      const reparto = sinGoce ? { dias_sin_goce: sinGoce, vacaciones_hasta: con > 0 ? c.fechas[con - 1] : null, sin_goce_desde: c.fechas[con] } : {};
      db.vacaciones.push({ id, folio: folio("VAC", id), empleado_id: e.id, inicio: ymd(ini), fin: ymd(fin), fechas: c.fechas, seguidos: true, dias: c.dias, regreso: c.regreso, estado, jefe_empleado_id: jefe?.id ?? null, creada: haceDias(2), ...reparto, ...resto });
    };
    // la aprobación del jefe es la final; RH solo aprueba las de quien no tiene jefe (333333 y 444444)
    vac(emp1, 9, 3, "con_jefe");                                                   // 333333 la aprueba en el kiosco
    vac(emp1, 20, 2, "aprobada", { jefe_resuelto: haceDias(1) });                  // ya aprobada: sale en el reporte de RH
    vac(emp2, 14, 2, "con_jefe", { sinGoce: 2 });                                  // 222222 tiene 0,5 días: todo sin goce; 444444 lo aprueba
    vac(jefe1, 25, 2, "con_rh");                                                   // sin jefe: RH la aprueba en el panel

    // cartas: una lista para recoger y dos por imprimir
    const carta = (e, tramite, dias, impresa) => { const id = sigue(db, "car"); db.cartas.push({ id, folio: folio("CAR", id), empleado_id: e.id, tramite, constancia: D.cartas.tramites[tramite][2], estado: impresa ? "impresa" : "por_imprimir", creada: haceDias(dias, 8), ...(impresa ? { impresa: haceDias(dias - 1, 13), impresa_por: rh } : {}) }); };
    carta(emp1, "infonavit", 3, true);
    carta(emp2, "visa", 1);
    carta(jefe2, "fonacot", 0);

    // votos del mes; 111111 todavía no vota, para probarlo
    const p = periodo();
    const voto = (quien, cat, por) => { const id = sigue(db, "vot"); db.votos.push({ id, folio: folio("VOT", id), periodo: p, categoria: cat, empleado_id: quien.id, nominado_id: por.id, creada: haceDias(id, 10) }); };
    voto(emp2, "companero", emp1); voto(emp2, "supervisor", jefe1); voto(jefe2, "companero", emp1); voto(jefe1, "companero", emp2);

    // evaluaciones: la de 111111 sin empezar (333333 la llena y 111111 la confirma); la de 222222 ya confirmada, para que RH la imprima
    const ev = { id: sigue(db, "eva"), empleado_id: emp2.id, anio: anioEv(), estado: "confirmada", evaluador_id: jefe2.id,
      metas: [{ nombre: "Cierre contable a tiempo", calif: 2, comentario: "Entregó todos los cierres del año en fecha." }, { nombre: "Calidad 100", calif: 1, comentario: null }],
      conductas: Object.fromEntries(CONDUCTAS.map((k, j) => [k, { calif: [2, 1, 2, 1, 2, 2][j], comentario: k === "D" ? "Siempre entrega lo que se compromete." : null }])),
      desarrollo: "Curso de Excel avanzado y conocer el proceso de compras.", comentario_final: "Buen año. Puede apoyar a capacitar a la gente nueva del área.",
      enviada: haceDias(6, 10), confirmada: haceDias(4, 14) };
    promedios(ev); ev.folio = folio("EVA", ev.id);
    db.evaluaciones.push(ev);

    // perfil caseta: 555555, dado por el super admin. 111111 perdió su gafete y ya lo pagó en Laborales:
    // caseta puede avisar que está listo (a 111111 le sale el aviso al entrar) y luego entregarlo
    db.caseta = D.caseta.map(num => ({ id: sigue(db, "cas"), empleado_id: n(num).id, asignado: haceDias(5, 9), asignado_por: db.usuarios[0].id }));
    const gaf = sigue(db, "gaf");
    db.gafetes = [{ id: gaf, folio: folio("GAF", gaf), empleado_id: emp1.id, que: "gafete", estado: "pagado", creada: haceDias(4, 7),
      rh_user_id: rh, rh_resuelto: haceDias(3, 11), pagado_user_id: rh, pagado: haceDias(1, 12) }];

    // permisos por horas: 111111 pide salir temprano su siguiente día de trabajo (333333 lo aprueba en el kiosco);
    // 222222 llega tarde hoy con permiso aprobado (caseta lo ve)
    db.permisos = [];
    const permiso = (e, tipo, fecha, minutos, motivo, estado) => {
      const id = sigue(db, "per"), mo = momentoPh(horarioPh(e.turno), tipo, fecha, minutos);
      db.permisos.push({ id, folio: folio("PER", id), empleado_id: e.id, tipo, fecha, minutos, hora: mo ? horaPh(mo) : null, momento: mo ? momentoTxt(mo) : null, motivo, estado,
        jefe_empleado_id: jefeDe(db, e)?.id ?? null, creada: haceDias(1, 9), ...(estado === "aprobado" ? { jefe_resuelto: haceDias(1, 11) } : {}) });
    };
    permiso(emp1, "salir_temprano", ymd(laboral(emp1, 1)), 120, "Cita médica", "con_jefe");
    permiso(emp2, "llegar_tarde", ymd(hoy12()), 60, "Trámite personal", "aprobado");
    return db;
  }

  // ================= Enganche con la app =================
  const espera = ms => new Promise(r => setTimeout(r, ms));
  const fetchReal = window.fetch.bind(window);
  window.fetch = async (entrada, init = {}) => {
    const url = typeof entrada === "string" ? entrada : entrada.url;
    const m = url.match(/(?:^|\/)(kiosko|admin)\/api\/([^?]*)(?:\?(.*))?$/);
    if (!m) return fetchReal(entrada, init);
    const metodo = (init.method || "GET").toUpperCase();
    let datos = {};
    if (init.body instanceof FormData) datos = init.body;
    else if (init.body) { try { datos = JSON.parse(init.body); } catch (e) { datos = {}; } }
    const q = Object.fromEntries(new URLSearchParams(m[3] || ""));
    await espera(90 + Math.random() * 120);   // que se sienta como un servidor
    const db = cargar();
    let r;
    try { r = await (m[1] === "kiosko" ? kiosko : admin)(db, metodo, m[2], datos, q); }
    catch (e) { if (e instanceof Respuesta) r = e; else { console.error("[demo]", e); r = new Respuesta(500, { message: "Server Error" }); } }
    guardar(db);
    const res = r instanceof Respuesta ? r : new Respuesta(200, r);
    return new Response(JSON.stringify(res.cuerpo), { status: res.status, headers: { "Content-Type": "application/json" } });
  };

  // ventanas de impresión del panel → páginas de la demo
  const abrir = window.open.bind(window);
  window.open = (url, ...resto) => {
    const m = String(url || "").match(/admin\/(cartas|evaluaciones)\/imprimir\?ids=([\d,]+)/);
    return abrir(m ? `imprimir-${m[1]}.html?ids=${m[2]}` : url, ...resto);
  };

  // entrar y salir del panel (en el sistema real son formularios al servidor)
  document.addEventListener("submit", ev => {
    const accion = ev.target.getAttribute("action") || "";
    if (/admin\/salir$/.test(accion)) { ev.preventDefault(); const db = cargar(); db.sesionPanel = null; guardar(db); location.href = "entrar.html"; }
    if (/admin\/entrar$/.test(accion)) {
      ev.preventDefault();
      const f = ev.target, db = cargar();
      const usu = f.usuario.value.trim(), pw = f.password.value;
      const x = db.usuarios.find(o => o.usuario.toLowerCase() === usu.toLowerCase() && o.password === pw && o.activo);
      if (!x) {
        let err = f.querySelector(".entrar-error");
        if (!err) { err = document.createElement("div"); err.className = "entrar-error"; err.setAttribute("role", "alert"); f.querySelector(".form").before(err); }
        err.textContent = usu && pw ? "Usuario o contraseña incorrectos." : usu ? "Escribe tu contraseña." : "Escribe tu usuario.";
        return;
      }
      x.ultimo_acceso = ahora(); db.sesionPanel = x.id; guardar(db);
      location.href = "admin.html";
    }
  });

  // ================= Ventanas de impresión =================
  function imprimir(tipo) {
    const db = cargar();
    const ids = (new URLSearchParams(location.search).get("ids") || "").split(",").map(Number).filter(Boolean);
    const barra = (n, texto) => `<div class="barra"><p>${texto}</p><button class="prim" onclick="window.print()">Imprimir</button><button onclick="window.close()">Cerrar</button></div>`;
    let html = "";
    if (tipo === "cartas") {
      // mismo armado que resources/views/cartas-imprimir.blade.php (texto de la "Constancia Normal" del cliente).
      // La demo es pública: sale sin el membrete del cliente, con el nombre de la empresa en texto.
      const cs = db.cartas.filter(c => ids.includes(c.id)).sort((a, b) => a.id - b.id);
      document.title = `Cartas por imprimir (${cs.length})`;
      const empresa = K.cartas.empresa, firma = K.cartas.firma, h = new Date();
      const hoy = `${K.cartas.ciudad}, ${h.getDate()} de ${MESES[h.getMonth()][0].toUpperCase() + MESES[h.getMonth()].slice(1)} del ${h.getFullYear()}`;
      const DIAS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"];
      const lista = xs => xs.length > 1 ? xs.slice(0, -1).join(", ") + " y " + xs[xs.length - 1] : (xs[0] || "");
      const mayus = v => v ? String(v).trim().toUpperCase() : null;
      const datos = e => {
        const t = turno(e.turno), f = e.fecha_ingreso ? dia(e.fecha_ingreso) : null;
        const descanso = [1, 2, 3, 4, 5, 6, 7].filter(d => !t.dias.includes(d)).map(d => DIAS[d - 1]);
        return [
          [["Nombre", mayus(e.nombre)]],
          [["Posición", mayus(e.puesto)], ["Fecha de antigüedad", f ? `${dos(f.getDate())}-${MESES[f.getMonth()].slice(0, 3).toUpperCase()}-${f.getFullYear()}` : null], ["No. IMSS", e.nss || null], ["RFC", mayus(e.rfc)]],
          [["Horario de trabajo", t.clave !== null ? mayus(D.cartas.turno_en_carta[t.clave] || t.nombre) : null]],
          [["Descanso", t.clave !== null && descanso.length ? mayus(lista(descanso)) : null]],
        ];
      };
      html = barra(cs.length, `<b>${cs.length} ${cs.length === 1 ? "carta" : "cartas"}, una por hoja.</b>
        ${cs.some(c => c.constancia === "salario") ? "Las cartas con salario salen con el espacio en blanco: escríbelo antes de entregarlas." : ""}
        Al terminar, regresa al panel y confirma que salieron bien.`)
        + cs.map(c => {
          const e = empleado(db, c.empleado_id), t = turno(e.turno);
          const filas = datos(e).map((g, gi) => g.map(([et, v], i) => { const sep = i === 0 && gi > 0 ? ' class="sep"' : "";
            return `<dt${sep}>${esc(et.toUpperCase())}:</dt><dd${sep}>${v !== null ? esc(v) : '<span class="llenar"></span>'}</dd>`; }).join("")).join("")
            + (c.constancia === "salario" ? '<dt class="sep">SALARIO:</dt><dd class="sep"><span class="llenar salario"></span></dd>' : "");
          const guarderia = c.constancia === "guarderia" ? `<p class="texto">${t.horario ? `Su horario es de ${esc(t.horario)}. ` : ""}Disfrutará de su periodo de vacaciones del <span class="llenar"></span> al <span class="llenar"></span>, y se reincorpora a sus labores el <span class="llenar"></span>.</p>` : "";
          return `<section class="hoja"><span class="empresa">${esc(empresa)}</span><span class="folio">${esc(c.folio)}</span>
            <p class="fecha">${esc(hoy)}</p><p class="saludo">${esc(destino(c).toUpperCase())}:</p>
            <p>Por medio de la presente hacemos constar que la siguiente persona es empleada de ${esc(empresa)},</p>
            <dl class="datos">${filas}</dl>${guarderia}
            <div class="firma">Atentamente<div class="linea"></div>${esc(firma)}</div></section>`;
        }).join("");
    } else {
      const evs = db.evaluaciones.filter(v => ids.includes(v.id) && VISIBLES.includes(v.estado)).sort((a, b) => a.id - b.id);
      document.title = `Evaluaciones de desempeño (${evs.length})`;
      const num = p => p == null ? "—" : p.toFixed(2).replace(".", ",");
      const cal = c => [1, 2, 3, 4, 5].map(n => `<td class="c${c === n ? " x" : ""}">${c === n ? `(${n})` : n}</td>`).join("");
      html = barra(evs.length, `<b>${evs.length} ${evs.length === 1 ? "evaluación" : "evaluaciones"}</b> ya llenas, listas para firmar. Cada una empieza en hoja nueva.
        Al terminar, regresa al panel y confirma que salieron bien.`)
        + evs.map(ev => {
          const e = empleado(db, ev.empleado_id), quien = empleado(db, ev.evaluador_id)?.nombre || "";
          const conNivel = p => nivel(p) ? `(${nivel(p)})` : "";
          return `<section class="eval">
            <div class="titulo"><h1>Revisión del Plan Individual de Desempeño</h1><span>Folio ${esc(ev.folio)}</span></div>
            <div class="datos"><div><small>Nombre</small>${esc(e.nombre)}</div><div><small>Puesto</small>${esc(e.puesto || " ")}</div><div><small>Año</small>${ev.anio}</div><div><small>Número de empleado</small>${esc(e.numero_nomina)}</div></div>
            <p class="escala">Escala: (1) Excelente · (2) Muy bueno · (3) Bueno, promedio · (4) Deficiencias · (5) Mal desempeño</p>
            <h2>Sección I. Metas de desempeño: cumplimiento de métricos alineados a su rol</h2>
            <table><thead><tr><th>Meta</th><th colspan="5" style="text-align:center">Calificación</th><th>Comentarios</th></tr></thead><tbody>
              ${ev.metas.map(m => `<tr><td style="width:24%"><b>${esc(m.nombre)}</b></td>${cal(m.calif)}<td class="coment">${esc(m.comentario || "")}</td></tr>`).join("")}</tbody></table>
            <p class="prom">Calificación promedio Sección I: ${num(ev.promedio_metas)} ${conNivel(ev.promedio_metas)}</p>
            <h2>Sección II. Comportamientos de Visteon</h2>
            <table><thead><tr><th>Comportamiento</th><th colspan="5" style="text-align:center">Calificación</th><th>Comentarios</th></tr></thead><tbody>
              ${CONDUCTAS.map(k => { const [titulo, lema, puntos] = EV.conductas[k]; return `<tr><td class="conducta" style="width:40%"><b>${k}) ${esc(titulo)}: ${esc(lema)}</b><ul>${puntos.map(p => `<li>${esc(p)}</li>`).join("")}</ul></td>${cal(ev.conductas[k]?.calif ?? null)}<td class="coment">${esc(ev.conductas[k]?.comentario || "")}</td></tr>`; }).join("")}</tbody></table>
            <p class="prom">Calificación promedio Sección II: ${num(ev.promedio_conductas)} ${conNivel(ev.promedio_conductas)}</p>
            <h2>Sección III. Año actual: metas de desarrollo</h2>
            <p class="escala">Habilidades específicas que le hagan falta o que aumenten sus habilidades y conocimientos para el logro de las metas de desempeño, construyendo capacidades que le ayuden a desarrollarse para posiciones futuras.</p>
            <div class="caja">${esc(ev.desarrollo || "")}</div>
            <h2>Sección IV. Evaluación general (Secciones I y II)</h2>
            <div class="final"><span>Calificación final promedio</span><b>${num(ev.promedio_final)}</b><span>${esc(nivel(ev.promedio_final) || "")}</span></div>
            <p class="escala" style="margin-top:6px">Comentarios</p><div class="caja">${esc(ev.comentario_final || "")}</div>
            <div class="datos" style="margin-top:14px; grid-template-columns: 2fr 1fr;"><div><small>Supervisor inmediato</small>${esc(quien)}</div><div><small>Fecha de la evaluación</small>${fechaLarga(ev.enviada)}</div></div>
            <div class="firmas"><div>Firma del empleado<br>Fecha: ____________</div><div>Recursos Humanos<br>Fecha: ____________</div><div>Firma del gerente<br>Fecha: ____________</div></div>
            <p class="nota">Llenada en el kiosco por ${esc(quien)} el ${fechaLarga(ev.enviada)}. ${ev.confirmada ? `El empleado la leyó y la confirmó en el kiosco el ${fechaLarga(ev.confirmada)}.` : "El empleado todavía no la confirma en el kiosco."}</p>
          </section>`;
        }).join("");
    }
    document.body.insertAdjacentHTML("beforeend", html);
    window.addEventListener("load", () => setTimeout(() => window.print(), 300));
  }

  // ================= Aviso de demo =================
  // Un botón chico en la esquina: explica que es una demo, da los usuarios de prueba y permite reiniciarla.
  function avisoDemo() {
    const enPanel = /admin\.html|entrar\.html/.test(location.pathname);
    const css = document.createElement("style");
    css.textContent = `
      #demo-aviso { position: fixed; z-index: 2147483000; font: 400 13px/1.35 Roboto, system-ui, sans-serif; color: #fff; }
      #demo-aviso > button { font: inherit; font-weight: 700; letter-spacing: .02em; border: 0; border-radius: 999px; padding: 6px 12px; cursor: pointer;
        background: rgba(0, 41, 63, .88); color: #fff; box-shadow: 0 4px 14px rgba(0, 29, 58, .25); }
      #demo-aviso > button span { color: #F5821F; }
      #demo-aviso.kiosco { left: 40px; bottom: 132px; }
      #demo-aviso.panel { right: 16px; bottom: 16px; }
      #demo-aviso .caja { display: none; position: absolute; bottom: calc(100% + 8px); width: min(360px, calc(100vw - 24px)); background: #00293F; border-radius: 16px; padding: 16px 18px; box-shadow: 0 18px 40px rgba(0, 29, 58, .35); }
      #demo-aviso.kiosco .caja { left: 0; }
      #demo-aviso.panel .caja { right: 0; }
      #demo-aviso.abierto .caja { display: grid; gap: 10px; }
      #demo-aviso p { margin: 0; color: #D6E6EC; }
      #demo-aviso b { color: #fff; }
      #demo-aviso table { border-collapse: collapse; width: 100%; font-size: 12.5px; }
      #demo-aviso td { padding: 3px 0; vertical-align: top; color: #D6E6EC; }
      #demo-aviso td:first-child { color: #fff; font-weight: 700; padding-right: 10px; white-space: nowrap; font-variant-numeric: tabular-nums; }
      #demo-aviso .acciones { display: flex; flex-wrap: wrap; gap: 8px; }
      #demo-aviso .acciones a, #demo-aviso .acciones button { font: inherit; font-weight: 700; border: 0; border-radius: 10px; padding: 8px 12px; cursor: pointer; text-decoration: none; background: #fff; color: #00293F; }
      #demo-aviso .acciones .reset { background: transparent; color: #fff; outline: 1px solid rgba(255,255,255,.5); }
      @media print { #demo-aviso { display: none; } }`;
    document.head.append(css);
    const caja = document.createElement("div");
    caja.id = "demo-aviso";
    caja.className = enPanel ? "panel" : "kiosco";
    caja.innerHTML = `<button type="button" aria-expanded="false">Versión demo <span>·</span> ver usuarios</button>
      <div class="caja">
        <p><b>Versión de demostración.</b> Funciona igual que el sistema, pero sin servidor: todo lo que hagas se guarda solo en este navegador. Solo están los usuarios de prueba.</p>
        <table>
          <tr><td>111111</td><td>Empleado, NSS 11111111111 (su jefe es 333333)</td></tr>
          <tr><td>222222</td><td>Empleado, NSS 22222222222 (su jefe es 444444)</td></tr>
          <tr><td>333333</td><td>Jefe, NSS 33333333333</td></tr>
          <tr><td>444444</td><td>Jefe, NSS 44444444444</td></tr>
          <tr><td>555555</td><td>Caseta, NSS 55555555555 (avisa y entrega los gafetes nuevos)</td></tr>
          <tr><td>rh.prueba</td><td>Panel de RH, contraseña 11111111</td></tr>
          <tr><td>prueba</td><td>Panel de TI (super admin), contraseña 11111111</td></tr>
        </table>
        <div class="acciones">
          <a href="${enPanel ? "index.html" : "admin.html"}">${enPanel ? "Ir al kiosco" : "Ir al panel de RH"}</a>
          <button type="button" class="reset">Reiniciar la demo</button>
        </div>
      </div>`;
    document.body.append(caja);
    const btn = caja.querySelector("button");
    btn.addEventListener("click", () => { const a = caja.classList.toggle("abierto"); btn.setAttribute("aria-expanded", a); });
    caja.querySelector(".reset").addEventListener("click", () => {
      try { for (const k of [LLAVE, "kiosko-avisos", "kiosko-menu"]) localStorage.removeItem(k); } catch (e) { /* sin almacenamiento */ }
      memoria = null;
      location.href = enPanel ? "entrar.html" : "index.html";
    });
    document.addEventListener("click", ev => { if (!caja.contains(ev.target)) { caja.classList.remove("abierto"); btn.setAttribute("aria-expanded", "false"); } });
  }

  window.DEMO = {
    imprimir,
    /** Quien entró al panel; sin sesión, a la pantalla de entrar */
    panel() {
      const db = cargar(), u = db.sesionPanel ? usuario(db, db.sesionPanel) : null;
      if (!u || !u.activo) { location.replace("entrar.html"); return { id: 0, nombre: " ", usuario: "", rol: "admin_rh", rol_nombre: "", secciones: [] }; }
      return paraPanel(u);
    },
  };
  if (!/imprimir-/.test(location.pathname)) {
    if (document.body) avisoDemo(); else document.addEventListener("DOMContentLoaded", avisoDemo);
  }
})();
