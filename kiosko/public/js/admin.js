(() => {
  // quien entró (lo pone el servidor en la página). Va primero: lo usan el estado, el menú y los títulos.
  const PANEL = window.PANEL;
  const ES_SUPER = PANEL.rol === "super_admin";
  const NOMBRE_PILA = String(PANEL.nombre).split(" ")[0].replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  // ================= Datos de ejemplo =================
  // Avisos de la cinta del kiosco: cada uno es un banner (imagen horizontal) y, si se quiere, un cartel que se
  // abre al tocarlo. La maqueta los guarda en localStorage para que el kiosco (mismo servidor y navegador)
  // los muestre; en el sistema real se guardan en el servidor. `banner` va en la cinta, `img` es el cartel.
  const CARTELES_BASE = [
    { id: "padrinos", t: "Sonrisas al corazón", f: "Entrega el regalo el martes 15 de diciembre en Laborales", banner: "assets/carteles/banners/padrinos.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "foto", t: "Foto oficial navideña 2026", f: "Nueva fecha: miércoles 16 de diciembre", banner: "assets/carteles/banners/foto-navidena.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "vestimenta", t: "Código de vestimenta", f: "Prendas y calzado no permitidos en la planta", banner: "assets/carteles/banners/vestimenta.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "calidad", t: "La calidad no espera", f: "Campaña de calidad: repórtalo de inmediato", banner: "assets/carteles/banners/calidad.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
  ];
  const LLAVE_CARTELES = "kiosko-avisos";
  function leerCarteles() {
    try { const g = JSON.parse(localStorage.getItem(LLAVE_CARTELES)); if (Array.isArray(g)) return g; } catch (e) { /* sin almacenamiento */ }
    return CARTELES_BASE.slice();
  }
  function guardarCarteles(lista) {
    try { localStorage.setItem(LLAVE_CARTELES, JSON.stringify(lista)); return true; }
    catch (e) { return false; }
  }
  let CARTELES = leerCarteles();
  const HOY = "2026-11-25";
  // sesiones de kiosco, 12 al 25 de noviembre (domingo la planta no abre)
  const SESIONES = [["jue", 12, 138], ["vie", 13, 151], ["sáb", 14, 96], ["dom", 15, 0], ["lun", 16, 144], ["mar", 17, 139], ["mié", 18, 152], ["jue", 19, 147], ["vie", 20, 158], ["sáb", 21, 102], ["dom", 22, 0], ["lun", 23, 149], ["mar", 24, 155], ["mié", 25, 148]];
  const CAMPOS = [
    { k: "telefono", l: "Teléfono celular", tipo: "Texto", on: true, ob: false, ej: "442 123 4567" },
    { k: "contacto", l: "Contacto de emergencia", tipo: "Texto", on: true, ob: true, ej: "Jorge Hernández, 442 765 4321" },
    { k: "talla", l: "Talla de uniforme", tipo: "Lista: CH, M, G, XG", on: true, ob: false, ej: "M" },
    { k: "cp", l: "Código postal", tipo: "Número de 5 dígitos", on: false, ob: false, ej: "76120" },
    { k: "sangre", l: "Tipo de sangre", tipo: "Lista: A+, A−, B+, O+…", on: false, ob: false, ej: "O+" },
  ];
  const BITACORA = [
    ["Hoy 09:14", "Laura Méndez", "Aprobó vacaciones", "VAC-1218, Miguel Ángel Reyes", "accion"],
    ["Hoy 09:02", "004218", "Entró al kiosco", "Kiosco del comedor", "acceso"],
    ["Hoy 08:57", "004218", "Imprimió un recibo", "Quincena 21", "documento"],
    ["Hoy 08:40", "Héctor Salinas", "Cambió un campo", 'Activó "Talla de uniforme"', "config"],
    ["Hoy 06:00", "Sistema", "Importó la plantilla", "1,248 registros", "datos"],
    ["Hoy 02:00", "Sistema", "Hizo el respaldo", "1.1 GB comprimido", "datos"],
    ["Ayer 17:45", "Laura Méndez", "Vio datos de un empleado", "003951, José Luis Ramírez", "sensible"],
    ["Ayer 16:20", "003310", "PIN incorrecto 3 veces", "Kiosco de la entrada. Bloqueado 15 minutos", "alerta"],
    ["Ayer 12:31", "Daniela Fuentes", "Respondió un reporte", "TKT-0874", "accion"],
  ];
  const TIPOS_BIT = { accion: ["Acción de RH", "info"], acceso: ["Acceso", "gris"], documento: ["Documento", "gris"], config: ["Configuración", "info"], datos: ["Datos", "ok"], sensible: ["Dato sensible", "pend"], alerta: ["Alerta", "no"] };

  // ================= Estado =================
  const st = {
    rol: ES_SUPER ? "ti" : "rh", ruta: "inicio", vacFiltro: "ok", vacSel: null, rechazo: false, vacs: null, vacsError: null, vacEnviando: false,
    tkFiltro: "abiertos", tkSel: null, reportes: null, reportesError: null, busca: "", empPagina: 1, bitFiltro: "todo", imps: null, impsError: null,
    comNuevo: { t: "", f: "", desde: "2026-11-26", hasta: "2026-12-11", banner: null, bannerArchivo: "", img: null, archivo: "" },
    imp: null, params: { sesion: 2, pin: 3, anticip: 3, retencion: 5 },
  };
  // lo que puede ver quien entró
  const NAV_RH = [["inicio", "Inicio", "i-casa"], ["vacaciones", "Vacaciones", "i-sol"], ["reportes", "Reportes", "i-chat"], ["cartas", "Cartas por imprimir", "i-impresora"], ["datos", "Datos personales", "i-doc"], ["gafetes", "Gafetes y accesos", "i-credencial"], ["comunicados", "Comunicados", "i-megafono"], ["votos", "Votaciones", "i-estrella"], ["evaluaciones", "Evaluaciones", "i-portapapeles"], ["empleados", "Empleados", "i-gente"], ["integraciones", "Importar datos", "i-sync"], ["bitacora", "Bitácora", "i-lista"]];
  const NAV_TI = [["inicio", "Inicio", "i-casa"], ["usuarios", "Usuarios del panel", "i-llave"], ["equipos", "Jefes y equipos", "i-gente"], ["caseta", "Perfil caseta", "i-escudo"], ["empleados", "Empleados", "i-gente"], ["campos", "Campos", "i-campos"], ["integraciones", "Importar datos", "i-sync"], ["bitacora", "Bitácora", "i-lista"], ["parametros", "Parámetros", "i-engrane"]];
  // super admin: su dashboard de TI y, aparte, las secciones de RH; Admin RH: solo las que le asignaron
  const GRUPOS = ES_SUPER
    ? [["Tecnología", NAV_TI], ["Recursos Humanos", NAV_RH.filter(([r]) => !NAV_TI.some(([x]) => x === r))]]
    : [["Recursos Humanos", NAV_RH.filter(([r]) => r === "inicio" || PANEL.secciones.includes(r))]];
  const RUTAS = GRUPOS.flatMap(([, items]) => items.map(([r]) => r));
  const TITULOS = {
    "rh/inicio": [`Buenos días, ${NOMBRE_PILA}`, "Lo pendiente de hoy, miércoles 25 de noviembre"],
    "ti/inicio": [`Buenos días, ${NOMBRE_PILA}`, "Estado del sistema, miércoles 25 de noviembre"],
    vacaciones: ["Vacaciones", "Reporte de vacaciones y permisos sin goce. Los aprueba el jefe directo en el kiosco"],
    reportes: ["Reportes", "Lo que los empleados mandaron desde el kiosco"],
    cartas: ["Cartas por imprimir", "Las que piden en el kiosco se juntan aquí; imprímelas de una vez"],
    datos: ["Datos personales", "Cambios de domicilio, teléfono e hijos pedidos en el kiosco, actas de permisos por matrimonio o fallecimiento y licencias de maternidad"],
    gafetes: ["Gafetes y accesos", "Gafetes y tarjetas de acceso perdidos, reportados en el kiosco: solicitud de pago, pago en Laborales y entrega en caseta"],
    comunicados: ["Comunicados", "Avisos de la cinta de los kioscos"],
    evaluaciones: ["Evaluaciones de desempeño", "Las llenan los jefes en el kiosco; el empleado la confirma y aquí se imprime para firmar"],
    votos: ["Votaciones", "Compañero y supervisor destacado del mes, según votan en el kiosco"],
    empleados: ["Empleados", "Vienen de la plantilla. Se actualizan con cada importación"],
    usuarios: ["Usuarios del panel", "Quién entra a este panel y qué secciones ve"],
    equipos: ["Jefes y equipos", "Quién tiene gente a cargo, según la Clave Supervisor de la plantilla"],
    caseta: ["Perfil caseta", "Quién ve en el kiosco el cuadro Caseta: gafetes perdidos, avisar que el nuevo está listo y entregarlo"],
    campos: ["Campos de Mis datos", "Activa campos sin tocar código"],
    integraciones: ["Importar datos", "Plantilla de empleados y saldos de vacaciones"],
    bitacora: ["Bitácora", "Registro de accesos y acciones sensibles"],
    parametros: ["Parámetros", "Reglas del kiosco y del sistema"],
  };

  // ================= Utilidades =================
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const ico = id => `<svg aria-hidden="true"><use href="#${id}"/></svg>`;
  const dinero = n => n.toLocaleString("es-MX", { style: "currency", currency: "MXN" });
  const iniciales = n => n.split(" ").slice(0, 2).map(x => x[0]).join("");
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  const txt = v => v == null || v === "" ? "—" : esc(v);
  const miles = n => Number(n).toLocaleString("es-MX");
  const fechaCorta = ymd => ymd ? new Date(ymd + "T12:00").toLocaleDateString("es-MX", { day: "numeric", month: "short", year: "numeric" }) : "—";
  const fechaHora = iso => iso ? new Date(iso).toLocaleString("es-MX", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false }) : "—";

  // ================= Servidor =================
  const API = document.querySelector('meta[name="api"]').content;
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;
  async function api(ruta, { metodo = "GET", datos } = {}) {
    const form = datos instanceof FormData;
    const r = await fetch(`${API}/${ruta}`, {
      method: metodo,
      headers: { Accept: "application/json", "X-CSRF-TOKEN": CSRF, ...(datos && !form ? { "Content-Type": "application/json" } : {}) },
      body: form ? datos : datos ? JSON.stringify(datos) : undefined,
    });
    if (r.status === 401 || r.status === 419) { location.href = API.replace(/\/api$/, "/entrar"); throw new Error("Tu sesión terminó. Vuelve a entrar."); }
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(r.status === 403 ? "No tienes permiso para esta sección." : j.message || `El servidor respondió con error ${r.status}.`);
    return j;
  }
  // solicitudes de vacaciones y permisos sin goce (Inicio de RH, menú y Vacaciones). Las aprueba el jefe directo y RH
  // las ve como reporte; RH solo resuelve las de quien no tiene jefe en la plantilla (con_rh).
  const PUEDE_VAC = ES_SUPER || PANEL.secciones.includes("vacaciones");
  async function cargarVacs() {
    if (!PUEDE_VAC) return;
    try { st.vacs = (await api("vacaciones")).solicitudes || []; st.vacsError = null; }
    catch (e) { st.vacs = st.vacs || []; st.vacsError = e.message; }
  }
  const FILTRO_VAC = { pend: ["con_rh"], jefe: ["con_jefe"], ok: ["aprobada"], no: ["rechazada_jefe", "rechazada_rh", "cancelada"] };
  const CHIP_VAC = { con_jefe: ["Con el jefe", "info"], con_rh: ["Por revisar (sin jefe)", "pend"], aprobada: ["Aprobada", "ok"], rechazada_jefe: ["Rechazada por el jefe", "no"], rechazada_rh: ["Rechazada", "no"], cancelada: ["Cancelada", "gris"] };
  const diaVac = ymd => new Date(ymd + "T12:00").toLocaleDateString("es-MX", { weekday: "short", day: "numeric", month: "short" }).replace(/\./g, "");
  // desde dic. 2026 los días se eligen uno por uno: si no van seguidos (seguidos: false) se listan todos
  const yJuntaVac = a => a.length < 2 ? a.join("") : `${a.slice(0, -1).join(", ")} y ${a.at(-1)}`;
  const diasVac = fs => yJuntaVac(fs.map(diaVac));
  const rangoVac = v => v.inicio === v.fin ? diaVac(v.inicio) : v.seguidos === false && v.fechas?.length ? diasVac(v.fechas) : `Del ${diaVac(v.inicio)} al ${diaVac(v.fin)}`;
  const enviadaVac = v => new Date(v.enviada).toLocaleDateString("es-MX", { day: "numeric", month: "short" }).replace(".", "");
  const TIPO_VAC = { vacaciones: "Vacaciones", sin_goce: "Permiso sin goce de sueldo", mixta: "Vacaciones y días sin goce de sueldo" };
  // si no le alcanzaban los días: primero sus vacaciones y el resto sin goce de sueldo (dias_sin_goce)
  const sinGoceTxt = v => v.tipo === "sin_goce" ? "Permiso sin goce de sueldo" : `${v.dias_sin_goce} ${v.dias_sin_goce === 1 ? "día" : "días"} sin goce de sueldo`;
  const tipoVac = v => v.dias_sin_goce > 0 ? `<span class="estado no">${v.tipo === "sin_goce" ? "Sin goce de sueldo" : `${v.dias_sin_goce} sin goce`}</span>` : "";
  // cuándo quedó aprobada: la aprobación del jefe es la final; RH solo aprueba las de quien no tiene jefe
  const aprobadaEn = v => v.rh_resuelto_en || v.jefe_resuelto_en;
  const recientes = (dias = 7) => (st.vacs || []).filter(v => v.estado === "aprobada" && aprobadaEn(v) && Date.now() - new Date(aprobadaEn(v)) < dias * 864e5)
    .sort((a, b) => aprobadaEn(b).localeCompare(aprobadaEn(a)));
  // cartas que piden en el kiosco: se juntan "por imprimir" y RH las imprime de una vez en una ventana
  const PUEDE_CARTAS = ES_SUPER || PANEL.secciones.includes("cartas");
  async function cargarCartas() {
    if (!PUEDE_CARTAS) return;
    try { st.cartas = (await api("cartas")).cartas || []; st.cartasError = null; }
    catch (e) { st.cartas = st.cartas || []; st.cartasError = e.message; }
  }
  const porImprimir = () => (st.cartas || []).filter(c => c.estado === "por_imprimir");
  const horaCarta = iso => new Date(iso).toLocaleString("es-MX", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false }).replace(".", "");
  // abre la ventana con una carta por hoja; al volver, RH confirma si salieron bien
  function imprimirCartas(ids, reimpresion = false) {
    if (!ids.length) return toast("Selecciona al menos una carta.");
    const w = window.open(`${API.replace(/\/api$/, "")}/cartas/imprimir?ids=${ids.join(",")}`, "cartas-kiosco", "width=1000,height=820");
    if (!w) return toast("El navegador bloqueó la ventana. Permite las ventanas emergentes de este sitio.");
    if (!reimpresion) { st.confirmarCartas = ids; pintar(); }
  }
  const avisoImpresion = () => st.confirmarCartas ? `<div class="aviso-linea confirma-cartas">${ico("i-impresora")}<span><b>¿Salieron bien ${st.confirmarCartas.length === 1 ? "la carta" : `las ${st.confirmarCartas.length} cartas`}?</b> Si la impresora falló, déjalas en la lista y vuelve a imprimirlas.</span>
      <button class="boton mini" id="cartas-ok">${ico("i-palomita")}Sí, ya están impresas</button><button class="boton claro mini" id="cartas-no">No, dejarlas en la lista</button></div>` : "";
  document.addEventListener("click", async e => {
    const todas = e.target.closest("[data-imprimir-todas]");
    if (todas) return imprimirCartas(porImprimir().map(c => c.id));
    if (e.target.closest("#cartas-no")) { st.confirmarCartas = null; return pintar(); }
    const ok = e.target.closest("#cartas-ok");
    if (ok) {
      ok.disabled = true;
      try {
        const r = await api("cartas/impresas", { metodo: "POST", datos: { ids: st.confirmarCartas } });
        st.confirmarCartas = null; st.cartasSel = null; await cargarCartas();
        toast(r.impresas === 1 ? "Carta marcada como impresa. En el kiosco ya aparece lista para recoger." : `${r.impresas} cartas marcadas como impresas. En el kiosco ya aparecen listas para recoger.`);
      } catch (err) { toast(err.message); ok.disabled = false; return; }
      pintar();
    }
  });
  // la lista se va llenando sola: cada minuto revisa si llegaron cartas nuevas
  if (PUEDE_CARTAS) setInterval(async () => {
    if (st.confirmarCartas || document.hidden) return;
    const antes = pendCartas();
    await cargarCartas();
    if (pendCartas() === antes) return;
    if (["inicio", "cartas"].includes(st.ruta)) pintar(); else pintarNav();
  }, 60000);

  // historial de importaciones (se comparte entre Inicio de TI e Importar datos)
  async function cargarImps() {
    try { st.imps = await api("importaciones"); st.impsError = null; }
    catch (e) { st.imps = []; st.impsError = e.message; }
  }
  const CAMPO_ETQ = {
    planta: "Planta", numero_nomina: "Número de nómina", nombre: "Nombre", fecha_ingreso: "Ingreso", turno: "Turno",
    categoria: "Categoría", puesto: "Puesto", clave_supervisor: "Clave del supervisor", nombre_supervisor: "Supervisor",
    centro_costos: "Centro de costos", product_line: "Product line", seccion: "Sección", rfc: "RFC",
    fecha_nacimiento: "Nacimiento", genero: "Género", telefono: "Teléfono", telefono_2: "Teléfono 2", nss: "NSS",
    calle: "Calle", numero_exterior: "Número exterior", colonia: "Colonia", codigo_postal: "Código postal",
  };
  const TIPO_IMP = { plantilla: "Plantilla de empleados", saldos_vacaciones: "Saldos de vacaciones" };
  const esSaldos = i => i?.tipo === "saldos_vacaciones";
  function resumenImp(i) {
    if (i.estado === "publicada" && esSaldos(i)) return `${miles(i.total)} saldos. ${i.nuevos + i.cambios} actualizados, ${i.faltantes} ${i.faltantes === 1 ? "empleado" : "empleados"} sin saldo.`;
    if (i.estado === "publicada") return `${miles(i.total)} registros. ${i.nuevos} nuevos, ${i.cambios} con cambios, ${i.faltantes} ya no vienen.`;
    if (i.estado === "con_errores") return `${esc(i.errores[0] || "El archivo no pasó la revisión.")}${i.errores.length > 1 ? ` Y ${i.errores.length - 1} errores más.` : ""} No se publicó nada.`;
    if (i.estado === "revisada") return "Revisada, falta publicar. Ábrela para continuar.";
    if (i.estado === "descartada") return "Se descartó. No se cambió nada.";
    return "Cargando…";
  }
  const CHIP_IMP = { publicada: ["Publicado", "ok"], revisada: ["Por publicar", "pend"], con_errores: ["No se publicó", "no"], descartada: ["Descartado", "gris"], cargando: ["Cargando", "info"] };

  let toastT;
  function toast(m) { const t = $("#toast"); t.textContent = m; t.classList.add("on"); clearTimeout(toastT); toastT = setTimeout(() => t.classList.remove("on"), 2600); }
  function bitacora(quien, accion, det, tipo) { BITACORA.unshift(["Hoy " + new Date().toLocaleTimeString("es-MX", { hour: "2-digit", minute: "2-digit", hour12: false }), quien, accion, det, tipo]); }
  const yo = () => PANEL.nombre;
  const pendVac = () => (st.vacs || []).filter(v => v.estado === "con_rh").length;
  // Reportes de "Te escuchamos" (Pago, Transporte, Comedor, Checadas, Quejas): RH los contesta y el empleado lo lee en el kiosco
  const PUEDE_REP = ES_SUPER || PANEL.secciones.includes("reportes");
  const reportes = () => st.reportes?.reportes || [];
  async function cargarReportes() {
    if (!PUEDE_REP) return;
    try { st.reportes = await api("reportes"); st.reportesError = null; }
    catch (e) { st.reportes = st.reportes || { reportes: [], por_tema: [] }; st.reportesError = e.message; }
  }
  if (PUEDE_REP) {
    cargarReportes().then(pintarNav);
    // cada minuto; no repinta si RH está escribiendo una respuesta
    setInterval(async () => { await cargarReportes(); pintarNav(); if (st.ruta === "reportes" && !$("#respuesta")?.value.trim()) VISTAS.reportes(); }, 60000);
  }
  const abiertos = () => reportes().filter(t => t.estado !== "cerrado").length;
  const pendCartas = () => porImprimir().length;
  const estadoVac = { pend: ["Por revisar", "pend"], ok: ["Aprobada", "ok"], no: ["Rechazada", "no"] };
  const estadoTk = { nuevo: ["Nuevo", "pend"], proceso: ["En proceso", "info"], cerrado: ["Resuelto", "ok"] };
  const chip = ([txt, cls]) => `<span class="estado ${cls}">${txt}</span>`;
  function vigencia(c) { if (c.hasta < HOY) return ["Terminó", "gris"]; if (c.desde > HOY) return ["Programado", "info"]; return ["En kioscos", "ok"]; }

  // ================= Navegación =================
  function pintarNav() {
    const cuentas = { vacaciones: pendVac(), reportes: reportes().filter(t => t.estado === "nuevo").length, cartas: pendCartas(), datos: (st.datosP?.solicitudes || []).filter(s => s.estado === "pendiente").length + (st.datosP?.actas || []).filter(p => !p.documento_recibido).length + (st.datosP?.maternidad || []).filter(m => m.estado === "en_rh").length, gafetes: (st.gafetes?.reportes || []).filter(r => r.estado === "pendiente" || r.estado === "pago_solicitado").length };
    $("#nav").innerHTML = GRUPOS.map(([titulo, items]) => `<div class="nav-titulo">${titulo}</div>` +
      items.map(([r, n, i]) => `<button class="nav-btn ${st.ruta === r ? "on" : ""}" data-ruta="${r}">${ico(i)}${n}${cuentas[r] ? `<span class="cuenta num">${cuentas[r]}</span>` : ""}</button>`).join("")).join("");
    $("#yo-nom").textContent = PANEL.nombre;
    $("#yo-rol").textContent = PANEL.rol_nombre;
    $("#yo-ini").textContent = iniciales(PANEL.nombre).toUpperCase();
  }
  function ir(ruta) {
    if (!RUTAS.includes(ruta)) ruta = "inicio";
    st.ruta = ruta;
    if (location.hash !== `#${ruta}`) history.replaceState(null, "", `#${ruta}`);
    pintar(); window.scrollTo(0, 0);
  }
  function pintar() {
    pintarNav();
    const [t, s] = TITULOS[`${st.rol}/${st.ruta}`] || TITULOS[st.ruta];
    $("#titulo").innerHTML = `${t}<small>${s}</small>`;
    (VISTAS[`${st.rol}/${st.ruta}`] || VISTAS[st.ruta])(); // las vistas no devuelven nada: no usar ?. ?? aquí
  }
  document.addEventListener("click", e => {
    const n = e.target.closest("[data-ruta]"); if (n) return ir(n.dataset.ruta);
  });

  // ================= Gráfica de barras (SVG, con tooltip) =================
  function barras(datos, alto = 220) {
    const W = 680, H = alto, iz = 34, ab = 34, ar = 12, de = 6;
    const max = 200, paso = 50;
    const anchoZona = (W - iz - de) / datos.length, bw = Math.min(26, anchoZona * .56);
    const y = v => ar + (H - ar - ab) * (1 - v / max);
    let g = "";
    for (let v = 0; v <= max; v += paso) g += `<line x1="${iz}" x2="${W - de}" y1="${y(v)}" y2="${y(v)}" stroke="#E7E9E3" stroke-width="1"/><text x="${iz - 8}" y="${y(v) + 4}" text-anchor="end">${v}</text>`;
    datos.forEach(([dia, n, v], i) => {
      const cx = iz + anchoZona * (i + .5), hoy = i === datos.length - 1;
      if (v > 0) {
        const top = y(v), x = cx - bw / 2, base = y(0), r = 4;
        g += `<path d="M${x} ${base}V${top + r}a${r} ${r} 0 0 1 ${r}-${r}h${bw - 2 * r}a${r} ${r} 0 0 1 ${r} ${r}V${base}z" fill="${hoy ? "#F5821F" : "#006283"}"/>`;
      } else g += `<text x="${cx}" y="${y(0) - 6}" text-anchor="middle" font-size="10">cerrado</text>`;
      g += `<text x="${cx}" y="${H - ab + 16}" text-anchor="middle" ${hoy ? 'font-weight="700" style="fill:#00293F"' : ""}>${n}</text>`;
      g += `<text x="${cx}" y="${H - ab + 29}" text-anchor="middle" font-size="10">${dia}</text>`;
      g += `<rect class="hit" x="${cx - anchoZona / 2}" y="${ar}" width="${anchoZona}" height="${H - ar - ab}" fill="transparent" data-tip="<b>${v || "Cerrado"}</b>${v ? " sesiones" : ""}<br>${dia} ${n} de noviembre${hoy ? ", hoy" : ""}" data-x="${cx / W}" data-y="${(v ? y(v) : y(0)) / H}"/>`;
    });
    return `<div class="grafica"><svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Sesiones en los kioscos por día, del 12 al 25 de noviembre. Hoy: ${datos.at(-1)[2]}.">${g}</svg></div>`;
  }
  document.addEventListener("mousemove", e => {
    const h = e.target.closest?.(".hit"), tip = $("#tip");
    if (!h) { tip.classList.remove("on"); return; }
    const g = h.closest(".grafica"), r = g.getBoundingClientRect();
    tip.innerHTML = h.dataset.tip;
    tip.style.left = (r.left + window.scrollX + r.width * +h.dataset.x) + "px";
    tip.style.top = (r.top + window.scrollY + r.height * +h.dataset.y) + "px";
    tip.classList.add("on");
  });
  function barrasH(datos) {
    const max = Math.max(...datos.map(d => d[1]));
    return `<div class="barras-h">${datos.map(([n, v], i) => `<div class="bh ${i === 0 ? "top" : ""}" title="${n}: ${v} reportes"><span>${n}</span><div class="pista"><div class="barra" style="width:${(v / max) * 100}%"></div></div><span class="v num">${v}</span></div>`).join("")}</div>`;
  }

  // ================= Vistas RH =================
  const VISTAS = {};

  VISTAS["rh/inicio"] = () => {
    const viejos = reportes().filter(t => t.estado !== "cerrado" && t.dias > 2).length, porTema = st.reportes?.por_tema || [];
    if ((PUEDE_VAC && !st.vacs) || (PUEDE_CARTAS && !st.cartas) || (PUEDE_REP && !st.reportes)) { $("#main").innerHTML = `<div class="vacio"><b>Cargando…</b></div>`; Promise.all([PUEDE_VAC && !st.vacs ? cargarVacs() : null, PUEDE_CARTAS && !st.cartas ? cargarCartas() : null, PUEDE_REP && !st.reportes ? cargarReportes() : null]).then(() => st.ruta === "inicio" && pintar()); return; }
    const cartas = porImprimir();
    const pend = (st.vacs || []).filter(v => v.estado === "con_rh").slice(-3), semana = recientes(7);
    $("#main").innerHTML = `
      <div class="rejilla r-4">
        <div class="tarjeta dato clave"><span class="etq">Vacaciones aprobadas, 7 días</span><span class="valor num">${semana.length}</span><span class="nota">${semana.filter(v => v.dias_sin_goce > 0).length} con días sin goce de sueldo${pendVac() ? `. ${pendVac()} sin jefe por revisar` : ""}</span></div>
        <div class="tarjeta dato"><span class="etq">Reportes abiertos</span><span class="valor num">${PUEDE_REP ? abiertos() : "—"}</span><span class="nota ${viejos ? "alerta" : ""}">${!PUEDE_REP ? "No tienes esta sección" : `${viejos} ${viejos === 1 ? "lleva" : "llevan"} más de 2 días`}</span></div>
        <div class="tarjeta dato"><span class="etq">Cartas por imprimir</span><span class="valor num">${pendCartas()}</span><span class="nota">${cartas.length ? `La más antigua: ${horaCarta(cartas[0].pedida)}` : "No hay pendientes"}</span></div>
        <div class="tarjeta dato"><span class="etq">Sesiones en kioscos hoy</span><span class="valor num">${SESIONES.at(-1)[2]}</span><span class="nota">Ayer fueron ${SESIONES.at(-2)[2]}</span></div>
      </div>
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Uso de los kioscos</h2><p>Sesiones por día, últimas dos semanas</p></div>
            <div class="leyenda-g"><span><i style="background:#006283"></i>Días anteriores</span><span><i style="background:#F5821F"></i>Hoy</span></div></div>
          ${barras(SESIONES)}
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Reportes por tema</h2><p>Este mes</p></div></div>
          ${porTema.length ? `${barrasH(porTema)}
          ${porTema[0][1] > (porTema[1]?.[1] || 0) ? `<p class="nota" style="font-size:13px;color:var(--suave);margin-top:14px">"${esc(porTema[0][0])}" es el tema con más reportes este mes.</p>` : ""}`
            : `<div class="vacio"><b>${PUEDE_REP ? "Sin reportes este mes" : "No tienes esta sección"}</b></div>`}
        </section>
      </div>
      ${PUEDE_CARTAS ? `<section class="tarjeta cartas-inicio">
        <div class="cab"><div><h2>Cartas por imprimir</h2><p>Las piden en el kiosco y se recogen en RH. Imprímelas todas de una vez.</p></div>
          <div class="acciones"><button class="boton claro mini" data-ruta="cartas">Ver lista</button>${cartas.length ? `<button class="boton mini" data-imprimir-todas>${ico("i-impresora")}Imprimir todas (${cartas.length})</button>` : ""}</div></div>
        ${avisoImpresion()}
        <div class="lista">${cartas.slice(0, 5).map(c => `<div class="item"><span class="avatar">${esc(iniciales(c.empleado.nombre))}</span>
            <span class="txt"><b>${esc(c.empleado.nombre)}</b><span>${esc(c.carta)}. Folio ${esc(c.folio)}</span></span><span class="estado gris">${horaCarta(c.pedida)}</span></div>`).join("")
          || `<div class="vacio"><b>No hay cartas por imprimir</b><span>Aparecen aquí en cuanto alguien pide una en el kiosco.</span></div>`}
          ${cartas.length > 5 ? `<p class="nota" style="font-size:13px;color:var(--suave);padding:8px 4px">Y ${cartas.length - 5} más.</p>` : ""}</div>
      </section>` : ""}
      ${pend.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Sin jefe: por revisar</h2><p>No tienen jefe en la plantilla, así que las aprueba RH</p></div><button class="boton claro mini" data-ruta="vacaciones">Ver todas</button></div>
        <div class="lista">${pend.slice().reverse().map(v => { const e = v.empleado; return `
          <button class="item" data-ir-vac="${v.id}" data-ir-filtro="pend"><span class="avatar">${esc(iniciales(e.nombre))}</span>
            <span class="txt"><b>${esc(e.nombre)}</b><span>${txt(e.seccion)}. ${rangoVac(v)}, ${v.dias} ${v.dias === 1 ? "día" : "días"}</span></span>
            ${tipoVac(v)}${v.cruces.length ? `<span class="estado pend">Se cruza</span>` : ""}<span class="estado gris">Enviada el ${enviadaVac(v)}</span></button>`; }).join("")}</div>
      </section>` : ""}
      <section class="tarjeta">
        <div class="cab"><div><h2>Vacaciones aprobadas</h2><p>Últimos 7 días. Las aprueba el jefe directo en el kiosco</p></div><button class="boton claro mini" data-ruta="vacaciones">Ver reporte</button></div>
        <div class="lista">${semana.slice(0, 5).map(v => { const e = v.empleado; return `
          <button class="item" data-ir-vac="${v.id}" data-ir-filtro="ok"><span class="avatar">${esc(iniciales(e.nombre))}</span>
            <span class="txt"><b>${esc(e.nombre)}</b><span>${txt(e.seccion)}. ${rangoVac(v)}, ${v.dias} ${v.dias === 1 ? "día" : "días"}</span></span>
            ${tipoVac(v)}<span class="estado ok">Aprobó ${esc(v.rh_resuelto_en ? v.rh_quien || "RH" : (v.jefe || "su jefe").split(" ")[0])}</span></button>`; }).join("") || `<div class="vacio"><b>No hay vacaciones aprobadas esta semana</b><span>Aparecen aquí en cuanto el jefe directo las aprueba en el kiosco.</span></div>`}</div>
      </section>`;
    $("#main").onclick = e => { const b = e.target.closest("[data-ir-vac]"); if (b) { st.vacSel = +b.dataset.irVac; st.vacFiltro = b.dataset.irFiltro || "ok"; ir("vacaciones"); } };
  };

  VISTAS.vacaciones = () => {
    if (!st.vacs) { $("#main").innerHTML = `<div class="vacio"><b>Cargando solicitudes…</b></div>`; cargarVacs().then(() => st.ruta === "vacaciones" && pintar()); return; }
    const filtros = [["ok", "Aprobadas"], ["jefe", "Con el jefe"], ["no", "Rechazadas"], ["todas", "Todas"]];
    if (st.vacs.some(v => v.estado === "con_rh") || st.vacFiltro === "pend") filtros.splice(2, 0, ["pend", "Sin jefe: por revisar"]);
    const de = k => k === "todas" ? st.vacs : st.vacs.filter(v => FILTRO_VAC[k].includes(v.estado));
    const lista = de(st.vacFiltro);
    if (!lista.some(v => v.id === st.vacSel)) st.vacSel = lista[0]?.id;
    const v = lista.find(x => x.id === st.vacSel), e = v?.empleado;
    const historia = v ? [
      ["Enviada desde el kiosco", fechaHora(v.enviada)],
      v.jefe ? ["Jefe directo", `${esc(v.jefe)}${v.jefe_resuelto_en ? `. ${v.estado === "rechazada_jefe" ? "Rechazó" : "Aprobó"} el ${fechaHora(v.jefe_resuelto_en)}` : ". Aún no responde"}`] : ["Jefe directo", "Sin jefe registrado en la plantilla: llegó directo a RH"],
      v.rh_resuelto_en ? ["RH", `${esc(v.rh_quien || "RH")}, ${fechaHora(v.rh_resuelto_en)}`] : null,
    ].filter(Boolean) : [];
    const detalle = !v ? `<div class="vacio">${ico("i-palomita")}<b>No hay solicitudes aquí</b><span>${st.vacFiltro === "pend" ? "Solo llegan aquí las de quien no tiene jefe en la plantilla." : st.vacFiltro === "ok" ? "Aparecen aquí en cuanto el jefe directo las aprueba en el kiosco." : "Cuando un empleado solicite vacaciones en el kiosco, aparece en esta lista."}</span></div>` : `
      <div class="detalle">
        <div class="cab" style="margin:0"><div><h2>${esc(e.nombre)}</h2><p>${txt(e.puesto)}, ${txt(e.seccion)}. Turno ${txt(e.turno)}. No. ${esc(e.numero)}</p></div>${chip(CHIP_VAC[v.estado])}</div>
        <div class="renglones">
          <div class="renglon"><span>Folio</span><b class="num">${esc(v.folio)}</b></div>
          <div class="renglon"><span>Tipo</span><b>${TIPO_VAC[v.tipo] || "Vacaciones"}</b></div>
          <div class="renglon"><span>Fechas</span><b>${rangoVac(v)}</b></div>
          ${v.dias_vacaciones > 0 ? `<div class="renglon"><span>Días de vacaciones</span><b class="num">${v.dias_vacaciones}${v.dias_sin_goce ? (v.seguidos === false ? ` (${diasVac(v.fechas.slice(0, v.dias_vacaciones))})` : ` (hasta el ${diaVac(v.vacaciones_hasta)})`) : ""}</b></div>` : ""}
          ${v.dias_sin_goce > 0 ? `<div class="renglon"><span>Días sin goce de sueldo</span><b class="num">${v.dias_sin_goce} (${v.seguidos === false ? diasVac(v.fechas.slice(v.dias_vacaciones)) : `desde el ${diaVac(v.sin_goce_desde)}`})</b></div>` : ""}
          <div class="renglon"><span>Regresa</span><b>${v.regreso ? diaVac(v.regreso) : "—"}</b></div>
          ${historia.map(([a, b]) => `<div class="renglon"><span>${a}</span><b>${b}</b></div>`).join("")}
        </div>
        ${v.cruces.length ? `<div class="aviso-linea">${ico("i-alerta")}<span><b>Se cruza con otra solicitud de ${txt(e.seccion)}.</b> ${v.cruces.map(c => `${esc(c.nombre)}: ${rangoVac(c).toLowerCase()} (${c.estado.toLowerCase()})`).join(". ")}.</span></div>` : ""}
        ${v.estado === "con_rh" ? (st.rechazo ? `
          <div class="campo"><label for="motivo">Motivo del rechazo</label><textarea id="motivo" maxlength="500" placeholder="El empleado lo verá en el kiosco. Ejemplo: Esos días hay inventario anual."></textarea><span class="ayuda">Escribe una razón clara para que pueda elegir otras fechas.</span></div>
          <div class="acciones" style="justify-content:flex-start"><button class="boton peligro" id="confirmar-rechazo" ${st.vacEnviando ? "disabled" : ""}>${ico("i-x")}Rechazar solicitud</button><button class="boton claro" id="cancelar-rechazo">Cancelar</button></div>` : `
          <div class="acciones" style="justify-content:flex-start"><button class="boton" id="aprobar" ${st.vacEnviando ? "disabled" : ""}>${ico("i-palomita")}Aprobar</button><button class="boton peligro" id="rechazar">${ico("i-x")}Rechazar</button></div>
          <p style="font-size:13px;color:var(--suave)">El empleado ve la respuesta en el kiosco la próxima vez que entre. En esta fase, el registro en A3 se captura a mano.</p>`)
        : v.estado === "con_jefe" ? `<div class="aviso-linea">${ico("i-sol")}<span>Espera la respuesta de su jefe directo en el kiosco. Con su aprobación queda aprobada; RH no tiene que hacer nada.</span></div>`
        : `<div class="aviso-linea ${v.estado === "aprobada" ? "bien" : "error"}">${ico(v.estado === "aprobada" ? "i-palomita" : "i-x")}<span>${
            v.estado === "aprobada" ? (v.rh_resuelto_en ? `Aprobada por ${esc(v.rh_quien || "RH")}.` : `Aprobada por su jefe directo, ${esc(v.jefe || "")}.${v.dias_sin_goce > 0 ? ` Tiene ${v.dias_sin_goce} ${v.dias_sin_goce === 1 ? "día" : "días"} sin goce de sueldo desde el ${diaVac(v.sin_goce_desde)}: descuéntalos en nómina.` : ""}`)
            : v.estado === "rechazada_jefe" ? `Rechazada por su jefe directo. Motivo: ${txt(v.jefe_motivo)}`
            : v.estado === "rechazada_rh" ? `Rechazada por ${esc(v.rh_quien || "RH")}. Motivo: ${txt(v.rh_motivo)}` : "Cancelada."}</span></div>`}
      </div>`;
    $("#main").innerHTML = `
      ${st.vacsError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.vacsError)}</span></div>` : ""}
      <div class="filtros">${filtros.map(([k, n]) => `<button class="filtro ${st.vacFiltro === k ? "on" : ""}" data-f="${k}">${n}<span class="n num">${de(k).length}</span></button>`).join("")}</div>
      <div class="rejilla r-3-2">
        <section class="tarjeta"><div class="tabla-caja"><table>
          <thead><tr><th>Empleado</th><th>Fechas</th><th class="der">Días</th><th>Enviada</th><th>Estado</th></tr></thead>
          <tbody>${lista.map(x => `<tr class="clic ${x.id === st.vacSel ? "sel" : ""}" data-vac="${x.id}">
            <td><b>${esc(x.empleado.nombre)}</b><span class="sub">${txt(x.empleado.seccion)}</span></td><td>${rangoVac(x)}${x.dias_sin_goce > 0 ? `<span class="sub" style="color:#A8322E;font-weight:700">${sinGoceTxt(x)}</span>` : ""}${x.cruces.length ? `<span class="sub" style="color:#8A5A07">Se cruza con otra solicitud</span>` : ""}</td>
            <td class="der num">${x.dias}</td><td>${enviadaVac(x)}</td><td>${chip(CHIP_VAC[x.estado])}</td></tr>`).join("") || `<tr><td colspan="5"><div class="vacio"><b>Nada por aquí</b></div></td></tr>`}</tbody>
        </table></div></section>
        <section class="tarjeta">${detalle}</section>
      </div>`;
    const resolver = async (accion, datos) => {
      st.vacEnviando = true; VISTAS.vacaciones();
      try {
        await api(`vacaciones/${v.id}/${accion}`, { metodo: "POST", datos: datos || {} });
        toast(accion === "aprobar" ? `Aprobada. ${e.nombre.split(" ")[0]} lo verá en el kiosco.` : "Rechazada. El motivo se muestra en el kiosco.");
        st.rechazo = false;
      } catch (err) { toast(err.message); }
      st.vacEnviando = false;
      await cargarVacs(); pintar();
    };
    $("#main").onclick = ev => {
      const f = ev.target.closest("[data-f]"); if (f) { st.vacFiltro = f.dataset.f; st.rechazo = false; return VISTAS.vacaciones(); }
      const r = ev.target.closest("[data-vac]"); if (r) { st.vacSel = +r.dataset.vac; st.rechazo = false; return VISTAS.vacaciones(); }
      if (ev.target.closest("#aprobar")) return resolver("aprobar");
      if (ev.target.closest("#rechazar")) { st.rechazo = true; VISTAS.vacaciones(); return $("#motivo").focus(); }
      if (ev.target.closest("#cancelar-rechazo")) { st.rechazo = false; return VISTAS.vacaciones(); }
      if (ev.target.closest("#confirmar-rechazo")) {
        const m = $("#motivo").value.trim();
        if (!m) { $("#motivo").focus(); return toast("Escribe el motivo para que el empleado sepa qué cambiar."); }
        return resolver("rechazar", { motivo: m });
      }
    };
  };

  VISTAS.reportes = () => {
    if (!st.reportes) { $("#main").innerHTML = `<div class="vacio"><b>Cargando…</b></div>`; cargarReportes().then(() => st.ruta === "reportes" && pintar()); return; }
    const filtros = [["abiertos", "Abiertos"], ["nuevo", "Nuevos"], ["proceso", "En proceso"], ["cerrado", "Resueltos"]];
    const pasa = (t, f) => f === "abiertos" ? t.estado !== "cerrado" : t.estado === f;
    const todos = reportes(), lista = todos.filter(t => pasa(t, st.tkFiltro));
    if (!lista.some(t => t.id === st.tkSel)) st.tkSel = lista[0]?.id;
    const t = lista.find(x => x.id === st.tkSel), e = t?.empleado, vacio = todos.length ? "Nada en esta lista" : "Todavía no hay reportes";
    const det = !t ? `<div class="vacio">${ico("i-palomita")}<b>${vacio}</b><span>Aparecen aquí en cuanto alguien reporta algo en "Te escuchamos".</span></div>` : `
      <div class="detalle">
        <div class="cab" style="margin:0"><div><h2>${esc(t.motivo)}</h2><p>${esc(t.tema_nombre)}. ${esc(t.folio)}, enviado el ${horaCarta(t.creado)}</p></div>${chip(estadoTk[t.estado])}</div>
        <div class="renglones">
          <div class="renglon"><span>Empleado</span><b>${esc(e.nombre)}. No. ${esc(e.numero)}</b></div>
          <div class="renglon"><span>Área y turno</span><b>${txt(e.seccion)}, ${txt(e.turno)}</b></div>
          ${t.cuando ? `<div class="renglon"><span>Cuándo pasó</span><b>${esc(t.cuando)}</b></div>` : ""}
          ${t.ruta ? `<div class="renglon"><span>Ruta</span><b>${esc(t.ruta)}</b></div>` : ""}
        </div>
        <div class="hilo">
          <div class="burbuja"><span class="de">${esc(e.nombre.split(" ")[0])}, desde el kiosco</span>${esc(t.comentario || t.motivo)}</div>
          ${t.respuestas.map(h => `<div class="burbuja rh"><span class="de">${esc(h.de)}, ${horaCarta(h.cuando)}</span>${esc(h.texto)}</div>`).join("")}
        </div>
        ${t.respuestas.length ? `<p class="nota" style="font-size:13px;color:var(--suave);margin:0">${t.sin_leer ? "Todavía no lee tu última respuesta." : "Ya leyó tu última respuesta."}</p>` : ""}
        ${t.estado !== "cerrado" ? `
          <div class="campo"><label for="respuesta">Responder</label><textarea id="respuesta" maxlength="1000" placeholder="Escribe en lenguaje sencillo. El empleado lo lee en el kiosco."></textarea></div>
          <div class="acciones" style="justify-content:flex-start"><button class="boton" id="responder">${ico("i-chat")}Enviar respuesta</button><button class="boton claro" id="resolver">${ico("i-palomita")}Marcar como resuelto</button></div>` : ""}
      </div>`;
    $("#main").innerHTML = `
      ${st.reportesError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.reportesError)}</span></div>` : ""}
      <div class="filtros">${filtros.map(([k, n]) => `<button class="filtro ${st.tkFiltro === k ? "on" : ""}" data-f="${k}">${n}<span class="n num">${todos.filter(x => pasa(x, k)).length}</span></button>`).join("")}</div>
      <div class="rejilla r-2-3">
        <section class="tarjeta"><div class="lista">${lista.map(x => `
          <button class="item ${x.id === st.tkSel ? "on" : ""}" data-tk="${x.id}"><span class="ic">${ico("i-chat")}</span>
            <span class="txt"><b>${esc(x.motivo)}</b><span>${esc(x.empleado.nombre)}. ${esc(x.tema_nombre)}</span></span>
            ${x.estado !== "cerrado" && x.dias > 2 ? `<span class="estado pend">${x.dias} días</span>` : `<span class="estado gris">${horaCarta(x.creado)}</span>`}</button>`).join("") || `<div class="vacio"><b>${vacio}</b></div>`}</div></section>
        <section class="tarjeta">${det}</section>
      </div>`;
    $("#main").onclick = async ev => {
      const f = ev.target.closest("[data-f]"); if (f) { st.tkFiltro = f.dataset.f; return VISTAS.reportes(); }
      const r = ev.target.closest("[data-tk]"); if (r) { st.tkSel = +r.dataset.tk; return VISTAS.reportes(); }
      const resp = ev.target.closest("#responder"), res = ev.target.closest("#resolver");
      if (!resp && !res) return;
      const texto = $("#respuesta").value.trim();
      if (resp && !texto) { $("#respuesta").focus(); return toast("Escribe la respuesta antes de enviarla."); }
      if (res && texto) { $("#respuesta").focus(); return toast("Tienes una respuesta sin enviar. Envíala o bórrala antes de resolver."); }
      (resp || res).disabled = true;
      try {
        await api(`reportes/${t.id}/${resp ? "responder" : "resolver"}`, { metodo: "POST", datos: resp ? { texto } : {} });
        await cargarReportes(); toast(resp ? "Enviada. El empleado la ve en el kiosco." : "Reporte resuelto. El empleado lo ve en el kiosco.");
      } catch (err) { (resp || res).disabled = false; return toast(err.message); }
      pintar();
    };
  };

  VISTAS.cartas = () => {
    if (!st.cartas) { $("#main").innerHTML = `<div class="vacio"><b>Cargando cartas…</b></div>`; cargarCartas().then(() => st.ruta === "cartas" && pintar()); return; }
    const pend = porImprimir(), impresas = st.cartas.filter(c => c.estado === "impresa").reverse();
    // por omisión van todas seleccionadas; RH puede quitar alguna antes de imprimir
    const sel = st.cartasSel ? pend.filter(c => st.cartasSel.has(c.id)) : pend;
    const marcada = c => !st.cartasSel || st.cartasSel.has(c.id);
    const fila = (c, pendiente) => `<tr>
        ${pendiente ? `<td><input type="checkbox" class="sel-carta" data-id="${c.id}" ${marcada(c) ? "checked" : ""} aria-label="Imprimir ${esc(c.folio)}"></td>` : ""}
        <td class="num">${esc(c.folio)}</td><td><b>${esc(c.empleado.nombre)}</b><span class="sub">No. ${esc(c.empleado.numero)}. ${txt(c.empleado.puesto)}</span></td>
        <td>${esc(c.carta)}<span class="sub">${esc(c.constancia)}</span></td>
        <td>${pendiente && st.cartaDirigir === c.id
          ? `<div class="rechazo-dato"><input id="carta-dirigida" maxlength="120" value="${esc(c.dirigida)}" aria-label="Dirigida a"><button class="boton mini" data-dirigir-ok="${c.id}">Guardar</button><button class="boton claro mini" data-dirigir-no>Cancelar</button></div>`
          : `${esc(c.dirigida)}${pendiente ? `<br><button class="enlace-mini" data-dirigir="${c.id}">Cambiar</button>` : ""}`}</td>
        <td>${pendiente ? horaCarta(c.pedida) : `${horaCarta(c.impresa)}<span class="sub">${txt(c.impresa_por)}</span>`}</td>
        <td class="der"><button class="boton claro mini" data-una="${c.id}">${ico("i-impresora")}${pendiente ? "Imprimir" : "Volver a imprimir"}</button></td></tr>`;
    $("#main").innerHTML = `
      ${st.cartasError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.cartasError)}</span></div>` : ""}
      <section class="tarjeta">
        <div class="cab"><div><h2>Por imprimir</h2><p>${pend.length ? `${pend.length} ${pend.length === 1 ? "carta" : "cartas"}. Se abre una ventana con una carta por hoja.` : "No hay cartas pendientes."}</p></div>
          ${pend.length ? `<button class="boton" id="imprimir-sel">${ico("i-impresora")}Imprimir ${sel.length === pend.length ? "todas" : "seleccionadas"} (${sel.length})</button>` : ""}</div>
        ${avisoImpresion()}
        ${pend.length ? `<div class="tabla-caja"><table>
          <thead><tr><th><input type="checkbox" id="sel-todas" ${sel.length === pend.length ? "checked" : ""} aria-label="Seleccionar todas"></th><th>Folio</th><th>Empleado</th><th>Carta</th><th>Dirigida a</th><th>Pedida</th><th class="der">Acción</th></tr></thead>
          <tbody>${pend.map(c => fila(c, true)).join("")}</tbody></table></div>`
          : `<div class="vacio"><b>Todo impreso</b><span>Las cartas aparecen aquí en cuanto alguien las pide en el kiosco.</span></div>`}
      </section>
      ${impresas.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Impresas en los últimos 7 días</h2><p>El empleado las ve en el kiosco como listas para recoger.</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Carta</th><th>Dirigida a</th><th>Impresa</th><th class="der">Acción</th></tr></thead>
          <tbody>${impresas.map(c => fila(c, false)).join("")}</tbody></table></div>
      </section>` : ""}`;
    $("#main").onclick = async ev => {
      const d = ev.target.closest("[data-dirigir]"), ok = ev.target.closest("[data-dirigir-ok]");
      if (d) { st.cartaDirigir = +d.dataset.dirigir; pintar(); $("#carta-dirigida")?.select(); return; }
      if (ev.target.closest("[data-dirigir-no]")) { st.cartaDirigir = null; return pintar(); }
      if (ok) {
        ok.disabled = true;
        try { await api(`cartas/${ok.dataset.dirigirOk}/dirigida`, { metodo: "POST", datos: { dirigida: $("#carta-dirigida").value } }); st.cartaDirigir = null; await cargarCartas(); toast("Listo. La carta ya va dirigida a ese nombre."); }
        catch (e) { ok.disabled = false; return toast(e.message); }
        return pintar();
      }
      const una = ev.target.closest("[data-una]");
      if (una) { const c = st.cartas.find(x => x.id === +una.dataset.una); return imprimirCartas([c.id], c.estado === "impresa"); }
      if (ev.target.closest("#imprimir-sel")) return imprimirCartas(sel.map(c => c.id));
    };
    $("#main").onchange = ev => {
      if (ev.target.id === "sel-todas") { st.cartasSel = ev.target.checked ? null : new Set(); return pintar(); }
      if (ev.target.classList.contains("sel-carta")) {
        if (!st.cartasSel) st.cartasSel = new Set(pend.map(c => c.id));
        st.cartasSel[ev.target.checked ? "add" : "delete"](+ev.target.dataset.id);
        if (st.cartasSel.size === pend.length) st.cartasSel = null;
        pintar();
      }
    };
  };

  // Datos personales: lo pide el empleado en el kiosco ("Te escuchamos"); RH lo valida cuando trae su documento
  // (acta de nacimiento o comprobante de domicilio; el teléfono no lleva) o lo rechaza con motivo.
  // Validar no cambia la plantilla: RH lo actualiza en su sistema y llega con el siguiente Excel.
  async function cargarDatosP() {
    try { st.datosP = await api("datos"); st.datosPError = null; }
    catch (e) { st.datosP = st.datosP || { solicitudes: [] }; st.datosPError = e.message; }
  }
  if (ES_SUPER || PANEL.secciones.includes("datos")) cargarDatosP().then(pintarNav);
  VISTAS.datos = () => {
    if (!st.datosP) { $("#main").innerHTML = `<div class="vacio"><b>Cargando…</b></div>`; cargarDatosP().then(() => st.ruta === "datos" && pintar()); return; }
    const todas = st.datosP.solicitudes, pend = todas.filter(s => s.estado === "pendiente"), hechas = todas.filter(s => s.estado !== "pendiente").reverse();
    const valor = (s, v) => s.dato === "hijos" ? (v == null ? "—" : `${esc(v)} ${+v === 1 ? "hijo" : "hijos"}`) : txt(v);
    const doc = s => !s.documento ? `<span class="sub">No lleva documento</span>`
      : `${esc(s.documento[0].toUpperCase() + s.documento.slice(1))}<span class="sub">${s.vencida ? `<b class="rojo">No lo ha traído.</b> Plazo: ` : "Plazo: "}${fechaCorta(s.limite)}</span>`;
    const emp = s => `<b>${esc(s.empleado.nombre)}</b><span class="sub">No. ${esc(s.empleado.numero)}. ${txt(s.empleado.puesto)}</span>`;
    const filaPend = s => `<tr>
        <td class="num">${esc(s.folio)}<span class="sub">${horaCarta(s.pedida)}</span></td><td>${emp(s)}</td>
        <td><b>${esc(s.dato_nombre)}</b><span class="sub">Antes: ${valor(s, s.valor_anterior)}</span><span class="sub">Nuevo: <b>${valor(s, s.valor_nuevo)}</b></span></td>
        <td>${doc(s)}</td>
        <td class="der">${st.datoRechazo === s.id
          ? `<div class="rechazo-dato"><input id="dato-motivo" maxlength="500" placeholder="Motivo (lo verá en el kiosco)"><button class="boton mini peligro" data-rechazar="${s.id}">Rechazar</button><button class="boton claro mini" data-cancelar-rechazo>Cancelar</button></div>`
          : `<button class="boton mini" data-validar="${s.id}">${ico("i-palomita")}${s.documento ? "Trajo su documento" : "Validar"}</button> <button class="boton claro mini" data-rechazo="${s.id}">Rechazar</button>`}</td></tr>`;
    const filaHecha = s => `<tr><td class="num">${esc(s.folio)}</td><td>${emp(s)}</td><td>${esc(s.dato_nombre)}: ${valor(s, s.valor_nuevo)}</td>
        <td>${chip(s.estado === "validada" ? ["Validado", "ok"] : ["Rechazado", "no"])}${s.rh_motivo ? `<span class="sub">${esc(s.rh_motivo)}</span>` : ""}</td>
        <td>${horaCarta(s.rh_resuelto_en)}<span class="sub">${txt(s.rh_quien)}</span></td></tr>`;
    // actas de permisos por matrimonio o fallecimiento ya aprobados por el jefe: RH marca cuando se la llevan
    const actas = st.datosP.actas || [], faltan = actas.filter(p => !p.documento_recibido), recibidas = actas.filter(p => p.documento_recibido);
    const dias = p => p.fechas.length === 1 ? fechaCorta(p.fechas[0]) : `${fechaCorta(p.fechas[0])} al ${fechaCorta(p.fechas.at(-1))}`;
    const filaActa = p => `<tr><td class="num">${esc(p.folio)}</td><td>${emp(p)}</td>
        <td><b>${esc(p.tipo_nombre)}</b><span class="sub">${dias(p)}${p.familiar ? `. ${esc(p.familiar)}` : ""}</span><span class="sub">Aprobó: ${txt(p.jefe)}</span></td>
        <td>${doc(p)}</td>
        <td class="der">${p.documento_recibido ? `${chip(["Recibida", "ok"])}<span class="sub">${horaCarta(p.recibida)}. ${txt(p.rh_quien)}</span>` : `<button class="boton mini" data-acta="${p.id}">${ico("i-palomita")}Trajo su acta</button>`}</td></tr>`;
    // maternidad: fechas estimadas hasta que trae la incapacidad del IMSS; RH pone las definitivas y las puede corregir
    const mats = st.datosP.maternidad || [], matsPend = mats.filter(m => m.estado === "en_rh");
    const filaMat = m => `<tr><td class="num">${esc(m.folio)}<span class="sub">${horaCarta(m.enviada)}</span></td><td>${emp(m)}</td>
        <td>${fechaCorta(m.fecha_parto)}</td>
        <td>${fechaCorta(m.inicio)} al ${fechaCorta(m.fin)}<span class="sub">${m.estado === "en_rh" ? "Estimadas" : `De la incapacidad. Regresa: ${fechaCorta(m.regreso)}`}</span></td>
        <td class="der">${st.matEditar === m.id
          ? `<div class="rechazo-dato mat-fechas"><label>Del <input type="date" id="mat-inicio" value="${m.inicio}"></label><label>al <input type="date" id="mat-fin" value="${m.fin}"></label><button class="boton mini" data-mat-guardar="${m.id}">Guardar</button><button class="boton claro mini" data-mat-no>Cancelar</button></div>`
          : m.estado === "en_rh" ? `<button class="boton mini" data-mat="${m.id}">${ico("i-palomita")}Trajo su incapacidad</button>`
          : `${chip(["Registrada", "ok"])} <button class="boton claro mini" data-mat="${m.id}">Corregir fechas</button><span class="sub">${txt(m.rh_quien)}</span>`}</td></tr>`;
    $("#main").innerHTML = `
      ${st.datosPError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.datosPError)}</span></div>` : ""}
      <section class="tarjeta">
        <div class="cab"><div><h2>Por validar</h2><p>${pend.length ? `${pend.length} ${pend.length === 1 ? "solicitud" : "solicitudes"}. Valida cuando la persona traiga su documento y ya lo hayas actualizado en tu sistema.` : "No hay cambios pendientes."}</p></div></div>
        ${pend.length ? `<div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Cambio</th><th>Documento</th><th class="der">Acción</th></tr></thead>
          <tbody>${pend.map(filaPend).join("")}</tbody></table></div>`
          : `<div class="vacio"><b>Todo al día</b><span>Aparecen aquí en cuanto alguien pide un cambio en el kiosco.</span></div>`}
      </section>
      ${mats.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Licencias de maternidad</h2><p>${matsPend.length ? `${matsPend.length} por registrar. ` : ""}Nadie las aprueba: es un derecho. Pon las fechas de la incapacidad del IMSS cuando la traiga. Su jefe no las ve en el kiosco; avísale tú.</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleada</th><th>Parto probable</th><th>Licencia</th><th class="der">Acción</th></tr></thead>
          <tbody>${mats.map(filaMat).join("")}</tbody></table></div>
      </section>` : ""}
      ${actas.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Actas de permisos especiales</h2><p>${faltan.length ? `${faltan.length} por recibir. ` : ""}Permisos por matrimonio o fallecimiento que ya aprobó su jefe. Márcala cuando la persona la traiga.</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Permiso</th><th>Acta</th><th class="der">Acción</th></tr></thead>
          <tbody>${[...faltan, ...recibidas].map(filaActa).join("")}</tbody></table></div>
      </section>` : ""}
      ${hechas.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Resueltas en los últimos 30 días</h2><p>El empleado ve el resultado en el kiosco, en "Te escuchamos".</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Cambio</th><th>Resultado</th><th>Cuándo</th></tr></thead>
          <tbody>${hechas.map(filaHecha).join("")}</tbody></table></div>
      </section>` : ""}`;
    if (st.datoRechazo) $("#dato-motivo")?.focus();
    $("#main").onclick = async ev => {
      let b;
      if ((b = ev.target.closest("[data-rechazo]"))) { st.datoRechazo = +b.dataset.rechazo; return pintar(); }
      if (ev.target.closest("[data-cancelar-rechazo]")) { st.datoRechazo = null; return pintar(); }
      if ((b = ev.target.closest("[data-mat]"))) { st.matEditar = +b.dataset.mat; return pintar(); }
      if (ev.target.closest("[data-mat-no]")) { st.matEditar = null; return pintar(); }
      if ((b = ev.target.closest("[data-mat-guardar]"))) {
        b.disabled = true;
        try {
          await api(`datos/maternidad/${b.dataset.matGuardar}/registrar`, { metodo: "POST", datos: { inicio: $("#mat-inicio").value, fin: $("#mat-fin").value } });
          st.matEditar = null; await cargarDatosP(); toast("Licencia registrada. La empleada ya ve las fechas en el kiosco.");
        } catch (e) { b.disabled = false; return toast(e.message); }
        return pintar();
      }
      if ((b = ev.target.closest("[data-acta]"))) {
        b.disabled = true;
        try { await api(`datos/permisos/${b.dataset.acta}/acta`, { metodo: "POST" }); await cargarDatosP(); toast("Acta recibida. Al empleado ya no le sale el recordatorio."); }
        catch (e) { toast(e.message); }
        return pintar();
      }
      const val = ev.target.closest("[data-validar]"), rec = ev.target.closest("[data-rechazar]");
      if (!val && !rec) return;
      const id = +(val || rec).dataset[val ? "validar" : "rechazar"], motivo = rec ? $("#dato-motivo").value.trim() : null;
      if (rec && !motivo) { $("#dato-motivo").focus(); return toast("Escribe el motivo; la persona lo verá en el kiosco."); }
      (val || rec).disabled = true;
      try {
        await api(`datos/${id}/${val ? "validar" : "rechazar"}`, { metodo: "POST", datos: rec ? { motivo } : {} });
        st.datoRechazo = null; await cargarDatosP();
        toast(val ? "Validado. En el kiosco ya aparece como validado." : "Rechazado. La persona verá el motivo en el kiosco.");
      } catch (e) { toast(e.message); }
      pintar();
    };
  };

  // Gafetes y accesos (cliente, dic. 2026): el empleado reporta en el kiosco que perdió su gafete o su tarjeta de acceso;
  // RH hace la solicitud de pago y la marca aquí; cuando la persona paga en Laborales, marca que ya se pagó y pasa a
  // caseta, que avisa en el kiosco que está listo y lo entrega.
  async function cargarGafetes() {
    try { st.gafetes = await api("gafetes"); st.gafetesError = null; }
    catch (e) { st.gafetes = st.gafetes || { reportes: [] }; st.gafetesError = e.message; }
  }
  if (ES_SUPER || PANEL.secciones.includes("gafetes")) cargarGafetes().then(pintarNav);
  const GAFETE_RH = { pendiente: "Por solicitar pago", pago_solicitado: "Esperando el pago", pagado: "Caseta lo prepara", listo: "Listo en caseta", entregado: "Entregado" };
  VISTAS.gafetes = () => {
    if (!st.gafetes) { $("#main").innerHTML = `<div class="vacio"><b>Cargando…</b></div>`; cargarGafetes().then(() => st.ruta === "gafetes" && pintar()); return; }
    const todos = st.gafetes.reportes, de = (...e) => todos.filter(r => e.includes(r.estado));
    const pend = de("pendiente", "pago_solicitado"), caseta = de("pagado", "listo"), entregados = de("entregado").reverse();
    const emp = r => `<b>${esc(r.empleado.nombre)}</b><span class="sub">No. ${esc(r.empleado.numero)}. ${txt(r.empleado.puesto)}</span>`;
    const cuando = (iso, quien) => iso ? `${horaCarta(iso)}${quien ? `<span class="sub">${esc(quien)}</span>` : ""}` : "—";
    const filaPend = r => `<tr><td class="num">${esc(r.folio)}<span class="sub">${horaCarta(r.reportado)}</span></td><td>${emp(r)}</td><td><b>${esc(r.que_nombre)}</b></td>
        <td>${r.estado === "pendiente" ? chip([GAFETE_RH.pendiente, "pend"]) : `${chip([GAFETE_RH.pago_solicitado, "info"])}<span class="sub">Solicitud del ${horaCarta(r.rh_resuelto_en)}</span>`}</td>
        <td class="der">${r.estado === "pendiente"
          ? `<button class="boton mini" data-gaf="pago-solicitado" data-id="${r.id}">${ico("i-palomita")}Ya hice la solicitud de pago</button>`
          : `<button class="boton mini" data-gaf="pagado" data-id="${r.id}">${ico("i-palomita")}Ya se pagó</button>`}</td></tr>`;
    const filaCaseta = r => `<tr><td class="num">${esc(r.folio)}</td><td>${emp(r)}</td><td>${esc(r.que_nombre)}</td>
        <td>${chip([GAFETE_RH[r.estado], r.estado === "listo" ? "ok" : "info"])}</td>
        <td>${r.estado === "listo" ? cuando(r.listo_en, r.listo_quien) : cuando(r.pagado_en, r.pagado_quien)}</td></tr>`;
    const filaEntregada = r => `<tr><td class="num">${esc(r.folio)}</td><td>${emp(r)}</td><td>${esc(r.que_nombre)}</td>
        <td>${cuando(r.pagado_en, r.pagado_quien)}</td><td>${cuando(r.entregado_en, r.entregado_quien)}</td></tr>`;
    $("#main").innerHTML = `
      ${st.gafetesError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.gafetesError)}</span></div>` : ""}
      <section class="tarjeta">
        <div class="cab"><div><h2>Por atender</h2><p>${pend.length ? "Haz la solicitud de pago y márcala aquí. Cuando la persona pague en Laborales, marca que ya se pagó: pasa a caseta." : "No hay reportes pendientes."}</p></div></div>
        ${pend.length ? `<div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Qué perdió</th><th>Paso</th><th class="der">Acción</th></tr></thead>
          <tbody>${pend.map(filaPend).join("")}</tbody></table></div>`
          : `<div class="vacio"><b>Todo al día</b><span>Aparecen aquí en cuanto alguien reporta en el kiosco que perdió su gafete o su tarjeta de acceso.</span></div>`}
      </section>
      ${caseta.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>En caseta</h2><p>Ya se pagaron. Caseta avisa en el kiosco cuando el nuevo está listo y marca cuando lo entrega.</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Qué perdió</th><th>Estado</th><th>Desde</th></tr></thead>
          <tbody>${caseta.map(filaCaseta).join("")}</tbody></table></div>
      </section>` : ""}
      ${entregados.length ? `<section class="tarjeta">
        <div class="cab"><div><h2>Entregados en los últimos 30 días</h2><p>El empleado lo ve en el kiosco, en "Te escuchamos".</p></div></div>
        <div class="tabla-caja"><table>
          <thead><tr><th>Folio</th><th>Empleado</th><th>Qué perdió</th><th>Pagado</th><th>Entregado en caseta</th></tr></thead>
          <tbody>${entregados.map(filaEntregada).join("")}</tbody></table></div>
      </section>` : ""}`;
    $("#main").onclick = async ev => {
      const b = ev.target.closest("[data-gaf]");
      if (!b) return;
      b.disabled = true;
      const pagado = b.dataset.gaf === "pagado";
      try { await api(`gafetes/${b.dataset.id}/${b.dataset.gaf}`, { metodo: "POST" }); await cargarGafetes(); toast(pagado ? "Listo. Pasó a caseta; ellos avisan a la persona cuando esté listo." : "Listo. En el kiosco ya aparece como pago solicitado."); }
      catch (e) { toast(e.message); }
      pintar();
    };
  };

  // Reduce la imagen a un tamaño de cartel (lado mayor 1400 px) para no llenar el almacenamiento
  function prepararImagen(archivo, max = 1400) {
    return new Promise((ok, mal) => {
      const url = URL.createObjectURL(archivo), im = new Image();
      im.onload = () => {
        const k = Math.min(1, max / Math.max(im.naturalWidth, im.naturalHeight));
        const c = document.createElement("canvas"); c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k);
        const g = c.getContext("2d"); g.fillStyle = "#fff"; g.fillRect(0, 0, c.width, c.height); g.drawImage(im, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url); ok(c.toDataURL("image/jpeg", .85));
      };
      im.onerror = () => { URL.revokeObjectURL(url); mal(); };
      im.src = url;
    });
  }

  // Menú del comedor: una sola imagen que el kiosco muestra en "Menú". Cada imagen nueva reemplaza a la anterior.
  // En la maqueta se comparte con el kiosco por localStorage, como los carteles.
  const LLAVE_MENU = "kiosko-menu";
  function leerMenu() {
    try { const g = JSON.parse(localStorage.getItem(LLAVE_MENU)); if (g && g.img) return g; } catch (e) { /* sin almacenamiento */ }
    return { img: "assets/carteles/menu-semana.svg", archivo: "", ejemplo: true };
  }

  VISTAS.comunicados = () => {
    const n = st.comNuevo, menu = leerMenu();
    const fondo = i => i ? `background-image:url('${i.replace(/'/g, "%27")}')` : "";
    $("#main").innerHTML = `
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Avisos publicados y programados</h2><p>Los banners corren por la parte inferior del kiosco; el que tiene cartel lo abre al tocarlo</p></div></div>
          <div class="tabla-caja"><table>
            <thead><tr><th>Aviso</th><th>Vigencia</th><th>Cartel al tocarlo</th><th class="der">Acción</th></tr></thead>
            <tbody>${CARTELES.map(c => `<tr>
              <td><div class="td-aviso">${c.banner ? `<span class="banner-mini" style="${fondo(c.banner)}"></span>` : ""}<b>${esc(c.t)}</b><span class="sub">${esc(c.f)}</span></div></td>
              <td><div class="td-vig"><span class="num">${c.desde.slice(8)}/${c.desde.slice(5, 7)} al ${c.hasta.slice(8)}/${c.hasta.slice(5, 7)}</span>${chip(vigencia(c))}</div></td>
              <td><label class="cartel-celda" title="${c.img ? "Cambiar el cartel" : "Agregar un cartel"}">
                <input type="file" accept="image/png,image/jpeg" data-cartel-de="${esc(c.id)}">
                ${c.img ? `<span class="miniatura" style="${fondo(c.img)}"></span><span class="enlace">Cambiar</span>` : `<span class="boton claro mini">${ico("i-subir")}Agregar cartel</span>`}
              </label></td>
              <td class="der"><button class="boton claro mini" data-quitar="${esc(c.id)}" title="Quitar de los kioscos">${ico("i-x")}Quitar</button></td></tr>`).join("")}</tbody>
          </table></div>
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Nuevo aviso</h2><p>Un banner para la cinta y, si quieres, un cartel que se abre al tocarlo</p></div></div>
          <div class="form">
            <div class="campo"><label for="c-titulo">Nombre del aviso</label><input id="c-titulo" maxlength="40" value="${esc(n.t)}" placeholder="Ejemplo: Torneo de fútbol"><span class="ayuda">Sale junto al cartel al abrirlo y en esta lista.</span></div>
            <div class="campo"><label for="c-fecha">Fecha o detalle</label><input id="c-fecha" maxlength="60" value="${esc(n.f)}" placeholder="Ejemplo: Sábado 12 de diciembre, 9:00"></div>
            <div class="form-2">
              <div class="campo"><label for="c-desde">Se muestra desde</label><input id="c-desde" type="date" value="${n.desde}"></div>
              <div class="campo"><label for="c-hasta">Hasta</label><input id="c-hasta" type="date" value="${n.hasta}"></div>
            </div>
            <label class="soltar" data-soltar="banner">
              <input type="file" id="c-banner" accept="image/png,image/jpeg">
              ${ico("i-subir")}<b>${n.bannerArchivo ? esc(n.bannerArchivo) : "Banner para la cinta"}</b><span>${n.bannerArchivo ? "Haz clic para cambiarlo" : "PNG o JPG horizontal, por ejemplo 2250 × 525"}</span>
            </label>
            <label class="soltar" data-soltar="cartel">
              <input type="file" id="c-img" accept="image/png,image/jpeg">
              ${ico("i-subir")}<b>${n.archivo ? esc(n.archivo) : "Cartel al tocarlo (opcional)"}</b><span>${n.archivo ? "Haz clic para cambiarlo" : "PNG o JPG. Se abre grande al tocar el banner"}</span>
            </label>
            <div class="kiosco-prev"><span class="chip">Vista previa en la cinta</span>
              <div class="cinta-k cinta-banner">${n.banner ? `<img src="${n.banner}" alt="">` : `<span>Aquí se ve el banner</span>`}</div>
            </div>
            <div class="acciones" style="justify-content:flex-start"><button class="boton" id="publicar" ${n.t.trim() && n.banner ? "" : "disabled"}>${ico("i-megafono")}Publicar en los kioscos</button></div>
          </div>
        </section>
      </div>
      <section class="tarjeta menu-tarjeta">
        <div class="cab"><div><h2>Menú del comedor</h2><p>Una sola imagen, como un cartel. El kiosco la abre al tocar "Menú"</p></div></div>
        <div class="menu-fila">
          <span class="miniatura menu-mini" style="${fondo(menu.img)}"></span>
          <div class="menu-datos">
            <b>${menu.ejemplo ? "Menú de ejemplo" : esc(menu.archivo || "Menú publicado")}</b>
            <span class="sub">${menu.ejemplo ? "Todavía no se ha subido el menú real." : "Publicado el " + esc(menu.fecha || "")}</span>
          </div>
          <label class="soltar" data-soltar="menu">
            <input type="file" id="m-img" accept="image/png,image/jpeg">
            ${ico("i-subir")}<b>Subir el menú de la semana</b><span>PNG o JPG, vertical como los carteles. Reemplaza al anterior</span>
          </label>
        </div>
      </section>`;
    const sync = () => {
      n.t = $("#c-titulo").value; n.f = $("#c-fecha").value; n.desde = $("#c-desde").value; n.hasta = $("#c-hasta").value;
      $("#publicar").disabled = !n.t.trim() || !n.banner;
    };
    $$("#c-titulo, #c-fecha, #c-desde, #c-hasta").forEach(i => i.addEventListener("input", sync));
    // lee una imagen del usuario (PNG o JPG, hasta 10 MB) y la deja lista para guardar
    const leer = async (archivo, max) => {
      if (!archivo) return null;
      if (!/^image\/(png|jpeg)$/.test(archivo.type)) { toast("El archivo debe ser una imagen PNG o JPG."); return null; }
      if (archivo.size > 10 * 1024 * 1024) { toast("La imagen pesa más de 10 MB. Redúcela e inténtalo de nuevo."); return null; }
      try { return await prepararImagen(archivo, max); } catch (e) { toast("No se pudo leer la imagen. Prueba con otro archivo."); return null; }
    };
    const tomar = {
      banner: async archivo => { const img = await leer(archivo, 1800); if (img) { n.banner = img; n.bannerArchivo = archivo.name; VISTAS.comunicados(); } },
      cartel: async archivo => { const img = await leer(archivo); if (img) { n.img = img; n.archivo = archivo.name; VISTAS.comunicados(); } },
      menu: async archivo => {
        const img = await leer(archivo); if (!img) return;
        const nuevo = { img, archivo: archivo.name, fecha: new Date().toLocaleDateString("es-MX", { day: "numeric", month: "long" }) };
        try { localStorage.setItem(LLAVE_MENU, JSON.stringify(nuevo)); }
        catch (e) { return toast("No hay espacio para la imagen en esta maqueta. Quita un aviso e inténtalo de nuevo."); }
        bitacora(yo(), "Publicó el menú del comedor", archivo.name, "accion");
        toast("Menú publicado. Ya aparece en los kioscos."); VISTAS.comunicados();
      },
    };
    $("#c-banner").addEventListener("change", e => tomar.banner(e.target.files[0]));
    $("#c-img").addEventListener("change", e => tomar.cartel(e.target.files[0]));
    $("#m-img").addEventListener("change", e => tomar.menu(e.target.files[0]));
    $$("[data-soltar]").forEach(z => {
      ["dragenter", "dragover"].forEach(t => z.addEventListener(t, e => { e.preventDefault(); z.classList.add("encima"); }));
      ["dragleave", "drop"].forEach(t => z.addEventListener(t, () => z.classList.remove("encima")));
      z.addEventListener("drop", e => { e.preventDefault(); tomar[z.dataset.soltar](e.dataTransfer.files[0]); });
    });
    // cartel de un aviso ya publicado: se agrega o se cambia desde su renglón
    $$("[data-cartel-de]").forEach(inp => inp.addEventListener("change", async e => {
      const img = await leer(e.target.files[0]); if (!img) return;
      const c = CARTELES.find(x => x.id === inp.dataset.cartelDe), tenia = !!c.img;
      const lista = CARTELES.map(x => x === c ? { ...x, img } : x);
      if (!guardarCarteles(lista)) return toast("No hay espacio para más imágenes en esta maqueta. Quita un aviso e inténtalo de nuevo.");
      CARTELES = lista;
      bitacora(yo(), tenia ? "Cambió el cartel de un aviso" : "Agregó un cartel a un aviso", c.t, "accion");
      toast("Cartel listo. En el kiosco se abre al tocar el banner."); VISTAS.comunicados();
    }));
    $("#main").onclick = ev => {
      const q = ev.target.closest("[data-quitar]");
      if (q) {
        const c = CARTELES.find(x => x.id === q.dataset.quitar);
        CARTELES = CARTELES.filter(x => x !== c); guardarCarteles(CARTELES);
        bitacora(yo(), "Quitó un aviso", c.t, "accion"); toast("Aviso quitado de los kioscos."); return VISTAS.comunicados();
      }
      if (ev.target.closest("#publicar")) {
        if (n.hasta < n.desde) return toast('La fecha "Hasta" debe ser posterior a "Se muestra desde".');
        const nuevo = { id: "c" + Date.now(), t: n.t.trim(), f: n.f.trim(), banner: n.banner, img: n.img, desde: n.desde, hasta: n.hasta };
        const lista = [nuevo, ...CARTELES];
        if (!guardarCarteles(lista)) return toast("No hay espacio para más imágenes en esta maqueta. Quita un aviso e inténtalo de nuevo.");
        CARTELES = lista;
        bitacora(yo(), "Publicó un aviso", nuevo.t, "accion");
        st.comNuevo = { t: "", f: "", desde: "2026-11-26", hasta: "2026-12-11", banner: null, bannerArchivo: "", img: null, archivo: "" };
        toast(nuevo.desde > HOY ? "Programado. Aparece en los kioscos en la fecha indicada." : "Publicado. Ya aparece en la cinta de los kioscos."); VISTAS.comunicados();
      }
    };
  };

  const COLS_EMP = [
    ["planta", "Planta"], ["numero_nomina", "NúmeroNom"], ["nombre", "Nombre"], ["fecha_ingreso", "Ingreso"], ["turno", "Turno"],
    ["categoria", "Categoria"], ["puesto", "Puesto"], ["clave_supervisor", "Clave Supervisor"], ["nombre_supervisor", "Nombre Supervisor"],
    ["centro_costos", "Centro de costos"], ["product_line", "Product Line"], ["seccion", "Seccion"], ["rfc", "R.F.C."],
    ["fecha_nacimiento", "Nacimiento"], ["genero", "Género"], ["telefono", "Teléfono"], ["nss", "# de Seguro Social"],
    ["calle", "Calle"], ["numero_exterior", "Número Exterior"], ["telefono_2", "Teléfono"], ["colonia", "Colonia"], ["codigo_postal", "C. Postal"],
  ];
  const NUM_EMP = new Set(["numero_nomina", "clave_supervisor", "rfc", "nss", "telefono", "telefono_2", "codigo_postal", "numero_exterior"]);
  const fechaNum = ymd => ymd ? ymd.split("-").reverse().join("/") : "—";
  let empSec = 0, empT;
  VISTAS.empleados = () => {
    const esTI = st.rol === "ti";
    $("#main").innerHTML = `
      <section class="tarjeta">
        <div class="cab">
          <label class="buscar">${ico("i-lupa")}<input id="busca" placeholder="Buscar por nombre, número, puesto o sección" value="${esc(st.busca)}" aria-label="Buscar empleado"></label>
          <p id="emp-resumen">Cargando la plantilla…</p>
        </div>
        ${esTI ? `<div class="aviso-linea" style="background:var(--teal-claro);color:var(--teal);margin-bottom:14px">${ico("i-llave")}<span>El RFC y el NSS se muestran enmascarados. Los datos vienen de la plantilla y solo cambian con una importación.</span></div>` : ""}
        <div class="tabla-caja"><table>
          <thead><tr>${COLS_EMP.map(([, t]) => `<th style="white-space:nowrap">${t}</th>`).join("")}<th style="white-space:nowrap">Gente a cargo</th></tr></thead>
          <tbody id="emp-body"><tr><td colspan="${COLS_EMP.length}"><div class="vacio"><span>Cargando…</span></div></td></tr></tbody>
        </table></div>
        <div class="acciones" id="emp-pag" style="justify-content:space-between;align-items:center;margin-top:14px"></div>
      </section>`;
    const i = $("#busca");
    i.addEventListener("input", () => { st.busca = i.value; st.empPagina = 1; clearTimeout(empT); empT = setTimeout(cargarEmpleados, 250); });
    $("#main").onclick = ev => {
      const b = ev.target.closest("[data-pag]"); if (b && !b.disabled) { st.empPagina += +b.dataset.pag; cargarEmpleados(); return; }
      const f = ev.target.closest("[data-emp]"); if (f) abrirEmpleado(f);
    };
    cargarEmpleados();
  };
  // al tocar un renglón se abren abajo sus últimos cambios (un clic abre, otro cierra)
  async function abrirEmpleado(fila) {
    const abierto = fila.nextElementSibling?.classList.contains("emp-detalle");
    $$(".emp-detalle").forEach(x => x.remove()); $$("tr.sel[data-emp]").forEach(x => x.classList.remove("sel"));
    if (abierto) return;
    fila.classList.add("sel");
    const det = document.createElement("tr"); det.className = "emp-detalle";
    det.innerHTML = `<td colspan="${fila.children.length}"><div class="vacio"><span>Cargando…</span></div></td>`;
    fila.after(det);
    let e;
    try { e = await api(`empleados/${fila.dataset.emp}`); }
    catch (err) { det.firstElementChild.innerHTML = `<div class="vacio"><b>No se pudo abrir</b><span>${esc(err.message)}</span></div>`; return; }
    det.firstElementChild.innerHTML = `
      <div style="padding:8px 0 14px;max-width:720px">
        <h3 style="font-size:13px;color:var(--suave);margin:0 0 8px">Últimos cambios de ${esc(e.datos.nombre)}</h3>
        <div class="renglones">${e.cambios.length ? e.cambios.map(c => `<div class="renglon" style="display:block"><b>${CAMPO_ETQ[c.campo] || c.campo}</b>
          <span class="sub">${c.oculto ? "Cambió" : `${txt(c.antes)} → ${txt(c.despues)}`}. ${fechaHora(c.fecha)}</span></div>`).join("")
          : `<div class="renglon"><span style="color:var(--suave)">Sin cambios desde que se cargó.</span></div>`}</div>
        ${e.no_vino ? `<div class="aviso-linea" style="margin-top:10px">${ico("i-alerta")}<span>No vino en la última carga. Sigue en la base hasta que RH confirme la baja.</span></div>` : ""}
      </div>`;
  }
  async function cargarEmpleados() {
    const sec = ++empSec, esTI = st.rol === "ti", cols = COLS_EMP.length + 1;
    let d;
    try { d = await api(`empleados?q=${encodeURIComponent(st.busca.trim())}&page=${st.empPagina}`); }
    catch (e) {
      if (sec !== empSec || st.ruta !== "empleados") return;
      $("#emp-resumen").textContent = "";
      $("#emp-body").innerHTML = `<tr><td colspan="${cols}"><div class="vacio"><b>No se pudo cargar la plantilla</b><span>${esc(e.message)}</span></div></td></tr>`;
      return;
    }
    if (sec !== empSec || st.ruta !== "empleados") return; // llegó una respuesta vieja
    $("#emp-resumen").textContent = d.total_plantilla === 0 ? "" :
      st.busca.trim() ? `${miles(d.total)} de ${miles(d.total_plantilla)} empleados coinciden con la búsqueda.` : `${miles(d.total_plantilla)} empleados en la plantilla.`;
    $("#emp-body").innerHTML = d.total_plantilla === 0
      ? `<tr><td colspan="${cols}"><div class="vacio"><b>Todavía no hay empleados</b><span>La plantilla se carga desde Importar datos con el Excel o la exportación de A3.</span>${esTI ? `<button class="boton mini" data-ruta="integraciones" style="justify-self:center;margin-top:6px">Importar datos</button>` : ""}</div></td></tr>`
      : d.empleados.map(e => `<tr class="clic" data-emp="${e.id}" title="Ver sus últimos cambios">${COLS_EMP.map(([c]) => {
          const v = c.startsWith("fecha_") ? fechaNum(e.datos[c]) : txt(e.datos[c]);
          if (c === "nombre") return `<td style="white-space:nowrap"><b>${v}</b>${e.no_vino ? ` ${chip(["No vino en la última carga", "pend"])}` : ""}</td>`;
          return `<td class="${NUM_EMP.has(c) ? "num" : ""}" style="white-space:nowrap">${v}</td>`;
        }).join("")}<td class="num" style="white-space:nowrap">${e.a_cargo ? `<b>${e.a_cargo}</b>` : `<span style="color:var(--suave)">—</span>`}</td></tr>`).join("")
        || `<tr><td colspan="${cols}"><div class="vacio"><b>No encontramos a nadie con "${esc(st.busca)}"</b><span>Revisa el número o busca por apellido.</span></div></td></tr>`;
    $("#emp-pag").innerHTML = d.paginas > 1 ? `
      <span style="font-size:13px;color:var(--suave)">Página ${d.pagina} de ${d.paginas}</span>
      <span style="display:flex;gap:6px"><button class="boton claro mini" data-pag="-1" ${d.pagina <= 1 ? "disabled" : ""}>Anterior</button><button class="boton claro mini" data-pag="1" ${d.pagina >= d.paginas ? "disabled" : ""}>Siguiente</button></span>` : "";
  }

  // ================= Vistas TI =================
  VISTAS["ti/inicio"] = () => {
    if (st.imps === null) { cargarImps().then(() => st.ruta === "inicio" && st.rol === "ti" && pintar()); }
    const ult = st.imps?.[0];
    $("#main").innerHTML = `
      <div class="rejilla r-4">
        <div class="tarjeta dato"><span class="etq">Última importación</span><span class="valor" style="font-size:28px">${st.imps === null ? "…" : ult ? fechaHora(ult.creada) : "Ninguna"}</span><span class="nota">${ult ? `${chip(CHIP_IMP[ult.estado])} ${resumenImp(ult)}` : st.imps === null ? "Cargando…" : "Todavía no se ha cargado la plantilla."}</span></div>
        <div class="tarjeta dato"><span class="etq">Kioscos en línea</span><span class="valor num">3 de 3</span><span class="nota">Comedor, entrada y almacén</span></div>
        <div class="tarjeta dato clave"><span class="etq">Alertas de seguridad hoy</span><span class="valor num">${BITACORA.filter(b => b[4] === "alerta").length}</span><span class="nota">PIN incorrecto 3 veces</span></div>
        <div class="tarjeta dato"><span class="etq">Último respaldo</span><span class="valor" style="font-size:28px">Hoy, 2:00</span><span class="nota">1.1 GB comprimido. Se guardan 14 días</span></div>
      </div>
      <div class="rejilla r-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Espacio en el servidor</h2><p>Base de datos, fotos, bitácora y respaldos</p></div></div>
          <div style="display:flex;align-items:baseline;gap:10px;margin-bottom:10px"><span style="font-size:36px;font-weight:300" class="num">20.0 GB</span><span style="color:var(--suave)">de 50 GB</span></div>
          <div class="medidor"><span style="width:40%"></span></div>
          <div class="renglones" style="margin-top:16px">
            <div class="renglon"><span>Respaldos (14 días)</span><b class="num">15.4 GB</b></div>
            <div class="renglon"><span>Base de datos</span><b class="num">2.9 GB</b></div>
            <div class="renglon"><span>Fotos de empleados</span><b class="num">0.1 GB</b></div>
            <div class="renglon"><span>Sistema y aplicación</span><b class="num">1.6 GB</b></div>
          </div>
          <p style="font-size:13px;color:var(--suave);margin-top:12px">Los recibos y cartas no se guardan: se generan al momento.</p>
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Actividad reciente</h2><p>De la bitácora</p></div><button class="boton claro mini" data-ruta="bitacora">Ver bitácora</button></div>
          <div class="lista">${BITACORA.slice(0, 5).map(b => `<div class="item"><span class="txt"><b>${b[2]}</b><span>${b[1]}. ${b[3]}</span></span>${chip(TIPOS_BIT[b[4]])}<span class="estado gris">${b[0]}</span></div>`).join("")}</div>
        </section>
      </div>`;
    $("#main").onclick = null;
  };

  VISTAS.usuarios = () => {
    if (!st.usr) { st.usr = { lista: null, secciones: {}, sel: null, error: null }; cargarUsuarios(); }
    const u = st.usr, sel = u.sel === "nuevo" ? { rol: "admin_rh", secciones: [], activo: true } : u.lista?.find(x => x.id === u.sel);
    const nombreSecc = k => u.secciones[k] || k;
    $("#main").innerHTML = `
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Usuarios del panel</h2><p>Los empleados entran al kiosco con su número; no aparecen aquí</p></div>
            <button class="boton mini" id="usr-nuevo">Nuevo usuario</button></div>
          <div class="tabla-caja"><table>
            <thead><tr><th>Nombre</th><th>Usuario</th><th>Rol</th><th>Secciones</th><th>Última vez</th><th>Acceso</th></tr></thead>
            <tbody>${u.lista === null ? `<tr><td colspan="6"><div class="vacio"><span>${u.error ? esc(u.error) : "Cargando…"}</span></div></td></tr>`
              : u.lista.map(x => `<tr class="clic ${x.id === u.sel ? "sel" : ""}" data-usr="${x.id}">
                  <td><b>${esc(x.nombre)}</b></td><td class="num">${esc(x.usuario)}</td><td>${esc(x.rol_nombre)}</td>
                  <td>${x.rol === "super_admin" ? `<span style="color:var(--suave)">Todas</span>` : x.secciones.length ? esc(x.secciones.map(nombreSecc).join(", ")) : `<span style="color:var(--suave)">Solo Inicio</span>`}</td>
                  <td style="white-space:nowrap">${x.ultimo_acceso ? fechaHora(x.ultimo_acceso) : "Nunca"}</td>
                  <td><button class="switch" role="switch" aria-checked="${x.activo}" data-acc="${x.id}" aria-label="Acceso de ${esc(x.nombre)}" ${x.id === PANEL.id ? "disabled" : ""}></button></td></tr>`).join("")}</tbody>
          </table></div>
        </section>
        <section class="tarjeta">
          ${sel ? `
            <div class="cab"><div><h2>${u.sel === "nuevo" ? "Nuevo usuario" : "Editar usuario"}</h2></div></div>
            <form class="form" id="usr-form">
              <div class="campo"><label for="f-nombre">Nombre</label><input id="f-nombre" value="${esc(sel.nombre || "")}" required></div>
              <div class="campo"><label for="f-usuario">Usuario</label><input id="f-usuario" value="${esc(sel.usuario || "")}" autocapitalize="off" spellcheck="false" required>
                <span class="ayuda">Letras, números, punto o guion. Ejemplo: lmendez</span></div>
              <div class="campo"><label for="f-pass">${u.sel === "nuevo" ? "Contraseña" : "Contraseña nueva"}</label><input id="f-pass" type="password" autocomplete="new-password" ${u.sel === "nuevo" ? "required" : ""} minlength="8">
                <span class="ayuda">${u.sel === "nuevo" ? "Mínimo 8 caracteres. Compártela en persona." : "Déjala vacía para no cambiarla."}</span></div>
              <div class="campo"><label for="f-rol">Rol</label>
                <select id="f-rol" ${sel.id === PANEL.id ? "disabled" : ""}>${Object.entries({ admin_rh: "Admin RH", super_admin: "Super admin" }).map(([k, n]) => `<option value="${k}" ${sel.rol === k ? "selected" : ""}>${n}</option>`).join("")}</select></div>
              <div class="campo" id="f-secc" ${sel.rol === "super_admin" ? "hidden" : ""}><label>Secciones que puede ver</label>
                <div class="lista-secc">${Object.entries(u.secciones).map(([k, n]) => `<div class="secc"><span>${esc(n)}</span><button type="button" class="switch" role="switch" aria-checked="${sel.secciones.includes(k)}" data-f-secc="${k}" aria-label="${esc(n)}"></button></div>`).join("")}</div>
                <span class="ayuda">Inicio siempre aparece. Usuarios, Jefes y equipos, Campos y Parámetros son solo del super admin.</span></div>
              <div class="acciones" style="justify-content:flex-start"><button class="boton" type="submit">Guardar</button><button class="boton claro" type="button" id="usr-cancelar">Cancelar</button></div>
            </form>` : `
            <div class="cab"><div><h2>Cómo funciona</h2></div></div>
            <div class="renglones">
              <div class="renglon"><span>Super admin</span><b>Todo el panel</b></div>
              <div class="renglon"><span>Admin RH</span><b>Solo las secciones que le marques</b></div>
            </div>
            <p style="font-size:13px;color:var(--suave);margin-top:12px">Las secciones de cada Admin RH se activan abajo, en "Qué ve cada Admin RH". Toca un usuario para cambiar su nombre, rol o contraseña. Cada cambio queda en la bitácora.</p>`}
        </section>
      </div>
      ${u.lista ? (() => {
        const rh = u.lista.filter(x => x.rol === "admin_rh");
        const secc = Object.entries(u.secciones);
        return `<section class="tarjeta" id="permisos" style="margin-top:22px">
          <div class="cab"><div><h2>Qué ve cada Admin RH</h2><p>Activa las secciones que puede abrir. El cambio se guarda al momento y lo ve la próxima vez que cargue el panel. Inicio siempre aparece.</p></div></div>
          ${rh.length ? `<div class="tabla-caja"><table class="permisos">
            <thead><tr><th>Admin RH</th>${secc.map(([, n]) => `<th class="centro">${esc(n)}</th>`).join("")}</tr></thead>
            <tbody>${rh.map(x => `<tr${x.activo ? "" : ' class="apagado"'}>
              <td><b>${esc(x.nombre)}</b><span class="sub">${esc(x.usuario)}${x.activo ? "" : ". Sin acceso"}</span></td>
              ${secc.map(([k, n]) => `<td class="centro"><button class="switch" role="switch" aria-checked="${x.secciones.includes(k)}" data-perm="${x.id}" data-secc="${k}" aria-label="${esc(n)} para ${esc(x.nombre)}"></button></td>`).join("")}
            </tr>`).join("")}</tbody>
          </table></div>` : `<div class="vacio"><b>Aún no hay usuarios Admin RH</b><span>Crea uno con "Nuevo usuario" y aquí podrás elegir qué secciones ve.</span></div>`}
          <p style="font-size:13px;color:var(--suave);margin-top:12px">Usuarios del panel, Tipos de empleado, Campos y Parámetros son solo del super admin.</p>
        </section>`;
      })() : ""}`;

    const rol = $("#f-rol"); if (rol) rol.onchange = () => { $("#f-secc").hidden = rol.value === "super_admin"; };
    const form = $("#usr-form");
    if (form) form.onsubmit = async ev => {
      ev.preventDefault();
      const datos = { nombre: $("#f-nombre").value.trim(), usuario: $("#f-usuario").value.trim(), rol: $("#f-rol").value,
        secciones: $$('#f-secc [data-f-secc][aria-checked="true"]').map(c => c.dataset.fSecc) };
      if ($("#f-pass").value) datos.password = $("#f-pass").value;
      try {
        const r = u.sel === "nuevo" ? await api("usuarios", { metodo: "POST", datos }) : await api(`usuarios/${u.sel}`, { metodo: "PATCH", datos });
        toast(u.sel === "nuevo" ? `${r.nombre.split(" ")[0]} ya puede entrar con el usuario ${r.usuario}.` : "Cambios guardados.");
        u.sel = null; await cargarUsuarios();
      } catch (e) { toast(e.message); }
    };
    $("#main").onclick = async ev => {
      const fs = ev.target.closest("[data-f-secc]");
      if (fs) { fs.setAttribute("aria-checked", String(fs.getAttribute("aria-checked") !== "true")); return; }
      const p = ev.target.closest("[data-perm]");
      if (p) {
        if (p.disabled) return;
        const x = u.lista.find(y => y.id === +p.dataset.perm), k = p.dataset.secc, activar = !x.secciones.includes(k);
        const secciones = activar ? [...x.secciones, k] : x.secciones.filter(z => z !== k);
        p.disabled = true; p.setAttribute("aria-checked", String(activar));   // se ve al instante; si falla, se recarga como estaba
        try {
          await api(`usuarios/${x.id}`, { metodo: "PATCH", datos: { secciones } });
          toast(`${u.secciones[k]} ${activar ? "activada" : "desactivada"} para ${x.nombre.split(" ")[0]}.`);
        } catch (e) { toast(e.message); }
        await cargarUsuarios();
        return;
      }
      const s = ev.target.closest("[data-acc]");
      if (s) {
        ev.stopPropagation(); if (s.disabled) return;
        const x = u.lista.find(y => y.id === +s.dataset.acc);
        try { await api(`usuarios/${x.id}`, { metodo: "PATCH", datos: { activo: !x.activo } }); toast(!x.activo ? `${x.nombre.split(" ")[0]} ya puede entrar.` : `${x.nombre.split(" ")[0]} ya no puede entrar.`); await cargarUsuarios(); }
        catch (e) { toast(e.message); }
        return;
      }
      if (ev.target.closest("#usr-nuevo")) { u.sel = "nuevo"; VISTAS.usuarios(); return $("#f-nombre").focus(); }
      if (ev.target.closest("#usr-cancelar")) { u.sel = null; return VISTAS.usuarios(); }
      const f = ev.target.closest("[data-usr]"); if (f) { u.sel = +f.dataset.usr; VISTAS.usuarios(); }
    };
  };
  async function cargarUsuarios() {
    try { const r = await api("usuarios"); st.usr.lista = r.usuarios; st.usr.secciones = r.secciones; st.usr.error = null; }
    catch (e) { st.usr.lista = null; st.usr.error = e.message; }
    if (st.ruta === "usuarios") VISTAS.usuarios();
  }

  // ================= Jefes y equipos =================
  // Solo lectura: la única diferencia entre empleados es si tienen gente a cargo (Clave Supervisor).
  // Perfil caseta (cliente, dic. 2026): empleados que en el kiosco ven, además de lo suyo, el cuadro "Caseta" (solo consulta)
  async function cargarCaseta() {
    try { st.caseta = await api("caseta"); st.casetaError = null; }
    catch (e) { st.caseta = st.caseta || { personal: [] }; st.casetaError = e.message; }
  }
  VISTAS.caseta = () => {
    if (!st.caseta) { $("#main").innerHTML = `<div class="vacio"><b>Cargando…</b></div>`; cargarCaseta().then(() => st.ruta === "caseta" && pintar()); return; }
    const lista = st.caseta.personal;
    $("#main").innerHTML = `
      ${st.casetaError ? `<div class="aviso-linea error">${ico("i-alerta")}<span>${esc(st.casetaError)}</span></div>` : ""}
      <section class="tarjeta">
        <div class="cab"><div><h2>Personal de caseta</h2><p>Entran al kiosco con su número y NSS, como todos, y además ven el cuadro "Caseta": quién perdió su gafete o su tarjeta de acceso y, cuando Laborales marca que ya se pagó, avisan en el kiosco que el nuevo está listo y lo entregan.</p></div></div>
        <form class="caseta-agregar" id="caseta-form">
          <div class="campo"><label for="caseta-num">Número de empleado</label><input id="caseta-num" inputmode="numeric" maxlength="12" autocomplete="off" placeholder="Ejemplo: 164729"></div>
          <button class="boton" type="submit">Dar perfil caseta</button>
        </form>
        ${lista.length ? `<div class="tabla-caja"><table>
          <thead><tr><th>Empleado</th><th>Puesto</th><th>Desde</th><th class="der">Acción</th></tr></thead>
          <tbody>${lista.map(p => `<tr><td><b>${esc(p.nombre)}</b><span class="sub">No. ${esc(p.numero)}${p.activo ? "" : ". Ya no viene en la plantilla"}</span></td><td>${txt(p.puesto)}</td>
            <td>${horaCarta(p.asignado)}${p.asignado_por ? `<span class="sub">${esc(p.asignado_por)}</span>` : ""}</td>
            <td class="der"><button class="boton claro mini" data-quitar-caseta="${p.id}">Quitar</button></td></tr>`).join("")}</tbody></table></div>`
          : `<div class="vacio"><b>Nadie tiene el perfil caseta</b><span>Escribe el número de empleado de quien atiende la caseta.</span></div>`}
      </section>`;
    $("#caseta-form").onsubmit = async ev => {
      ev.preventDefault();
      const numero = $("#caseta-num").value.trim();
      if (!/^\d{1,12}$/.test(numero)) { $("#caseta-num").focus(); return toast("Escribe el número de empleado."); }
      try { await api("caseta", { metodo: "POST", datos: { numero } }); await cargarCaseta(); toast("Listo. La próxima vez que entre al kiosco verá el cuadro Caseta."); pintar(); }
      catch (e) { toast(e.message); }
    };
    $("#main").onclick = async ev => {
      const b = ev.target.closest("[data-quitar-caseta]");
      if (!b) return;
      b.disabled = true;
      try { await api(`caseta/${b.dataset.quitarCaseta}`, { metodo: "DELETE" }); await cargarCaseta(); toast("Listo. Ya no verá el cuadro Caseta."); }
      catch (e) { toast(e.message); }
      pintar();
    };
  };

  VISTAS.equipos = async () => {
    $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><span>Cargando…</span></div></section>`;
    let d;
    try { d = await api("equipos"); } catch (e) { $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><b>No se pudo cargar</b><span>${esc(e.message)}</span></div></section>`; return; }
    if (st.ruta !== "equipos") return;
    $("#main").innerHTML = `
      <div class="rejilla r-4">
        <div class="tarjeta dato clave"><span class="etq">Con gente a cargo</span><span class="valor num">${miles(d.con_gente)}</span><span class="nota">Aprueban las vacaciones de su equipo en el kiosco</span></div>
        <div class="tarjeta dato"><span class="etq">Sin gente a cargo</span><span class="valor num">${miles(d.sin_gente)}</span><span class="nota">De ${miles(d.total)} en la plantilla</span></div>
        <div class="tarjeta dato"><span class="etq">Sin Clave Supervisor</span><span class="valor num">${miles(d.sin_supervisor)}</span><span class="nota">Sus vacaciones van directo a RH</span></div>
        <div class="tarjeta dato"><span class="etq">Supervisor no encontrado</span><span class="valor num">${miles(d.supervisor_no_encontrado)}</span><span class="nota ${d.supervisor_no_encontrado ? "alerta" : ""}">Su clave no es de nadie en la plantilla</span></div>
      </div>
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Personas con gente a cargo</h2><p>Si alguien falta o sobra, corrige la Clave Supervisor en el Excel y vuelve a importarlo</p></div></div>
          <div class="tabla-caja"><table>
            <thead><tr><th>NúmeroNom</th><th>Nombre</th><th>Seccion</th><th class="der">A cargo</th></tr></thead>
            <tbody>${d.jefes.map(j => `<tr><td class="num">${esc(j.numero)}</td><td><b>${esc(j.nombre)}</b><span class="sub">${txt(j.puesto)}</span></td><td>${txt(j.seccion)}</td><td class="der num"><b>${j.a_cargo}</b></td></tr>`).join("")
              || `<tr><td colspan="4"><div class="vacio"><b>Nadie tiene gente a cargo todavía</b><span>Se calcula con la Clave Supervisor de la plantilla. Importa el Excel primero.</span></div></td></tr>`}</tbody>
          </table></div>
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Claves que no son de nadie</h2><p>Valores de Clave Supervisor que no coinciden con ningún NúmeroNom</p></div></div>
          ${d.claves_no_encontradas.length ? `<div class="tabla-caja"><table>
            <thead><tr><th>Clave Supervisor</th><th class="der">Empleados</th></tr></thead>
            <tbody>${d.claves_no_encontradas.map(c => `<tr><td class="num">${esc(c.clave)}</td><td class="der num">${c.empleados}</td></tr>`).join("")}</tbody>
          </table></div>` : `<div class="vacio">${ico("i-palomita")}<b>Todas las claves coinciden</b><span>Cada Clave Supervisor es el número de alguien en la plantilla.</span></div>`}
        </section>
      </div>`;
    $("#main").onclick = null;
  };


  // evaluación de desempeño: avance por jefe y las que el empleado ya confirmó, para imprimirlas llenas y firmarlas
  const CHIP_EV = { enviada: ["Falta que el empleado la confirme", "info"], confirmada: ["Por imprimir", "pend"], impresa: ["Impresa", "ok"] };
  VISTAS.evaluaciones = async () => {
    if (!st.evals) {
      $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><span>Cargando…</span></div></section>`;
      try { st.evals = await api("evaluaciones"); } catch (e) { $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><b>No se pudo cargar</b><span>${esc(e.message)}</span></div></section>`; return; }
      if (st.ruta !== "evaluaciones") return;
    }
    const d = st.evals, r = d.resumen, filtro = st.evFiltro || "confirmada";
    const lista = d.evaluaciones.filter(e => e.estado === filtro);
    const sel = filtro === "confirmada" ? lista.filter(e => !st.evSel || st.evSel.has(e.id)) : [];
    const prom = p => p == null ? "—" : Number(p).toFixed(2).replace(".", ",");
    $("#main").innerHTML = `
      <div class="rejilla r-4">
        <div class="tarjeta dato"><span class="etq">Por evaluar</span><span class="valor num">${miles(r.pendientes)}</span><span class="nota">De ${miles(r.tocan)} que se evalúan en ${d.anio}${r.sin_jefe ? `. ${miles(r.sin_jefe)} sin jefe en la plantilla` : ""}</span></div>
        <div class="tarjeta dato"><span class="etq">Falta que el empleado confirme</span><span class="valor num">${miles(r.por_confirmar)}</span><span class="nota">Su jefe ya la envió</span></div>
        <div class="tarjeta dato clave"><span class="etq">Por imprimir</span><span class="valor num">${miles(r.por_imprimir)}</span><span class="nota">Confirmadas en el kiosco, listas para firmar</span></div>
        <div class="tarjeta dato"><span class="etq">Impresas</span><span class="valor num">${miles(r.impresas)}</span><span class="nota">Para firmar en RH</span></div>
      </div>
      ${st.confirmarEvals ? `<div class="aviso-linea confirma-cartas">${ico("i-impresora")}<span>${d.word ? `Abre ${st.confirmarEvals.length === 1 ? "el Word que se descargó" : "el .zip que se descargó (un Word por persona)"} e imprímelo. ` : ""}<b>¿Salieron bien ${st.confirmarEvals.length === 1 ? "la evaluación" : `las ${st.confirmarEvals.length} evaluaciones`}?</b> Si la impresora falló, déjalas en la lista y vuelve a imprimirlas.</span>
        <button class="boton mini" id="evals-ok">${ico("i-palomita")}Sí, ya están impresas</button><button class="boton claro mini" id="evals-no">No, dejarlas en la lista</button></div>` : ""}
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Evaluaciones enviadas</h2><p>${d.word ? "Se descargan en el Word del cliente ya lleno: calificaciones, promedios y comentarios. Se imprimen desde Word." : "Se imprimen con el formato del cliente ya lleno: calificaciones, promedios y comentarios."}</p></div>
            ${filtro === "confirmada" && lista.length ? `<button class="boton" id="evals-imprimir">${ico(d.word ? "i-doc" : "i-impresora")}${d.word ? "Descargar en Word" : "Imprimir"} ${sel.length === lista.length ? "todas" : "seleccionadas"} (${sel.length})</button>` : ""}</div>
          <div class="filtros">${[["confirmada", "Por imprimir", r.por_imprimir], ["enviada", "Falta que confirme", r.por_confirmar], ["impresa", "Impresas", r.impresas]].map(([k, n, c]) => `<button class="filtro ${filtro === k ? "on" : ""}" data-ev-filtro="${k}">${n} <b>${c}</b></button>`).join("")}</div>
          ${lista.length ? `<div class="tabla-caja"><table>
            <thead><tr>${filtro === "confirmada" ? `<th><input type="checkbox" id="evals-todas" ${sel.length === lista.length ? "checked" : ""} aria-label="Seleccionar todas"></th>` : ""}<th>Folio</th><th>Empleado</th><th>Evaluó</th><th class="der">Final</th><th class="der">Acción</th></tr></thead>
            <tbody>${lista.map(e => `<tr>
              ${filtro === "confirmada" ? `<td><input type="checkbox" class="sel-eval" data-id="${e.id}" ${!st.evSel || st.evSel.has(e.id) ? "checked" : ""} aria-label="Imprimir ${esc(e.folio)}"></td>` : ""}
              <td class="num" style="white-space:nowrap">${esc(e.folio)}</td><td><b>${esc(e.empleado.nombre || "—")}</b><span class="sub">No. ${txt(e.empleado.numero)}. ${txt(e.empleado.puesto)}</span></td>
              <td>${txt(e.evaluador)}<span class="sub">${e.estado === "impresa" ? `Impresa ${fechaHora(e.impresa)} por ${txt(e.impresa_por)}` : e.confirmada ? `Confirmada ${fechaHora(e.confirmada)}` : `Enviada ${fechaHora(e.enviada)}`}</span></td>
              <td class="der num"><b>${prom(e.promedio_final)}</b></td>
              <td class="der"><button class="boton claro mini" data-ev-una="${e.id}">${ico(d.word ? "i-doc" : "i-impresora")}${d.word ? (e.estado === "impresa" ? "Volver a descargar" : "Word") : (e.estado === "impresa" ? "Volver a imprimir" : "Imprimir")}</button></td></tr>`).join("")}</tbody>
          </table></div>` : `<div class="vacio"><b>${filtro === "confirmada" ? "Nada por imprimir" : "Ninguna"}</b><span>${filtro === "confirmada" ? "Aquí aparecen cuando el empleado confirma en el kiosco que leyó su evaluación." : "Sin evaluaciones en este estado."}</span></div>`}
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Avance por jefe</h2><p>Quién tiene evaluaciones pendientes de su gente</p></div></div>
          ${d.por_jefe.length ? `<div class="tabla-caja"><table>
            <thead><tr><th>Jefe</th><th class="der">Pendientes</th><th class="der">Enviadas</th></tr></thead>
            <tbody>${d.por_jefe.map(j => `<tr><td><b>${esc(j.jefe || "—")}</b><span class="sub">No. ${txt(j.numero)}. ${j.total} por evaluar en total</span></td>
              <td class="der num">${j.pendientes ? `<b>${j.pendientes}</b>` : "0"}</td><td class="der num">${j.enviadas} de ${j.total}</td></tr>`).join("")}</tbody>
          </table></div>` : `<div class="vacio"><b>Sin jefes con gente a evaluar</b><span>Se calcula con la Clave Supervisor de la plantilla.</span></div>`}
        </section>
      </div>`;
    const imprimir = (ids, reimpresion) => {
      if (!ids.length) return toast("Selecciona al menos una evaluación.");
      if (d.word) {   // el Word del cliente ya lleno (varias: un .zip)
        const a = document.createElement("a");
        a.href = `${API.replace(/\/api$/, "")}/evaluaciones/word?ids=${ids.join(",")}`; a.download = "";
        document.body.appendChild(a); a.click(); a.remove();
        if (!reimpresion) { st.confirmarEvals = ids; VISTAS.evaluaciones(); }
        return;
      }
      const w = window.open(`${API.replace(/\/api$/, "")}/evaluaciones/imprimir?ids=${ids.join(",")}`, "evaluaciones-kiosco", "width=1000,height=820");
      if (!w) return toast("El navegador bloqueó la ventana. Permite las ventanas emergentes de este sitio.");
      if (!reimpresion) { st.confirmarEvals = ids; VISTAS.evaluaciones(); }
    };
    $("#main").onclick = async ev => {
      const f = ev.target.closest("[data-ev-filtro]");
      if (f) { st.evFiltro = f.dataset.evFiltro; st.evSel = null; return VISTAS.evaluaciones(); }
      const una = ev.target.closest("[data-ev-una]");
      if (una) { const e = d.evaluaciones.find(x => x.id === +una.dataset.evUna); return imprimir([e.id], e.estado !== "confirmada"); }
      if (ev.target.closest("#evals-imprimir")) return imprimir(sel.map(e => e.id), false);
      if (ev.target.closest("#evals-no")) { st.confirmarEvals = null; return VISTAS.evaluaciones(); }
      const ok = ev.target.closest("#evals-ok");
      if (ok) {
        ok.disabled = true;
        try {
          const res = await api("evaluaciones/impresas", { metodo: "POST", datos: { ids: st.confirmarEvals } });
          st.confirmarEvals = null; st.evSel = null; st.evals = null;
          toast(res.impresas === 1 ? "Evaluación marcada como impresa. Ya puede pasar a firmarla." : `${res.impresas} evaluaciones marcadas como impresas.`);
        } catch (err) { toast(err.message); ok.disabled = false; return; }
        return VISTAS.evaluaciones();
      }
    };
    $("#main").onchange = ev => {
      if (ev.target.id === "evals-todas") { st.evSel = ev.target.checked ? null : new Set(); return VISTAS.evaluaciones(); }
      if (ev.target.classList.contains("sel-eval")) {
        if (!st.evSel) st.evSel = new Set(lista.map(e => e.id));
        st.evSel[ev.target.checked ? "add" : "delete"](+ev.target.dataset.id);
        if (st.evSel.size === lista.length) st.evSel = null;
        VISTAS.evaluaciones();
      }
    };
  };

  // votación del mes: solo conteos, sin quién votó por quién
  VISTAS.votos = async () => {
    if (!st.votosDe) $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><span>Cargando…</span></div></section>`;
    let d;
    try { d = await api("votos" + (st.votosDe ? "?periodo=" + encodeURIComponent(st.votosDe) : "")); }
    catch (e) { $("#main").innerHTML = `<section class="tarjeta"><div class="vacio"><b>No se pudo cargar</b><span>${esc(e.message)}</span></div></section>`; return; }
    if (st.ruta !== "votos") return;
    const cats = Object.entries(d.categorias);
    const tabla = ([id, c]) => `<section class="tarjeta">
        <div class="cab"><div><h2>${esc(c.nombre)}</h2><p>${miles(c.total)} ${c.total === 1 ? "voto" : "votos"} en ${esc(d.mes)}</p></div></div>
        ${c.personas.length ? `<div class="tabla-caja"><table>
          <thead><tr><th class="der">#</th><th>Nombre</th><th>Seccion</th><th class="der">Votos</th></tr></thead>
          <tbody>${c.personas.map((p, i) => `<tr><td class="der num">${i + 1}</td><td><b>${esc(p.nombre || "—")}</b><span class="sub">${txt(p.numero)} · ${txt(p.puesto)}</span></td><td>${txt(p.seccion)}</td>
            <td class="der num"><b>${p.votos}</b> <span class="sub">${c.total ? Math.round(p.votos * 100 / c.total) : 0}%</span></td></tr>`).join("")}</tbody>
        </table></div>` : `<div class="vacio">${ico("i-estrella")}<b>Todavía no hay votos</b><span>${id === "supervisor" ? "Aquí aparecen las personas con gente a cargo." : "Aquí aparecen las personas sin gente a cargo."}</span></div>`}
      </section>`;
    $("#main").innerHTML = `
      <div class="rejilla r-4">
        <div class="tarjeta dato clave"><span class="etq">Personas que votaron</span><span class="valor num">${miles(d.votantes)}</span><span class="nota">En ${esc(d.mes)}</span></div>
        ${cats.map(([, c]) => `<div class="tarjeta dato"><span class="etq">${esc(c.nombre)}</span><span class="valor num">${miles(c.total)}</span><span class="nota">${!c.personas[0] ? "Sin votos todavía" : c.personas[1] && c.personas[1].votos === c.personas[0].votos ? "Empate en primer lugar" : `Va adelante ${esc(c.personas[0].nombre)}`}</span></div>`).join("")}
        <div class="tarjeta dato"><span class="etq">Mes</span>
          <div class="campo"><select id="votos-mes" aria-label="Mes">${d.periodos.map(p => `<option value="${p.periodo}" ${p.periodo === d.periodo ? "selected" : ""}>${esc(p.mes)}</option>`).join("")}</select></div>
          <span class="nota">Un voto por persona y categoría cada mes</span></div>
      </div>
      <div class="rejilla r-2">${cats.map(tabla).join("")}</div>`;
    $("#votos-mes").onchange = e => { st.votosDe = e.target.value; VISTAS.votos(); };
    $("#main").onclick = null;
  };

  VISTAS.campos = () => {
    $("#main").innerHTML = `
      <div class="rejilla r-3-2">
        <section class="tarjeta">
          <div class="cab"><div><h2>Campos disponibles</h2><p>Al activar uno, aparece en "Mis datos" del kiosco y en la ficha del empleado</p></div></div>
          <div class="tabla-caja"><table>
            <thead><tr><th>Campo</th><th>Tipo</th><th>Obligatorio</th><th>Activo</th></tr></thead>
            <tbody>${CAMPOS.map((c, i) => `<tr><td><b>${c.l}</b><span class="sub num">${c.k}</span></td><td>${c.tipo}</td>
              <td><button class="switch" role="switch" aria-checked="${c.ob}" data-ob="${i}" aria-label="${c.l} obligatorio" ${c.on ? "" : "disabled"} style="${c.on ? "" : "opacity:.4"}"></button></td>
              <td><button class="switch" role="switch" aria-checked="${c.on}" data-on="${i}" aria-label="Activar ${c.l}"></button></td></tr>`).join("")}</tbody>
          </table></div>
          <p style="font-size:13px;color:var(--suave);margin-top:12px">Para un campo que no está en la lista, pídelo a desarrollo: se deja preparado y aquí solo se activa.</p>
        </section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Así se ve en el kiosco</h2><p>Mis datos, campos extra</p></div></div>
          <div class="kiosco-prev">${CAMPOS.filter(c => c.on).map(c => `<div class="campo-k ${c.k === st.recien ? "nuevo" : ""}"><span>${c.l}${c.ob ? " (obligatorio)" : ""}</span><b>${c.ej}</b></div>`).join("") || `<div class="vacio"><b>Sin campos extra</b><span>Activa uno para verlo aquí.</span></div>`}</div>
        </section>
      </div>`;
    $("#main").onclick = ev => {
      const a = ev.target.closest("[data-on]"), o = ev.target.closest("[data-ob]");
      if (a) { const c = CAMPOS[+a.dataset.on]; c.on = !c.on; if (!c.on) c.ob = false; st.recien = c.on ? c.k : null; bitacora(yo(), "Cambió un campo", `${c.on ? "Activó" : "Desactivó"} "${c.l}"`, "config"); toast(c.on ? `"${c.l}" ya aparece en los kioscos.` : `"${c.l}" ya no aparece.`); VISTAS.campos(); }
      else if (o && !o.disabled) { const c = CAMPOS[+o.dataset.ob]; c.ob = !c.ob; VISTAS.campos(); }
    };
  };

  VISTAS.integraciones = () => {
    if (st.imps === null) cargarImps().then(() => st.ruta === "integraciones" && VISTAS.integraciones());
    const PASOS = ["Archivo recibido", "Revisión de columnas y tipos", "Comparación con lo publicado", "Listo para publicar"];
    const imp = st.imp;
    const pasos = (hechos, activo, fallo) => `<div class="pasos-imp">${PASOS.map((p, i) => {
      const cls = i < hechos ? "hecho" : i === activo ? "activo" : "";
      const marca = i === fallo ? "✕" : i < hechos ? "✓" : i + 1;
      return `<div class="paso-imp ${cls}"><i>${marca}</i>${p}</div>`; }).join("")}</div>`;
    const archivoInfo = (nombre, tipo) => `<div class="renglones"><div class="renglon"><span>Archivo</span><b class="num">${esc(nombre)}</b></div><div class="renglon"><span>Tipo</span><b>${tipo ? TIPO_IMP[tipo] || esc(tipo) : "Se reconoce al revisarlo"}</b></div></div>`;
    let panel;

    if (!imp) panel = `
      <div class="detalle">
        <p style="color:var(--suave)">Sube el Excel de la plantilla (o la exportación de A3) o el de saldos de vacaciones, en .xlsx o .csv. El tipo se reconoce solo. Primero se revisa y se compara con lo publicado; si algo falla, no se publica nada.</p>
        <label class="soltar" id="soltar" style="cursor:pointer">
          ${ico("i-subir")}<b>Elige el archivo o arrástralo aquí</b><span>.xlsx o .csv, hasta 20 MB</span>
          <input type="file" id="archivo" accept=".xlsx,.csv" hidden>
        </label>
        <div class="aviso-linea" style="background:var(--teal-claro);color:var(--teal)">${ico("i-sync")}<span>En esta fase la carga es manual. La importación automática y la conexión directa con A3 van en la fase 2.</span></div>
      </div>`;

    else if (imp.subiendo) panel = `
      <div class="detalle">${archivoInfo(imp.archivo)}${pasos(1, 1)}
        <p style="color:var(--suave)">Revisando el archivo. Con miles de renglones puede tardar unos segundos.</p>
      </div>`;

    else if (imp.estado === "con_errores") panel = `
      <div class="detalle">${archivoInfo(imp.archivo, imp.tipo)}${pasos(1, 1, 1)}
        <div class="aviso-linea error">${ico("i-alerta")}<span><b>No se publicó nada.</b> Corrige el archivo y vuelve a cargarlo. Lo publicado sigue igual.</span></div>
        <div class="renglones">${imp.errores.slice(0, 12).map(e => `<div class="renglon"><span>${esc(e)}</span></div>`).join("")}
          ${imp.errores.length > 12 ? `<div class="renglon"><span style="color:var(--suave)">Y ${imp.errores.length - 12} errores más.</span></div>` : ""}</div>
        <div class="acciones" style="justify-content:flex-start"><button class="boton" id="otro-imp">${ico("i-subir")}Cargar otro archivo</button></div>
      </div>`;

    else if (imp.estado === "revisada") {
      const vp = imp.vista_previa || { nuevos: [], cambios: [], faltantes: [] };
      const sinCambios = imp.nuevos + imp.cambios + imp.faltantes === 0;
      const muestra = (titulo, n, items, fila) => n ? `
        <details class="renglones" style="padding:0">
          <summary class="renglon" style="cursor:pointer;padding-inline:14px"><span>${titulo}</span><b class="num">${miles(n)}</b></summary>
          ${items.map(fila).join("")}
          ${n > items.length ? `<div class="renglon" style="padding-inline:14px"><span style="color:var(--suave)">Y ${miles(n - items.length)} más.</span></div>` : ""}
        </details>` : "";
      const persona = x => `<div class="renglon" style="padding-inline:14px"><span><b class="num">${esc(x.numero)}</b> ${esc(x.nombre)}</span><span style="color:var(--suave)">${txt(x.puesto)}</span></div>`;
      const cambio = x => `<div class="renglon" style="padding-inline:14px;display:block"><b class="num">${esc(x.numero)}</b> ${esc(x.nombre)}
          <span class="sub">${x.campos.map(c => c.oculto ? `${CAMPO_ETQ[c.campo] || c.campo}: cambió` : `${CAMPO_ETQ[c.campo] || c.campo}: ${txt(c.antes)} → ${txt(c.despues)}`).join(" · ")}</span></div>`;
      const saldo = x => `<div class="renglon" style="padding-inline:14px"><span><b class="num">${esc(x.numero)}</b> ${esc(x.nombre)}</span><span class="num" style="color:var(--suave)">${"antes" in x ? `${esc(x.antes)} → ${esc(x.despues)} días` : `${esc(x.saldo)} días`}</span></div>`;
      const S = esSaldos(imp);
      panel = `
      <div class="detalle">${archivoInfo(imp.archivo, imp.tipo)}${pasos(4, -1)}
        ${sinCambios
          ? `<div class="aviso-linea bien">${ico("i-palomita")}<span><b>${miles(imp.total)} registros, todo igual a lo publicado.</b> No hay nada que cambiar.</span></div>`
          : `<div class="aviso-linea bien">${ico("i-palomita")}<span><b>${miles(imp.total)} registros sin errores.</b> Revisa lo que va a cambiar antes de publicar.</span></div>`}
        <div class="renglones">
          <div class="renglon"><span>Sin cambios: no se tocan</span><b class="num">${miles(imp.sin_cambios)}</b></div>
        </div>
        ${S ? `
        ${muestra("Primera vez con saldo", imp.nuevos, vp.nuevos, saldo)}
        ${muestra("Saldo distinto: se reemplaza", imp.cambios, vp.cambios, saldo)}
        ${muestra("En la plantilla pero no en este archivo: el kiosco mostrará \"Saldo no disponible\"", imp.faltantes, vp.faltantes, persona)}` : `
        ${muestra("Nuevos: se agregan", imp.nuevos, vp.nuevos, persona)}
        ${muestra("Con cambios: solo se actualiza lo que cambió", imp.cambios, vp.cambios, cambio)}
        ${muestra("Ya no vienen: no se borran, se marcan para revisar", imp.faltantes, vp.faltantes, persona)}`}
        ${imp.avisos.map(a => `<div class="aviso-linea">${ico("i-alerta")}<span>${esc(a)}</span></div>`).join("")}
        ${imp.requiere_confirmacion ? `
          <div class="aviso-linea error">${ico("i-alerta")}<span><b>Faltan ${miles(imp.faltantes)} empleados ${S ? "de la plantilla en este archivo de saldos" : "que sí están publicados"}.</b> ¿Es el archivo correcto? Podría ser de otro periodo o estar incompleto.</span></div>
          <label style="display:flex;gap:10px;align-items:center;font-size:14px"><input type="checkbox" id="confirmar-imp"> Revisé el archivo y es el correcto</label>` : ""}
        <div class="acciones" style="justify-content:flex-start">
          <button class="boton" id="publicar-imp" ${imp.requiere_confirmacion ? "disabled" : ""}>${sinCambios ? "Registrar carga" : "Publicar cambios"}</button>
          <button class="boton claro" id="descartar-imp">Descartar</button>
        </div>
      </div>`;
    }

    $("#main").innerHTML = `
      <div class="rejilla r-2-3">
        <section class="tarjeta"><div class="cab"><div><h2>Nueva importación</h2></div></div>${panel}</section>
        <section class="tarjeta">
          <div class="cab"><div><h2>Historial</h2><p>Cada carga queda registrada, haya salido bien o no</p></div></div>
          <div class="tabla-caja"><table>
            <thead><tr><th>Archivo</th><th>Cuándo</th><th>Resultado</th></tr></thead>
            <tbody>${st.imps === null ? `<tr><td colspan="3"><div class="vacio"><span>Cargando…</span></div></td></tr>`
              : st.impsError ? `<tr><td colspan="3"><div class="vacio"><b>No se pudo cargar el historial</b><span>${esc(st.impsError)}</span></div></td></tr>`
              : st.imps.map(i => `<tr ${i.estado === "revisada" ? `class="clic" data-imp="${i.id}"` : ""}><td><b class="num">${esc(i.archivo)}</b><span class="sub">${TIPO_IMP[i.tipo] || "Plantilla de empleados"}</span></td><td style="white-space:nowrap">${fechaHora(i.creada)}</td>
                <td>${chip(CHIP_IMP[i.estado] || [i.estado, "gris"])}<span class="sub" style="margin-top:4px">${resumenImp(i)}</span></td></tr>`).join("")
                || `<tr><td colspan="3"><div class="vacio"><b>Todavía no hay cargas</b><span>Aquí aparecerá cada archivo que subas.</span></div></td></tr>`}</tbody>
          </table></div>
        </section>
      </div>`;

    const subir = async archivo => {
      if (!archivo) return;
      st.imp = { subiendo: true, archivo: archivo.name }; VISTAS.integraciones();
      const fd = new FormData(); fd.append("archivo", archivo);
      try { st.imp = await api("importaciones", { metodo: "POST", datos: fd }); }
      catch (e) { st.imp = null; toast(e.message); }
      await cargarImps();
      if (st.ruta === "integraciones") VISTAS.integraciones();
    };
    const entrada = $("#archivo");
    if (entrada) {
      entrada.onchange = () => subir(entrada.files[0]);
      const zona = $("#soltar");
      zona.ondragover = e => { e.preventDefault(); zona.style.borderColor = "var(--teal)"; };
      zona.ondragleave = () => { zona.style.borderColor = ""; };
      zona.ondrop = e => { e.preventDefault(); zona.style.borderColor = ""; subir(e.dataTransfer.files[0]); };
    }
    const conf = $("#confirmar-imp");
    if (conf) conf.onchange = () => { $("#publicar-imp").disabled = !conf.checked; };

    $("#main").onclick = async ev => {
      const fila = ev.target.closest("[data-imp]");
      if (fila) { try { st.imp = await api(`importaciones/${fila.dataset.imp}`); VISTAS.integraciones(); } catch (e) { toast(e.message); } return; }
      if (ev.target.closest("#otro-imp")) { st.imp = null; return VISTAS.integraciones(); }
      const pub = ev.target.closest("#publicar-imp");
      if (pub && !pub.disabled) {
        pub.disabled = true;
        try {
          const r = await api(`importaciones/${st.imp.id}/publicar`, { metodo: "POST", datos: { confirmar: !!$("#confirmar-imp")?.checked } });
          bitacora(yo(), esSaldos(r) ? "Importó los saldos de vacaciones" : "Importó la plantilla", `${miles(r.total)} registros`, "datos");
          st.imp = null; toast(r.nuevos + r.cambios + r.faltantes ? (esSaldos(r) ? "Publicado. Los kioscos ya muestran los saldos nuevos." : "Publicado. Los kioscos ya muestran los datos nuevos.") : "Carga registrada. No hubo cambios.");
        } catch (e) { toast(e.message); pub.disabled = false; return; }
        await cargarImps(); return VISTAS.integraciones();
      }
      if (ev.target.closest("#descartar-imp")) {
        try { await api(`importaciones/${st.imp.id}/descartar`, { metodo: "POST" }); st.imp = null; toast("Descartado. No se cambió nada."); }
        catch (e) { return toast(e.message); }
        await cargarImps(); VISTAS.integraciones();
      }
    };
  };

  VISTAS.bitacora = () => {
    const tipos = [["todo", "Todo"], ["accion", "Acciones de RH"], ["sensible", "Datos sensibles"], ["alerta", "Alertas"], ["config", "Configuración"], ["datos", "Datos"]];
    const filas = BITACORA.filter(b => st.bitFiltro === "todo" || b[4] === st.bitFiltro);
    $("#main").innerHTML = `
      <div class="filtros">${tipos.map(([k, n]) => `<button class="filtro ${st.bitFiltro === k ? "on" : ""}" data-f="${k}">${n}</button>`).join("")}</div>
      <section class="tarjeta">
        <div class="tabla-caja"><table>
          <thead><tr><th>Cuándo</th><th>Quién</th><th>Qué hizo</th><th>Detalle</th><th>Tipo</th></tr></thead>
          <tbody>${filas.map(b => `<tr><td class="num" style="white-space:nowrap">${b[0]}</td><td>${b[1]}</td><td><b>${b[2]}</b></td><td>${b[3]}</td><td>${chip(TIPOS_BIT[b[4]])}</td></tr>`).join("") || `<tr><td colspan="5"><div class="vacio"><b>Sin registros de este tipo</b></div></td></tr>`}</tbody>
        </table></div>
        <p style="font-size:13px;color:var(--suave);margin-top:12px">La bitácora no se puede editar ni borrar desde el panel. Se guarda 5 años.</p>
      </section>`;
    $("#main").onclick = ev => { const f = ev.target.closest("[data-f]"); if (f) { st.bitFiltro = f.dataset.f; VISTAS.bitacora(); } };
  };

  VISTAS.parametros = () => {
    const p = st.params;
    const campo = (id, l, v, suf, ayuda) => `<div class="campo"><label for="${id}">${l}</label><div style="display:flex;align-items:center;gap:10px"><input id="${id}" type="number" min="1" value="${v}" style="max-width:120px"><span>${suf}</span></div><span class="ayuda">${ayuda}</span></div>`;
    $("#main").innerHTML = `
      <div class="rejilla r-2">
        <section class="tarjeta"><div class="cab"><div><h2>Kiosco</h2></div></div><div class="form">
          ${campo("p-sesion", "Cerrar la sesión sin actividad", p.sesion, "minutos", "En una pantalla compartida, menos es más seguro.")}
          ${campo("p-pin", "Intentos de PIN antes de bloquear", p.pin, "intentos", "Después se bloquea 15 minutos y queda en la bitácora.")}
        </div></section>
        <section class="tarjeta"><div class="cab"><div><h2>Reglas y retención</h2></div></div><div class="form">
          ${campo("p-anticip", "Anticipación mínima para pedir vacaciones", p.anticip, "días", "El calendario del kiosco no deja elegir antes.")}
          ${campo("p-ret", "Tiempo que se guarda la bitácora", p.retencion, "años", "Confírmalo con legal antes de cambiarlo.")}
        </div></section>
      </div>
      <div><button class="boton" id="guardar-p">Guardar cambios</button></div>`;
    $("#main").onclick = ev => {
      if (!ev.target.closest("#guardar-p")) return;
      const vals = { sesion: +$("#p-sesion").value, pin: +$("#p-pin").value, anticip: +$("#p-anticip").value, retencion: +$("#p-ret").value };
      if (Object.values(vals).some(v => !(v >= 1))) return toast("Todos los valores deben ser 1 o más.");
      st.params = vals; bitacora(yo(), "Cambió parámetros", `Sesión ${vals.sesion} min, PIN ${vals.pin} intentos`, "config"); toast("Guardado. Los kioscos usan los valores nuevos desde la siguiente sesión.");
    };
  };

  // ================= Arranque =================
  ir(location.hash.slice(1).split("-").pop() || "inicio");
  if (PUEDE_VAC && !st.vacs) cargarVacs().then(pintarNav);
})();
