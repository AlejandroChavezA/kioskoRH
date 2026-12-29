(() => {
  // ---------- Datos de la maqueta ----------
  const HOY = new Date(); HOY.setHours(0, 0, 0, 0);
  // calendario de vacaciones: lo manda el servidor (config/kiosko.php) al abrir Vacaciones
  let FESTIVOS = {}, BLOQUEADOS = {}, PRIMER_DIA = "9999-12-31", ULTIMO_DIA = "0000-01-01";
  let LABORABLES = new Set([1, 2, 3, 4, 5]); // días que trabaja su turno: 1 = lunes … 7 = domingo (llega del servidor)
  let MES_MIN = new Date(HOY.getFullYear(), HOY.getMonth(), 1), MES_MAX = new Date(HOY.getFullYear(), HOY.getMonth() + 4, 1);
  const SESION_SEG = 120;

  const st = {
    logged: false, paso: "numero", emp: "", nss: "", quien: "", yo: null, ultimoPing: 0, ocupado: false,
    mes: new Date(HOY.getFullYear(), HOY.getMonth(), 1), dias: [], ini: null, fin: null,   // dias: los que eligió (Y-m-d, en orden); ini/fin solo en modo periodo
    vStep: "elegir", vTipo: "vacaciones", vModo: "vacaciones", firma: "", enviada: null, restante: SESION_SEG,   // vTipo: vacaciones | sin_goce
    vac: null,            // del servidor: { calendario, solicitudes, jefe }
    eq: null, eqAccion: null, eqCargando: false,   // solicitudes del equipo (jefes)
  };

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const clave = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
  const mismo = (a, b) => a && b && clave(a) === clave(b);
  const fmt = (d, o) => d.toLocaleDateString("es-MX", o);
  // saldo: lo calcula el servidor (saldo de nómina menos lo que está en proceso). null = sin saldo cargado
  const disponibles = () => st.vac?.saldo ? st.vac.saldo.disponibles : null;
  // con coma decimal, como en el recibo de nómina: 62,63
  const fmtDias = n => String(Math.round(n * 100) / 100).replace(".", ",");
  const dia = ymd => new Date(ymd + "T12:00");
  const esJefe = () => !!st.yo && (st.yo.a_cargo > 0 || st.yo.por_autorizar > 0);
  const reducir = matchMedia("(prefers-reduced-motion: reduce)").matches;

  // ---------- Reloj ----------
  function reloj() {
    const n = new Date();
    const t = n.toLocaleTimeString("es-MX", { hour: "numeric", minute: "2-digit", hour12: false });
    const f = fmt(HOY, { weekday: "long", day: "numeric", month: "long" });
    $$("[data-reloj]").forEach(e => e.textContent = t);
    $$("[data-fecha]").forEach(e => e.textContent = f.charAt(0).toUpperCase() + f.slice(1));
  }
  reloj(); setInterval(reloj, 15000);

  // Fondo de marca: si la imagen no carga, se queda el fondo liso
  const fondo = new Image();
  fondo.onload = () => document.body.classList.add("con-fondo");
  fondo.src = "assets/fondo-visteon.jpg";

  // ---------- Servidor ----------
  const API = document.querySelector('meta[name="api"]').content;
  let CSRF = document.querySelector('meta[name="csrf-token"]').content;
  const DIGITOS_NUM = Math.max(4, +document.querySelector('meta[name="digitos-nomina"]').content || 6);
  async function api(ruta, { metodo = "GET", datos } = {}) {
    const r = await fetch(`${API}/${ruta}`, {
      method: metodo,
      headers: { Accept: "application/json", "X-CSRF-TOKEN": CSRF, ...(datos ? { "Content-Type": "application/json" } : {}) },
      body: datos ? JSON.stringify(datos) : undefined,
    });
    if (r.status === 419) { location.reload(); throw new Error("La página se actualizó. Intenta de nuevo."); } // token vencido: el kiosco lleva días abierto
    const j = await r.json().catch(() => ({}));
    if (j.csrf) CSRF = j.csrf;
    if (!r.ok) throw Object.assign(new Error((r.status < 500 && j.message) || (r.status === 429 ? "Demasiados intentos. Espera un minuto." : r.status >= 500 ? "Algo falló en el servidor. Intenta de nuevo o avisa a RH." : "Sin conexión con el servidor. Intenta de nuevo.")), { status: r.status, datos: j });
    return j;
  }
  const fechaLarga = ymd => ymd ? fmt(new Date(ymd + "T12:00"), { day: "numeric", month: "long", year: "numeric" }) : "—";
  const t = v => v == null || v === "" ? "—" : String(v).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));

  // datos de quien entró: encabezado, tarjeta desplegable y "Mis datos"
  function aplicarYo(y) {
    st.yo = y;
    $("#yo-btn b").textContent = y.nombre;
    $("#yo-btn .num").textContent = `No. ${y.numero}`;
    // al desplegar solo se ven estos datos (pedido del cliente); el resto está en "Mis datos"
    $("#yo-renglones").innerHTML = [["Nombre", y.nombre], ["No. de empleado", y.numero, "num"], ["Puesto", y.puesto], ["Antigüedad", y.antiguedad], ["Supervisor", y.supervisor]]
      .map(([a, b, c]) => `<div class="renglon"><span>${a}</span><b${c ? ` class="${c}"` : ""}>${t(b)}</b></div>`).join("");
    st.datosP = null; st.gafetes = null;
    armarPaginas();
    st.vac = null; cargarVac();
    st.voto = null; cargarVotos();
  }

  // ---------- Aviso ----------
  let avisoT;
  function aviso(msg) {
    const a = $("#aviso"); a.textContent = msg; a.classList.add("on");
    clearTimeout(avisoT); avisoT = setTimeout(() => a.classList.remove("on"), 2600);
  }

  // ---------- Teclado numérico ----------
  function teclado(el, { onDigito, onBorrar, onOk, okTxt = "Entrar", mini = false }) {
    el.innerHTML = "";
    const k = (txt, cls, fn, label) => {
      const b = document.createElement("button");
      b.className = "tecla num" + (cls ? " " + cls : "") + (mini ? " tecla-mini" : "");
      b.innerHTML = txt; if (label) b.setAttribute("aria-label", label);
      b.addEventListener("click", fn); el.appendChild(b); return b;
    };
    [1,2,3,4,5,6,7,8,9].forEach(n => k(n, "", () => onDigito(String(n))));
    k('<svg><use href="#i-borrar"/></svg>', "borrar", onBorrar, "Borrar");
    k("0", "", () => onDigito("0"));
    return k(okTxt, "entrar", onOk);
  }

  // ---------- Login ----------
  // numero → nss (el NSS es la contraseña por decisión del cliente)
  const PASOS_LOGIN = {
    // los dos pasos: el logo de VByte arriba y una sola línea de ayuda (ayuda), sin título (cliente, dic. 2026)
    numero: { largo: DIGITOS_NUM, oculto: false, titulo: "", sub: "", ayuda: "Tu número de empleado aparece en tu gafete.", campo: "Número de empleado", ok: "Continuar", min: 1 },
    nss: { largo: 11, oculto: true, titulo: "", sub: "", ayuda: "Tu NSS viene en tu credencial del IMSS o en tu recibo.", campo: "Número de seguro social", ok: "Entrar", min: 11, auto: true },
  };
  const CAMPO_PASO = { numero: "emp", nss: "nss" };
  const ATRAS = { nss: "numero" };
  let okLogin;
  // Casillas de captura. Hasta 8 dígitos: una caja por dígito. El NSS (11) no cabe así: va en un solo
  // campo con los dígitos en grupos como en la credencial del IMSS (2-2-2-4-1) y un contador.
  const GRUPOS_NSS = [2, 2, 2, 4, 1];
  function casillas(valor, largo, oculto) {
    if (largo <= 8) return Array.from({ length: largo }, (_, i) =>
      `<span class="casilla${i === valor.length ? " activa" : ""}">${i < valor.length ? (oculto ? '<span class="punto"></span>' : valor[i]) : ""}</span>`).join("");
    let i = 0;
    const grupos = GRUPOS_NSS.map(n => `<span class="grupo">${Array.from({ length: n }, () => {
      const k = i++;
      if (k < valor.length) return oculto ? '<i class="lleno"></i>' : `<b>${valor[k]}</b>`;
      return `<i class="${k === valor.length ? "sig" : ""}"></i>`;
    }).join("")}</span>`).join("");
    return `<span class="campo-nss">${grupos}</span><span class="contador-nss">${valor.length} de ${largo} dígitos</span>`;
  }
  function pintarLogin() {
    const p = PASOS_LOGIN[st.paso], valor = st[CAMPO_PASO[st.paso]];
    $("#s-login").dataset.paso = st.paso;   // el logo cambia de lugar según el paso (CSS)
    const c = $("#casillas"); c.className = "casillas num" + (p.largo > 8 ? " nss" : "");
    c.innerHTML = casillas(valor, p.largo, p.oculto);
    $("#login-titulo").textContent = p.titulo; $("#login-titulo").hidden = !p.titulo;
    $("#login-sub").textContent = p.sub; $("#login-sub").hidden = !p.sub;
    $("#campo-titulo").textContent = p.campo;
    const conNombre = st.paso !== "numero" && st.quien;
    $("#login-quien").hidden = !conNombre;
    if (conNombre) { $("#login-quien b").textContent = st.quien; $("#login-quien span.num").textContent = `No. ${st.emp}`; }
    $("#ayuda-login-txt").textContent = p.ayuda;
    okLogin.textContent = st.ocupado ? "Un momento…" : p.ok;
    okLogin.disabled = st.ocupado || valor.length < p.min;
  }
  const errorLogin = m => { $("#login-error").textContent = m; };
  async function avanzarLogin() {
    if (st.ocupado) return;
    st.ocupado = true; pintarLogin();
    try {
      if (st.paso === "numero") {
        const r = await api("identificar", { metodo: "POST", datos: { numero: st.emp } });
        st.quien = r.nombre; st.paso = "nss";
      } else {
        await api("entrar", { metodo: "POST", datos: { numero: st.emp, nss: st.nss } });
        return await alEntrar();
      }
    } catch (e) {
      errorLogin(e.message);
      if (e.status === 423 || e.status === 403) { st.paso = "numero"; st.emp = st.nss = st.quien = ""; }
      else if (st.paso === "nss") st.nss = "";
    } finally {
      st.ocupado = false;
      if ($("#s-login").classList.contains("on")) pintarLogin();
    }
  }
  async function alEntrar() {
    const y = await api("yo");
    aplicarYo(y);
    st.logged = true; st.restante = SESION_SEG; st.ultimoPing = Date.now();
    st.emp = st.nss = st.quien = ""; st.paso = "numero";
    location.hash = "#inicio";
    avisoDocumentos(y.documentos_pendientes || []);
    avisoListo(y.gafetes_listos || []);
  }
  // Documentos que no ha llevado a RH (cliente, dic. 2026): desde que pide el cambio hasta que RH lo valida o lo rechaza,
  // no solo cuando se vence. Sale un aviso en cada inicio de sesión; al cerrarlo no queda nada en la pantalla.
  const plazoDoc = d => d.vencida ? `El plazo venció el ${diaLargo(d.limite)}` : `Se vencerá el ${diaLargo(d.limite)}`;
  function avisoDocumentos(docs) {
    if (!docs.length) return;
    $("#aviso-docs-lista").innerHTML = docs.map(d => `<div class="renglon${d.vencida ? " vencido" : ""}"><span>${t(d.dato_nombre)}</span><b>Lleva ${docTxt(d)}</b><small>${plazoDoc(d)}</small></div>`).join("");
    // actas de un permiso (matrimonio, fallecimiento) o documentos de un cambio de datos
    $("#aviso-docs-nota").textContent = docs.every(d => d.permiso) ? "RH los necesita para registrar tu permiso." : "Si no los llevas, no se puede actualizar tu información.";
    $("#aviso-docs").hidden = false; $("#aviso-docs-ok").focus();
  }
  $("#aviso-docs-ok").addEventListener("click", () => {
    $("#aviso-docs").hidden = true;
    if (listoPendiente) { const l = listoPendiente; listoPendiente = null; avisoListo(l); }
  });
  // Su gafete o tarjeta de acceso nuevos ya están en caseta (cliente, dic. 2026): sale en cada inicio de sesión
  // hasta que caseta marque que se lo entregó. Si también tiene el de documentos, sale después de ese.
  const LISTO_DE = {
    gafete: ["Tu gafete nuevo ya está listo", "Pasa a caseta a recogerlo."],
    acceso: ["Tu tarjeta de acceso nueva ya está lista", "Pasa a caseta a recogerla."],
    ambos: ["Tu gafete y tu tarjeta de acceso nuevos ya están listos", "Pasa a caseta a recogerlos."],
  };
  let listoPendiente = null;
  function avisoListo(listos) {
    if (!listos.length) return;
    if (!$("#aviso-docs").hidden) { listoPendiente = listos; return; }
    const g = listos[0], [titulo, texto] = LISTO_DE[g.que] || LISTO_DE.gafete;
    $("#aviso-gafete-t").textContent = titulo; $("#aviso-gafete-txt").textContent = texto; $("#aviso-gafete-folio").textContent = `Folio ${g.folio}`;
    $("#aviso-gafete").hidden = false; $("#aviso-gafete-ok").focus();
  }
  $("#aviso-gafete-ok").addEventListener("click", () => { $("#aviso-gafete").hidden = true; });
  okLogin = teclado($("#teclado-login"), {
    onDigito: d => {
      if (st.ocupado) return;
      errorLogin("");
      const p = PASOS_LOGIN[st.paso], k = CAMPO_PASO[st.paso];
      if (st[k].length < p.largo) st[k] += d;
      pintarLogin();
      if (p.auto && st[k].length === p.largo) setTimeout(avanzarLogin, 220);
    },
    onBorrar: () => {
      if (st.ocupado) return;
      errorLogin("");
      const k = CAMPO_PASO[st.paso];
      if (st[k]) st[k] = st[k].slice(0, -1);
      else if (ATRAS[st.paso]) { st.paso = ATRAS[st.paso]; if (st.paso === "numero") st.quien = ""; }
      pintarLogin();
    },
    onOk: avanzarLogin,
  });
  function salir(msg, inactividad = false) {
    if (st.logged) api("salir", { metodo: "POST", datos: { inactividad } }).catch(() => {});
    st.logged = false; st.yo = null; st.paso = "numero"; st.emp = st.nss = st.quien = "";
    st.cancelarSol = null; st.dias = []; st.ini = st.fin = null; st.vStep = "elegir"; st.vTipo = "vacaciones"; st.vModo = "vacaciones"; st.firma = ""; st.vac = null; st.eq = null; st.eqAccion = null; st.enviada = null;
    st.misCartas = null; st.cartaSel = null; st.cartaDir = ""; st.cartaEnviada = null; st.pre = null; st.datosP = null; st.gafetes = null; st.caseta = null; // lo de quien sigue no debe ver nada del anterior
    st.privadoOk = false; st.evEq = null; st.ev = null; st.evListo = null; st.evMia = null; clearTimeout(evGuardaT);
    $("#aviso-docs").hidden = true; $("#aviso-gafete").hidden = true; listoPendiente = null; st.casetaAccion = null; st.tickets = []; st.ticketAbierto = null; st.permiso = null; st.ph = null; st.phDatos = null; st.peDatos = null; st.maDatos = null;
    armarPaginas();
    location.hash = "#login"; if (msg) aviso(msg);
  }
  document.addEventListener("keydown", e => {
    if (!$("#s-login").classList.contains("on") && !(st.vStep === "confirmar" && $("#v-vacaciones").classList.contains("on"))) return;
    const pad = $("#s-login").classList.contains("on") ? $("#teclado-login") : $("#teclado-firma");
    if (!pad) return;
    const teclas = $$(".tecla", pad);
    if (/^[0-9]$/.test(e.key)) teclas[e.key === "0" ? 10 : +e.key - 1].click();
    else if (e.key === "Backspace") teclas[9].click();
    else if (e.key === "Enter" && !teclas[11].disabled) teclas[11].click();
  });

  // ---------- Sesión ----------
  setInterval(() => {
    if (!st.logged) return;
    st.restante--;
    if (st.restante <= 0) return salir("La sesión se cerró por inactividad.", true);
    const m = Math.floor(st.restante / 60), s = String(st.restante % 60).padStart(2, "0");
    $("#sesion-t").textContent = `${m}:${s}`;
    $("#anillo").style.strokeDashoffset = 157.1 * (1 - st.restante / SESION_SEG);
    $("#anillo").style.stroke = st.restante <= 20 ? "#D64541" : "#006283";
  }, 1000);
  ["pointerdown", "keydown"].forEach(ev => document.addEventListener(ev, () => {
    if (st.logged && Date.now() - st.ultimoPing > 30000) {
      st.ultimoPing = Date.now();
      api("sigo", { metodo: "POST" }).catch(e => { if (e.status === 401) { st.logged = false; salir("La sesión se cerró por inactividad."); } });
    }
    if (st.logged) { st.restante = SESION_SEG; $("#sesion-t").textContent = "2:00"; $("#anillo").style.strokeDashoffset = 0; $("#anillo").style.stroke = "#006283"; }
  }));

  // ---------- Router ----------
  function ruta() {
    const r = (location.hash || "#login").slice(1);
    cerrarCartel(); cerrarYo(); cerrarTecladoTexto();
    if (r !== "evaluar" && st.ev) guardarEv(true);   // si sale a medias, se guarda lo último que escribió
    if (r !== "login" && !st.logged) { location.hash = "#login"; return; }
    if (r === "solicitudes" && !esJefe()) { location.hash = "#inicio"; return; }
    if (r === "evaluar" && st.yo?.por_evaluar == null) { location.hash = "#inicio"; return; }
    document.body.classList.toggle("en-app", r !== "login");
    // #sin-goce (permiso sin goce de sueldo) es el mismo calendario que #vacaciones, con todos los días sin goce
    const cal = r === "vacaciones" || r === "sin-goce";
    if (cal) {
      const modo = r === "sin-goce" ? "sin_goce" : "vacaciones";
      if (st.vModo !== modo) { st.vModo = modo; st.dias = []; st.ini = st.fin = null; st.vStep = "elegir"; st.firma = ""; st.enviada = null; }
    }
    document.body.dataset.ruta = cal ? "vacaciones" : r === "login" || PANTALLAS[r] ? r : "inicio";
    $("#btn-inicio").disabled = document.body.dataset.ruta === "inicio";   // ya estás en Inicio: gris, no hace nada (usuario, dic. 2026)
    $("#s-login").classList.toggle("on", r === "login");
    $("#s-app").classList.toggle("on", r !== "login");
    if (r === "login") { pintarLogin(); st.cinta = false; detenerCinta(); return; }
    if (!st.cinta) { st.cinta = true; requestAnimationFrame(pintarCinta); }   // se arma al entrar, no en cada pantalla
    const gen = PANTALLAS[r];
    $("#v-inicio").classList.toggle("on", !gen && !cal);
    $("#v-vacaciones").classList.toggle("on", cal);
    $("#v-gen").classList.toggle("on", !!gen);
    const tit = $("#titulo-vista");
    if (cal) { tit.innerHTML = r === "sin-goce" ? "Permiso sin goce de sueldo<small>Selecciona los días en el calendario</small>" : "Solicitar vacaciones<small>Selecciona las fechas en el calendario</small>"; if (st.vStep === "elegir") cargarVac(); pintarVac(); }
    else if (gen) {
      tit.innerHTML = `${gen.t}<small>${gen.s}</small>`;
      gen.entrar?.();
      gen.pintar($("#v-gen"));
      $("#v-gen").scrollTop = 0;
    }
    else { tit.innerHTML = `${ico(new Date().getHours() < 19 ? "i-sol" : "i-luna").replace("<svg", '<svg class="saludo-ic"')}<b>${saludo()}</b>, ${t(st.yo?.nombre_corto)}<small>Selecciona una opción</small>`; pintarCanales(); paginas.scrollTop = 0; pintarPaginador(); }
  }
  function saludo() { const h = new Date().getHours(); return h < 12 ? "Buenos días" : h < 19 ? "Buenas tardes" : "Buenas noches"; }
  window.addEventListener("hashchange", ruta);

  // Datos de la persona: el botón de arriba se expande hacia abajo
  function cerrarYo() { $("#yo-caja").classList.remove("abierta"); $("#yo-btn").setAttribute("aria-expanded", "false"); }
  $("#yo-btn").addEventListener("click", () => {
    const abierta = $("#yo-caja").classList.toggle("abierta");
    $("#yo-btn").setAttribute("aria-expanded", String(abierta));
  });
  document.addEventListener("pointerdown", e => { if (!e.target.closest("#yo-caja")) cerrarYo(); });
  document.addEventListener("keydown", e => { if (e.key === "Escape") cerrarYo(); });

  // Entrar a un canal con zoom
  function abrir(btn, destino) {
    if (reducir || !btn.animate) { location.hash = "#" + destino; return; }
    const r = btn.getBoundingClientRect(), m = $("main").getBoundingClientRect();
    const z = document.createElement("div"); z.className = "zoom"; document.body.appendChild(z);
    Object.assign(z.style, { left: r.left + "px", top: r.top + "px", width: r.width + "px", height: r.height + "px" });
    z.animate([
      { left: r.left + "px", top: r.top + "px", width: r.width + "px", height: r.height + "px", opacity: 1 },
      { left: m.left + "px", top: m.top + "px", width: m.width - 36 + "px", height: m.height - 18 + "px", opacity: 1 }
    ], { duration: 280, easing: "cubic-bezier(.3,.7,.2,1)", fill: "forwards" }).onfinish = () => {
      location.hash = "#" + destino;
      z.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 180, fill: "forwards" }).onfinish = () => z.remove();
    };
  }
  document.addEventListener("click", e => {
    if (e.target.closest("[data-menu-abrir]")) return abrirMenu();
    const ir = e.target.closest("[data-ir]");
    if (ir) { if (ir.dataset.cat) st.prob = nuevoProb(2, ir.dataset.cat); return abrir(ir, ir.dataset.ir); }
    const p = e.target.closest("[data-pronto]"); if (p) aviso(`"${p.dataset.pronto}" llega en la siguiente maqueta.`);
  });
  $("#btn-inicio").addEventListener("click", () => { st.vStep = st.vStep === "enviada" ? "elegir" : st.vStep; location.hash = "#inicio"; });
  $("#btn-salir").addEventListener("click", () => salir("Sesión cerrada."));

  function pintarCanales() {
    const dispInicio = disponibles();
    $("#canal-vac-dato").innerHTML = !st.vac ? "&nbsp;" : dispInicio === null ? "Saldo no disponible" : `<b>${fmtDias(Math.max(0, dispInicio))}</b> ${dispInicio === 1 ? "día disponible" : "días disponibles"}`;
    const enProceso = (st.vac?.solicitudes || []).filter(s => s.estado === "con_jefe" || s.estado === "con_rh").length;
    $("#canal-vac-ins").hidden = !enProceso; $("#canal-vac-ins").textContent = `${enProceso} en proceso`;
    const porAut = st.yo?.por_autorizar || 0;
    $("#canal-equipo-dato", canalEquipo).innerHTML = porAut ? `<b>${porAut}</b> por aprobar` : "Sin pendientes";
    $("#canal-equipo-ins", canalEquipo).hidden = !porAut; $("#canal-equipo-ins", canalEquipo).textContent = `${porAut} ${porAut === 1 ? "nueva" : "nuevas"}`;
    const porEv = st.yo?.por_evaluar || 0;
    $("#canal-evaluar-ins", canalEvaluar).hidden = !porEv; $("#canal-evaluar-ins", canalEvaluar).textContent = `${porEv} por evaluar`;
    $("#canal-evaluar-dato", canalEvaluar).textContent = porEv ? "Evaluación de desempeño" : "Todas enviadas";
    const miEv = st.yo?.evaluacion;
    $("#canal-mi-eval-ins", canalMiEval).hidden = miEv !== "enviada";
    $("#canal-mi-eval-dato", canalMiEval).textContent = { pendiente: "Tu jefe aún no la envía", enviada: "Léela y confírmala", confirmada: "Pasa a RH a firmarla", impresa: "Lista para firmar en RH" }[miEv] || "Evaluación de desempeño";
    const porAvisar = st.yo?.caseta_por_avisar || 0;
    $("#canal-caseta-ins", canalCaseta).hidden = !porAvisar; $("#canal-caseta-ins", canalCaseta).textContent = `${porAvisar} por avisar`;
    const abiertos = st.yo?.reportes_abiertos || 0, sinLeer = st.yo?.reportes_sin_leer || 0;
    const ins = $("#canal-prob-ins"); ins.hidden = !abiertos && !sinLeer; ins.textContent = sinLeer ? "RH te respondió" : `${abiertos} en revisión`;
  }

  // turno con su horario: "1er turno, de 6:00 a 15:00"
  const turnoTxt = y => y.turno ? (y.horario ? `${y.turno}, de ${y.horario}` : y.turno) : null;

  // ---------- Vacaciones ----------
  const tipoDia = d => {
    const k = clave(d);
    if (k < PRIMER_DIA || k > ULTIMO_DIA) return "pasado";
    if (BLOQUEADOS[k]) return "bloqueado";
    if (FESTIVOS[k]) return "festivo";
    if (!LABORABLES.has(d.getDay() || 7)) return "descanso";
    return "laboral";
  };
  function contar(a, b) {
    let n = 0, bloq = [], fechas = [];
    for (let d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) {
      const t = tipoDia(d);
      if (t === "laboral") { n++; fechas.push(new Date(d)); }
      if (t === "bloqueado") bloq.push(new Date(d));
    }
    return { n, bloq, fechas };
  }
  // vino por "Permiso sin goce de sueldo" (#sin-goce): todos los días sin goce aunque tenga vacaciones
  const soloSinGoce = () => st.vModo === "sin_goce";
  // si no alcanzan los días: primero se usan los de vacaciones (enteros) y el resto va sin goce de sueldo.
  // Pide 3 y tiene 2 → 2 de vacaciones y 1 sin goce (igual que el servidor).
  function partir(sel) {
    if (soloSinGoce()) return { con: 0, sg: sel.n, vacDias: [], sgDias: sel.fechas };   // permiso sin goce: no usa vacaciones
    const disp = disponibles();
    const con = disp === null || sel.n <= disp ? sel.n : Math.floor(Math.round(Math.max(0, disp) * 100) / 100);
    const sg = sel.n - con;
    return { con, sg, vacDias: sel.fechas.slice(0, con), sgDias: sel.fechas.slice(con) };
  }
  // los días van seguidos si son todos los que trabaja entre el primero y el último
  function sonSeguidos(ds) {
    if (ds.length < 2) return true;
    const c = contar(ds[0], ds.at(-1)).fechas;
    return c.length === ds.length && c.every((d, i) => mismo(d, ds[i]));
  }
  // "4–8 feb" si van seguidos; si no, uno por uno: "2, 4 y 9 feb" o "29 ene, 2 feb y 5 feb"
  const yJunta = a => a.length < 2 ? a.join("") : `${a.slice(0, -1).join(", ")} y ${a.at(-1)}`;
  function textoDias(fechas, seguidos) {
    const ds = fechas.map(f => typeof f === "string" ? dia(f) : f);
    if (!ds.length) return "";
    if (seguidos ?? sonSeguidos(ds)) return rangoCorto(ds[0], ds.at(-1));
    const grupos = [];
    for (const d of ds) {
      const m = fmt(d, { month: "short" }).replace(".", ""), g = grupos.at(-1);
      if (g && g.m === m) g.d.push(d.getDate()); else grupos.push({ m, d: [d.getDate()] });
    }
    return grupos.length === 1 ? `${yJunta(grupos[0].d)} ${grupos[0].m}` : yJunta(grupos.map(g => `${g.d.join(", ")} ${g.m}`));
  }
  // los días de una solicitud del servidor (las de antes no traen la lista: van del primero al último)
  const diasSol = s => s.fechas?.length ? textoDias(s.fechas, s.seguidos) : rangoCorto(dia(s.inicio), dia(s.fin));
  const nDias = n => `${n} ${n === 1 ? "día" : "días"}`;
  // el siguiente día que trabajas después de `fin`: se salta descansos, festivos y días bloqueados, igual que el servidor
  // (no usa tipoDia porque fuera del rango que se puede pedir todo es "pasado" y no terminaría nunca)
  const trabaja = d => LABORABLES.has(d.getDay() || 7) && !FESTIVOS[clave(d)] && !BLOQUEADOS[clave(d)];
  function regreso(fin) {
    const d = new Date(fin);
    for (let i = 0; i < 60; i++) { d.setDate(d.getDate() + 1); if (trabaja(d)) break; }
    return d;
  }
  // los días en tramos seguidos, cada uno con el día que regresas a trabajar (usuario, dic. 2026):
  // 12, 13 y 21 ene → 12–13 ene, regresas el 14; 21 ene, regresas el 22
  function tramos(fechas) {
    const r = [];
    for (const d of fechas.map(f => typeof f === "string" ? dia(f) : f).sort((a, b) => a - b)) {
      const g = r.at(-1);
      if (g && mismo(regreso(g.dias.at(-1)), d)) g.dias.push(d); else r.push({ dias: [d] });
    }
    return r.map(g => ({ ...g, regreso: regreso(g.dias.at(-1)) }));
  }
  // ": 2–4 feb" o, si no van seguidos, " en 2 periodos: 12–13 ene y 21 ene"
  function periodosTxt(fechas, seguidos) {
    const tr = seguidos ? [] : tramos(fechas);
    return tr.length > 1 ? ` en ${tr.length} periodos: ${yJunta(tr.map(g => textoDias(g.dias)))}` : `: ${textoDias(fechas, seguidos)}`;
  }
  // "el jueves 14 de enero y el viernes 22 de enero"
  const regresosTxt = fechas => yJunta(tramos(fechas).map(g => `el ${largo(g.regreso)}`));
  const largo = d => fmt(d, { weekday: "long", day: "numeric", month: "long" });
  function rangoCorto(a, b) {
    if (mismo(a, b)) return fmt(a, { day: "numeric", month: "short" }).replace(".", "");
    const mesA = fmt(a, { month: "short" }).replace(".", ""), mesB = fmt(b, { month: "short" }).replace(".", "");
    return mesA === mesB ? `${a.getDate()}–${b.getDate()} ${mesB}` : `${a.getDate()} ${mesA}–${b.getDate()} ${mesB}`;
  }

  const PASOS_VAC = ["Seleccionar fechas", "Revisar y firmar", "Creada"];
  const PASOS_SIN_GOCE = ["Seleccionar fechas", "Permiso sin goce", "Revisar y firmar", "Creada"];
  const pasosTipo = () => st.vTipo === "sin_goce" ? PASOS_SIN_GOCE : PASOS_VAC;
  function pasos(actual, nombres = PASOS_VAC) {
    return `<div class="pasos">${nombres.map((n, i) => {
      const cls = i + 1 < actual ? "hecho" : i + 1 === actual ? "on" : "";
      return `${i ? '<span class="paso-linea"></span>' : ""}<span class="paso ${cls}"><i>${i + 1 < actual ? "✓" : i + 1}</i>${n}</span>`;
    }).join("")}</div>`;
  }

  // Cómo se eligen las fechas (config kiosko.vacaciones.seleccion; docs/vacaciones-seleccion-por-dia.md):
  // "dias" = se toca cada día, uno por uno (cliente, dic. 2026); "periodo" = primer y último día, como antes.
  const porDia = () => (st.vac?.calendario.seleccion || "dias") !== "periodo";
  function seleccion() {
    if (!porDia()) {
      if (!st.ini) return null;
      const fin = st.fin || st.ini, c = contar(st.ini, fin);
      return { ini: st.ini, fin, fechas: c.fechas, n: c.n, bloq: c.bloq, seguidos: true };
    }
    if (!st.dias.length) return null;
    const fechas = st.dias.map(dia);
    return { ini: fechas[0], fin: fechas.at(-1), fechas, n: fechas.length, bloq: [], seguidos: sonSeguidos(fechas) };
  }

  // calendario y solicitudes propias
  let cargandoVac = false;
  function cargarVac() {
    if (cargandoVac || !st.logged && !st.yo) return;
    cargandoVac = true;
    api("vacaciones").then(d => {
      st.vac = d;
      const c = d.calendario;
      FESTIVOS = c.festivos || {}; BLOQUEADOS = c.bloqueados || {}; LABORABLES = new Set(c.laborables || [1, 2, 3, 4, 5]); PRIMER_DIA = c.primer_dia; ULTIMO_DIA = c.ultimo_dia;
      const p = dia(c.primer_dia), u = dia(c.ultimo_dia);
      MES_MIN = new Date(p.getFullYear(), p.getMonth(), 1); MES_MAX = new Date(u.getFullYear(), u.getMonth(), 1);
      if (st.mes < MES_MIN || st.mes > MES_MAX) st.mes = new Date(MES_MIN);
      if ($("#v-vacaciones").classList.contains("on") && st.vStep === "elegir") pintarVac();
      if ($("#v-inicio").classList.contains("on")) pintarCanales();
      if (location.hash === "#mis-vacaciones") pMisVac($("#v-gen"));
    }).catch(e => { if (e.status !== 401) aviso(e.message); }).finally(() => { cargandoVac = false; });
  }
  const ESTADO_CLS = { aprobada: "ok", rechazada_jefe: "no", rechazada_rh: "no", cancelada: "no" };
  const enProceso = s => s.estado === "con_jefe" || s.estado === "con_rh";

  // días que ya pediste (en proceso o aprobados), por fecha: se marcan en el calendario y no se pueden volver a pedir
  function diasPedidos() {
    const m = {};
    for (const s of st.vac?.solicitudes || []) {
      const tipo = s.estado === "aprobada" ? "aprobado" : enProceso(s) ? "proceso" : null;
      if (!tipo) continue;
      if (s.fechas?.length) { for (const f of s.fechas) m[f] = { tipo, s }; continue; }
      for (let d = dia(s.inicio); d <= dia(s.fin); d.setDate(d.getDate() + 1)) m[clave(d)] = { tipo, s };
    }
    return m;
  }

  // mini seguimiento para el panel del calendario: Creada → Tu jefe → Aprobada (sin jefe en la plantilla, la revisa RH)
  function miniSeguimiento(s) {
    const p = [["Creada", "hecho"], [s.jefe ? "Tu jefe" : "RH", "actual"], ["Aprobada", ""]];
    return `<ol class="ts-pasos">${p.map(([n, e], i) => `<li class="${e}"><i>${e === "hecho" ? "✓" : i + 1}</i>${n}</li>`).join("")}</ol>`;
  }
  const esSinGoce = s => s.dias_sin_goce > 0;
  const etqSinGoce = s => !esSinGoce(s) ? "" : `<span class="etq-sg">${s.tipo === "sin_goce" ? "Sin goce de sueldo" : `${nDias(s.dias_sin_goce)} sin goce`}</span>`;
  // "3 días" / "3 días sin goce de sueldo" / "2 de vacaciones y 1 sin goce de sueldo"
  const detalleDias = s => !esSinGoce(s) ? nDias(s.dias) : s.tipo === "sin_goce" ? `${nDias(s.dias)} sin goce de sueldo`
    : `${s.dias_vacaciones} de vacaciones y ${s.dias_sin_goce} sin goce de sueldo`;
  function tarjetaSol(s) {
    const cuando = `<b>${diasSol(s)}</b>`;
    const dias = `${s.dias} ${s.dias === 1 ? "día" : "días"}`;
    if (enProceso(s)) {
      const nota = s.estado === "con_jefe" ? `Avisa a ${t(s.jefe)} para que la apruebe` : "La está revisando RH";
      return `<button class="ts proceso" data-ir="mis-vacaciones"><span class="ts-cab">${cuando}<span>${dias}</span>${etqSinGoce(s)}</span>${miniSeguimiento(s)}<span class="ts-nota">${nota}</span></button>`;
    }
    const detalle = s.motivo ? `Motivo: ${t(s.motivo)}` : dias;
    const marca = s.estado === "aprobada" ? "✓ " : "";
    return `<button class="ts fila-ts" data-ir="mis-vacaciones"><span class="ts-cab">${cuando}<span>${detalle}</span>${etqSinGoce(s)}</span><span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${marca}${t(s.estado_nombre)}</span></button>`;
  }

  // ---- Calendario de un mes (componente): lo usan Vacaciones y los permisos por horas (llegar tarde / salir temprano) ----
  // mes: día 1 del mes que se ve; min/max: día 1 del primer y del último mes al que llevan las flechas (data-mes="-1"/"1");
  // celda(d) → { cls: [...], etiqueta, off, attrs }; arriba: lo que va antes del mes (los pasos); leyenda: sus <span>.
  function calendarioMes({ mes, min, max, celda, arriba = "", leyenda = "" }) {
    const y = mes.getFullYear(), m = mes.getMonth();
    const hueco = (new Date(y, m, 1).getDay() + 6) % 7, diasMes = new Date(y, m + 1, 0).getDate();   // la semana inicia en lunes
    let celdas = '<span class="dia vacio"></span>'.repeat(hueco);
    for (let n = 1; n <= diasMes; n++) {
      const d = new Date(y, m, n), c = celda(d);
      celdas += `<button class="${["dia", ...c.cls].join(" ")}" ${c.attrs || ""} ${c.off ? "disabled" : ""} aria-label="${largo(d)}${c.etiqueta ? ", " + c.etiqueta : ""}">${n}${c.etiqueta ? `<small>${c.etiqueta}</small>` : ""}</button>`;
    }
    return `<section class="panel cal" aria-label="Calendario">
        ${arriba}
        <div>
          <div class="cal-cab">
            <h2>${fmt(mes, { month: "long", year: "numeric" })}</h2>
            <div class="cal-flechas">
              <button class="flecha" data-mes="-1" aria-label="Mes anterior" ${mes <= min ? "disabled" : ""}><svg><use href="#i-izq"/></svg></button>
              <button class="flecha" data-mes="1" aria-label="Mes siguiente" ${mes >= max ? "disabled" : ""}><svg><use href="#i-der"/></svg></button>
            </div>
          </div>
          <div class="semana" style="margin-top:14px">${["lun", "mar", "mié", "jue", "vie", "sáb", "dom"].map(x => `<span>${x}</span>`).join("")}</div>
        </div>
        <div class="dias">${celdas}</div>
        <div class="cal-leyenda">${leyenda}</div>
      </section>`;
  }

  function pintarVac() {
    const v = $("#v-vacaciones");
    if (!st.vac && st.vStep === "elegir") { v.innerHTML = `<section class="panel panel-pad" style="grid-column: 1 / -1"><p class="sub">Cargando tu calendario…</p></section>`; return; }
    if (st.vStep === "sin-goce") return pintarSinGoce(v);
    if (st.vStep === "confirmar") return pintarConfirmar(v);
    if (st.vStep === "enviada") return pintarEnviada(v);
    st.vTipo = "vacaciones"; v.onclick = null;   // la pantalla final deja su manejador de clics

    const sel = seleccion();
    const y = st.mes.getFullYear(), m = st.mes.getMonth();
    const pedidos = diasPedidos();
    const celda = d => {
      const t = tipoDia(d), k = clave(d);
      const cls = [t];
      if (mismo(d, HOY)) cls.push("hoy");
      let etiqueta = "";
      if (t === "festivo") etiqueta = FESTIVOS[k];
      else if (t === "bloqueado") etiqueta = BLOQUEADOS[k];
      else if (t === "descanso") etiqueta = "descanso";
      else if (mismo(d, HOY)) etiqueta = "hoy";
      const ped = t === "laboral" && !mismo(d, HOY) ? pedidos[k] : null;
      if (ped) { cls.push("pedido", ped.tipo); etiqueta = ped.tipo === "aprobado" ? "Aprobada" : "En proceso"; }
      else if (porDia() ? st.dias.includes(k) : sel && (mismo(d, sel.ini) || mismo(d, sel.fin))) cls.push("extremo");
      else if (!porDia() && sel && d >= sel.ini && d <= sel.fin) cls.push("rango");
      // por día solo se tocan días que trabaja; por periodo, cualquiera desde mañana (como antes)
      const off = (porDia() ? t !== "laboral" : t === "pasado") || mismo(d, HOY) || !!ped;
      return { cls, etiqueta, off, attrs: `data-dia="${k}"` };
    };

    const disp = disponibles();   // null: sin saldo cargado, no se limita
    const solo = soloSinGoce();
    const elegidos = sel && disp !== null && !solo ? Math.min(sel.n, Math.max(0, disp)) : 0;
    let choque = null;
    if (sel) for (const d of sel.fechas) { choque = pedidos[clave(d)]?.s || null; if (choque) break; }

    let caja, valido = false, sinGoce = false;   // sinGoce: no le alcanzan los días; puede pedirlas sin goce de sueldo
    const turnoDias = t(st.vac.calendario.turno?.dias || "lunes a viernes");
    if (!sel && solo) caja = `<div class="eleccion"><span class="grande">${porDia() ? "Toca cada día que quieras de permiso" : "Selecciona el primer día del permiso"}</span><span class="chico">Estos días no se pagan y no usan tus vacaciones. ${porDia() ? "Pueden ser seguidos o sueltos; para quitar un día, tócalo otra vez." : "Después selecciona el último."} Solo tus días de trabajo (${turnoDias}).</span></div>`;
    else if (!sel) caja = porDia()
      ? `<div class="eleccion"><span class="grande">Toca cada día que quieras de vacaciones</span><span class="chico">Pueden ser días seguidos o sueltos. Para quitar un día, tócalo otra vez. Solo puedes elegir tus días de trabajo (${turnoDias}).</span></div>`
      : `<div class="eleccion"><span class="grande">Selecciona el primer día de vacaciones</span><span class="chico">Después selecciona el último. Solo se descuentan tus días de trabajo (${turnoDias}); los festivos no.</span></div>`;
    else if (sel.bloq.length) caja = `<div class="eleccion error"><span class="grande">${rangoCorto(sel.bloq[0], sel.bloq.at(-1))}: ${t(BLOQUEADOS[clave(sel.bloq[0])]).toLowerCase()}. No se autorizan ${solo ? "permisos" : "vacaciones"}.</span><span class="chico">Selecciona otras fechas.</span></div>`;
    else if (choque) caja = `<div class="eleccion error"><span class="grande">Ya tienes ${choque.tipo === "sin_goce" ? `un permiso sin goce ${choque.estado === "aprobada" ? "aprobado" : "en proceso"}` : `vacaciones ${choque.estado === "aprobada" ? "aprobadas" : "en proceso"}`} el ${diasSol(choque)}.</span><span class="chico">Selecciona otras fechas.</span></div>`;
    else if (sel.n === 0) caja = `<div class="eleccion error"><span class="grande">Las fechas seleccionadas son días de descanso.</span><span class="chico">Selecciona al menos un día laboral.</span></div>`;
    else if (solo) {
      valido = true;
      caja = `<div class="eleccion falta"><span class="chico">Sin goce de sueldo</span><span class="grande">${porDia() || st.fin ? textoDias(sel.fechas, sel.seguidos) : rangoCorto(sel.ini, sel.fin)}: ${nDias(sel.n)}</span><span class="chico">${porDia() ? "Toca otro día para agregarlo, o tócalo otra vez para quitarlo." : st.fin ? `Regreso: ${largo(regreso(sel.fin))}` : "Selecciona otro día para ampliar el periodo."}</span></div>`;
    }
    else if (disp !== null && sel.n > disp) {
      sinGoce = true;
      const pt = partir(sel);
      caja = !pt.con
        ? `<div class="eleccion falta"><span class="grande">${textoDias(sel.fechas, sel.seguidos)}: ${nDias(sel.n)}</span><span class="chico">Ya no tienes días de vacaciones. Puedes solicitarlos sin goce de sueldo.</span></div>`
        : `<div class="eleccion falta"><span class="grande">${nDias(pt.con)} de vacaciones y ${nDias(pt.sg)} sin goce de sueldo</span><span class="chico">Seleccionaste ${sel.n} y tienes ${fmtDias(disp)}. Selecciona menos días o toca Continuar.</span></div>`;
    }
    else {
      valido = true;
      caja = porDia()
        ? `<div class="eleccion"><span class="chico">${sel.n === 1 ? "Día seleccionado" : "Días seleccionados"}</span><span class="grande">${textoDias(sel.fechas, sel.seguidos)}: ${nDias(sel.n)}</span><span class="chico">Toca otro día para agregarlo, o tócalo otra vez para quitarlo.</span></div>`
        : `<div class="eleccion"><span class="chico">${st.fin ? "Fechas seleccionadas" : "1 día seleccionado. Selecciona otro día para ampliar el periodo."}</span><span class="grande">${rangoCorto(sel.ini, sel.fin)}: ${nDias(sel.n)}</span><span class="chico">Regreso: ${largo(regreso(sel.fin))}</span></div>`;
    }

    v.innerHTML = `
      ${calendarioMes({ mes: st.mes, min: MES_MIN, max: MES_MAX, celda, arriba: `${pasos(1, sinGoce || solo ? PASOS_SIN_GOCE : PASOS_VAC)}`, leyenda: `<span><i class="l-sel"></i>Tu selección</span>
          ${Object.values(pedidos).some(p => p.tipo === "proceso") ? '<span><i class="l-proc"></i>En proceso</span>' : ""}
          ${Object.values(pedidos).some(p => p.tipo === "aprobado") ? '<span><i class="l-apr"></i>Aprobada</span>' : ""}
          <span><i class="l-fest"></i>Festivo: no se descuenta</span>
          ${Object.keys(BLOQUEADOS).length ? '<span><i class="l-bloq"></i>No se autorizan vacaciones</span>' : ""}` })}
      <aside class="panel lado vac-lado" aria-label="Tu saldo y tus solicitudes">
        <div>
          <h3>${solo ? "Tus vacaciones" : "Tu saldo"}</h3>
          ${solo ? `${disp === null ? "" : `<div class="saldo-num num"><b>${fmtDias(Math.max(0, disp))}</b><span>disponibles</span></div>`}
          <p class="saldo-nota">Este permiso no usa tus días de vacaciones: ${disp === null ? "tu saldo se queda" : "se quedan"} igual.</p>`
          : disp === null ? `<p class="saldo-nota">Tu saldo no está disponible por ahora. Puedes enviar tu solicitud y tu jefe la revisa.</p>` : `
          <div class="saldo-num num"><b>${fmtDias(Math.max(0, disp) - (valido ? elegidos : 0))}</b><span>${sel && valido ? "quedarían" : "disponibles"}</span></div>
          <p class="saldo-nota">${sel && valido ? `De ${fmtDias(Math.max(0, disp))} días disponibles según` : "Según"} nómina al ${fmt(dia(st.vac.saldo.al), { day: "numeric", month: "long" })}.${!(sel && valido) && st.vac.saldo.en_proceso + st.vac.saldo.aprobadas_sin_reflejar ? ` Ya se descontaron ${fmtDias(st.vac.saldo.en_proceso + st.vac.saldo.aprobadas_sin_reflejar)} días de tus solicitudes recientes.` : ""}</p>`}
        </div>
        ${caja}
        <div class="tus-sol">
          <div class="tus-cab"><h3>Tus solicitudes</h3>${(st.vac.solicitudes || []).length ? `<button class="ver-todas" data-ir="mis-vacaciones">Ver todas (${st.vac.solicitudes.length})</button>` : ""}</div>
          ${(() => {
            const todas = st.vac.solicitudes || [];
            if (!todas.length) return `<p class="saldo-nota">Aún no has solicitado vacaciones. Aquí verás en qué va cada solicitud.</p>`;
            const activas = todas.filter(enProceso);
            return [...activas, ...todas.filter(s => !enProceso(s)).slice(0, 3)].map(tarjetaSol).join("");
          })()}
        </div>
        <div class="empuje">
          ${sinGoce || solo ? `<button class="boton" id="a-sin-goce" ${sinGoce || valido ? "" : "disabled"}>Continuar</button>` : `<button class="boton" id="a-revisar" ${valido ? "" : "disabled"}>Continuar</button>`}
          ${sel ? '<button class="boton claro" id="limpiar"><span>Limpiar<span class="txt-largo"> fechas</span></span></button>' : ""}
        </div>
      </aside>`;

    $$("[data-dia]", v).forEach(b => b.addEventListener("click", () => tocarDia(b.dataset.dia)));
    $$("[data-mes]", v).forEach(b => b.addEventListener("click", () => { st.mes = new Date(y, m + +b.dataset.mes, 1); pintarVac(); }));
    $("#a-revisar", v)?.addEventListener("click", () => { st.vTipo = "vacaciones"; st.vStep = "confirmar"; st.firma = ""; pintarVac(); });
    $("#a-sin-goce", v)?.addEventListener("click", () => { st.vTipo = "sin_goce"; st.vStep = "sin-goce"; st.firma = ""; pintarVac(); });
    $("#limpiar", v)?.addEventListener("click", () => { st.dias = []; st.ini = st.fin = null; pintarVac(); });
  }

  function tocarDia(k) {
    if (porDia()) {
      // cada día se toca por separado: si ya estaba, se quita (cliente, dic. 2026)
      st.dias = st.dias.includes(k) ? st.dias.filter(x => x !== k) : [...st.dias, k].sort();
    } else {
      // por periodo (como antes): el primer toque es el primer día y el segundo, el último
      const d = dia(k);
      if (!st.ini || st.fin) { st.ini = d; st.fin = null; }
      else if (mismo(d, st.ini)) st.ini = null;
      else if (d < st.ini) { st.fin = st.ini; st.ini = d; }
      else st.fin = d;
      st.dias = st.ini ? contar(st.ini, st.fin || st.ini).fechas.map(clave) : [];
    }
    pintarVac();
  }

  // ---- Permiso sin goce de sueldo: cuando no alcanzan los días. Primero se explica qué implica, en grande ----
  function pintarSinGoce(v) {
    const sel = seleccion(), disp = Math.max(0, disponibles() ?? 0), pt = partir(sel);
    v.innerHTML = `
      <section class="panel sin-goce" style="grid-column: 1 / -1">
        ${pasos(2, PASOS_SIN_GOCE)}
        <div class="sg-cuerpo">
          <div class="sg-intro">
            <h2>${pt.con ? "Días sin goce de sueldo" : "Permiso sin goce de sueldo"}</h2>
            <p class="sg-lead">${soloSinGoce() ? "Estos días no se pagan y no usan tus días de vacaciones."
              : pt.con
              ? `Tienes ${fmtDias(disp)} días de vacaciones y seleccionaste ${sel.n}. Primero se usan tus ${nDias(pt.con)} de vacaciones; ${pt.sg === 1 ? "el otro va" : `los otros ${pt.sg} van`} sin goce de sueldo.`
              : "Ya no tienes días de vacaciones. Estas fechas serían un permiso sin goce de sueldo."}</p>
            <div class="sg-partes">
              ${pt.con ? `<div class="eleccion"><span class="chico">Vacaciones (se pagan)</span><span class="grande">${textoDias(pt.vacDias)}: ${nDias(pt.con)}</span></div>` : ""}
              <div class="eleccion falta"><span class="chico">Sin goce de sueldo (no se pagan)</span><span class="grande">${textoDias(pt.sgDias)}: ${nDias(pt.sg)}</span></div>
            </div>
            <p class="sg-regreso">Regresas a laborar ${yJunta(tramos(sel.fechas).map((g, _, a) => `el <b>${largo(g.regreso)}</b>${a.length > 1 ? ` (después del ${textoDias(g.dias)})` : ""}`))}.</p>
          </div>
          <div class="sg-implica">
            <h3>Qué significa</h3>
            <ul class="sg-lista">
              <li>${ico("i-sol")}<span>${pt.con ? `<b>Tus ${nDias(pt.con)} de vacaciones sí se pagan,</b> como siempre.` : "<b>No usa tus días de vacaciones.</b> Tu saldo se queda igual."}</span></li>
              <li>${ico("i-palomita")}<span><b>Lo tiene que aprobar tu jefe.</b> Si no lo aprueba, ${pt.sg === 1 ? "ese día se tiene" : "esos días se tienen"} que trabajar.</span></li>
              <li>${ico("i-chat")}<span><b>¿Dudas sobre tu pago?</b> Pregunta en RH antes de enviarlo.</span></li>
            </ul>
          </div>
        </div>
        <div class="sg-acciones">
          <button class="boton claro" id="sg-cambiar">${ico("i-izq")}Cambiar fechas</button>
          <button class="boton" id="sg-seguir">Continuar</button>
        </div>
      </section>`;
    $("#sg-cambiar", v).addEventListener("click", () => { st.vTipo = "vacaciones"; st.vStep = "elegir"; pintarVac(); });
    $("#sg-seguir", v).addEventListener("click", () => { st.vStep = "confirmar"; pintarVac(); });
  }

  function pintarConfirmar(v) {
    const sel = seleccion(), sg = st.vTipo === "sin_goce", pt = partir(sel);
    // días que no van seguidos: que quede claro que son periodos separados y que en medio se trabaja (usuario, dic. 2026)
    const tr = sel.seguidos ? [] : tramos(sel.fechas), periodos = tr.length > 1;
    v.innerHTML = `
      <section class="panel revisar" style="grid-column: 1 / -1">
        ${pasos(sg ? 3 : 2, pasosTipo())}
        <div class="revisar-cuerpo">
          <div class="resumen">
            <h2>${soloSinGoce() ? "Revisa tu permiso" : "Revisa tu solicitud"}</h2>
            ${periodos ? `<p class="sg-lead">Pediste <b>${tr.length} periodos separados</b>. Entre uno y otro vienes a trabajar.</p>` : ""}
            <div class="renglones">
              ${sel.n === 1 ? `<div class="renglon"><span>Día</span><b>${largo(sel.ini)}</b></div>`
                : sel.seguidos ? `<div class="renglon"><span>Primer día</span><b>${largo(sel.ini)}</b></div>
              <div class="renglon"><span>Último día</span><b>${largo(sel.fin)}</b></div>`
                : ""}
              ${periodos ? tr.map((g, i) => `<div class="renglon"><span>Periodo ${i + 1}</span><b>${textoDias(g.dias)} (${nDias(g.dias.length)})<small>Regresas el ${largo(g.regreso)}</small></b></div>`).join("")
                : `<div class="renglon"><span>Regresas</span><b>${largo(regreso(sel.fin))}</b></div>`}
              ${sg ? `${pt.con ? `<div class="renglon"><span>Vacaciones</span><b class="num">${nDias(pt.con)} (${textoDias(pt.vacDias)})</b></div>` : ""}
              <div class="renglon"><span>Sin goce de sueldo</span><b class="num">${nDias(pt.sg)} (${textoDias(pt.sgDias)})</b></div>`
              : `<div class="renglon"><span>${periodos ? "Días en total" : "Días"}</span><b class="num">${sel.n}</b></div>`}
              ${disponibles() === null ? "" : soloSinGoce() ? `<div class="renglon"><span>Tus vacaciones</span><b class="num">${fmtDias(Math.max(0, disponibles()))} días, no cambian</b></div>`
                : `<div class="renglon"><span>Te quedan</span><b class="num">${fmtDias(Math.max(0, disponibles()) - pt.con)} días</b></div>`}
              <div class="renglon"><span>${soloSinGoce() ? "Lo aprueba" : "La aprueba"}</span><b>${st.vac?.jefe ? `${t(st.vac.jefe)}, tu jefe` : "RH"}</b></div>
            </div>
            <button class="boton claro" id="corregir" style="max-width:320px"><svg><use href="#i-izq"/></svg>Cambiar fechas</button>
          </div>
          <div class="firma">
            <p class="campo-titulo">Para ${soloSinGoce() ? "enviarlo" : "enviarla"}, firma con tu número de seguro social</p>
            <div class="casillas nss num">${casillas(st.firma, 11, true)}</div>
            <div class="teclado" id="teclado-firma"></div>
          </div>
        </div>
      </section>`;
    const ok = teclado($("#teclado-firma", v), {
      mini: true, okTxt: "Enviar",
      onDigito: d => { if (st.firma.length < 11) { st.firma += d; pintarConfirmar(v); } },
      onBorrar: () => { st.firma = st.firma.slice(0, -1); pintarConfirmar(v); },
      onOk: async () => {
        if (st.ocupado || st.firma.length < 11) return;
        st.ocupado = true; ok.disabled = true; ok.textContent = "Enviando…";
        try {
          const r = await api("vacaciones", { metodo: "POST", datos: { fechas: st.dias, nss: st.firma, ...(soloSinGoce() ? { tipo: "sin_goce" } : st.vTipo === "sin_goce" ? { sin_goce: true } : {}) } });
          st.cancelarSol = null;
          st.enviada = { id: r.id, ini: sel.ini, fin: sel.fin, dias: r.dias, folio: r.folio, jefe: r.jefe, regreso: r.regreso, tipo: r.tipo,
            con: r.dias_vacaciones, sg: r.dias_sin_goce, fechas: r.fechas || sel.fechas.map(clave), seguidos: r.seguidos ?? sel.seguidos };
          st.vStep = "enviada"; st.dias = []; st.ini = st.fin = null; st.firma = ""; st.vac = null;
          pintarVac(); cargarVac();
        } catch (e) {
          if (e.status === 423 || e.status === 401) { st.logged = false; return salir(e.message); }
          st.firma = "";
          if (!/seguro social/i.test(e.message)) st.vStep = "elegir";   // problema con las fechas: regresa al calendario
          pintarVac(); aviso(e.message);
        } finally { st.ocupado = false; }
      },
    });
    ok.disabled = st.firma.length < 11 || st.ocupado;
    $("#corregir", v).addEventListener("click", () => { st.vStep = "elegir"; pintarVac(); });
  }

  // ---- Solicitud creada (vacaciones o permiso sin goce): lo que tiene que hacer va en grande; el folio, chico en la esquina.
  // Que quede claro que crearla no es que ya esté aprobada: reloj ámbar (pendiente), no palomita verde. ----
  // cancelar una solicitud propia que todavía nadie aprueba (pantalla final y Mis solicitudes)
  async function cancelarVac(id) {
    if (st.ocupado) return false;
    st.ocupado = true;
    try {
      await api(`vacaciones/${id}/cancelar`, { metodo: "POST" });
      st.cancelarSol = null; st.vac = null; cargarVac();
      return true;
    } catch (e) {
      if (e.status === 401) { st.logged = false; salir(e.message); return false; }
      st.cancelarSol = null; aviso(e.message); return false;
    } finally { st.ocupado = false; }
  }
  // confirmación en el mismo lugar (sin ventanas encima)
  const confirmarCancelar = (que, sg) => `<div class="cancelar-caja">
      <span class="grande">¿Seguro que quieres cancelar ${que}?</span>
      <span class="chico">Tu supervisor ya no ${sg ? "lo" : "la"} verá y esos días quedan libres.</span>
      <div class="cancelar-botones"><button class="boton rojo" data-cancelar="si">${ico("i-x")}Sí, cancelar</button><button class="boton claro" data-cancelar="no">No, dejar${sg ? "lo" : "la"}</button></div>
    </div>`;

  function pintarEnviada(v) {
    const e = st.enviada, sg = e.tipo === "sin_goce";
    if (e.cancelada) {
      v.innerHTML = `
        <section class="panel listo creada anim" style="grid-column: 1 / -1">
          <span class="folio-esquina">Folio <b class="num">${t(e.folio)}</b></span>
          <span class="creada-ic gris">${ico("i-x")}</span>
          <h2>${sg ? "Cancelaste tu permiso" : "Cancelaste tu solicitud"}</h2>
          <p class="creada-dato">Esos días quedan libres. Si quieres, puedes solicitar otras fechas.</p>
          <div class="acciones">
            <button class="boton" id="fin-inicio"><svg><use href="#i-casa"/></svg>Volver al inicio</button>
            <button class="boton claro" id="fin-otra"><svg><use href="#i-sol"/></svg>Solicitar otras fechas</button>
          </div>
        </section>`;
      $("#fin-inicio", v).addEventListener("click", () => { st.vStep = "elegir"; location.hash = "#inicio"; });
      $("#fin-otra", v).addEventListener("click", () => { st.vStep = "elegir"; st.enviada = null; pintarVac(); });
      return;
    }
    const que = e.tipo === "mixta" ? `Vacaciones: ${textoDias(e.fechas.slice(0, e.con))}, ${nDias(e.con)}. Sin goce de sueldo: ${textoDias(e.fechas.slice(e.con))}, ${nDias(e.sg)}.`
      : `${sg ? "Permiso sin goce de sueldo" : "Vacaciones"}${periodosTxt(e.fechas, e.seguidos)}, ${nDias(e.dias)}.`;
    v.innerHTML = `
      <section class="panel listo creada anim" style="grid-column: 1 / -1">
        <span class="folio-esquina">Folio <b class="num">${t(e.folio)}</b></span>
        <span class="creada-ic">${ico("i-reloj")}</span>
        <h2>${sg ? "Tu permiso está creado" : "Tu solicitud está creada"}</h2>
        <div class="creada-aviso">
          <b class="ca-titulo">Pero todavía no está ${sg ? "aprobado" : "aprobada"}</b>
          <p class="creada-paso">${e.jefe
            ? `Ve con tu supervisor, <b>${t(e.jefe)}</b>, y pídele que ${sg ? "lo" : "la"} apruebe en el kiosco.`
            : `RH ${sg ? "lo" : "la"} tiene que revisar y aprobar.`}</p>
          <p class="ca-nota">Mientras no ${sg ? "lo" : "la"} apruebe${e.jefe ? "" : "n"}, esos días tienes que venir a trabajar.</p>
        </div>
        <p class="creada-dato">${que}${e.fechas?.length ? ` Regresarías ${regresosTxt(e.fechas)}.` : e.regreso ? ` Regresarías el ${largo(dia(e.regreso))}.` : ""}</p>
        ${st.cancelarSol === e.id ? confirmarCancelar(sg ? "este permiso" : "esta solicitud", sg) : `
        <div class="acciones">
          <button class="boton" id="fin-inicio"><svg><use href="#i-casa"/></svg>Volver al inicio</button>
          <button class="boton claro" id="fin-mias"><svg><use href="#i-lista"/></svg>Ver mis solicitudes</button>
        </div>
        <button class="enlace-cancelar" id="fin-cancelar">${ico("i-x")}Cancelar ${sg ? "este permiso" : "esta solicitud"}</button>`}
      </section>`;
    v.onclick = async ev => {
      if (ev.target.closest("#fin-inicio")) { st.vStep = "elegir"; location.hash = "#inicio"; }
      else if (ev.target.closest("#fin-mias")) { st.vStep = "elegir"; location.hash = "#mis-vacaciones"; }
      else if (ev.target.closest("#fin-cancelar")) { st.cancelarSol = e.id; pintarEnviada(v); }
      else if (ev.target.closest('[data-cancelar="no"]')) { st.cancelarSol = null; pintarEnviada(v); }
      else if (ev.target.closest('[data-cancelar="si"]')) { if (await cancelarVac(e.id)) e.cancelada = true; pintarEnviada(v); }
    };
  }

  // =========================================================
  // Prenómina, cartas, te ayudamos, carteles, datos, menú, votar, solicitudes
  // y accesos directos. Todos los datos son de ejemplo.
  // =========================================================
  const dinero = n => n.toLocaleString("es-MX", { style: "currency", currency: "MXN" });
  const suma = a => a.reduce((t, x) => t + x[1], 0);
  const ico = id => `<svg aria-hidden="true"><use href="#${id}"/></svg>`;
  const cerca = (e, sel) => e.target.closest(sel);
  const palomita = `<svg class="palomita" viewBox="0 0 150 150" aria-hidden="true"><circle cx="75" cy="75" r="72"/><path d="M45 78l20 20 42-44"/></svg>`;

  // ---- Prenómina (ruta #recibos; cliente, dic. 2026): la asistencia de la semana, leída en el servidor del PDF
  // que deja nómina en su carpeta. Solo llegan los días de quien entró (/kiosko/api/prenomina). Nada se imprime.
  st.pre = null;
  function cargarPrenomina(semana = null) {
    st.pre = { cargando: true, semanas: st.pre?.semanas || [] };
    pRecibos($("#v-gen"));
    api("prenomina" + (semana ? `?semana=${semana}` : "")).then(d => { st.pre = d; })
      .catch(e => { if (e.status === 401) { st.logged = false; return salir(e.message); } st.pre = { error: e.message, semanas: [] }; })
      .finally(() => { if (location.hash === "#recibos") pRecibos($("#v-gen")); });
  }
  const horas = n => n ? fmtDias(n) : "";
  const cortoDia = ymd => fmt(dia(ymd), { day: "numeric", month: "short" }).replace(".", "");
  const rangoSemana = s => `${cortoDia(s.inicio)} – ${cortoDia(s.fin)}`;
  const diaMes = ymd => fmt(dia(ymd), { day: "numeric", month: "long" });

  function pRecibos(v) {
    const p = st.pre;
    const reportar = `<button class="boton claro chico" data-ir="problema">${ico("i-chat")}¿Algo no está bien? Repórtalo</button>`;
    let cuerpo;
    if (!p || p.cargando) cuerpo = `<p class="pre-vacio">Cargando tu prenómina…</p>`;
    else if (p.error) cuerpo = `<p class="pre-vacio">${t(p.error)}</p>`;
    else if (!p.semana) cuerpo = `<div class="pre-vacio"><b>Todavía no hay prenómina</b><span>Cuando nómina la publique, aquí verás tu asistencia de la semana.</span></div>`;
    else if (!p.encontrado) cuerpo = `<div class="pre-vacio"><b>No apareces en la prenómina de esta semana</b><span>Si crees que es un error, avísale a RH.</span>${reportar}</div>`;
    else {
      const inc = d => d.incidencia ? `<span class="pre-inc">${t(p.incidencias?.[d.incidencia] || d.incidencia)}</span>` : d.descanso ? `<span class="pre-desc">Descanso</span>` : "";
      const fila = d => `<tr class="${d.descanso ? "descanso" : ""}">
          <th scope="row">${fmt(dia(d.fecha), { weekday: "long" })} <span>${dia(d.fecha).getDate()}</span></th>
          <td class="num">${t(d.entrada || "")}</td><td class="num">${t(d.salida || "")}</td><td>${inc(d)}</td>
          <td class="num">${horas(d.ordinarias)}</td><td class="num">${horas(d.extra)}</td><td class="num">${horas(d.extra_pago)}</td>
          <td class="num">${horas(d.dobles)}</td><td class="num">${horas(d.triples)}</td></tr>`;
      const tot = p.totales;
      cuerpo = `<table class="pre-tabla">
          <thead><tr><th scope="col">Día</th><th scope="col">Entrada</th><th scope="col">Salida</th><th scope="col">Incidencia</th><th scope="col">Horas</th><th scope="col">Extra</th><th scope="col">Extra a pagar</th><th scope="col">Dobles</th><th scope="col">Triples</th></tr></thead>
          <tbody>${p.dias.map(fila).join("")}</tbody>
          <tfoot><tr><th scope="row">Total</th><td></td><td></td><td></td><td class="num">${horas(tot.ordinarias) || "0"}</td><td class="num">${horas(tot.extra)}</td><td class="num">${horas(tot.extra_pago)}</td><td class="num">${horas(tot.dobles)}</td><td class="num">${horas(tot.triples)}</td></tr></tfoot>
        </table>
        <div class="pre-pie"><span>Las horas son las que registró nómina para esta semana.</span>${reportar}</div>`;
    }
    const semanas = p?.semanas || [];
    v.innerHTML = `<section class="panel panel-pad prenomina">
        <div class="pre-cab"><h2 class="sub">${p?.semana ? `Semana del ${diaMes(p.semana.inicio)} al ${diaMes(p.semana.fin)}` : "Tu asistencia de la semana"}</h2>
          ${semanas.length > 1 ? `<div class="chips">${semanas.map(s => `<button class="chip ${p?.semana?.inicio === s.inicio ? "on" : ""}" data-semana="${s.inicio}">${rangoSemana(s)}</button>`).join("")}</div>` : ""}</div>
        ${cuerpo}
      </section>`;
    v.onclick = e => {
      const b = cerca(e, "[data-semana]");
      if (b && b.dataset.semana !== p?.semana?.inicio) cargarPrenomina(b.dataset.semana);
    };
  }


  // ---- Cartas y constancias: el empleado elige el trámite, no el tipo de constancia ----
  // Mucha gente no sabe qué es una "constancia con salario": dice "quiero una carta para la VISA".
  // Por eso se muestran los trámites y cada uno sale como una de las tres constancias del cliente.
  // TODO: generar el PDF al momento con la plantilla de cada constancia (falta que el cliente la mande).
  // Cartas: el empleado elige el trámite ("Carta para la VISA"); en el servidor cada trámite cae en una de las
  // tres constancias del cliente (App\Support\Cartas, mismas claves). Todas las imprime RH por tandas
  // en su oficina: aquí solo se pide y se recibe un folio.
  // logo: el de la institución, en public/assets/logos/<logo>.png (usuario, dic. 2026). Si el archivo no está, se ve el ícono.
  // La carta para alta se quitó (cliente, dic. 2026).
  // dir: a quién va dirigida; escribe: el empleado pone el nombre (usuario, dic. 2026). Sin ninguno: "A quien corresponda".
  const CARTAS = [
    { id: "fonacot", pre: "Carta para", n: "Fonacot", ic: "i-moneda", logo: "fonacot", dir: "Instituto Fonacot" },
    { id: "infonavit", pre: "Carta para", n: "Infonavit", ic: "i-casa", logo: "infonavit", dir: "Infonavit" },
    { id: "guarderia", pre: "Carta para", n: "Guardería", ic: "i-libro", escribe: "la guardería" },
    { id: "imss", pre: "Carta para", n: "IMSS", ic: "i-salud", logo: "imss", dir: "Instituto Mexicano del Seguro Social" },
    { id: "escuela", pre: "Carta para", n: "Escuela", ic: "i-birrete", escribe: "la escuela" },
    { id: "viaje", pre: "Carta para", n: "Permiso de viaje", ic: "i-maleta" },
    { id: "vac-guarderia", pre: "Carta para", n: "Vacaciones de guardería", ic: "i-sol", escribe: "la guardería" },
    { id: "visa", pre: "Carta para", n: "VISA", ic: "i-gafete", dir: "Consulado General de los Estados Unidos de América en Ciudad Juárez" },
    { id: "salario", pre: "Carta", n: "Con salario", ic: "i-dinero" },
  ];
  const nombreCarta = c => `${c.pre} ${c.pre === "Carta" ? c.n.toLowerCase() : c.n}`;
  st.misCartas = null; st.cartaSel = null; st.cartaEnviada = null;
  function cargarCartas(v) {
    api("cartas").then(d => { st.misCartas = d.cartas || []; if (location.hash === "#cartas" && !st.cartaSel && !st.cartaEnviada) pCartas(v); })
      .catch(e => { if (e.status !== 401) aviso(e.message); });
  }
  function pCartas(v) {
    if (!st.misCartas) { st.misCartas = []; cargarCartas(v); }
    const sel = st.cartaSel ? CARTAS.find(x => x.id === st.cartaSel) : null;
    const env = st.cartaEnviada;
    const pendiente = id => st.misCartas.find(x => x.tramite === id && x.estado === "por_imprimir");
    if (env) v.innerHTML = `<section class="panel listo carta-conf anim">${palomita}
        <h2>Solicitud enviada</h2>
        <div class="folio">Folio<b class="num">${t(env.folio)}</b></div>
        <p>${t(env.carta)}${/^a quien/i.test(env.dirigida) ? "" : `, dirigida a <b>${t(env.dirigida)}</b>`}. RH la imprime y la recoges en su oficina.</p>
        <div class="acciones"><button class="boton claro" id="otro-doc">${ico("i-izq")}Otra carta</button><button class="boton" id="doc-inicio">${ico("i-casa")}Ir al inicio</button></div></section>`;
    else if (sel) v.innerHTML = `<section class="panel listo carta-conf">
        <span class="ic grande-ic">${ico(sel.ic)}</span>
        <h2>¿Solicitar tu ${nombreCarta(sel).replace(/^Carta/, "carta")}?</h2>
        ${sel.escribe ? `<div class="carta-dirigida"><label for="carta-dir">¿Cómo se llama ${sel.escribe}?</label>
          <input class="ev-nombre" id="carta-dir" data-teclado maxlength="120" autocomplete="off" placeholder="Escribe el nombre completo" value="${st.cartaDir ? t(st.cartaDir) : ""}">
          <small>La carta irá dirigida a ese nombre. Si lo dejas vacío, dirá "A quien corresponda".</small></div>`
          : `<p>${sel.dir ? `Dirigida a: <b>${t(sel.dir)}</b>` : `Dirá "A quien corresponda"`}</p>`}
        <p>RH la imprime y la recoges en su oficina.</p>
        <div class="acciones"><button class="boton claro" id="otro-doc">Cancelar</button><button class="boton" id="pedir-carta">${ico("i-doc")}Solicitar</button></div></section>`;
    else {
      const recientes = st.misCartas.slice(0, 2);
      v.innerHTML = `<section class="panel cartas">
        <div class="cartas-cab">
          <h2>¿Para qué trámite necesitas tu carta?</h2>
          <p>RH imprime tu carta y la recoges en su oficina.</p>
        </div>
        <div class="tramites">${CARTAS.map(x => `
          <button class="tramite" data-carta="${x.id}">${pendiente(x.id) ? '<span class="insignia">En RH</span>' : ""}<span class="canal-ic${x.logo ? " con-logo" : ""}">${x.logo ? `<img src="assets/logos/${x.logo}.png" alt="" onerror="this.remove()">` : ""}${ico(x.ic)}</span><span class="tramite-txt"><small>${x.pre}</small><b>${x.n}</b></span></button>`).join("")}</div>
        <div class="cartas-pie">
          <div class="mis-cartas">${recientes.map(c => `<span class="mi-carta ${c.estado === "impresa" ? "lista" : ""}"><b>${t(c.carta)}</b>${t(c.estado_nombre)}</span>`).join("")}</div>
          <button class="boton claro chico" data-ir="problema" data-cat="datos">${ico("i-chat")}Reportar un dato incorrecto</button>
        </div>
      </section>`;
    }
    v.oninput = e => { if (e.target.id === "carta-dir") st.cartaDir = e.target.value; };
    v.onclick = async e => {
      const b = cerca(e, "[data-carta]");
      if (b) {
        const p = pendiente(b.dataset.carta);
        if (p) return aviso(`Ya pediste esta carta (folio ${p.folio}). RH la imprime y la recoges en su oficina.`);
        st.cartaSel = b.dataset.carta; st.cartaDir = ""; return pCartas(v);
      }
      const pedir = cerca(e, "#pedir-carta");
      if (pedir) {
        pedir.disabled = true;
        try {
          const r = await api("cartas", { metodo: "POST", datos: { tramite: st.cartaSel, dirigida: st.cartaDir?.trim() || null } });
          st.misCartas.unshift(r); st.cartaSel = null; st.cartaEnviada = r;
        } catch (err) { if (err.status !== 401) aviso(err.message); pedir.disabled = false; return; }
        return pCartas(v);
      }
      if (cerca(e, "#otro-doc")) { st.cartaSel = null; st.cartaEnviada = null; return pCartas(v); }
      if (cerca(e, "#doc-inicio")) { st.cartaSel = null; st.cartaEnviada = null; location.hash = "#inicio"; }
    };
  }

  // ---- Te escuchamos: reportes a RH (árbol de decisiones, sin IA) ----
  // Datos personales (cliente, dic. 2026): solo domicilio, teléfono y número de hijos; los valida RH (/kiosko/api/datos)
  const DATO_DE = { "Cambio de domicilio": "domicilio", "Cambio de teléfono": "telefono", "Número de hijos": "hijos" };
  // Gafete y acceso (cliente, dic. 2026): llega a RH, que hace la solicitud de pago, y a caseta (/kiosko/api/gafetes)
  const GAFETE_DE = { "Perdí mi gafete": "gafete", "Perdí mi tarjeta de acceso": "acceso", "Perdí los dos": "ambos" };
  const GAFETE_TXT = {
    gafete: ["tu gafete", "sin gafete"],
    acceso: ["tu tarjeta de acceso", "sin tarjeta de acceso"],
    ambos: ["tu gafete y tu tarjeta de acceso", "sin gafete ni tarjeta de acceso"],
  };
  const avisoGafete = (que, enviado) => `<div class="eleccion falta"><span class="grande">RH hará la solicitud de pago para reponer ${GAFETE_TXT[que][0]}.</span>
    <span class="chico">${enviado ? "En caseta ya saben" : "También le avisamos a caseta"} que vienes ${GAFETE_TXT[que][1]}. Cuando esté listo, te avisamos aquí en el kiosco.</span></div>`;
  // los cinco temas que pidió el cliente (diciembre 2026); no hay "Otro asunto"
  const TEMAS = [
    { id: "pago", n: "Pago", ic: "i-dinero", subs: ["Pago incompleto", "Dudas sobre un descuento", "Falta de pago de tiempo extra"] },   // cliente, dic. 2026
    { id: "datos", n: "Datos personales", ic: "i-gafete", subs: Object.keys(DATO_DE) },
    { id: "transporte", n: "Transporte", ic: "i-camion", subs: ["El camión pasó tarde", "El camión no pasó", "Cambio de ruta o de parada", "Problema con la unidad o el chofer"] },   // cliente, dic. 2026
    { id: "comedor", n: "Comedor", ic: "i-plato", subs: ["Calidad de la comida", "No alcanzó la comida", "Duda sobre el descuento del comedor"] },
    { id: "checadas", n: "Checadas", ic: "i-reloj", subs: ["Falta un registro de checada", "Registro con hora incorrecta", "Falta registrada por error"] },
    { id: "gafete", n: "Gafete y acceso", ic: "i-credencial", subs: Object.keys(GAFETE_DE) },   // cliente, dic. 2026
    { id: "quejas", n: "Quejas y sugerencias", ic: "i-megafono", subs: ["Queja", "Sugerencia"] },   // cliente, dic. 2026
  ];
  const PASOS_P = ["Tema", "Motivo", "Confirmar"];
  // "¿Cuándo ocurrió?" en Pago y Checadas (cliente, dic. 2026: más fácil que semana o quincena)
  const CUANDO = ["Pago actual", "Pago pasado"];
  const CON_FECHA = ["pago", "checadas"];
  // dónde puede escribir qué pasó: por tema o por motivo. obligatorio: no se envía sin texto
  const COMENTARIO = {
    quejas: { ph: "Escribe aquí tu queja o sugerencia", obligatorio: true },
    "Pago incompleto": { ph: "Si quieres, cuéntanos qué te faltó", obligatorio: false },
  };
  const comentarioDe = p => COMENTARIO[p.sub] || COMENTARIO[p.cat] || null;
  const opcionesCuando = p => CON_FECHA.includes(p.cat) ? CUANDO : null;
  // Transporte (cliente, dic. 2026): si el camión pasó tarde o no pasó, tiene que decir su ruta.
  // EJEMPLOS: el cliente va a mandar la lista de rutas actuales; se reemplaza aquí y en App\Support\Reportes (el servidor las valida).
  const RUTAS_CAMION = ["Ruta 1 · Norte", "Ruta 2 · Sur", "Ruta 3 · Oriente", "Ruta 4 · Poniente", "Ruta 5 · Centro", "Ruta 6 · Periférico"];
  const PIDE_RUTA = ["El camión pasó tarde", "El camión no pasó"];
  const pideRuta = p => p.cat === "transporte" && PIDE_RUTA.includes(p.sub);
  const faltaRep = p => { const com = comentarioDe(p); return (opcionesCuando(p) && !p.cuando) || (pideRuta(p) && !p.ruta) || (com?.obligatorio && !p.coment.trim()); };
  function nuevoProb(paso = 1, cat = null) { return { paso, cat, sub: null, cuando: null, ruta: null, coment: "", valor: "", folio: null, hecho: null, gafete: null }; }
  // sus reportes de gafete (del servidor)
  st.gafetes = null;
  function cargarGafetes() {
    api("gafetes").then(d => { st.gafetes = d.reportes; if (location.hash === "#problema") pProblema($("#v-gen")); })
      .catch(e => { if (e.status !== 401) aviso(e.message); });
  }
  // qué se ve en "Mis reportes" en cada paso: RH, pago, caseta lo prepara, listo, entregado
  function filaGafete(r) {
    const motivo = Object.keys(GAFETE_DE).find(k => GAFETE_DE[k] === r.que) || t(r.que_nombre);
    const [cls, nota] = {
      pendiente: ["espera", "RH hará la solicitud de pago."],
      pago_solicitado: ["espera", "RH ya hizo la solicitud de pago."],
      pagado: ["espera", "Ya está pagado. Te avisamos aquí cuando esté listo en caseta."],
      listo: ["ok", `Ya está listo. ${(LISTO_DE[r.que] || LISTO_DE.gafete)[1]}`],
      entregado: ["ok", r.entregado ? `Lo recogiste en caseta el ${diaLargo(r.entregado)}.` : "Lo recogiste en caseta."],
    }[r.estado] || ["espera", ""];
    return `<div class="ticket dato-sol${r.estado === "listo" ? " gafete-listo" : ""}"><div class="fila"><span class="txt"><b>${motivo}</b><span>${t(r.folio)}. ${nota}</span></span><span class="estado ${cls}">${t(r.estado_nombre)}</span></div></div>`;
  }
  // sus cambios de datos personales (del servidor) y lo que tiene hoy en la plantilla
  st.datosP = null;
  let cargandoDatosP = false;
  function cargarDatosP() {
    if (cargandoDatosP) return;
    cargandoDatosP = true;
    api("datos").then(d => { st.datosP = d; if (location.hash === "#problema") pProblema($("#v-gen")); })
      .catch(e => { if (e.status !== 401) aviso(e.message); }).finally(() => { cargandoDatosP = false; });
  }
  const docTxt = s => s.documento === "acta de nacimiento" ? "tu acta de nacimiento" : `tu ${s.documento}`;
  // qué se ve en "Mis reportes": lo pide, lo lleva, se valida
  function filaDato(s) {
    const valor = s.dato === "hijos" ? `${s.valor_nuevo} ${+s.valor_nuevo === 1 ? "hijo" : "hijos"}` : t(s.valor_nuevo);
    const [cls, est] = s.estado === "validada" ? ["ok", "Validado"] : s.estado === "rechazada" ? ["no", "No se actualizó"]
      : s.vencida ? ["no", "Falta documento"] : ["espera", "En RH"];
    const nota = s.estado === "rechazada" ? `Motivo: ${t(s.motivo || "")}`
      : s.estado === "validada" ? "RH ya lo validó."
      : s.vencida ? `No has llevado los documentos a RH. Lleva ${docTxt(s)}; si no, no se puede actualizar.`
      : s.documento ? `Lleva ${docTxt(s)} a RH a más tardar el ${diaLargo(s.limite)}.` : "RH lo está revisando.";
    return `<div class="ticket dato-sol${s.vencida ? " vencida" : ""}"><div class="fila"><span class="txt"><b>${t(s.dato_nombre)}: ${valor}</b><span>${t(s.folio)}. ${nota}</span></span><span class="estado ${cls}">${est}</span></div></div>`;
  }
  // formulario de cada dato: domicilio con texto, teléfono con teclado numérico, hijos con − y +
  function formDato(p) {
    const dato = DATO_DE[p.sub], d = st.datosP;
    if (!d) return `<p class="sub">Cargando…</p>`;
    const actual = dato === "hijos" ? null : d.actuales?.[dato];
    const campo = dato === "domicilio"
      ? `<textarea class="ev-coment" id="dato-valor" data-teclado rows="2" maxlength="300" placeholder="Calle, número, colonia y código postal">${t(p.valor)}</textarea>`
      : dato === "telefono"
        ? `<div class="dato-tel"><div class="tel-izq"><div class="tel-num num ${p.valor ? "" : "vacio"}">${p.valor ? p.valor.replace(/^(\d{0,2})(\d{0,4})(\d{0,4})$/, "$1 $2 $3").trim() : "10 dígitos"}</div>${avisoDato(dato, d)}</div><div class="teclado" id="teclado-tel"></div></div>`
        : `<div class="dato-hijos"><button class="boton claro" data-hijos="-1" aria-label="Menos" ${+p.valor <= 0 ? "disabled" : ""}>${ico("i-menos")}</button><b class="num">${p.valor === "" ? 0 : p.valor}</b><button class="boton claro" data-hijos="1" aria-label="Más" ${+p.valor >= 20 ? "disabled" : ""}>${ico("i-signo-mas")}</button></div>`;
    return `<h2 class="sub">${p.sub}</h2>
      ${actual ? `<div class="renglones"><div class="renglon"><span>Registrado hoy</span><b>${t(actual)}</b></div></div>` : ""}
      <h3>${{ domicilio: "Tu domicilio nuevo", telefono: "Tu teléfono nuevo", hijos: "¿Cuántos hijos tienes?" }[dato]}</h3>
      ${campo}
      ${dato === "telefono" ? "" : avisoDato(dato, d)}
      <div class="acciones-fila">
        <button class="boton claro" data-paso="2">${ico("i-izq")}Atrás</button>
        <button class="boton" id="enviar-dato" ${datoValido(p) && !st.ocupado ? "" : "disabled"}>Enviar a RH</button>
      </div>`;
  }
  // el aviso antes de enviar: qué documento lleva y hasta cuándo (teléfono no lleva, pero RH lo revisa)
  function avisoDato(dato, d) {
    const doc = { domicilio: "comprobante de domicilio", hijos: "acta de nacimiento" }[dato];
    return `<div class="eleccion falta"><span class="grande">${doc ? `Lleva tu ${doc} a RH a más tardar el ${diaLargo(d.limite_si_pide_hoy)}.` : "RH revisará el cambio antes de actualizarlo."}</span>
      <span class="chico">${doc ? "Si no lo llevas, no se puede actualizar tu información." : "Tu información no cambia hasta que RH lo valide."}</span></div>`;
  }
  function datoValido(p) {
    const dato = DATO_DE[p.sub], v = String(p.valor ?? "").trim();
    return dato === "telefono" ? /^\d{10}$/.test(v) : dato === "domicilio" ? v.length >= 10 : v !== "" && +v >= 0;
  }
  st.prob = nuevoProb();
  // sus reportes de Pago, Transporte, Comedor, Checadas y Quejas, con lo que RH le contestó (del servidor)
  st.tickets = [];
  function cargarTickets() {
    api("reportes").then(d => {
      st.tickets = d.reportes;
      if (st.yo) { st.yo.reportes_abiertos = d.reportes.filter(r => r.estado !== "cerrado").length; st.yo.reportes_sin_leer = d.reportes.filter(r => r.sin_leer).length; }
      if (location.hash === "#problema") pProblema($("#v-gen"));
    }).catch(e => { if (e.status !== 401) aviso(e.message); });
  }
  async function enviarReporte(v) {
    const p = st.prob;
    if (st.ocupado || faltaRep(p)) return;
    st.ocupado = true; pProblema(v);
    try {
      const r = await api("reportes", { metodo: "POST", datos: { tema: p.cat, motivo: p.sub, cuando: p.cuando, ruta: p.ruta, comentario: p.coment.trim() || null } });
      p.folio = r.folio; p.paso = 4; st.tickets.unshift(r); st.ticketAbierto = r.folio;
      if (st.yo) st.yo.reportes_abiertos = (st.yo.reportes_abiertos || 0) + 1;
    } catch (e) {
      if (e.status === 401) { st.logged = false; return salir(e.message); }
      aviso(e.message);
    } finally { st.ocupado = false; if (st.logged) pProblema(v); }
  }
  // al abrir uno con respuesta nueva se marca como leído
  function abrirTicket(folio) {
    st.ticketAbierto = st.ticketAbierto === folio ? null : folio;
    const r = st.tickets.find(x => x.folio === st.ticketAbierto);
    if (!r?.sin_leer) return;
    r.sin_leer = false; if (st.yo) st.yo.reportes_sin_leer = Math.max(0, (st.yo.reportes_sin_leer || 0) - 1);
    api(`reportes/${r.id}/leido`, { metodo: "POST" }).catch(() => {});
  }
  st.ticketAbierto = null;

  function pProblema(v) {
    const p = st.prob, tema = TEMAS.find(t => t.id === p.cat);
    let izq;
    if (p.paso === 1) izq = `${pasos(1, PASOS_P)}
      <h2 class="sub">Selecciona el tema</h2>
      <div class="cuadros-caja"><div class="cuadros temas">${TEMAS.map(t => `<button class="canal" data-tema="${t.id}"><span class="canal-ic">${ico(t.ic)}</span><span class="canal-nombre">${t.n}</span></button>`).join("")}</div></div>`;
    else if (p.paso === 2) izq = `${pasos(2, PASOS_P)}
      <h2 class="sub">${tema.n}: selecciona el motivo</h2>
      <div class="filas">${tema.subs.map(s => `<button class="fila" data-sub="${s}"><span class="txt"><b>${s}</b></span>${ico("i-der")}</button>`).join("")}</div>
      <button class="boton claro chico" data-paso="1">${ico("i-izq")}Regresar</button>`;
    else if (p.paso === 3 && p.cat === "datos") izq = `${pasos(3, PASOS_P)}${formDato(p)}`;
    else if (p.paso === 3 && p.cat === "gafete") izq = `${pasos(3, PASOS_P)}
      <h2 class="sub">Confirma tu reporte</h2>
      <div class="renglones"><div class="renglon"><span>Tema</span><b>${tema.n}</b></div><div class="renglon"><span>Motivo</span><b>${p.sub}</b></div></div>
      ${avisoGafete(GAFETE_DE[p.sub], false)}
      <div class="acciones-fila">
        <button class="boton claro" data-paso="2">${ico("i-izq")}Atrás</button>
        <button class="boton" id="enviar-gafete" ${st.ocupado ? "disabled" : ""}>Enviar a RH</button>
      </div>`;
    else if (p.paso === 4 && p.gafete) izq = `<div class="listo anim dato-listo"><span class="creada-ic">${ico("i-reloj")}</span>
      <h2>Tu reporte está en RH</h2>
      <div class="folio">Folio<b class="num">${t(p.gafete.folio)}</b></div>
      ${avisoGafete(p.gafete.que, true)}
      <div class="acciones"><button class="boton claro" id="otro-rep">Nuevo reporte</button></div></div>`;
    else if (p.paso === 4 && p.hecho) izq = `<div class="listo anim dato-listo"><span class="creada-ic">${ico("i-reloj")}</span>
      <h2>Tu solicitud está en RH</h2>
      <div class="folio">Folio<b class="num">${t(p.hecho.folio)}</b></div>
      <div class="eleccion falta"><span class="grande">${p.hecho.documento ? `Lleva ${docTxt(p.hecho)} a RH a más tardar el ${diaLargo(p.hecho.limite)}.` : "RH lo revisará antes de actualizarlo."}</span>
      <span class="chico">${p.hecho.documento ? "Si no lo llevas, no se puede actualizar tu información." : "Tu información no cambia hasta que RH lo valide."}</span></div>
      <div class="acciones"><button class="boton claro" id="otro-rep">Nuevo reporte</button></div></div>`;
    else if (p.paso === 3) {
      const cuando = opcionesCuando(p), com = comentarioDe(p);
      izq = `${pasos(3, PASOS_P)}
      <h2 class="sub">Confirma tu reporte</h2>
      <div class="renglones"><div class="renglon"><span>Tema</span><b>${tema.n}</b></div><div class="renglon"><span>Motivo</span><b>${p.sub}</b></div></div>
      ${pideRuta(p) ? `<h3>¿Qué ruta tomas?</h3><div class="chips rutas">${RUTAS_CAMION.map(r => `<button class="chip ${p.ruta === r ? "on" : ""}" data-ruta-camion="${t(r)}">${t(r)}</button>`).join("")}</div>` : ""}
      ${cuando ? `<h3>¿Cuándo ocurrió?</h3><div class="chips">${cuando.map(c => `<button class="chip ${p.cuando === c ? "on" : ""}" data-cuando="${c}">${c}</button>`).join("")}</div>` : ""}
      ${com ? `<h3>${com.obligatorio ? "Cuéntanos" : "Comentario (opcional)"}</h3><textarea class="ev-coment" id="rep-coment" data-teclado rows="${com.obligatorio ? 3 : 2}" maxlength="500" placeholder="${com.ph}">${t(p.coment)}</textarea>` : ""}
      <div class="acciones-fila">
        <button class="boton claro" data-paso="2">${ico("i-izq")}Atrás</button>
        <button class="boton" id="enviar-rep" ${faltaRep(p) || st.ocupado ? "disabled" : ""}>${st.ocupado ? "Enviando…" : "Enviar a RH"}</button>
      </div>`;
    } else izq = `<div class="listo anim">${palomita}
      <h2>Reporte enviado</h2>
      <div class="folio">Folio<b class="num">${p.folio}</b></div>
      <p>RH responderá en un plazo aproximado de 2 días hábiles.</p>
      <div class="acciones"><button class="boton claro" id="otro-rep">Nuevo reporte</button></div></div>`;

    const filaTicket = r => {
      const abierto = st.ticketAbierto === r.folio, detalle = [r.ruta, r.cuando, r.comentario && `"${r.comentario}"`].filter(Boolean).map(t).join(". ");
      const [cls, est] = r.sin_leer ? ["ok", "RH te respondió"] : r.estado === "cerrado" ? ["ok", "Resuelto"] : ["espera", "En revisión"];
      const hilo = `${detalle ? `<p class="nota-saldo">${detalle}</p>` : ""}${r.respuestas.length
        ? r.respuestas.map(x => `<div class="burbuja"><b>${t(x.de)}, RH</b>${t(x.texto)}</div>`).join("")
        : `<p class="nota-saldo">${r.estado === "cerrado" ? "RH lo marcó como resuelto." : "Sin respuesta por el momento."}</p>`}`;
      return `<div class="ticket">
        <button class="fila ${abierto ? "on" : ""}" data-ticket="${t(r.folio)}" aria-expanded="${abierto}">
          <span class="txt"><b>${t(r.motivo)}</b><span>${t(r.folio)}, enviado el ${diaCorto(clave(new Date(r.creado)))}</span></span>
          <span class="estado ${cls}">${est}</span>
        </button>
        ${abierto ? `<div class="hilo">${hilo}</div>` : ""}
      </div>`;
    };
    // todos los reportes en una sola lista, el más nuevo primero, sea del tema que sea (usuario, dic. 2026)
    const reportes = [...(st.gafetes || []).map(r => [r, filaGafete]), ...(st.datosP?.solicitudes || []).map(r => [r, filaDato]), ...st.tickets.map(r => [r, filaTicket])]
      .sort(([a], [b]) => Date.parse(b.creado) - Date.parse(a.creado) || b.folio.localeCompare(a.folio));
    const der = `<h2 class="sub">Mis reportes</h2><div class="filas">${reportes.map(([r, fila]) => fila(r)).join("") || `<p class="nota-saldo">Aquí verás tus reportes y en qué van.</p>`}</div>`;
    // al repintar (abrir un reporte, por ejemplo) la lista se queda donde estaba; si hay uno nuevo, se va al principio
    const lista = $(".der-desplaza > :last-child > .filas", v), primero = reportes[0]?.[0].folio;
    const bajada = lista && st.primerReporte === primero ? lista.scrollTop : 0;
    st.primerReporte = primero;

    // con muchos reportes solo se desplaza la lista de la derecha; los temas de la izquierda se quedan fijos (usuario, dic. 2026)
    v.innerHTML = `<div class="dos ancho-der der-desplaza"><section class="panel panel-pad rep-izq${p.paso === 3 ? " rep-confirmar" : ""}">${izq}</section><section class="panel panel-pad">${der}</section></div>`;
    $(".der-desplaza > :last-child > .filas", v).scrollTop = bajada;
    v.onclick = e => {
      let b;
      if ((b = cerca(e, "[data-tema]"))) st.prob = nuevoProb(2, b.dataset.tema);
      else if ((b = cerca(e, "[data-sub]"))) { p.sub = b.dataset.sub; p.paso = 3; p.cuando = null; p.ruta = null; p.coment = ""; p.valor = DATO_DE[p.sub] === "hijos" ? "0" : ""; if (p.cat === "datos" && !st.datosP) cargarDatosP(); }
      else if ((b = cerca(e, "[data-hijos]"))) p.valor = String(Math.min(20, Math.max(0, (+p.valor || 0) + +b.dataset.hijos)));
      else if (cerca(e, "#enviar-dato")) { enviarDato(v); return; }
      else if (cerca(e, "#enviar-gafete")) { enviarGafete(v); return; }
      else if ((b = cerca(e, "[data-paso]"))) p.paso = +b.dataset.paso;
      else if ((b = cerca(e, "[data-cuando]"))) p.cuando = b.dataset.cuando;
      else if ((b = cerca(e, "[data-ruta-camion]"))) p.ruta = b.dataset.rutaCamion;
      else if (cerca(e, "#enviar-rep")) { enviarReporte(v); return; }
      else if (cerca(e, "#otro-rep")) st.prob = nuevoProb();
      else if ((b = cerca(e, "[data-ticket]"))) abrirTicket(b.dataset.ticket);
      else return;
      pProblema(v);
    };
    // lo que escribe se guarda sin repintar, para no perder el teclado en pantalla
    v.oninput = e => {
      if (e.target.id === "dato-valor") { p.valor = e.target.value; $("#enviar-dato", v).disabled = !datoValido(p); return; }
      if (e.target.id !== "rep-coment") return;
      p.coment = e.target.value;
      $("#enviar-rep", v).disabled = faltaRep(p);
    };
    const tel = $("#teclado-tel", v);
    if (tel) teclado(tel, {
      mini: true, okTxt: "Limpiar",
      onDigito: d => { if (p.valor.length < 10) { p.valor += d; pProblema(v); } },
      onBorrar: () => { p.valor = p.valor.slice(0, -1); pProblema(v); },
      onOk: () => { p.valor = ""; pProblema(v); },
    });
  }
  async function enviarGafete(v) {
    const p = st.prob;
    if (st.ocupado || !GAFETE_DE[p.sub]) return;
    st.ocupado = true; pProblema(v);
    try {
      p.gafete = await api("gafetes", { metodo: "POST", datos: { que: GAFETE_DE[p.sub] } });
      p.folio = p.gafete.folio; p.paso = 4;
      cargarGafetes();
    } catch (e) {
      if (e.status === 401) { st.logged = false; return salir(e.message); }
      aviso(e.message);
    } finally { st.ocupado = false; pProblema(v); }
  }
  async function enviarDato(v) {
    const p = st.prob;
    if (st.ocupado || !datoValido(p)) return;
    st.ocupado = true; pProblema(v);
    try {
      const r = await api("datos", { metodo: "POST", datos: { dato: DATO_DE[p.sub], valor: DATO_DE[p.sub] === "hijos" ? +p.valor : p.valor.trim() } });
      p.hecho = r; p.folio = r.folio; p.paso = 4;
      cargarDatosP();
    } catch (e) {
      if (e.status === 401) { st.logged = false; return salir(e.message); }
      aviso(e.message);
    } finally { st.ocupado = false; pProblema(v); }
  }

  // ---- Vacaciones y permisos (cliente, dic. 2026) ----
  // El cuadro de Inicio abre esta pantalla con los tipos de solicitud.
  const PERMISOS = [
    { id: "vacaciones", n: "Vacaciones", ic: "i-sol", ir: "vacaciones" },
    { id: "sin_goce", n: "Permiso sin goce de sueldo", ic: "i-moneda", ir: "sin-goce", nota: "No usa tus vacaciones" },
    { id: "llegar_tarde", n: "Llegar tarde", ic: "i-reloj" },
    { id: "salir_temprano", n: "Salir temprano", ic: "i-salir" },
  ];
  const PERMISOS_ESPECIALES = [
    { id: "matrimonio", n: "Matrimonio", ic: "i-anillos" },
    { id: "fallecimiento", n: "Fallecimiento", ic: "i-vela" },
    { id: "maternidad", n: "Maternidad", ic: "i-bebe" },
  ];
  st.permiso = null;
  // Llegar tarde y salir temprano (permiso por horas): día → hora → motivo, y lo aprueba su jefe directo.
  // Las horas salen de su horario: cada media hora después de su entrada o antes de su salida (/kiosko/api/permisos).
  // El día se toca en un calendario y la hora se pone en una ventana con ruedas, como la de los iPhone (usuario, dic. 2026).
  const HORAS_TIPOS = ["llegar_tarde", "salir_temprano"];
  const PASOS_PH = ["Día", "Hora", "Confirmar"];
  const PH_CLS = { con_jefe: "espera", aprobado: "ok", rechazado: "no" };
  st.ph = null; st.phDatos = null;
  function cargarPh() {
    api("permisos").then(d => { st.phDatos = d; })
      .catch(e => { if (e.status === 401) { st.logged = false; return salir(e.message); } st.phDatos = { error: e.message }; })
      .finally(() => { if (location.hash === "#permisos") pPermisos($("#v-gen")); });
  }
  const durTxt = min => { const h = Math.floor(min / 60), m = min % 60; return h ? `${h} ${h === 1 ? "hora" : "horas"}${m ? " y media" : ""}` : `${m} min`; };
  const etiquetaDia = f => {
    const hoy = new Date(), man = new Date(hoy); man.setDate(hoy.getDate() + 1);
    if (f === clave(hoy)) return "Hoy";
    if (f === clave(man)) return "Mañana";
    const w = fmt(dia(f), { weekday: "long" });
    return w.charAt(0).toUpperCase() + w.slice(1);
  };
  const cuandoPh = (tarde, hora, min) => hora ? `a las ${hora} (${durTxt(min)} ${tarde ? "tarde" : "antes"})` : `${durTxt(min)} ${tarde ? "tarde" : "antes"}`;
  // horas de un día en orden de reloj: llegar tarde va de la entrada en adelante; salir temprano, de la más temprana a la salida
  const horasPh = (d, p) => [...((d.opciones[p.tipo] || []).find(x => x.fecha === p.fecha)?.horas || [])]
    .sort((a, b) => p.tipo === "llegar_tarde" ? a.minutos - b.minutos : b.minutos - a.minutos);
  // calendario del permiso: el mismo componente de Vacaciones (calendarioMes). Solo se tocan los días que manda el servidor;
  // los demás se pintan como en Vacaciones (festivo, descanso o gris).
  function calPh(p, dias, nombres = PASOS_PH) {
    const opc = Object.fromEntries(dias.map(x => [x.fecha, x])), elegidas = opc[p.fecha]?.fechas || [p.fecha];
    const mesDe = d => new Date(d.getFullYear(), d.getMonth(), 1);
    const primero = dia(dias[0].fecha), min = mesDe(primero < HOY ? primero : HOY), max = mesDe(dia(dias[dias.length - 1].fecha));
    p.mes ||= mesDe(dia(p.fecha || dias.find(x => !x.ocupado && x.fecha >= clave(HOY))?.fecha || dias[0].fecha));
    const celda = d => {
      const k = clave(d), o = opc[k], cls = [];
      let etiqueta = "";
      if (o?.ocupado) { cls.push("pedido", "proceso"); etiqueta = "Ya lo pediste"; }
      else if (elegidas.includes(k)) cls.push("extremo");
      else if (!o) {
        const tipo = st.vac ? tipoDia(d) : "pasado";
        if (tipo === "festivo") { cls.push("festivo"); etiqueta = FESTIVOS[k]; }
        else if (tipo === "descanso" && k >= clave(HOY)) { cls.push("descanso"); etiqueta = "descanso"; }
        else cls.push("pasado");
      }
      if (mismo(d, HOY)) { cls.push("hoy"); etiqueta ||= "hoy"; }
      return { cls, etiqueta, off: !o || !!o.ocupado, attrs: o && !o.ocupado ? `data-ph-fecha="${k}"` : "" };
    };
    const enMes = f => dia(f).getMonth() === p.mes.getMonth();
    const leyenda = `<span><i class="l-sel"></i>Tu selección</span>
      ${dias.some(x => x.ocupado && enMes(x.fecha)) ? '<span><i class="l-proc"></i>Ya lo pediste</span>' : ""}
      ${st.vac && Object.keys(FESTIVOS).some(f => enMes(f) && f >= clave(HOY)) ? '<span><i class="l-fest"></i>Festivo</span>' : ""}`;
    return calendarioMes({ mes: p.mes, min, max, celda, arriba: pasos(p.paso, nombres), leyenda });
  }
  // ventana de la hora, con ruedas que se deslizan como las del iPhone: horas y minutos. Sin horario conocido (solo
  // se elige cuánto tiempo) es una sola rueda con la duración.
  function ventanaPh(p, d, tarde) {
    const horas = horasPh(d, p), conHora = horas.length && horas.every(h => h.hora);
    // abre en lo que ya eligió o, la primera vez, en lo más corto: media hora tarde o media hora antes
    const sel = horas.find(h => h.minutos === p.minutos) || horas.reduce((m, h) => h.minutos < m.minutos ? h : m, horas[0]);
    const rueda = (tipo, vals, actual, txt = x => x) => `<div class="rueda${tipo === "d" ? " dur" : ""}" data-rueda="${tipo}">${vals.map(x => `<button data-v="${x}" class="${String(x) === String(actual) ? "on" : ""}" tabindex="-1">${txt(x)}</button>`).join("")}</div>`;
    let ruedas;
    if (conHora) {
      const hs = [...new Set(horas.map(h => h.hora.split(":")[0]))], ms = [...new Set(horas.map(h => h.hora.split(":")[1]))].sort();
      const [sh, sm] = sel.hora.split(":");
      ruedas = `${rueda("h", hs, sh)}<span class="ruedas-sep">:</span>${rueda("m", ms, sm)}`;
    } else ruedas = rueda("d", horas.map(h => h.minutos), sel?.minutos, durTxt);
    return `<div class="cartel-abierto ph-modal" id="ph-modal" role="dialog" aria-modal="true" aria-labelledby="ph-modal-t">
        <div class="ph-hora-caja">
          <h2 id="ph-modal-t">¿A qué hora vas a ${tarde ? "llegar" : "salir"}?</h2>
          <p class="ph-nota">${etiquetaDia(p.fecha)}, ${diaCorto(p.fecha)}${d.horario ? `. Tu horario es de ${t(d.horario)}` : ""}</p>
          <div class="ruedas"><span class="ruedas-banda" aria-hidden="true"></span>${ruedas}</div>
          <p class="ph-dur" id="ph-dur" aria-live="polite"></p>
          <div class="acciones-fila">
            <button class="boton claro" data-ph-paso="1">Cancelar</button>
            <button class="boton" id="ph-hora-ok">Continuar</button>
          </div>
        </div>
      </div>`;
  }
  // mueve las ruedas: la fila del centro es la elegida. Al soltar, si esa hora no existe (por ejemplo 6:00 cuando
  // entras a las 6:00), las ruedas se van solas a la hora válida más cercana.
  function iniciarRuedas(v, p, d, tarde) {
    const modal = $("#ph-modal", v);
    if (!modal) return;
    const horas = horasPh(d, p), ruedas = $$(".rueda", modal);
    const fila = r => r.firstElementChild?.offsetHeight || 60;
    const centro = r => r.children[Math.max(0, Math.min(r.children.length - 1, Math.round(r.scrollTop / fila(r))))];
    const ir = (r, b, suave) => b && r.scrollTo({ top: [...r.children].indexOf(b) * fila(r), behavior: suave && !reducir ? "smooth" : "auto" });
    const busca = (r, val) => [...r.children].find(x => x.dataset.v === val);
    const actual = () => {
      if (ruedas[0].dataset.rueda === "d") return horas.find(h => String(h.minutos) === centro(ruedas[0]).dataset.v);
      return horas.find(h => h.hora === `${centro(ruedas[0]).dataset.v}:${centro(ruedas[1]).dataset.v}`);
    };
    const marcar = r => { const b = centro(r); [...r.children].forEach(x => x.classList.toggle("on", x === b)); };
    const pintar = () => {
      ruedas.forEach(marcar);
      const h = actual();
      if (!h) return;
      p.minutos = h.minutos;
      $("#ph-dur", modal).innerHTML = h.hora ? `${tarde ? "Llegas" : "Sales"} a las <b class="num">${t(h.hora)}</b>: ${durTxt(h.minutos)} ${tarde ? "tarde" : "antes"}` : `<b>${durTxt(h.minutos)}</b> ${tarde ? "tarde" : "antes"}`;
    };
    const ajustar = () => {
      if (ruedas.length === 2 && !actual()) {
        const meta = +centro(ruedas[0]).dataset.v * 60 + +centro(ruedas[1]).dataset.v;
        const dist = h => { const [a, b] = h.hora.split(":").map(Number), x = Math.abs(a * 60 + b - meta); return Math.min(x, 1440 - x); };
        const [bh, bm] = horas.reduce((m, h) => dist(h) < dist(m) ? h : m, horas[0]).hora.split(":");
        ir(ruedas[0], busca(ruedas[0], bh), true); ir(ruedas[1], busca(ruedas[1], bm), true);
      }
      pintar();
    };
    ruedas.forEach(r => {
      ir(r, r.querySelector(".on") || r.firstElementChild, false);
      let espera;
      r.addEventListener("scroll", () => { marcar(r); clearTimeout(espera); espera = setTimeout(ajustar, 140); }, { passive: true });
      // tocar una hora de arriba o de abajo la sube al centro
      r.addEventListener("click", e => { const b = e.target.closest("button"); if (b) { e.stopPropagation(); ir(r, b, true); } });
    });
    pintar();
  }
  const filaPermiso = r => `<div class="ticket dato-sol"><div class="fila"><span class="txt"><b>${t(r.tipo_nombre)}: ${diaCorto(r.fecha)}${r.hora ? `, ${t(r.hora)}` : ""}</b>
    <span>${t(r.folio)}. ${r.estado === "rechazado" ? `Motivo: ${t(r.jefe_motivo || "")}` : r.estado === "aprobado" ? `Lo aprobó ${t(r.jefe || "tu jefe")}.` : `Pídele a ${t(r.jefe || "tu jefe")} que lo apruebe en el kiosco.`}</span></span>
    <span class="estado ${PH_CLS[r.estado] || "espera"}">${t(r.estado_nombre)}</span></div></div>`;
  function pHoras(v) {
    const p = st.ph, d = st.phDatos, tarde = p.tipo === "llegar_tarde", nombre = tarde ? "Llegar tarde" : "Salir temprano";
    if (p.creado) {
      const c = p.creado;
      v.innerHTML = `<section class="panel listo creada anim">
          <span class="folio-esquina">Folio <b class="num">${t(c.folio)}</b></span>
          <span class="creada-ic">${ico("i-reloj")}</span>
          <h2>Tu permiso está creado</h2>
          <div class="creada-aviso">
            <b class="ca-titulo">Pero todavía no está aprobado</b>
            <p class="creada-paso">Ve con tu supervisor, <b>${t(c.jefe)}</b>, y pídele que lo apruebe en el kiosco.</p>
            <p class="ca-nota">Mientras no lo apruebe, tienes que ${tarde ? "llegar" : "salir"} a tu hora de siempre.</p>
          </div>
          <p class="creada-dato">${nombre}: ${diaLargo(c.fecha)}, ${cuandoPh(tarde, c.hora, c.minutos)}.</p>
          <div class="acciones">
            <button class="boton" data-ir="inicio">${ico("i-casa")}Volver al inicio</button>
            <button class="boton claro" data-volver-permisos>${ico("i-lista")}Otro permiso</button>
          </div>
        </section>`;
      return;
    }
    let izq;
    if (!d) izq = `<p class="pre-vacio">Cargando…</p>`;
    else if (d.error) izq = `<div class="eleccion error"><span class="grande">${t(d.error)}</span></div>`;
    else if (!d.jefe) izq = `<h2 class="sub">${nombre}</h2>
        <div class="eleccion falta"><span class="grande">No encontramos a tu jefe en la plantilla.</span><span class="chico">Pide este permiso en RH.</span></div>
        <div class="acciones-fila"><button class="boton claro" data-volver-permisos>${ico("i-izq")}Regresar</button></div>`;
    else if ((p.paso === 1 || p.paso === 2) && (d.opciones[p.tipo] || []).length) {
      // como Vacaciones: el calendario a la izquierda y el panel a la derecha. El calendario se queda abajo mientras
      // la ventana de la hora está abierta (paso 2).
      const mios = d.permisos || [];
      v.innerHTML = `<div class="vista-cal">
          ${calPh(p, d.opciones[p.tipo])}
          <aside class="panel lado" aria-label="Tus permisos">
            <div>
              <h3>${nombre}</h3>
              <p class="saldo-nota">Toca en el calendario el día que vas a ${tarde ? "llegar tarde" : "salir temprano"}. Después eliges la hora.</p>
            </div>
            <div class="tus-sol">
              <div class="tus-cab"><h3>Tus permisos</h3></div>
              ${mios.length ? mios.map(filaPermiso).join("") : `<p class="saldo-nota">Aquí verás tus permisos y si tu jefe ya los aprobó.</p>`}
            </div>
            <div class="empuje"><button class="boton claro" data-volver-permisos>${ico("i-izq")}Regresar</button></div>
          </aside>
        </div>${p.paso === 2 && p.fecha ? ventanaPh(p, d, tarde) : ""}`;
      if (p.paso === 2 && p.fecha) iniciarRuedas(v, p, d, tarde);
      return;
    }
    else if (p.paso === 1 || p.paso === 2) izq = `${pasos(1, PASOS_PH)}
        <h2 class="sub">${nombre}</h2><div class="eleccion"><span class="grande">No hay días que puedas elegir por ahora.</span></div>
        <div class="acciones-fila"><button class="boton claro" data-volver-permisos>${ico("i-izq")}Regresar</button></div>`;
    else {
      const h = ((d.opciones[p.tipo] || []).find(x => x.fecha === p.fecha)?.horas || []).find(x => x.minutos === p.minutos) || { minutos: p.minutos, hora: null };
      izq = `${pasos(3, PASOS_PH)}
        <h2 class="sub">Confirma tu permiso</h2>
        <div class="renglones">
          <div class="renglon"><span>Permiso</span><b>${nombre}</b></div>
          <div class="renglon"><span>Cuándo</span><b>${diaLargo(p.fecha)}, ${cuandoPh(tarde, h.hora, h.minutos)}</b></div>
          <div class="renglon"><span>Lo aprueba</span><b>${t(d.jefe)}</b></div>
        </div>
        <h3>Motivo</h3>
        <div class="chips ph-motivos">${d.motivos.map(m => `<button class="chip ${p.motivo === m ? "on" : ""}" data-ph-motivo="${t(m)}">${t(m)}</button>`).join("")}</div>
        <div class="acciones-fila">
          <button class="boton claro" data-ph-paso="2">${ico("i-izq")}Atrás</button>
          <button class="boton" id="ph-enviar" ${p.motivo && !p.enviando ? "" : "disabled"}>${p.enviando ? "Enviando…" : "Enviar a mi jefe"}</button>
        </div>`;
    }
    const mios = d?.permisos || [];
    const der = `<h2 class="sub">Tus permisos</h2>${mios.length ? `<div class="filas">${mios.map(filaPermiso).join("")}</div>` : `<p class="nota-saldo">Aquí verás tus permisos y si tu jefe ya los aprobó.</p>`}`;
    v.innerHTML = `<div class="dos ancho-der"><section class="panel panel-pad ph-izq">${izq}</section><section class="panel panel-pad">${der}</section></div>`;
  }
  // Matrimonio y fallecimiento (cliente, dic. 2026): se elige el día en el mismo calendario, lo aprueba su jefe y el acta
  // se lleva a RH. Los días que da cada uno salen de la configuración (/kiosko/api/especiales).
  const ESPECIALES = ["matrimonio", "fallecimiento"];
  const PASOS_PE = ["Día", "Confirmar"];
  st.peDatos = null;
  function cargarPe() {
    api("especiales").then(d => { st.peDatos = d; })
      .catch(e => { if (e.status === 401) { st.logged = false; return salir(e.message); } st.peDatos = { error: e.message }; })
      .finally(() => { if (location.hash === "#permisos") pPermisos($("#v-gen")); });
  }
  const fechasPe = f => f.length === 1 ? diaLargo(f[0]) : `${diaLargo(f[0])} al ${diaLargo(f[f.length - 1])} (${nDias(f.length)})`;
  const filaEspecial = r => `<div class="ticket dato-sol"><div class="fila"><span class="txt"><b>${t(r.tipo_nombre)}: ${textoDias(r.fechas)}</b>
    <span>${t(r.folio)}. ${r.estado === "rechazado" ? `Motivo: ${t(r.jefe_motivo || "")}` : r.estado === "con_jefe" ? `Pídele a ${t(r.jefe || "tu jefe")} que lo apruebe en el kiosco.` : r.documento_recibido ? "RH ya recibió tu acta." : `Lleva tu ${t(r.documento)} a RH a más tardar el ${diaLargo(r.limite)}.`}</span></span>
    <span class="estado ${PH_CLS[r.estado] || "espera"}">${t(r.estado_nombre)}</span></div></div>`;
  function pEspecial(v) {
    const p = st.ph, d = st.peDatos, sel = PERMISOS_ESPECIALES.find(x => x.id === p.tipo), nombre = sel.n, falle = p.tipo === "fallecimiento";
    const regresar = `<button class="boton claro" data-volver-permisos>${ico("i-izq")}Regresar</button>`;
    if (p.creado) {
      const c = p.creado, porVenir = c.fechas[0] >= clave(new Date());
      v.innerHTML = `<section class="panel listo creada pe-listo anim">
          <span class="folio-esquina">Folio <b class="num">${t(c.folio)}</b></span>
          <span class="creada-ic">${ico("i-reloj")}</span>
          <h2>Tu permiso está creado</h2>
          <div class="creada-aviso">
            <b class="ca-titulo">Pero todavía no está aprobado</b>
            <p class="creada-paso">Ve con tu supervisor, <b>${t(c.jefe)}</b>, y pídele que lo apruebe en el kiosco.</p>
            ${porVenir && !falle ? `<p class="ca-nota">Mientras no lo apruebe, ${c.dias === 1 ? "ese día tienes" : "esos días tienes"} que venir a trabajar.</p>` : ""}
          </div>
          <p class="creada-dato">${nombre}: ${fechasPe(c.fechas)}. Lleva tu <b>${t(c.documento)}</b> a RH a más tardar el ${diaLargo(c.limite)}.</p>
          <div class="acciones">
            <button class="boton" data-ir="inicio">${ico("i-casa")}Volver al inicio</button>
            <button class="boton claro" data-volver-permisos>${ico("i-lista")}Otro permiso</button>
          </div>
        </section>`;
      return;
    }
    const mios = d?.permisos || [], cfg = d?.tipos?.[p.tipo], opc = d?.opciones?.[p.tipo] || [];
    const vacio = `<p class="saldo-nota">Aquí verás tus permisos y si tu jefe ya los aprobó.</p>`;
    if (d && !d.error && d.jefe && p.paso === 1 && opc.length) {
      v.innerHTML = `<div class="vista-cal">
          ${calPh(p, opc, PASOS_PE)}
          <aside class="panel lado" aria-label="Tus permisos">
            <div>
              <h3>${nombre}</h3>
              <p class="saldo-nota">${falle ? "Sentimos mucho tu pérdida. " : ""}Tienes <b>${nDias(cfg.dias)}</b>${falle ? " por un familiar directo" : ""}. ${cfg.dias === 1 ? "Toca el día en el calendario" : "Toca el primer día en el calendario"}. No usa tus vacaciones.</p>
            </div>
            <div class="tus-sol">
              <div class="tus-cab"><h3>Tus permisos</h3></div>
              ${mios.length ? mios.map(filaEspecial).join("") : vacio}
            </div>
            <div class="empuje">${regresar}</div>
          </aside>
        </div>`;
      return;
    }
    let izq;
    if (!d) izq = `<p class="pre-vacio">Cargando…</p>`;
    else if (d.error) izq = `<div class="eleccion error"><span class="grande">${t(d.error)}</span></div><div class="acciones-fila">${regresar}</div>`;
    else if (!d.jefe) izq = `<h2 class="sub">${nombre}</h2>
        <div class="eleccion falta"><span class="grande">No encontramos a tu jefe en la plantilla.</span><span class="chico">Pide este permiso en RH.</span></div>
        <div class="acciones-fila">${regresar}</div>`;
    else if (p.paso === 1) izq = `<h2 class="sub">${nombre}</h2><div class="eleccion"><span class="grande">No hay días que puedas elegir por ahora.</span></div><div class="acciones-fila">${regresar}</div>`;
    else {
      const fechas = opc.find(x => x.fecha === p.fecha)?.fechas || [p.fecha];
      izq = `${pasos(2, PASOS_PE)}
        <h2 class="sub">Confirma tu permiso por ${nombre.toLowerCase()}</h2>
        <div class="renglones">
          <div class="renglon"><span>Cuándo</span><b>${fechasPe(fechas)}</b></div>
          <div class="renglon"><span>Lo aprueba</span><b>${t(d.jefe)}</b></div>
          <div class="renglon"><span>Llevas a RH</span><b>Tu ${t(cfg.documento)}<small>Tienes ${nDias(cfg.dias_documento)} hábiles después del permiso</small></b></div>
        </div>
        ${falle ? `<h3>¿Quién falleció?</h3>
        <div class="chips ph-motivos">${d.familiares.map(m => `<button class="chip ${p.motivo === m ? "on" : ""}" data-ph-motivo="${t(m)}">${t(m)}</button>`).join("")}</div>` : ""}
        <div class="acciones-fila">
          <button class="boton claro" data-ph-paso="1">${ico("i-izq")}Atrás</button>
          <button class="boton" id="pe-enviar" ${(!falle || p.motivo) && !p.enviando ? "" : "disabled"}>${p.enviando ? "Enviando…" : "Enviar a mi jefe"}</button>
        </div>`;
    }
    v.innerHTML = `<div class="dos ancho-der"><section class="panel panel-pad ph-izq pe-izq">${izq}</section><section class="panel panel-pad"><h2 class="sub">Tus permisos</h2>${mios.length ? `<div class="filas">${mios.map(filaEspecial).join("")}</div>` : vacio}</section></div>`;
  }
  // Maternidad (dic. 2026): se toca la fecha probable de parto y el aviso va directo a RH; el jefe no la aprueba ni la ve.
  // El kiosco solo estima las fechas: las buenas son las de la incapacidad del IMSS, que RH registra en el panel.
  const PASOS_MA = ["Fecha de parto", "Confirmar"];
  st.maDatos = null;
  function cargarMa() {
    return api("maternidad").then(d => { st.maDatos = d; })
      .catch(e => { if (e.status === 401) { st.logged = false; return salir(e.message); } st.maDatos = { error: e.message }; })
      .finally(() => { if (location.hash === "#permisos") pPermisos($("#v-gen")); });
  }
  const largoAnio = f => `${diaLargo(f)} de ${dia(f).getFullYear()}`;
  const masDiasF = (f, n) => { const d = dia(f); d.setDate(d.getDate() + n); return clave(d); };
  const renglonesMa = m => `<div class="renglones">
      <div class="renglon"><span>Parto probable</span><b>${largoAnio(m.fecha_parto)}</b></div>
      <div class="renglon"><span>${m.estado === "registrada" ? "Empieza" : "Empezaría"}</span><b>${largoAnio(m.inicio)}</b></div>
      <div class="renglon"><span>${m.estado === "registrada" ? "Termina" : "Terminaría"}</span><b>${largoAnio(m.fin)}</b></div>
      <div class="renglon"><span>${m.estado === "registrada" ? "Regresas" : "Regresarías"}</span><b>${largoAnio(m.regreso)}</b></div>
    </div>`;
  function pMaternidad(v) {
    const p = st.ph, d = st.maDatos;
    const regresar = `<button class="boton claro" data-volver-permisos>${ico("i-izq")}Regresar</button>`;
    const caja = (izq, der = "") => { v.innerHTML = `<div class="dos ancho-der"><section class="panel panel-pad ph-izq pe-izq">${izq}</section>${der ? `<section class="panel panel-pad ma-pasos">${der}</section>` : ""}</div>`; };
    const sigue = `<h2 class="sub">Qué sigue</h2>
      <ol><li>Ve a tu clínica del IMSS por tu <b>incapacidad por maternidad</b>.</li><li>Llévala a RH. Ahí registran las <b>fechas definitivas</b>.</li></ol>
      <p class="saldo-nota">Con autorización de tu médico puedes pasar hasta 4 de las semanas de antes para después del parto. Pregunta en RH.</p>
      <p class="saldo-nota">Este aviso solo lo ve RH, no tu jefe.</p>`;
    if (!d) return caja(`<p class="pre-vacio">Cargando…</p>`);
    if (d.error) return caja(`<div class="eleccion error"><span class="grande">${t(d.error)}</span></div><div class="acciones-fila">${regresar}</div>`);
    if (d.abierta) {
      const m = d.abierta, reg = m.estado === "registrada";
      return caja(`<div class="ma-cab"><h2 class="sub">${p.creado ? "Tu aviso ya llegó a RH" : "Tu licencia de maternidad"}</h2><span class="estado ${reg ? "ok" : "espera"}">${t(m.estado_nombre)}</span></div>
        <p class="saldo-nota">Folio <b class="num">${t(m.folio)}</b>. ${reg ? "Son las fechas de tu incapacidad." : "Fechas estimadas; las definitivas son las de tu incapacidad del IMSS."}</p>
        ${renglonesMa(m)}
        ${p.cancelar ? `<div class="eleccion"><span class="grande">¿Seguro que quieres cancelar este aviso?</span></div>
          <div class="acciones-fila"><button class="boton rojo" data-ma="cancelar" ${p.enviando ? "disabled" : ""}>${ico("i-x")}Sí, cancelar</button><button class="boton claro" data-ma="no">No, dejarlo</button></div>`
          : `<div class="acciones-fila">${regresar}${reg ? "" : `<button class="boton claro" data-ma="preguntar">${ico("i-x")}Cancelar aviso</button>`}</div>`}`, reg ? "" : sigue);
    }
    if (p.paso === 1) {
      const dias = [];
      for (let f = d.desde; f <= d.hasta; f = masDiasF(f, 1)) dias.push({ fecha: f, ocupado: null });
      v.innerHTML = `<div class="vista-cal">
          ${calPh(p, dias, PASOS_MA)}
          <aside class="panel lado" aria-label="Licencia de maternidad">
            <div>
              <h3>Maternidad</h3>
              <p class="saldo-nota">Toca en el calendario tu <b>fecha probable de parto</b>. Usa la flecha para cambiar de mes.</p>
            </div>
            <div class="tus-sol">
              <div class="tus-cab"><h3>Tu licencia</h3></div>
              <p class="saldo-nota"><b>${(d.dias_antes + d.dias_despues) / 7} semanas</b>: ${d.dias_antes / 7} antes y ${d.dias_despues / 7} después del parto. Es tu derecho por ley: nadie tiene que aprobarla y no usa tus vacaciones.</p>
              <p class="saldo-nota">Solo lo ve RH, no tu jefe.</p>
            </div>
            <div class="empuje">${regresar}</div>
          </aside>
        </div>`;
      return;
    }
    const m = { fecha_parto: p.fecha, inicio: masDiasF(p.fecha, -d.dias_antes), fin: masDiasF(p.fecha, d.dias_despues - 1) };
    m.regreso = clave(regreso(dia(m.fin)));
    caja(`${pasos(2, PASOS_MA)}
      <h2 class="sub">Confirma tu licencia de maternidad</h2>
      ${renglonesMa(m)}
      <p class="saldo-nota">${m.inicio < clave(new Date()) ? "<b>Ya estás dentro de las semanas de antes del parto.</b> Ve al IMSS y a RH lo antes posible." : "Son fechas estimadas; las definitivas son las de tu incapacidad del IMSS."}</p>
      <div class="acciones-fila">
        <button class="boton claro" data-ph-paso="1">${ico("i-izq")}Atrás</button>
        <button class="boton" data-ma="enviar" ${p.enviando ? "disabled" : ""}>${p.enviando ? "Enviando…" : "Enviar a RH"}</button>
      </div>`, sigue);
  }
  function pPermisos(v) {
    v.onclick = async e => {
      const b = cerca(e, "[data-permiso]");
      if (b) {
        st.permiso = b.dataset.permiso;
        if (HORAS_TIPOS.includes(st.permiso)) { st.ph = { tipo: st.permiso, paso: 1 }; if (!st.phDatos || st.phDatos.error) { st.phDatos = null; cargarPh(); } }
        else if (ESPECIALES.includes(st.permiso)) { st.ph = { tipo: st.permiso, paso: 1, especial: true }; st.peDatos = null; cargarPe(); }
        else if (st.permiso === "maternidad") { st.ph = { tipo: st.permiso, paso: 1, maternidad: true }; st.maDatos = null; cargarMa(); }
      } else if (cerca(e, "[data-volver-permisos]")) { st.permiso = null; st.ph = null; }
      else if (st.ph) {
        const ma = cerca(e, "[data-ma]")?.dataset.ma;
        const p = st.ph, f = cerca(e, "[data-ph-fecha]"), paso = cerca(e, "[data-ph-paso]"), mot = cerca(e, "[data-ph-motivo]"), mes = cerca(e, "[data-mes]");
        if (mes && !mes.disabled) p.mes = new Date(p.mes.getFullYear(), p.mes.getMonth() + +mes.dataset.mes, 1);
        else if (f && !f.disabled) { if (p.fecha !== f.dataset.phFecha) p.minutos = null; p.fecha = f.dataset.phFecha; p.paso = 2; }
        else if (cerca(e, "#ph-hora-ok") && p.minutos) p.paso = 3;
        else if (e.target.id === "ph-modal") p.paso = 1;   // tocar fuera de la ventana la cierra
        else if (paso) p.paso = +paso.dataset.phPaso;
        else if (mot) p.motivo = mot.dataset.phMotivo;
        else if (cerca(e, "#ph-enviar") && p.motivo && !p.enviando) {
          p.enviando = true; pPermisos(v);
          try {
            p.creado = await api("permisos", { metodo: "POST", datos: { tipo: p.tipo, fecha: p.fecha, minutos: p.minutos, motivo: p.motivo } });
          } catch (err) {
            if (err.status === 401) { st.logged = false; return salir(err.message); }
            aviso(err.message); p.paso = 1; p.fecha = p.minutos = null;
          }
          p.enviando = false; st.phDatos = null; cargarPh();
        } else if (ma === "preguntar" || ma === "no") p.cancelar = ma === "preguntar";
        else if (ma && !p.enviando) {
          p.enviando = true; pPermisos(v);
          try {
            if (ma === "enviar") { await api("maternidad", { metodo: "POST", datos: { fecha_parto: p.fecha } }); p.creado = true; }
            else { await api(`maternidad/${st.maDatos.abierta.id}/cancelar`, { metodo: "POST" }); aviso("Cancelaste tu aviso."); p.creado = false; p.fecha = null; p.mes = null; }
          } catch (err) {
            if (err.status === 401) { st.logged = false; return salir(err.message); }
            aviso(err.message);
          }
          p.enviando = p.cancelar = false; p.paso = 1; st.maDatos = null; cargarMa();
        } else if (cerca(e, "#pe-enviar") && !p.enviando) {
          p.enviando = true; pPermisos(v);
          try {
            p.creado = await api("especiales", { metodo: "POST", datos: { tipo: p.tipo, fecha: p.fecha, familiar: p.motivo || null } });
          } catch (err) {
            if (err.status === 401) { st.logged = false; return salir(err.message); }
            aviso(err.message); p.paso = 1; p.fecha = null;
          }
          p.enviando = false; st.peDatos = null; cargarPe();
        } else return;
      } else return;
      pPermisos(v);
    };
    if (st.ph) return st.ph.maternidad ? pMaternidad(v) : st.ph.especial ? pEspecial(v) : pHoras(v);
    const disp = disponibles();
    const saldo = !st.vac ? "" : disp === null ? "Saldo no disponible" : `<b>${fmtDias(Math.max(0, disp))}</b> ${disp === 1 ? "día disponible" : "días disponibles"}`;
    const boton = p => `<button class="canal" ${p.ir ? `data-ir="${p.ir}"` : `data-permiso="${p.id}"`}><span class="canal-ic">${ico(p.ic)}</span><span class="canal-nombre">${p.n}</span>${p.id === "vacaciones" && saldo ? `<span class="canal-dato">${saldo}</span>` : p.nota ? `<span class="canal-dato">${p.nota}</span>` : ""}</button>`;
    v.innerHTML = `<section class="panel panel-pad permisos">
        <h2 class="sub">Permisos</h2>
        <div class="cuadros">${PERMISOS.map(boton).join("")}</div>
        <h2 class="sub">Permisos especiales</h2>
        <div class="cuadros">${PERMISOS_ESPECIALES.map(boton).join("")}</div>
      </section>`;
  }

  // ---- Caseta (cliente, dic. 2026): perfil que da el super admin ----
  // Ve quién perdió su gafete o su tarjeta de acceso (viene sin él). Cuando Laborales marca que ya se pagó, caseta avisa
  // que está listo (a la persona le sale en el kiosco hasta que lo recoja) y luego marca que se lo entregó.
  // De la persona solo ve nombre, número, puesto, área y turno.
  st.caseta = null; st.casetaAccion = null;
  function cargarCaseta(silencioso = false) {
    if (!silencioso) { st.caseta = null; pCaseta($("#v-gen")); }
    return api("caseta").then(d => {
      st.caseta = d;
      if (st.yo) st.yo.caseta_por_avisar = d.gafetes.filter(g => g.estado === "pagado").length;
    })
      .catch(e => { if (e.status === 401) { st.logged = false; return salir(e.message); } st.caseta = { error: e.message }; })
      .finally(() => { if (location.hash === "#caseta") pCaseta($("#v-gen")); });
  }
  const SIN_GAFETE = { gafete: "Sin gafete", acceso: "Sin tarjeta de acceso", ambos: "Sin gafete ni tarjeta" };
  const NUEVO = { gafete: "el gafete nuevo", acceso: "la tarjeta de acceso nueva", ambos: "el gafete y la tarjeta de acceso nuevos" };
  const RECOGER = { gafete: "recogerlo", acceso: "recogerla", ambos: "recogerlos" };
  const diaIso = iso => iso ? diaCorto(iso.slice(0, 10)) : "";   // fecha del servidor (ISO) → "14 dic"
  function pCaseta(v) {
    const c = st.caseta, a = st.casetaAccion;
    if (!c || c.error) { v.innerHTML = `<section class="panel panel-pad caseta"><p class="pre-vacio">${c ? t(c.error) : "Cargando…"}</p></section>`; return; }
    const de = (...estados) => c.gafetes.filter(g => estados.includes(g.estado));
    const quien = g => `<span class="txt"><b>${t(g.empleado.nombre)}</b><span>No. ${t(g.empleado.numero)}${[g.empleado.puesto, g.empleado.seccion, g.empleado.turno].filter(Boolean).map(x => ` · ${t(x)}`).join("")}</span></span>`;
    const lado = (cls, est, nota) => `<span class="caseta-der"><span class="estado ${cls}">${est}</span><small>${nota}</small></span>`;
    // pagado → "Ya está listo"; listo → "Entregado"; los dos piden confirmar en la misma tarjeta
    const accionable = g => {
      const pagado = g.estado === "pagado", conf = a?.id === g.id;
      return `<article class="eq-sol caseta-sol ${conf ? "on" : ""}">
        <div class="eq-cab">${quien(g)}
          ${pagado ? lado("espera", "Pagado", `${t(g.que_nombre)}. Se pagó el ${diaIso(g.pagado)}`) : lado("ok", "Listo", `${t(g.que_nombre)}. Le avisamos el ${diaIso(g.listo)}`)}
          ${conf ? "" : `<button class="boton caseta-btn" data-cas="${pagado ? "listo" : "entregado"}" data-id="${g.id}">${ico("i-palomita")}${pagado ? "Ya está listo" : "Entregado"}</button>`}
        </div>
        ${!conf ? "" : `<div class="eleccion"><span class="grande">${pagado ? `¿Ya tienes ${NUEVO[g.que]} de ${t(g.empleado.nombre)}?` : `¿Ya le entregaste ${NUEVO[g.que]} a ${t(g.empleado.nombre)}?`}</span>
            <span class="chico">${pagado ? `Le avisamos en el kiosco que pase a caseta a ${RECOGER[g.que]}.` : "Se quita el aviso del kiosco y queda como entregado."}</span></div>
          <div class="eq-acciones"><button class="boton" data-cas="si" data-id="${g.id}" ${a.enviando ? "disabled" : ""}>${ico("i-palomita")}${a.enviando ? "Enviando…" : pagado ? "Sí, avisarle" : "Sí, entregado"}</button><button class="boton claro" data-cas="cancelar">Cancelar</button></div>`}
      </article>`;
    };
    const fila = (g, der) => `<div class="fila caseta-fila">${quien(g)}${der}</div>`;
    const grupo = (titulo, lista, pinta) => lista.length ? `<h3 class="caseta-tit">${titulo}</h3><div class="filas">${lista.map(pinta).join("")}</div>` : "";
    const pagados = de("pagado"), listos = de("listo"), tramite = de("pendiente", "pago_solicitado"), entregados = de("entregado");
    const permisos = c.permisos || [];
    // solo para consultar: el jefe ya lo aprobó en el kiosco
    const hoy = clave(new Date());
    const permiso = p => fila(p, lado(p.tipo === "llegar_tarde" ? "espera" : "ok", p.hora ? `${p.tipo === "llegar_tarde" ? "Llega" : "Sale"} a las ${t(p.hora)}` : t(p.tipo_nombre),
      `${p.momento && p.momento.slice(0, 10) !== hoy ? `Madrugada del ${diaCorto(p.momento.slice(0, 10))} · ` : ""}${t(p.tipo_nombre)}${p.hora ? ` (${durTxt(p.minutos)} ${p.tipo === "llegar_tarde" ? "tarde" : "antes"})` : `, ${durTxt(p.minutos)}`} · aprobó ${t(p.jefe || "su jefe")}`));
    v.innerHTML = `<section class="panel panel-pad caseta">
        ${grupo("Permisos de hoy: llegan tarde o salen temprano", permisos, permiso)}
        ${grupo("Ya se pagaron: avisa cuando tengas el nuevo", pagados, accionable)}
        ${grupo("Listos: entrégalo cuando la persona venga", listos, accionable)}
        ${grupo("Vienen sin gafete: en trámite en RH", tramite, g => fila(g, lado("espera", SIN_GAFETE[g.que] || t(g.que_nombre), `${g.estado === "pendiente" ? "En RH" : "Pago solicitado"} · lo reportó el ${diaIso(g.reportado)}`)))}
        ${grupo(`Entregados en los últimos ${c.dias_entregados} días`, entregados, g => fila(g, lado("ok", "Entregado", `${diaIso(g.entregado)}${g.entregado_quien ? ` · ${t(g.entregado_quien)}` : ""}`)))}
        ${c.gafetes.length || permisos.length ? "" : `<div class="pre-vacio"><b>No hay permisos para hoy ni gafetes perdidos</b><span>Cuando un jefe apruebe un permiso o alguien reporte su gafete en el kiosco, aparece aquí.</span></div>`}
      </section>`;
    v.onclick = async e => {
      const b = cerca(e, "[data-cas]"); if (!b || b.disabled) return;
      const k = b.dataset.cas, id = +b.dataset.id;
      if (k === "listo" || k === "entregado") st.casetaAccion = { id, k };
      else if (k === "cancelar") st.casetaAccion = null;
      else if (k === "si" && st.casetaAccion) {
        const acc = st.casetaAccion; acc.enviando = true; pCaseta(v);
        try {
          await api(`caseta/gafetes/${id}/${acc.k}`, { metodo: "POST" });
          aviso(acc.k === "listo" ? "Listo. Le sale el aviso la próxima vez que entre al kiosco." : "Listo, quedó como entregado.");
        } catch (err) { aviso(err.message); }
        st.casetaAccion = null;
        return cargarCaseta(true);
      }
      pCaseta(v);
    };
  }

  // ---- Comunicados: cinta de avisos en el dock ----
  // Cada aviso es un banner (imagen horizontal) que corre por la cinta; si trae cartel, al tocarlo se abre.
  // RH los sube desde el panel (PNG o JPG). En la maqueta se comparten con el panel por localStorage;
  // en el sistema real vienen del servidor. `banner` va en la cinta, `img` es el cartel que se abre.
  const LLAVE_AVISOS = "kiosko-avisos";
  const CARTELES_BASE = [
    { id: "padrinos", t: "Sonrisas al corazón", f: "Entrega el regalo el martes 15 de diciembre en Laborales", banner: "assets/carteles/banners/padrinos.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "foto", t: "Foto oficial navideña 2026", f: "Nueva fecha: miércoles 16 de diciembre", banner: "assets/carteles/banners/foto-navidena.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "vestimenta", t: "Código de vestimenta", f: "Prendas y calzado no permitidos en la planta", banner: "assets/carteles/banners/vestimenta.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
    { id: "calidad", t: "La calidad no espera", f: "Campaña de calidad: repórtalo de inmediato", banner: "assets/carteles/banners/calidad.jpg", img: null, desde: "2026-11-23", hasta: "2027-01-31" },
  ];
  function carteles() {
    let lista = CARTELES_BASE;
    try { const g = JSON.parse(localStorage.getItem(LLAVE_AVISOS)); if (Array.isArray(g)) lista = g; } catch (e) { /* sin almacenamiento: se usan los de ejemplo */ }
    const hoy = clave(HOY);
    return lista.filter(c => c.desde <= hoy && hoy <= c.hasta);
  }
  const escHTML = t => String(t).replace(/[&<>"]/g, ch => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[ch]));

  // Cinta de avisos en el dock: los banners corren uno tras otro. Si el aviso trae cartel, al tocarlo se abre.
  // Un aviso sin banner (o cuyo banner no carga) sale como texto.
  // Se mueve con requestAnimationFrame (no con animación CSS) para frenar suave y quedarse
  // exactamente donde está al acercar el dedo o el ratón, y seguir desde ahí al soltar.
  const VEL = 70;                                   // px por segundo
  const cinta = { x: 0, v: VEL, meta: VEL, w: 0, raf: 0, t: 0, soltar: 0, vuelta: 0 };
  const avisoTexto = c => `<b>${escHTML(c.t)}</b><span>${escHTML(c.f)}</span>`;
  async function pintarCinta() {
    const vuelta = ++cinta.vuelta;                  // si se vuelve a pintar mientras cargan imágenes, gana la última
    const lista = carteles(), pista = $("#cinta-pista"), ventana = $(".cinta-ventana");
    ventana.hidden = !lista.length;
    if (!lista.length) return detenerCinta();
    const item = c => {
      const tag = c.img ? "button" : "span", abre = c.img ? ` data-cartel="${escHTML(c.id)}"` : "";
      return c.banner
        ? `<${tag} class="aviso-banner"${abre} data-aviso="${escHTML(c.id)}"><img src="${escHTML(c.banner)}" alt="${escHTML(c.t)}"></${tag}>`
        : `<${tag} class="aviso-txt"${abre}>${avisoTexto(c)}</${tag}>`;
    };
    pista.innerHTML = `<div style="display:flex">${lista.map(item).join("")}</div>`;
    // el ancho de la tira depende de las imágenes: se mide cuando ya cargaron
    await Promise.all($$("img", pista).map(im => im.complete ? 0 : new Promise(ok => { im.onload = im.onerror = ok; })));
    if (vuelta !== cinta.vuelta) return;
    $$("img", pista).forEach(im => {
      if (im.naturalWidth) return;
      const caja = im.parentElement, c = lista.find(x => x.id === caja.dataset.aviso);
      caja.className = "aviso-txt"; caja.innerHTML = avisoTexto(c);
    });
    const copia = pista.innerHTML;
    if (reducir) { ventana.style.overflowX = "auto"; return; }
    cinta.w = pista.firstElementChild.getBoundingClientRect().width;
    if (!cinta.w) return;
    // repite la tira hasta cubrir el ancho; al recorrer una copia completa vuelve a cero sin que se note
    pista.innerHTML = copia.repeat(Math.ceil(ventana.clientWidth / cinta.w) + 1);
    cinta.x %= cinta.w;
    if (!cinta.raf) { cinta.t = performance.now(); cinta.raf = requestAnimationFrame(pasoCinta); }
  }
  function pasoCinta(t) {
    const dt = Math.min(.05, (t - cinta.t) / 1000); cinta.t = t;
    cinta.v += (cinta.meta - cinta.v) * Math.min(1, dt * 9);   // frena y arranca suave
    cinta.x -= cinta.v * dt;
    if (cinta.x <= -cinta.w) cinta.x += cinta.w;
    $("#cinta-pista").style.transform = `translate3d(${cinta.x.toFixed(2)}px,0,0)`;
    cinta.raf = requestAnimationFrame(pasoCinta);
  }
  function detenerCinta() { cancelAnimationFrame(cinta.raf); cinta.raf = 0; }
  const ventanaCinta = $(".cinta-ventana");
  ventanaCinta.addEventListener("pointerenter", e => { if (e.pointerType === "mouse") cinta.meta = 0; });
  ventanaCinta.addEventListener("pointerleave", e => { if (e.pointerType === "mouse") cinta.meta = VEL; });
  ventanaCinta.addEventListener("pointerdown", () => { clearTimeout(cinta.soltar); cinta.meta = 0; });
  ["pointerup", "pointercancel"].forEach(ev => ventanaCinta.addEventListener(ev, e => {
    if (e.pointerType !== "mouse") { clearTimeout(cinta.soltar); cinta.soltar = setTimeout(() => { cinta.meta = VEL; }, 2500); }
  }));
  function abrirCartel(id) {
    const c = carteles().find(x => x.id === id); if (!c) return;
    $("#cartel-img").src = c.img; $("#cartel-img").alt = c.t;
    $("#cartel-t").textContent = c.t; $("#cartel-f").textContent = c.f;
    $("#cartel-abierto").classList.remove("grande");
    $("#cartel-abierto").hidden = false; $("#cartel-cerrar").focus();
  }
  function cerrarCartel() { $("#cartel-abierto").hidden = true; }
  $("#cinta").addEventListener("click", e => { const b = cerca(e, "[data-cartel]"); if (b) abrirCartel(b.dataset.cartel); });
  $("#cartel-abierto").addEventListener("click", e => { if (e.target.id === "cartel-abierto" || cerca(e, "#cartel-cerrar")) cerrarCartel(); });
  document.addEventListener("keydown", e => { if (e.key === "Escape") cerrarCartel(); });
  window.addEventListener("storage", e => { if (e.key === LLAVE_AVISOS && st.cinta) pintarCinta(); });
  let anchoT; window.addEventListener("resize", () => { clearTimeout(anchoT); anchoT = setTimeout(() => { if (st.cinta) pintarCinta(); }, 200); });

  // ---- Mis datos ----
  function pDatos(v) {
    const y = st.yo || {};
    const datos = [
      ["Número de empleado", y.numero], ["Área", y.seccion], ["Turno", turnoTxt(y)], ["Jefe directo", y.supervisor],
      ["Fecha de ingreso", fechaLarga(y.ingreso)], ["Número de seguro social", y.nss],
    ];
    v.innerHTML = `<div class="dos perfil-dos">
      <section class="panel perfil">
        <span class="foto foto-grande"><svg viewBox="0 0 100 100"><use href="#persona"/></svg></span>
        <h2>${t(y.nombre)}</h2>
        <p>${t(y.puesto)}</p>
        ${y.antiguedad ? `<span class="fecha-chip">Antigüedad: ${t(y.antiguedad)}</span>` : ""}
      </section>
      <section class="panel panel-pad">
        <h2 class="sub">Datos registrados en RH</h2>
        <div class="renglones">${datos.map(([a, b]) => `<div class="renglon"><span>${a}</span><b class="num">${t(b)}</b></div>`).join("")}</div>
        <p class="nota-saldo">Por seguridad, los datos completos solo están disponibles en RH.</p>
        <button class="boton claro" data-ir="problema" data-cat="datos">${ico("i-chat")}Reportar un dato incorrecto</button>
      </section>
    </div>`;
    v.onclick = null;
  }

  // ---- Mis solicitudes de vacaciones: en qué va cada una (creada → jefe directo; sin jefe en la plantilla, RH) ----
  const diaCorto = ymd => ymd ? fmt(dia(ymd), { day: "numeric", month: "short" }).replace(".", "") : "";
  function seguimiento(s) {
    const pasos = [{ n: "Creada", e: "hecho", d: diaCorto(s.enviada) }];
    // con jefe: su respuesta es la final. Sin jefe en la plantilla (o si la resolvió RH), el paso es RH.
    const porRh = !s.jefe || s.estado === "con_rh" || s.rh_resuelto;
    const cuando = porRh ? s.rh_resuelto : s.jefe_resuelto;
    const r = { con_jefe: ["actual", "La está revisando"], con_rh: ["actual", "La está revisando"],
      aprobada: ["hecho", `Aprobó${cuando ? ` el ${diaCorto(cuando)}` : ""}`], rechazada_jefe: ["no", `No aprobó${cuando ? ` el ${diaCorto(cuando)}` : ""}`],
      rechazada_rh: ["no", `No aprobó${cuando ? ` el ${diaCorto(cuando)}` : ""}`] }[s.estado] || ["espera", ""];
    pasos.push({ n: porRh ? "RH" : "Tu jefe", e: r[0], d: r[1] });
    pasos.push({ n: "Aprobada", e: s.estado === "aprobada" ? "hecho" : s.estado.startsWith("rechazada") ? "no" : "espera",
      d: s.estado === "aprobada" ? (s.tipo === "sin_goce" ? "Sin goce de sueldo" : "Disfruta tus vacaciones") : s.estado.startsWith("rechazada") ? "No se aprobó" : "Falta la respuesta" });
    const marca = { hecho: "✓", no: "✕" };
    return `<ol class="mv-pasos">${pasos.map((p, i) => `<li class="${p.e}"><i>${marca[p.e] || i + 1}</i><span><b>${p.n}</b>${p.d}</span></li>`).join("")}</ol>`;
  }
  function pMisVac(v) {
    if (!st.vac) { v.innerHTML = `<section class="panel panel-pad"><p class="sub">Cargando tus solicitudes…</p></section>`; cargarVac(); return; }
    const todas = st.vac.solicitudes || [];
    const activas = todas.filter(s => s.estado === "con_jefe" || s.estado === "con_rh"), concluidas = todas.filter(s => !activas.includes(s));
    const tarjeta = s => `<article class="mv">
        <div class="mv-cab"><span class="txt"><b>${s.inicio === s.fin ? diaLargo(s.inicio) : diasSol(s)}</b><span>${detalleDias(s)}${s.fechas?.length && !s.seguidos ? `. Regresas ${regresosTxt(s.fechas)}` : s.regreso ? `. Regresas el ${diaLargo(s.regreso)}` : ""}. Folio ${t(s.folio)}</span></span>
          <span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>
        ${seguimiento(s)}
        ${s.motivo ? `<div class="eleccion error"><span class="chico">Motivo</span><span class="grande">${t(s.motivo)}</span></div>` : ""}
        ${activas.includes(s) ? (st.cancelarSol === s.id ? confirmarCancelar("esta solicitud", false)
          : `<button class="enlace-cancelar" data-cancelar-sol="${s.id}">${ico("i-x")}Cancelar esta solicitud</button>`) : ""}
      </article>`;
    v.innerHTML = `<section class="panel panel-pad solicitudes">
      <div class="cabeza-fila">
        <div class="resumen-fila" style="flex:1"><div><b class="num">${activas.length}</b>en proceso</div><div><b class="num">${concluidas.length}</b>concluidas</div></div>
        <button class="boton chico" data-ir="vacaciones">${ico("i-sol")}Solicitar vacaciones</button>
      </div>
      ${!todas.length ? `<div class="eleccion"><span class="grande">Aún no has solicitado vacaciones.</span><span class="chico">Cuando envíes una solicitud, aquí verás si tu jefe ya la aprobó.</span></div>` : ""}
      ${activas.length ? `<h3>En proceso</h3>${activas.map(tarjeta).join("")}` : ""}
      ${concluidas.length ? `<h3>Concluidas</h3>${concluidas.map(tarjeta).join("")}` : ""}
    </section>`;
    v.onclick = async ev => {
      const b = ev.target.closest("[data-cancelar-sol]");
      if (b) { st.cancelarSol = +b.dataset.cancelarSol; return pMisVac(v); }
      if (ev.target.closest('[data-cancelar="no"]')) { st.cancelarSol = null; return pMisVac(v); }
      if (ev.target.closest('[data-cancelar="si"]')) {
        const id = st.cancelarSol;
        if (await cancelarVac(id)) aviso("Cancelaste tu solicitud. Esos días quedan libres.");
        pMisVac(v);
      }
    };
  }

  // ---- Solicitudes de mi equipo (solo jefes directos) ----
  // Las vacaciones y permisos sin goce de su gente se aprueban aquí; con eso quedan aprobadas y RH las ve en su reporte.
  const MOTIVOS_RECHAZO = ["Carga de trabajo en esas fechas", "Ya hay otras personas de vacaciones", "Inventario o auditoría", "Lo platicamos en persona"];
  const MOTIVOS_RECHAZO_PERMISO = ["No hay quién te cubra", "Carga de trabajo ese día", "Ya hay otros permisos ese día", "Lo platicamos en persona"];
  const diaLargo = ymd => fmt(dia(ymd), { weekday: "long", day: "numeric", month: "long" }).replace(",", "");
  function pEquipo(v) {
    if (!st.eq) {
      v.innerHTML = `<section class="panel panel-pad"><p class="sub">Cargando solicitudes…</p></section>`;
      if (!st.eqCargando) {
        st.eqCargando = true;
        const sinPermisos = e => { if (e.status === 403) return { pendientes: [], resueltas: [] }; throw e; };
        Promise.all([api("equipo/vacaciones"), api("equipo/permisos").catch(sinPermisos), api("equipo/especiales").catch(sinPermisos)]).then(([vac, per, esp]) => {
          // vacaciones y permisos por horas en la misma lista; los pendientes, por fecha
          const marca = (lista, clase) => lista.map(s => ({ ...s, clase, clave: `${clase}-${s.id}` }));
          const fechaDe = s => s.clase === "per" ? s.fecha : s.clase === "esp" ? s.fechas[0] : s.inicio;
          st.eq = {
            pendientes: [...marca(vac.pendientes, "vac"), ...marca(per.pendientes, "per"), ...marca(esp.pendientes, "esp")].sort((x, y) => fechaDe(x).localeCompare(fechaDe(y))),
            resueltas: [...marca(esp.resueltas, "esp"), ...marca(per.resueltas, "per"), ...marca(vac.resueltas, "vac")],
          };
          st.yo.por_autorizar = st.eq.pendientes.length;
        })
          .catch(e => { if (e.status === 403) { location.hash = "#inicio"; return; } st.eq = { pendientes: [], resueltas: [], error: e.message }; })
          .finally(() => { st.eqCargando = false; if (location.hash === "#solicitudes" && st.eq) pEquipo(v); });
      }
      return;
    }
    const { pendientes, resueltas, error } = st.eq, a = st.eqAccion;
    const tarjetaPermiso = s => {
      const tarde = s.tipo === "llegar_tarde";
      return `<article class="eq-sol ${a?.clave === s.clave ? "on" : ""}">
          <div class="eq-cab"><span class="ic">${ico(tarde ? "i-reloj" : "i-salir")}</span><span class="txt"><b>${t(s.nombre)}</b><span>${t(s.puesto)}. No. ${t(s.numero)}</span></span><span class="estado espera">Por aprobar</span></div>
          <div class="renglones">
            <div class="renglon"><span>Qué pide</span><b>${t(s.tipo_nombre)}</b></div>
            <div class="renglon"><span>Cuándo</span><b>${diaLargo(s.fecha)}, ${cuandoPh(tarde, s.hora, s.minutos)}</b></div>
            <div class="renglon"><span>Motivo</span><b>${t(s.motivo)}</b></div>
            <div class="renglon"><span>Folio</span><b class="num">${t(s.folio)}</b></div>
          </div>
          ${acciones(s)}
        </article>`;
    };
    const tarjetaEspecial = s => `<article class="eq-sol ${a?.clave === s.clave ? "on" : ""}">
          <div class="eq-cab"><span class="ic">${ico(PERMISOS_ESPECIALES.find(x => x.id === s.tipo)?.ic || "i-doc")}</span><span class="txt"><b>${t(s.nombre)}</b><span>${t(s.puesto)}. No. ${t(s.numero)}</span></span><span class="estado espera">Por aprobar</span></div>
          <div class="renglones">
            <div class="renglon"><span>Qué pide</span><b>Permiso por ${t(s.tipo_nombre.toLowerCase())}</b></div>
            ${s.familiar ? `<div class="renglon"><span>Familiar</span><b>${t(s.familiar)}</b></div>` : ""}
            <div class="renglon"><span>Cuándo</span><b>${fechasPe(s.fechas)}</b></div>
            <div class="renglon"><span>Folio</span><b class="num">${t(s.folio)}</b></div>
          </div>
          ${acciones(s)}
        </article>`;
    const acciones = s => {
      if (a?.clave !== s.clave) return `<div class="eq-acciones"><button class="boton" data-eq="autorizar" data-k="${s.clave}">${ico("i-palomita")}Aprobar</button><button class="boton claro" data-eq="rechazar" data-k="${s.clave}">${ico("i-x")}Rechazar</button></div>`;
      const n = t(s.nombre.split(" ")[0]), env = a.enviando ? "disabled" : "";
      if (s.clase === "esp" && a.tipo === "autorizar") return `<div class="eleccion"><span class="grande">¿Apruebas el permiso por ${t(s.tipo_nombre.toLowerCase())} de ${n} para el ${fechasPe(s.fechas)}?</span><span class="chico">No usa sus vacaciones. ${n} lleva su ${t(s.documento)} a RH.</span></div>
          <div class="eq-acciones"><button class="boton" data-eq="si-autorizar" data-k="${s.clave}" ${env}>${ico("i-palomita")}${a.enviando ? "Enviando…" : "Sí, aprobar"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
      if (s.clase === "per" || s.clase === "esp") {
        const tarde = s.tipo === "llegar_tarde";
        if (a.tipo === "autorizar") return `<div class="eleccion"><span class="grande">¿Apruebas que ${n} ${tarde ? "llegue" : "salga"} ${cuandoPh(tarde, s.hora, s.minutos)} el ${diaLargo(s.fecha)}?</span><span class="chico">Con tu aprobación queda listo y caseta lo ve ese día.</span></div>
          <div class="eq-acciones"><button class="boton" data-eq="si-autorizar" data-k="${s.clave}" ${env}>${ico("i-palomita")}${a.enviando ? "Enviando…" : "Sí, aprobar"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
        return `<p class="campo-titulo">¿Por qué lo rechazas? ${n} verá el motivo en el kiosco.</p>
          <div class="eq-motivos">${MOTIVOS_RECHAZO_PERMISO.map(m => `<button class="fila ${a.motivo === m ? "on" : ""}" data-eq="motivo" data-m="${t(m)}"><span class="txt"><b>${t(m)}</b></span></button>`).join("")}</div>
          <div class="eq-acciones"><button class="boton rojo" data-eq="si-rechazar" data-k="${s.clave}" ${a.motivo && !a.enviando ? "" : "disabled"}>${ico("i-x")}${a.enviando ? "Enviando…" : "Rechazar permiso"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
      }
      if (a.tipo === "autorizar") return `<div class="eleccion"><span class="grande">¿Apruebas ${!esSinGoce(s) ? `${nDias(s.dias)} de vacaciones` : detalleDias(s)} a ${t(s.nombre.split(" ")[0])}?</span><span class="chico">${esSinGoce(s) ? "Los días sin goce no se le pagan. " : ""}Con tu aprobación queda lista y RH la ve en su reporte.</span></div>
        <div class="eq-acciones"><button class="boton" data-eq="si-autorizar" data-k="${s.clave}" ${env}>${ico("i-palomita")}${a.enviando ? "Enviando…" : "Sí, aprobar"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
      return `<p class="campo-titulo">¿Por qué la rechazas? ${t(s.nombre.split(" ")[0])} verá el motivo en el kiosco.</p>
        <div class="eq-motivos">${MOTIVOS_RECHAZO.map(m => `<button class="fila ${a.motivo === m ? "on" : ""}" data-eq="motivo" data-m="${t(m)}"><span class="txt"><b>${t(m)}</b></span></button>`).join("")}</div>
        <div class="eq-acciones"><button class="boton rojo" data-eq="si-rechazar" data-k="${s.clave}" ${a.motivo && !a.enviando ? "" : "disabled"}>${ico("i-x")}${a.enviando ? "Enviando…" : "Rechazar solicitud"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
    };
    v.innerHTML = `<section class="panel panel-pad solicitudes">
      <div class="resumen-fila"><div><b class="num">${pendientes.length}</b>por aprobar</div><div><b class="num">${resueltas.length}</b>resueltas recientemente</div></div>
      ${error ? `<div class="eleccion error"><span class="grande">${t(error)}</span></div>` : ""}
      ${pendientes.length ? pendientes.map(s => s.clase === "per" ? tarjetaPermiso(s) : s.clase === "esp" ? tarjetaEspecial(s) : `
        <article class="eq-sol ${a?.clave === s.clave ? "on" : ""}">
          <div class="eq-cab"><span class="ic">${ico(esSinGoce(s) ? "i-moneda" : "i-sol")}</span><span class="txt"><b>${t(s.nombre)}</b><span>${t(s.puesto)}. No. ${t(s.numero)}</span></span><span class="estado espera">Por aprobar</span></div>
          <div class="renglones">
            <div class="renglon"><span>Qué pide</span><b>${t(s.tipo_nombre || "Vacaciones")}</b></div>
            ${s.tipo === "mixta" ? `<div class="renglon"><span>Sin goce de sueldo</span><b>${s.seguidos === false ? `${nDias(s.dias_sin_goce)}: ${textoDias(s.fechas.slice(s.dias_vacaciones), false)}` : `${nDias(s.dias_sin_goce)}, desde el ${diaLargo(s.sin_goce_desde)}`}</b></div>` : ""}
            <div class="renglon"><span>Fechas</span><b>${s.inicio === s.fin ? diaLargo(s.inicio) : s.seguidos === false ? diasSol(s) : `Del ${diaLargo(s.inicio)} al ${diaLargo(s.fin)}`}</b></div>
            <div class="renglon"><span>Días</span><b class="num">${s.dias}</b></div>
            <div class="renglon"><span>Regresa</span><b>${s.regreso ? diaLargo(s.regreso) : "—"}</b></div>
            <div class="renglon"><span>Folio</span><b class="num">${t(s.folio)}</b></div>
          </div>
          ${acciones(s)}
        </article>`).join("") : `<div class="eleccion"><span class="grande">No tienes solicitudes por aprobar.</span><span class="chico">Cuando alguien de tu equipo solicite vacaciones o un permiso en el kiosco, aparece aquí.</span></div>`}
      ${resueltas.length ? `<h3>Resueltas recientemente</h3><div class="historial">${resueltas.map(s => s.clase === "esp"
        ? `<div class="sol"><span><b>${t(s.nombre)}</b>${t(s.tipo_nombre)}: ${textoDias(s.fechas)}</span><span class="estado ${PH_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>`
        : s.clase === "per"
        ? `<div class="sol"><span><b>${t(s.nombre)}</b>${t(s.tipo_nombre)}: ${diaCorto(s.fecha)}${s.hora ? `, ${t(s.hora)}` : ""}</span><span class="estado ${PH_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>`
        : `<div class="sol"><span><b>${t(s.nombre)}</b>${diasSol(s)}, ${s.dias} ${s.dias === 1 ? "día" : "días"}</span><span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>`).join("")}</div>` : ""}
    </section>`;
    v.onclick = async e => {
      const b = cerca(e, "[data-eq]"); if (!b || b.disabled) return;
      const clave = b.dataset.k, accion = b.dataset.eq;
      if (accion === "autorizar" || accion === "rechazar") st.eqAccion = { clave, tipo: accion, motivo: null };
      else if (accion === "cancelar") st.eqAccion = null;
      else if (accion === "motivo") st.eqAccion.motivo = b.dataset.m;
      else if (accion === "si-autorizar" || accion === "si-rechazar") {
        const sol = pendientes.find(x => x.clave === clave), rechazo = accion === "si-rechazar", esp = sol.clase === "esp", per = sol.clase === "per" || esp, n = sol.nombre.split(" ")[0];
        st.eqAccion.enviando = true; pEquipo(v);
        try {
          await api(`equipo/${esp ? "especiales" : per ? "permisos" : "vacaciones"}/${sol.id}/${rechazo ? "rechazar" : "autorizar"}`, { metodo: "POST", datos: rechazo ? { motivo: st.eqAccion.motivo } : {} });
          aviso(rechazo ? `${per ? "Rechazado" : "Rechazada"}. ${n} verá el motivo en el kiosco.`
            : esp ? `Aprobado. ${n} lo verá en el kiosco.` : per ? `Aprobado. ${n} lo verá en el kiosco y caseta ese día.` : `Aprobada. ${n} lo verá en el kiosco y RH en su reporte.`);
        } catch (err) { aviso(err.message); }
        st.eqAccion = null; st.eq = null;
      }
      pEquipo(v);
    };
  }

  // ---- Menú (comedor): una sola imagen que se abre en la misma ventana que los carteles ----
  // RH sube el menú como imagen (PNG o JPG) desde el panel, en Comunicados. En la maqueta se comparte por
  // localStorage, como los carteles; si no hay ninguno se muestra el de ejemplo.
  const MENU_BASE = { img: "assets/carteles/menu-semana.svg" };
  function menuComedor() {
    try { const g = JSON.parse(localStorage.getItem("kiosko-menu")); if (g && g.img) return g; } catch (e) { /* sin almacenamiento: el de ejemplo */ }
    return MENU_BASE;
  }
  // misma ventana y mismo formato que un cartel de la cinta
  function abrirMenu() {
    $("#cartel-img").src = menuComedor().img; $("#cartel-img").alt = "Menú de la semana";
    $("#cartel-t").textContent = "Menú de la semana"; $("#cartel-f").textContent = "Comedor";
    // el menú se ve grande (usuario, dic. 2026): cubre la pantalla, la imagen va a todo lo ancho y se desplaza hacia arriba
    // y abajo si no cabe; Cerrar va abajo. Los carteles de los avisos siguen como antes
    $("#cartel-abierto").classList.add("grande"); $(".cartel-foto").scrollTop = 0;
    $("#cartel-abierto").hidden = false; $("#cartel-cerrar").focus();
  }

  // ---- Accesos directos: botones en las páginas siguientes del inicio, de 9 en 9 ----
  const ACCESOS = [
    ["i-libro", "Reglamento interior", "Documento vigente"],
    ["i-birrete", "Mis cursos", "Capacitación y constancias DC-3"],
    ["i-maleta", "Vacantes internas", "Posiciones disponibles"],
  ];
  const paginas = $("#paginas");
  const pag1 = paginas.firstElementChild, canalEquipo = $("#canal-equipo"), canalDatos = $('[data-ir="datos"]', pag1);
  const canalEvaluar = $("#canal-evaluar"), canalMiEval = $("#canal-mi-eval"), canalCaseta = $("#canal-caseta");
  const botonAcceso = ([ic, n, d]) => `<button class="canal" data-acceso="${n}"><span class="canal-ic">${ico(ic)}</span><span class="canal-nombre">${n}</span><span class="canal-dato">${d}</span></button>`;
  function armarPaginas() {
    [...paginas.children].slice(1).forEach(p => p.remove());
    $$("[data-relleno]", pag1).forEach(b => b.remove());
    if (esJefe()) pag1.insertBefore(canalEquipo, canalDatos); else canalEquipo.remove();
    // evaluación de desempeño: "Evaluar a mi equipo" para quien tiene gente a evaluar; "Mi evaluación" cuando su jefe ya la envió
    if (st.yo?.por_evaluar != null) pag1.insertBefore(canalEvaluar, canalDatos); else canalEvaluar.remove();
    if (st.yo?.evaluacion) pag1.insertBefore(canalMiEval, canalDatos); else canalMiEval.remove();
    // perfil caseta (lo da el super admin en el panel): un cuadro más, solo para consultar
    if (st.yo?.caseta) pag1.insertBefore(canalCaseta, canalDatos); else canalCaseta.remove();
    // si hay más de 9 fijos, los últimos pasan a la página 2, antes de los accesos directos
    const sobran = [...pag1.children].slice(9);
    sobran.forEach(b => b.remove());
    const libres = Math.max(0, 9 - pag1.children.length);
    // los huecos de la página 1 se llenan con los primeros accesos directos
    ACCESOS.slice(0, libres).forEach(a => { pag1.insertAdjacentHTML("beforeend", botonAcceso(a)); pag1.lastElementChild.dataset.relleno = ""; });
    const resto = [...sobran, ...ACCESOS.slice(libres)];
    for (let i = 0; i < resto.length; i += 9) {
      const pag = document.createElement("div");
      pag.className = "canales"; pag.setAttribute("aria-label", `Página ${paginas.children.length + 1}`);
      resto.slice(i, i + 9).forEach(x => x.nodeType ? pag.appendChild(x) : pag.insertAdjacentHTML("beforeend", botonAcceso(x)));
      paginas.appendChild(pag);
    }
    $("#pag-puntos").innerHTML = [...paginas.children].map((_, i) => `<button data-pag="${i}" aria-label="Página ${i + 1}"></button>`).join("");
  }
  const paginaActual = () => Math.round(paginas.scrollTop / Math.max(1, paginas.clientHeight));
  function pintarPaginador() {
    const n = paginas.children.length, i = paginaActual(), ultima = i >= n - 1;
    $$("#pag-puntos button").forEach((d, j) => d.classList.toggle("on", j === i));
    $("#pag-btn").classList.toggle("arriba", ultima);
    $("#pag-txt").textContent = ultima ? "Volver" : "Más opciones";
  }
  // salto rápido de página: 220 ms con frenado al final (el scroll suave del navegador es más lento)
  function irPagina(i) {
    const desde = paginas.scrollTop, hasta = i * paginas.clientHeight;
    if (reducir) { paginas.scrollTop = hasta; return; }
    paginas.style.scrollSnapType = "none";
    const t0 = performance.now();
    requestAnimationFrame(function paso(t) {
      const k = Math.min(1, (t - t0) / 220), e = 1 - Math.pow(1 - k, 3);
      paginas.scrollTop = desde + (hasta - desde) * e;
      if (k < 1) requestAnimationFrame(paso); else { paginas.style.scrollSnapType = ""; pintarPaginador(); }
    });
  }
  paginas.addEventListener("scroll", pintarPaginador, { passive: true });
  $("#pag-btn").addEventListener("click", () => { const i = paginaActual(); irPagina(i >= paginas.children.length - 1 ? 0 : i + 1); });
  $("#pag-puntos").addEventListener("click", e => { const b = cerca(e, "[data-pag]"); if (b) irPagina(+b.dataset.pag); });
  $("#v-inicio").addEventListener("click", e => { const b = cerca(e, "[data-acceso]"); if (b) aviso(`Maqueta: aquí se abre "${b.dataset.acceso}" en la intranet de la planta.`); });

  // ---- Votar: compañero y supervisor destacado del mes ----
  // Se vota por cualquier persona de la plantilla: escribe su nombre en el teclado y la elige de la lista.
  // Quien tiene gente a cargo es supervisor: solo sale en "Supervisor destacado"; los demás, en "Compañero destacado".
  const CATEGORIAS_VOTO = [
    { id: "companero", n: "Compañero destacado", d: "Un compañero que se distinguió este mes", pregunta: "¿Quién es tu compañero destacado?", otra: "Si tiene gente a cargo, búscalo en Supervisor destacado." },
    { id: "supervisor", n: "Supervisor destacado", d: "Un supervisor que apoyó a su equipo", pregunta: "¿Quién es tu supervisor destacado?", otra: "Aquí solo aparece quien tiene gente a cargo." },
  ];
  const LETRAS = ["QWERTYUIOP", "ASDFGHJKLÑ", "ZXCVBNM"];
  st.voto = null; st.votoCat = null; st.votoQ = ""; st.votoRes = null; st.votoPor = null; st.votoListo = null; st.votoEnviando = false;
  let votoBuscaT, votoBuscaN = 0;
  function cargarVotos(v) {
    api("votos").then(d => { st.voto = d; pintarVotoIns(); if (v && location.hash === "#votar" && !st.votoCat && !st.votoListo) pVotar(v); })
      .catch(e => { if (e.status !== 401) aviso(e.message); });
  }
  function pVotar(v) {
    if (!st.voto) { v.innerHTML = `<div class="documentos"><p class="saldo-nota">Cargando…</p></div>`; cargarVotos(v); return; }
    const cat = CATEGORIAS_VOTO.find(c => c.id === st.votoCat);
    const votos = st.voto.votos || {};
    const pendiente = CATEGORIAS_VOTO.find(c => !votos[c.id]);
    const persona = st.votoPor;
    if (st.votoListo) {
      const c = CATEGORIAS_VOTO.find(x => x.id === st.votoListo.categoria);
      v.innerHTML = `<section class="panel listo anim">${palomita}
        <h2>¡Gracias por votar!</h2>
        <div class="folio">Folio<b class="num">${t(st.votoListo.folio)}</b></div>
        <p>Tu voto por ${t(st.votoListo.nombre)} como ${c.n.toLowerCase()} quedó registrado.</p>
        <div class="acciones">${pendiente ? `<button class="boton claro" data-votar="${pendiente.id}">${ico("i-estrella")}Votar por ${pendiente.n.toLowerCase()}</button>` : ""}<button class="boton" id="voto-inicio">${ico("i-casa")}Ir al inicio</button></div></section>`;
    } else if (persona) v.innerHTML = `<section class="panel listo">
        <span class="ic grande-ic">${ico("i-estrella")}</span>
        <h2>¿Votar por ${t(persona.nombre)} como ${cat.n.toLowerCase()}?</h2>
        <p>Solo tienes un voto por categoría cada mes y no se puede cambiar.</p>
        <div class="acciones"><button class="boton claro" id="voto-cancelar">Cambiar</button><button class="boton" id="voto-confirmar" ${st.votoEnviando ? "disabled" : ""}>${ico("i-palomita")}${st.votoEnviando ? "Enviando…" : "Confirmar voto"}</button></div></section>`;
    else if (cat) {
      v.innerHTML = `<div class="votar-buscar">
        <section class="panel votar-izq">
          <h2 class="doc-pregunta">${cat.pregunta}</h2>
          <div class="campo-busca" aria-live="polite"><span id="voto-q"></span><i class="cursor"></i><small id="voto-ph">Escribe su nombre</small></div>
          <div class="teclado-letras" id="voto-teclado">
            ${LETRAS.map(f => `<div class="fila-teclas">${[...f].map(l => `<button class="tecla tecla-letra" data-letra="${l}">${l}</button>`).join("")}</div>`).join("")}
            <div class="fila-teclas"><button class="tecla tecla-espacio" data-letra=" ">Espacio</button><button class="tecla tecla-borrar" id="voto-borrar" aria-label="Borrar">${ico("i-borrar")}</button><button class="tecla tecla-limpiar" id="voto-limpiar">Limpiar</button></div>
          </div>
        </section>
        <section class="panel votar-der">
          <h3>${cat.n}</h3>
          <div class="voto-res" id="voto-res"></div>
          <button class="boton claro chico" id="voto-atras">${ico("i-izq")}Cambiar categoría</button>
        </section>
      </div>`;
      pintarVotoBusqueda(v);
    } else v.innerHTML = `<div class="documentos votar-cats">
        <h2 class="doc-pregunta">Votación de ${t(st.voto.mes)}</h2>
        <div class="cuadros">${CATEGORIAS_VOTO.map(c => `
          <button class="canal" data-votar="${c.id}" ${votos[c.id] ? "disabled" : ""}><span class="canal-ic">${ico("i-estrella")}</span><span class="canal-nombre">${c.n}</span>
            ${votos[c.id] ? `<span class="canal-dato tiempo">Ya votaste por ${t(votos[c.id].nombre)}</span>` : `<span class="canal-dato">${c.d}</span><span class="canal-dato tiempo">Pendiente</span>`}</button>`).join("")}</div>
        <p class="saldo-nota">Puedes votar por cualquier persona de la planta. Un voto por categoría cada mes.</p>
      </div>`;
    v.onclick = async e => {
      const c = cerca(e, "[data-votar]");
      if (c && !c.disabled) { st.votoCat = c.dataset.votar; st.votoQ = ""; st.votoRes = null; st.votoPor = null; st.votoListo = null; return pVotar(v); }
      const l = cerca(e, "[data-letra]");
      if (l) return escribirVoto(v, st.votoQ + l.dataset.letra);
      if (cerca(e, "#voto-borrar")) return escribirVoto(v, st.votoQ.slice(0, -1));
      if (cerca(e, "#voto-limpiar")) return escribirVoto(v, "");
      const p = cerca(e, "[data-persona]");
      if (p) { st.votoPor = (st.votoRes || []).find(x => String(x.id) === p.dataset.persona) || null; return pVotar(v); }
      if (cerca(e, "#voto-confirmar") && !st.votoEnviando) {
        st.votoEnviando = true; pVotar(v);
        try {
          const r = await api("votos", { metodo: "POST", datos: { categoria: cat.id, nominado_id: persona.id } });
          st.voto.votos = { ...votos, [cat.id]: { folio: r.folio, nombre: r.nombre } };
          st.votoListo = r; st.votoCat = null; st.votoPor = null; pintarVotoIns();
        } catch (err) {
          if (err.status === 401) return;
          aviso(err.message);
          if (err.status === 422) { st.votoPor = null; cargarVotos(); }
        } finally { st.votoEnviando = false; }
        return location.hash === "#votar" && pVotar(v);
      }
      if (cerca(e, "#voto-cancelar")) { st.votoPor = null; return pVotar(v); }
      if (cerca(e, "#voto-atras")) { st.votoCat = null; return pVotar(v); }
      if (cerca(e, "#voto-inicio")) { st.votoListo = null; location.hash = "#inicio"; }
    };
  }
  // al escribir solo cambia el campo y la lista; la búsqueda sale al servidor un momento después de la última tecla
  function escribirVoto(v, q) {
    st.votoQ = q.replace(/^\s+/, "").replace(/\s{2,}/g, " ").slice(0, 40);
    clearTimeout(votoBuscaT);
    const n = ++votoBuscaN;
    if (st.votoQ.trim().length < 2) { st.votoRes = null; return pintarVotoBusqueda(v); }
    st.votoRes = "buscando"; pintarVotoBusqueda(v);
    votoBuscaT = setTimeout(() => {
      api("votos/buscar?" + new URLSearchParams({ categoria: st.votoCat, q: st.votoQ.trim() }))
        .then(d => { if (n === votoBuscaN) { st.votoRes = d.personas || []; pintarVotoBusqueda(v); } })
        .catch(e => { if (n === votoBuscaN && e.status !== 401) { st.votoRes = null; pintarVotoBusqueda(v); aviso(e.message); } });
    }, 150);
  }
  function pintarVotoBusqueda(v) {
    const q = $("#voto-q", v), res = $("#voto-res", v);
    if (!q || !res) return;
    const cat = CATEGORIAS_VOTO.find(c => c.id === st.votoCat);
    q.textContent = st.votoQ; $("#voto-ph", v).hidden = !!st.votoQ;
    if (st.votoRes === "buscando") res.innerHTML = `<p class="voto-nota">Buscando…</p>`;
    else if (!st.votoRes) res.innerHTML = `<p class="voto-nota">Escribe al menos dos letras de su nombre o apellido y elige a la persona de la lista.</p>`;
    else if (!st.votoRes.length) res.innerHTML = `<p class="voto-nota"><b>No encontramos a nadie con ese nombre.</b>${cat.otra}</p>`;
    else res.innerHTML = st.votoRes.map(x => `<button class="fila voto-persona" data-persona="${x.id}">
        <span class="voto-persona-txt"><b>${t(x.nombre)}</b></span>${ico("i-der")}</button>`).join("");
  }
  // teclado físico (pruebas y terminales que lo tengan): escribe en la búsqueda de Votar
  document.addEventListener("keydown", e => {
    const v = $("#v-gen");
    if (location.hash !== "#votar" || !st.votoCat || st.votoPor || st.votoListo || !v || !$("#voto-q", v) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === "Backspace") { e.preventDefault(); escribirVoto(v, st.votoQ.slice(0, -1)); }
    else if (/^[a-zA-ZñÑáéíóúÁÉÍÓÚüÜ ]$/.test(e.key)) { e.preventDefault(); escribirVoto(v, st.votoQ + e.key.toUpperCase()); }
  });
  // la insignia del mosaico desaparece cuando ya votó en las dos categorías
  function pintarVotoIns() { $("#canal-votar-ins").hidden = !!st.voto && CATEGORIAS_VOTO.every(c => (st.voto.votos || {})[c.id]); }

  // ---- Evaluación de desempeño (una vez al año) ----
  // El jefe evalúa a su gente que no es administrativa (también desde su computadora) y la envía; el empleado
  // la lee y la confirma aquí; RH la imprime ya llena para firmar. Las calificaciones salen desenfocadas
  // hasta que la persona confirma que nadie más está viendo la pantalla.
  const ESTADOS_EV = { sin_iniciar: "Por evaluar", borrador: "A medias", enviada: "Falta que la confirme", confirmada: "Confirmada, RH la imprime", impresa: "Impresa, para firmar en RH" };
  const PASOS_EV = ["Metas", "Comportamientos", "Desarrollo", "Revisar y enviar"];
  st.privadoOk = false; st.evEq = null; st.ev = null; st.evPaso = 0; st.evEnviar = false; st.evListo = null; st.evGuardado = "";
  st.evMia = null; st.evMiaConf = false; st.evMiaListo = false;
  let evGuardaT = null, evGuardaN = 0;

  // cortina: el contenido se dibuja desenfocado y sin poder tocarse hasta confirmar que nadie más ve la pantalla
  function privado(html) {
    if (st.privadoOk) return `<div class="privado">${html}</div>`;
    return `<div class="privado tapado"><div class="privado-cont" aria-hidden="true" inert>${html}</div>
      <div class="cortina" role="dialog" aria-label="Información privada"><span class="ic grande-ic">${ico("i-ojo-no")}</span>
        <h2>Información privada</h2><p>Esta pantalla muestra calificaciones de desempeño. Antes de continuar, revisa que nadie más esté viendo tu pantalla.</p>
        <button class="boton" data-privado-ok>${ico("i-ojo")}Nadie más está viendo</button></div></div>`;
  }
  const btnOcultar = `<button class="boton claro chico" data-privado-tapar>${ico("i-ojo-no")}Ocultar</button>`;
  document.addEventListener("click", e => {
    const ok = e.target.closest("[data-privado-ok]"), tapar = e.target.closest("[data-privado-tapar]");
    if (!ok && !tapar) return;
    st.privadoOk = !!ok; cerrarTecladoTexto();
    const gen = PANTALLAS[(location.hash || "").slice(1)];
    if (gen) gen.pintar($("#v-gen"));
  });

  const promedio = v => { const n = v.filter(x => x != null); return n.length ? Math.round(n.reduce((a, b) => a + b, 0) / n.length * 100) / 100 : null; };
  const fmtProm = p => p == null ? "—" : p.toFixed(2).replace(".", ",");
  const nivelDe = (p, escala) => p == null ? "" : (escala.find(e => e.n === Math.round(p)) || {}).corto || "";
  function promediosEv(ev) {
    const pm = promedio(ev.metas.map(m => m.calif)), pc = promedio(Object.values(ev.conductas || {}).map(c => c?.calif ?? null));
    return { metas: pm, conductas: pc, final: pm != null && pc != null ? Math.round((pm + pc) / 2 * 100) / 100 : pm ?? pc };
  }
  function cajaPromedios(f, p) {
    return `<div class="ev-proms">
      <div><span>Sección I, metas</span><b class="num">${fmtProm(p.metas)}</b><small>${nivelDe(p.metas, f.escala_metas)}</small></div>
      <div><span>Sección II, comportamientos</span><b class="num">${fmtProm(p.conductas)}</b><small>${nivelDe(p.conductas, f.escala_conductas)}</small></div>
      <div class="final"><span>Calificación final</span><b class="num">${fmtProm(p.final)}</b><small>${nivelDe(p.final, f.escala_metas)}</small></div>
    </div>`;
  }
  const chipCalif = (c, escala) => c == null ? `<span class="ev-chip vacio">Sin calificar</span>` : `<span class="ev-chip c${c}"><b>${c}</b>${t(escala.find(e => e.n === c)?.corto)}</span>`;

  // la evaluación tal cual, sin poder cambiarla (la ve el empleado, y el jefe después de enviarla)
  function vistaEvaluacion(f, ev, quien) {
    const p = { metas: ev.promedio_metas, conductas: ev.promedio_conductas, final: ev.promedio_final };
    const renglon = (titulo, c, escala, coment, extra = "") => `<div class="ev-renglon"><div><b>${titulo}</b>${extra}${coment ? `<p>${t(coment)}</p>` : ""}</div>${chipCalif(c, escala)}</div>`;
    return `<div class="ev-vista">
      ${quien ? `<p class="saldo-nota">${quien}</p>` : ""}
      ${cajaPromedios(f, p)}
      <section class="panel ev-sec"><h3>Sección I. Metas de desempeño</h3>${ev.metas.map(m => renglon(t(m.nombre), m.calif, f.escala_metas, m.comentario)).join("")}</section>
      <section class="panel ev-sec"><h3>Sección II. Comportamientos de Visteon</h3>${f.conductas.map(c => renglon(`${c.clave}) ${t(c.titulo)}`, ev.conductas[c.clave]?.calif ?? null, f.escala_conductas, ev.conductas[c.clave]?.comentario, `<small>${t(c.lema)}</small>`)).join("")}</section>
      <section class="panel ev-sec"><h3>Sección III. Metas de desarrollo</h3><p class="ev-texto">${ev.desarrollo ? t(ev.desarrollo) : "Sin comentarios."}</p></section>
      <section class="panel ev-sec"><h3>Sección IV. Comentarios generales</h3><p class="ev-texto">${ev.comentario_final ? t(ev.comentario_final) : "Sin comentarios."}</p></section>
    </div>`;
  }

  // ---------- el jefe ----------
  function cargarEquipoEv(v) {
    api("evaluaciones/equipo").then(d => { st.evEq = d; if (location.hash === "#evaluar" && !st.ev) pEvaluar(v); })
      .catch(e => { if (e.status !== 401) { aviso(e.message); st.evEq = { error: e.message, personas: [] }; if (location.hash === "#evaluar") pEvaluar(v); } });
  }
  function pEvaluar(v) {
    if (!st.evEq) { v.innerHTML = `<div class="documentos"><p class="saldo-nota">Cargando…</p></div>`; cargarEquipoEv(v); return; }
    const f = st.evEq.formato;
    if (st.evListo) {
      v.innerHTML = `<section class="panel listo anim">${palomita}<h2>Evaluación enviada</h2>
        <div class="folio">Folio<b class="num">${t(st.evListo.folio)}</b></div>
        <p>${t(st.evListo.nombre)} ya la puede ver en el kiosco para confirmarla. Después, RH la imprime para firmarla.</p>
        <div class="acciones"><button class="boton claro" data-ev-lista>${ico("i-lista")}Evaluar a otra persona</button><button class="boton" data-ev-inicio>${ico("i-casa")}Ir al inicio</button></div></section>`;
    } else if (st.ev && st.ev.evaluacion.estado !== "borrador") {
      const ev = st.ev.evaluacion;
      v.innerHTML = privado(`<div class="eval">
        <div class="eval-barra"><button class="boton claro chico" data-ev-lista>${ico("i-izq")}Mi equipo</button>
          <div class="eval-quien"><b>${t(st.ev.persona.nombre)}</b><small>${ESTADOS_EV[ev.estado]}. Folio ${t(ev.folio)}</small></div>${btnOcultar}</div>
        ${vistaEvaluacion(f, ev)}</div>`);
    } else if (st.ev) v.innerHTML = privado(formularioEv(f));
    else {
      const ps = st.evEq.personas, hechas = ps.filter(p => !["sin_iniciar", "borrador"].includes(p.estado)).length;
      v.innerHTML = privado(`<div class="eval-lista">
        <div class="eval-cab"><div><h2 class="doc-pregunta">Evaluación de desempeño ${t(st.evEq.anio)}</h2>
          <p class="saldo-nota">${ps.length ? `${hechas} de ${ps.length} enviadas. Se evalúa a tu gente que no es administrativa.` : ""}</p></div>${btnOcultar}</div>
        ${ps.length ? `<div class="filas">${ps.map(p => `<button class="fila eval-persona" data-ev-persona="${p.id}">
            <span class="voto-persona-txt"><b>${t(p.nombre)}</b><small>${t(p.puesto)}</small></span>
            <span class="estado-ev e-${p.estado}">${ESTADOS_EV[p.estado]}</span>${ico("i-der")}</button>`).join("")}</div>`
          : `<p class="voto-nota">${st.evEq.error ? t(st.evEq.error) : "No tienes personas a evaluar. Solo se evalúa al personal que no es administrativo."}</p>`}
      </div>`);
    }
    v.onclick = async e => {
      const per = cerca(e, "[data-ev-persona]");
      if (per) {
        try { const d = await api("evaluaciones/equipo/" + per.dataset.evPersona); st.ev = { persona: d.persona, evaluacion: d.evaluacion }; st.evPaso = 0;
          if (d.evaluacion.estado === "borrador" && !d.evaluacion.metas.length) d.evaluacion.metas.push({ nombre: "", calif: null, comentario: null }); /* empieza con un renglón para escribir */ st.evEnviar = false; st.evGuardado = ""; }
        catch (err) { if (err.status !== 401) aviso(err.message); return; }
        v.scrollTop = 0; return pEvaluar(v);
      }
      if (cerca(e, "[data-ev-lista]")) { await guardarEv(true); st.ev = null; st.evListo = null; st.evEq = null; cerrarTecladoTexto(); v.scrollTop = 0; return pEvaluar(v); }
      if (cerca(e, "[data-ev-inicio]")) { st.evListo = null; location.hash = "#inicio"; return; }
      if (!st.ev || st.ev.evaluacion.estado !== "borrador") return;
      const ev = st.ev.evaluacion;
      const cal = cerca(e, "[data-calif]");
      if (cal) {
        const item = cal.closest("[data-meta],[data-conducta]"), n = +cal.dataset.calif;
        if (item.dataset.meta != null) ev.metas[+item.dataset.meta].calif = n;
        else (ev.conductas[item.dataset.conducta] ||= { calif: null, comentario: null }).calif = n;
        $$("[data-calif]", item).forEach(b => { b.classList.toggle("on", +b.dataset.calif === n); b.setAttribute("aria-pressed", String(+b.dataset.calif === n)); });
        item.classList.add("hecho");
        return programarGuardado();
      }
      const ejemplo = cerca(e, "[data-ev-ejemplo]");
      if (ejemplo) { ev.metas[+ejemplo.closest("[data-meta]").dataset.meta].nombre = ejemplo.dataset.evEjemplo; pEvaluar(v); return programarGuardado(); }
      if (cerca(e, "[data-ev-agregar]")) { ev.metas.push({ nombre: "", calif: null, comentario: null }); pEvaluar(v); $$("[data-meta] input", v).pop()?.focus(); return programarGuardado(); }
      const quitar = cerca(e, "[data-ev-quitar]");
      if (quitar) { ev.metas.splice(+quitar.dataset.evQuitar, 1); pEvaluar(v); return programarGuardado(); }
      const paso = cerca(e, "[data-ev-paso]");
      if (paso) return irPasoEv(v, +paso.dataset.evPaso);
      if (cerca(e, "[data-ev-sig]")) return irPasoEv(v, st.evPaso + 1);
      if (cerca(e, "[data-ev-ant]")) return irPasoEv(v, st.evPaso - 1);
      if (cerca(e, "[data-ev-enviar]")) { st.evEnviar = true; return pEvaluar(v); }
      if (cerca(e, "[data-ev-no-enviar]")) { st.evEnviar = false; return pEvaluar(v); }
      if (cerca(e, "[data-ev-si-enviar]")) {
        const b = cerca(e, "[data-ev-si-enviar]"); b.disabled = true; b.textContent = "Enviando…";
        clearTimeout(evGuardaT);
        try {
          const d = await api(`evaluaciones/equipo/${st.ev.persona.id}/enviar`, { metodo: "POST", datos: datosEv(ev) });
          st.evListo = { folio: d.evaluacion.folio, nombre: st.ev.persona.nombre }; st.ev = null; st.evEnviar = false;
          if (st.yo && st.yo.por_evaluar) st.yo.por_evaluar--;
        } catch (err) {
          if (err.status === 401) return;
          aviso(err.message); st.evEnviar = false;
          if (err.datos?.faltantes) ev.faltantes = err.datos.faltantes;
        }
        cerrarTecladoTexto(); v.scrollTop = 0;
        return location.hash === "#evaluar" && pEvaluar(v);
      }
    };
    v.oninput = e => {
      if (location.hash !== "#evaluar" || !st.ev || st.ev.evaluacion.estado !== "borrador") return;
      const ev = st.ev.evaluacion, el = e.target, item = el.closest("[data-meta],[data-conducta]");
      if (el.dataset.campo === "desarrollo" || el.dataset.campo === "comentario_final") ev[el.dataset.campo] = el.value;
      else if (item?.dataset.meta != null) ev.metas[+item.dataset.meta][el.dataset.campo] = el.value;
      else if (item) (ev.conductas[item.dataset.conducta] ||= { calif: null, comentario: null })[el.dataset.campo] = el.value;
      programarGuardado();
    };
  }
  function irPasoEv(v, n) {
    if (n < 0 || n >= PASOS_EV.length) return;
    st.evPaso = n; st.evEnviar = false; cerrarTecladoTexto();
    guardarEv(true); pEvaluar(v); v.scrollTop = 0;
  }
  const datosEv = ev => ({
    metas: ev.metas.map(m => ({ nombre: m.nombre || null, calif: m.calif, comentario: m.comentario || null })),
    conductas: ev.conductas, desarrollo: ev.desarrollo || null, comentario_final: ev.comentario_final || null,
  });
  function marcarGuardado(txt) { st.evGuardado = txt; const g = $("#ev-guardado"); if (g) g.textContent = txt; }
  function programarGuardado() { marcarGuardado("Sin guardar"); clearTimeout(evGuardaT); evGuardaT = setTimeout(() => guardarEv(), 1200); }
  // se guarda sola mientras la llena: si se cierra la sesión, no pierde lo que llevaba
  async function guardarEv(soloSiHayCambios = false) {
    clearTimeout(evGuardaT);
    if (!st.ev || st.ev.evaluacion.estado !== "borrador" || (soloSiHayCambios && st.evGuardado !== "Sin guardar")) return;
    const ev = st.ev.evaluacion, id = st.ev.persona.id, n = ++evGuardaN;
    marcarGuardado("Guardando…");
    try {
      const d = await api("evaluaciones/equipo/" + id, { metodo: "PUT", datos: datosEv(ev) });
      if (n !== evGuardaN || st.ev?.persona.id !== id) return;
      ev.faltantes = d.evaluacion.faltantes; marcarGuardado("Guardado");
      if (st.evPaso === 3 && location.hash === "#evaluar" && !st.evEnviar) pintarRevisionEv();
    } catch (err) { if (n === evGuardaN && err.status !== 401) marcarGuardado("No se pudo guardar"); }
  }
  // en "Revisar" los promedios y lo que falta se actualizan sin redibujar la pantalla
  function pintarRevisionEv() { const r = $("#ev-revision"); if (r) r.innerHTML = revisionEv(st.evEq.formato, st.ev.evaluacion); }

  function botonesCalif(escala, c) {
    return `<div class="califs" role="group" aria-label="Calificación">${escala.map(e => `<button class="calif${c === e.n ? " on" : ""}" data-calif="${e.n}" aria-pressed="${c === e.n}" title="${t(e.largo)}"><b>${e.n}</b><span>${t(e.corto)}</span></button>`).join("")}</div>`;
  }
  const campoTxt = (campo, valor, ph, filas = 2, max = 600) => `<textarea class="ev-coment" data-campo="${campo}" data-teclado rows="${filas}" maxlength="${max}" placeholder="${ph}">${valor ? t(valor) : ""}</textarea>`;
  function formularioEv(f) {
    const ev = st.ev.evaluacion, paso = st.evPaso;
    let cuerpo;
    if (paso === 0) {
      const usados = ev.metas.map(m => (m.nombre || "").trim().toLowerCase());
      const ejemplos = f.metas_ejemplo.filter(x => !usados.includes(x.toLowerCase()));
      cuerpo = `<p class="saldo-nota">Escribe hasta ${f.metas_max} métricos alineados a su puesto y califica cada uno del 1 (excelente) al 5 (mal desempeño). Los comentarios son opcionales.</p>
      ${ev.metas.map((m, i) => `<section class="ev-item${m.calif && m.nombre ? " hecho" : ""}" data-meta="${i}">
        <div class="ev-item-cab"><input class="ev-nombre" data-campo="nombre" data-teclado maxlength="80" placeholder="Meta ${i + 1}: escribe el métrico" value="${m.nombre ? t(m.nombre) : ""}"><button class="boton claro mini-ev" data-ev-quitar="${i}">Quitar</button></div>
        ${!m.nombre && ejemplos.length ? `<div class="ev-ejemplos"><span>Ejemplos:</span>${ejemplos.map(x => `<button class="boton claro mini-ev" data-ev-ejemplo="${t(x)}">${t(x)}</button>`).join("")}</div>` : ""}
        ${botonesCalif(f.escala_metas, m.calif)}${campoTxt("comentario", m.comentario, "Comentarios (opcional)")}</section>`).join("")}
      ${ev.metas.length < f.metas_max ? `<button class="boton claro chico" data-ev-agregar>${ico("i-signo-mas")}${ev.metas.length ? "Agregar otra meta" : "Agregar una meta"} (${ev.metas.length} de ${f.metas_max})</button>` : ""}`;
    }
    else if (paso === 1) cuerpo = `<p class="saldo-nota">Califica del 1 (excelencia) al 5 (mal desempeño) cada comportamiento de Visteon.</p>
      ${f.conductas.map(c => { const r = ev.conductas[c.clave] || {}; return `<section class="ev-item${r.calif ? " hecho" : ""}" data-conducta="${c.clave}">
        <div class="ev-item-cab"><h3>${c.clave}) ${t(c.titulo)}<small>${t(c.lema)}</small></h3></div>
        <ul class="ev-puntos">${c.puntos.map(p => `<li>${t(p)}</li>`).join("")}</ul>
        ${botonesCalif(f.escala_conductas, r.calif ?? null)}${campoTxt("comentario", r.comentario, "Comentarios (opcional)")}</section>`; }).join("")}`;
    else if (paso === 2) cuerpo = `<section class="ev-item"><div class="ev-item-cab"><h3>Metas de desarrollo<small>Habilidades o conocimientos que le hacen falta, o que le ayudan a lograr sus metas y desarrollarse para puestos futuros.</small></h3></div>
        ${campoTxt("desarrollo", ev.desarrollo, "Escribe aquí (opcional)", 4, 1500)}</section>
      <section class="ev-item"><div class="ev-item-cab"><h3>Comentarios generales</h3></div>${campoTxt("comentario_final", ev.comentario_final, "Escribe aquí (opcional)", 3, 1000)}</section>`;
    else if (st.evEnviar) cuerpo = `<section class="panel listo"><span class="ic grande-ic">${ico("i-portapapeles")}</span>
        <h2>¿Enviar la evaluación de ${t(st.ev.persona.nombre)}?</h2>
        <p>Ya no se podrá cambiar. La verá en el kiosco para confirmarla y después RH la imprimirá para firmarla.</p>
        <div class="acciones"><button class="boton claro" data-ev-no-enviar>Seguir revisando</button><button class="boton" data-ev-si-enviar>${ico("i-palomita")}Enviar</button></div></section>`;
    else cuerpo = `<div id="ev-revision">${revisionEv(f, ev)}</div>`;
    return `<div class="eval">
      <div class="eval-barra">
        <button class="boton claro chico" data-ev-lista>${ico("i-izq")}Mi equipo</button>
        <div class="eval-quien"><b>${t(st.ev.persona.nombre)}</b><small>${t(st.ev.persona.puesto)}. No. ${t(st.ev.persona.numero)}</small></div>
        <span class="eval-guardado" id="ev-guardado" aria-live="polite">${st.evGuardado}</span>${btnOcultar}
      </div>
      <ol class="eval-pasos">${PASOS_EV.map((p, i) => `<li><button class="${i === paso ? "on" : ""}" data-ev-paso="${i}" ${i === paso ? 'aria-current="step"' : ""}><b>${i + 1}</b>${p}</button></li>`).join("")}</ol>
      <div class="eval-cuerpo">${cuerpo}</div>
      ${st.evEnviar ? "" : `<div class="eval-pie">${paso > 0 ? `<button class="boton claro" data-ev-ant>${ico("i-izq")}Anterior</button>` : "<span></span>"}
        ${paso < 3 ? `<button class="boton" data-ev-sig>Siguiente${ico("i-der")}</button>` : ""}</div>`}
    </div>`;
  }
  function revisionEv(f, ev) {
    const falta = ev.faltantes || [];
    return `${cajaPromedios(f, promediosEv(ev))}
      ${falta.length ? `<div class="ev-falta"><b>Para enviarla falta:</b><ul>${falta.map(x => `<li>${t(x)}</li>`).join("")}</ul></div>`
        : `<p class="saldo-nota">Todo calificado. Revisa los promedios y envíala cuando estés listo.</p>`}
      <button class="boton" data-ev-enviar ${falta.length ? "disabled" : ""}>${ico("i-palomita")}Enviar a ${t(st.ev.persona.nombre)}</button>`;
  }

  // ---------- el empleado ----------
  function pMiEval(v) {
    if (!st.evMia) {
      v.innerHTML = `<div class="documentos"><p class="saldo-nota">Cargando…</p></div>`;
      api("evaluaciones/mia").then(d => { st.evMia = d; if (location.hash === "#mi-evaluacion") pMiEval(v); }).catch(e => { if (e.status !== 401) aviso(e.message); });
      return;
    }
    const ev = st.evMia.evaluacion, f = st.evMia.formato;
    if (!ev) v.innerHTML = `<section class="panel listo"><span class="ic grande-ic">${ico("i-portapapeles")}</span><h2>Tu evaluación de desempeño ${t(st.evMia.anio)} está pendiente</h2>
        <p>${st.evMia.jefe ? `Te evalúa <b>${t(st.evMia.jefe)}</b>. ` : ""}Cuando la envíe, aparecerá aquí para que la leas y confirmes que la leíste. Después pasas a RH a firmarla.</p>
        <div class="acciones"><button class="boton" data-ev-inicio>${ico("i-casa")}Ir al inicio</button></div></section>`;
    else if (st.evMiaListo) v.innerHTML = `<section class="panel listo anim">${palomita}<h2>¡Listo!</h2>
        <p>Confirmaste que leíste tu evaluación. Pasa a RH a firmarla.</p>
        <div class="acciones"><button class="boton" data-ev-inicio>${ico("i-casa")}Ir al inicio</button></div></section>`;
    else if (st.evMiaConf) v.innerHTML = `<section class="panel listo"><span class="ic grande-ic">${ico("i-portapapeles")}</span>
        <h2>¿Confirmas que leíste tu evaluación?</h2><p>Después RH la imprime para que pases a firmarla.</p>
        <div class="acciones"><button class="boton claro" data-ev-volver>Volver a leerla</button><button class="boton" data-ev-confirmar-si>${ico("i-palomita")}Confirmar</button></div></section>`;
    else {
      const pie = ev.estado === "enviada"
        ? `<div class="eval-confirmar"><p>Léela completa. Al confirmar, RH la imprime para que la firmes.</p><button class="boton" data-ev-confirmar>${ico("i-palomita")}Confirmo que la leí</button></div>`
        : `<div class="eval-confirmar hecha">${ico("i-palomita")}<p>${ev.estado === "impresa" ? "RH ya la imprimió: pasa a firmarla." : `La confirmaste el ${fechaLarga(ev.confirmada)}. Pasa a RH a firmarla.`}</p></div>`;
      v.innerHTML = privado(`<div class="eval">
        <div class="eval-barra"><div class="eval-quien"><b>Evaluación de desempeño ${t(st.evMia.anio)}</b><small>Te evaluó ${t(ev.evaluador)}. Folio ${t(ev.folio)}</small></div>${btnOcultar}</div>
        ${vistaEvaluacion(f, ev)}${pie}</div>`);
    }
    v.oninput = null;
    v.onclick = async e => {
      if (cerca(e, "[data-ev-confirmar]")) { st.evMiaConf = true; v.scrollTop = 0; return pMiEval(v); }
      if (cerca(e, "[data-ev-volver]")) { st.evMiaConf = false; return pMiEval(v); }
      if (cerca(e, "[data-ev-inicio]")) { location.hash = "#inicio"; return; }
      const si = cerca(e, "[data-ev-confirmar-si]");
      if (si) {
        si.disabled = true;
        try { const d = await api("evaluaciones/mia/confirmar", { metodo: "POST" }); st.evMia.evaluacion = d.evaluacion; st.evMiaListo = true; if (st.yo) st.yo.evaluacion = d.evaluacion.estado; }
        catch (err) { if (err.status === 401) return; aviso(err.message); st.evMia = null; }
        st.evMiaConf = false;
        return location.hash === "#mi-evaluacion" && pMiEval(v);
      }
    };
  }

  // ---------- teclado de texto en pantalla (solo en pantallas táctiles; en la computadora se usa el teclado normal) ----------
  const TACTIL = matchMedia("(pointer: coarse)");
  const FILAS_TEXTO = ["1234567890", "qwertyuiop", "asdfghjklñ", "zxcvbnm,.¿?"];
  let campoTexto = null, mayus = false;
  function tecladoTexto() {
    let k = $("#teclado-texto");
    if (k) return k;
    k = document.createElement("div");
    k.id = "teclado-texto"; k.className = "teclado-texto"; k.hidden = true;
    k.innerHTML = `${FILAS_TEXTO.map(f => `<div class="fila-teclas">${[...f].map(l => `<button class="tecla tecla-letra" data-tt="${l}">${l}</button>`).join("")}</div>`).join("")}
      <div class="fila-teclas"><button class="tecla tecla-limpiar" data-tt-mayus>Mayús</button><button class="tecla tecla-espacio" data-tt=" ">Espacio</button><button class="tecla tecla-borrar" data-tt-borrar aria-label="Borrar">${ico("i-borrar")}</button><button class="tecla tecla-limpiar entrar" data-tt-listo>Listo</button></div>`;
    // las teclas no se quedan con el foco: así el cursor sigue en el campo
    k.addEventListener("pointerdown", e => { if (e.target.closest("button")) e.preventDefault(); });
    k.addEventListener("click", e => {
      const b = e.target.closest("button");
      if (!b || !campoTexto) return;
      if (b.dataset.ttListo != null) return cerrarTecladoTexto();
      if (b.dataset.ttMayus != null) { mayus = !mayus; k.classList.toggle("mayus", mayus); return; }
      const el = campoTexto, i = el.selectionStart ?? el.value.length, j = el.selectionEnd ?? i;
      if (b.dataset.ttBorrar != null) { if (i === j && i > 0) el.setRangeText("", i - 1, i, "end"); else el.setRangeText("", i, j, "end"); }
      else {
        const l = mayus ? b.dataset.tt.toUpperCase() : b.dataset.tt;
        if (el.maxLength > 0 && el.value.length >= el.maxLength) return;
        el.setRangeText(l, i, j, "end");
        if (mayus) { mayus = false; k.classList.remove("mayus"); }
      }
      el.dispatchEvent(new Event("input", { bubbles: true }));
    });
    document.body.appendChild(k);
    return k;
  }
  function cerrarTecladoTexto() {
    const k = $("#teclado-texto");
    if (k) k.hidden = true;
    document.body.classList.remove("con-teclado-texto");
    if (campoTexto) campoTexto.blur();
    campoTexto = null;
  }
  document.addEventListener("focusin", e => {
    if (!TACTIL.matches || !e.target.matches?.("[data-teclado]")) return;
    e.target.setAttribute("inputmode", "none");   // que no salga además el teclado del sistema
    campoTexto = e.target;
    const k = tecladoTexto();
    // mayúscula al empezar el texto
    mayus = !campoTexto.value; k.classList.toggle("mayus", mayus);
    k.hidden = false; document.body.classList.add("con-teclado-texto");
    setTimeout(() => campoTexto?.scrollIntoView({ block: "center", behavior: "smooth" }), 50);
  });

  const PANTALLAS = {
    recibos: { t: "Prenómina", s: "Tu asistencia de la semana", pintar: pRecibos, entrar() { cargarPrenomina(); } },
    cartas: { t: "Cartas y constancias", s: "Selecciona el trámite", pintar: pCartas, entrar() { st.cartaSel = null; st.cartaEnviada = null; st.misCartas = null; } },
    permisos: { t: "Vacaciones y permisos", s: "Selecciona qué quieres solicitar", pintar: pPermisos, entrar() { st.permiso = null; st.ph = null; st.phDatos = null; st.peDatos = null; st.maDatos = null; } },
    caseta: { t: "Caseta", s: "Permisos de hoy y gafetes perdidos", pintar: pCaseta, entrar() { st.casetaAccion = null; cargarCaseta(); } },
    problema: { t: "Te escuchamos", s: "Envía tu reporte a RH", pintar: pProblema, entrar() { if (st.prob.paso === 4) st.prob = nuevoProb(); cargarDatosP(); cargarGafetes(); cargarTickets(); } },
    datos: { t: "Mis datos", s: "Información personal", pintar: pDatos },
    "mis-vacaciones": { t: "Mis solicitudes de vacaciones", s: "En qué va cada una", pintar: pMisVac, entrar() { if (st.vStep !== "elegir") st.vStep = "elegir"; } },
    solicitudes: { t: "Solicitudes de mi equipo", s: "Vacaciones y permisos de tu equipo por aprobar", pintar: pEquipo, entrar() { st.eq = null; st.eqAccion = null; } },
    evaluar: { t: "Evaluar a mi equipo", s: "Evaluación de desempeño", pintar: pEvaluar, entrar() { st.privadoOk = false; st.evEq = null; st.ev = null; st.evPaso = 0; st.evEnviar = false; st.evListo = null; } },
    "mi-evaluacion": { t: "Mi evaluación", s: "Evaluación de desempeño", pintar: pMiEval, entrar() { st.privadoOk = false; st.evMia = null; st.evMiaConf = false; st.evMiaListo = false; } },
    votar: { t: "Votar", s: "Compañero y supervisor destacado del mes", pintar: pVotar, entrar() { st.voto = null; st.votoCat = null; st.votoQ = ""; st.votoRes = null; st.votoPor = null; st.votoListo = null; } },
  };

  armarPaginas();
  api("yo").then(y => { aplicarYo(y); st.logged = true; st.restante = SESION_SEG; st.ultimoPing = Date.now(); }).catch(() => {}).finally(ruta);
})();
