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
    mes: new Date(HOY.getFullYear(), HOY.getMonth(), 1), ini: null, fin: null,
    vStep: "elegir", firma: "", enviada: null, restante: SESION_SEG,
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
    numero: { largo: DIGITOS_NUM, oculto: false, titulo: "Ingresa tu número de empleado", sub: "Utiliza el teclado en pantalla.", campo: "Número de empleado", ok: "Continuar", min: 1 },
    nss: { largo: 11, oculto: true, titulo: "Ingresa tu número de seguro social", sub: "Son 11 dígitos. Vienen en tu credencial del IMSS o en tu recibo de nómina.", campo: "Número de seguro social", ok: "Entrar", min: 11, auto: true },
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
    const c = $("#casillas"); c.className = "casillas num" + (p.largo > 8 ? " nss" : "");
    c.innerHTML = casillas(valor, p.largo, p.oculto);
    $("#login-titulo").textContent = p.titulo;
    $("#login-sub").textContent = p.sub;
    $("#campo-titulo").textContent = p.campo;
    const conNombre = st.paso !== "numero" && st.quien;
    $("#login-quien").hidden = !conNombre;
    if (conNombre) { $("#login-quien b").textContent = st.quien; $("#login-quien span.num").textContent = `No. ${st.emp}`; }
    $("#ayuda-gafete").hidden = st.paso !== "numero";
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
    aplicarYo(await api("yo"));
    st.logged = true; st.restante = SESION_SEG; st.ultimoPing = Date.now();
    st.emp = st.nss = st.quien = ""; st.paso = "numero";
    location.hash = "#inicio";
  }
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
    st.ini = st.fin = null; st.vStep = "elegir"; st.firma = ""; st.vac = null; st.eq = null; st.eqAccion = null; st.enviada = null;
    st.misCartas = null; st.cartaSel = null; st.cartaEnviada = null; // lo de quien sigue no debe ver nada del anterior
    st.privadoOk = false; st.evEq = null; st.ev = null; st.evListo = null; st.evMia = null; clearTimeout(evGuardaT);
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
    document.body.dataset.ruta = r === "login" || r === "vacaciones" || PANTALLAS[r] ? r : "inicio";
    $("#s-login").classList.toggle("on", r === "login");
    $("#s-app").classList.toggle("on", r !== "login");
    if (r === "login") { pintarLogin(); st.cinta = false; detenerCinta(); return; }
    if (!st.cinta) { st.cinta = true; requestAnimationFrame(pintarCinta); }   // se arma al entrar, no en cada pantalla
    const gen = PANTALLAS[r];
    $("#v-inicio").classList.toggle("on", !gen && r !== "vacaciones");
    $("#v-vacaciones").classList.toggle("on", r === "vacaciones");
    $("#v-gen").classList.toggle("on", !!gen);
    const tit = $("#titulo-vista");
    if (r === "vacaciones") { tit.innerHTML = "Solicitar vacaciones<small>Selecciona las fechas en el calendario</small>"; if (st.vStep === "elegir") cargarVac(); pintarVac(); }
    else if (gen) {
      tit.innerHTML = `${gen.t}<small>${gen.s}</small>`;
      gen.entrar?.();
      gen.pintar($("#v-gen"));
      $("#v-gen").scrollTop = 0;
    }
    else { tit.innerHTML = `${saludo()}, ${t(st.yo?.nombre_corto)}<small>Selecciona una opción</small>`; pintarCanales(); paginas.scrollTop = 0; pintarPaginador(); }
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
    $("#canal-equipo-dato", canalEquipo).innerHTML = porAut ? `<b>${porAut}</b> por autorizar` : "Sin pendientes";
    $("#canal-equipo-ins", canalEquipo).hidden = !porAut; $("#canal-equipo-ins", canalEquipo).textContent = `${porAut} ${porAut === 1 ? "nueva" : "nuevas"}`;
    const porEv = st.yo?.por_evaluar || 0;
    $("#canal-evaluar-ins", canalEvaluar).hidden = !porEv; $("#canal-evaluar-ins", canalEvaluar).textContent = `${porEv} por evaluar`;
    $("#canal-evaluar-dato", canalEvaluar).textContent = porEv ? "Evaluación de desempeño" : "Todas enviadas";
    const miEv = st.yo?.evaluacion;
    $("#canal-mi-eval-ins", canalMiEval).hidden = miEv !== "enviada";
    $("#canal-mi-eval-dato", canalMiEval).textContent = { pendiente: "Tu jefe aún no la envía", enviada: "Léela y confírmala", confirmada: "Pasa a RH a firmarla", impresa: "Lista para firmar en RH" }[miEv] || "Evaluación de desempeño";
    const abiertos = st.tickets.filter(t => t.estado === "espera").length;
    const ins = $("#canal-prob-ins"); ins.hidden = !abiertos; ins.textContent = `${abiertos} en revisión`;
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
    let n = 0, bloq = [];
    for (let d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) {
      const t = tipoDia(d);
      if (t === "laboral") n++;
      if (t === "bloqueado") bloq.push(new Date(d));
    }
    return { n, bloq };
  }
  function regreso(fin) {
    const d = new Date(fin); d.setDate(d.getDate() + 1);
    while (tipoDia(d) !== "laboral") d.setDate(d.getDate() + 1);
    return d;
  }
  const largo = d => fmt(d, { weekday: "long", day: "numeric", month: "long" });
  function rangoCorto(a, b) {
    if (mismo(a, b)) return fmt(a, { day: "numeric", month: "short" }).replace(".", "");
    const mesA = fmt(a, { month: "short" }).replace(".", ""), mesB = fmt(b, { month: "short" }).replace(".", "");
    return mesA === mesB ? `${a.getDate()}–${b.getDate()} ${mesB}` : `${a.getDate()} ${mesA}–${b.getDate()} ${mesB}`;
  }

  function pasos(actual, nombres = ["Seleccionar fechas", "Revisar y firmar", "Enviada"]) {
    return `<div class="pasos">${nombres.map((n, i) => {
      const cls = i + 1 < actual ? "hecho" : i + 1 === actual ? "on" : "";
      return `${i ? '<span class="paso-linea"></span>' : ""}<span class="paso ${cls}"><i>${i + 1 < actual ? "✓" : i + 1}</i>${n}</span>`;
    }).join("")}</div>`;
  }

  function seleccion() {
    if (!st.ini) return null;
    const fin = st.fin || st.ini;
    return { ini: st.ini, fin, ...contar(st.ini, fin) };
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
      for (let d = dia(s.inicio); d <= dia(s.fin); d.setDate(d.getDate() + 1)) m[clave(d)] = { tipo, s };
    }
    return m;
  }

  // mini seguimiento para el panel del calendario: Enviada → Tu jefe → RH
  function miniSeguimiento(s) {
    const p = [["Enviada", "hecho"]];
    if (s.jefe) p.push(["Tu jefe", s.estado === "con_jefe" ? "actual" : "hecho"]);
    p.push(["RH", s.estado === "con_rh" ? "actual" : ""]);
    return `<ol class="ts-pasos">${p.map(([n, e], i) => `<li class="${e}"><i>${e === "hecho" ? "✓" : i + 1}</i>${n}</li>`).join("")}</ol>`;
  }
  function tarjetaSol(s) {
    const cuando = `<b>${rangoCorto(dia(s.inicio), dia(s.fin))}</b>`;
    const dias = `${s.dias} ${s.dias === 1 ? "día" : "días"}`;
    if (enProceso(s)) {
      const nota = s.estado === "con_jefe" ? `Esperando respuesta de ${t(s.jefe)}` : s.jefe ? "Tu jefe la autorizó. Ahora la revisa RH" : "La está revisando RH";
      return `<button class="ts proceso" data-ir="mis-vacaciones"><span class="ts-cab">${cuando}<span>${dias}</span></span>${miniSeguimiento(s)}<span class="ts-nota">${nota}</span></button>`;
    }
    const detalle = s.motivo ? `Motivo: ${t(s.motivo)}` : dias;
    const marca = s.estado === "aprobada" ? "✓ " : "";
    return `<button class="ts fila-ts" data-ir="mis-vacaciones"><span class="ts-cab">${cuando}<span>${detalle}</span></span><span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${marca}${t(s.estado_nombre)}</span></button>`;
  }

  function pintarVac() {
    const v = $("#v-vacaciones");
    if (!st.vac && st.vStep === "elegir") { v.innerHTML = `<section class="panel panel-pad" style="grid-column: 1 / -1"><p class="sub">Cargando tu calendario…</p></section>`; return; }
    if (st.vStep === "confirmar") return pintarConfirmar(v);
    if (st.vStep === "enviada") return pintarEnviada(v);

    const sel = seleccion();
    const y = st.mes.getFullYear(), m = st.mes.getMonth();
    const primero = new Date(y, m, 1), diasMes = new Date(y, m + 1, 0).getDate();
    const hueco = (primero.getDay() + 6) % 7; // semana inicia en lunes
    const pedidos = diasPedidos();
    let celdas = "";
    for (let i = 0; i < hueco; i++) celdas += '<span class="dia vacio"></span>';
    for (let n = 1; n <= diasMes; n++) {
      const d = new Date(y, m, n), t = tipoDia(d), k = clave(d);
      const cls = ["dia", t];
      if (mismo(d, HOY)) cls.push("hoy");
      let etiqueta = "";
      if (t === "festivo") etiqueta = FESTIVOS[k];
      else if (t === "bloqueado") etiqueta = BLOQUEADOS[k];
      else if (t === "descanso") etiqueta = "descanso";
      else if (mismo(d, HOY)) etiqueta = "hoy";
      const ped = t === "laboral" && !mismo(d, HOY) ? pedidos[k] : null;
      if (ped) { cls.push("pedido", ped.tipo); etiqueta = ped.tipo === "aprobado" ? "Aprobada" : "En proceso"; }
      else if (sel && d >= sel.ini && d <= sel.fin) cls.push("rango");
      if (!ped && sel && (mismo(d, sel.ini) || mismo(d, sel.fin))) cls.push("extremo");
      const off = t === "pasado" || mismo(d, HOY) || !!ped;
      celdas += `<button class="${cls.join(" ")}" data-dia="${k}" ${off ? "disabled" : ""} aria-label="${largo(d)}${etiqueta ? ", " + etiqueta : ""}">${n}${etiqueta ? `<small>${etiqueta}</small>` : ""}</button>`;
    }

    const disp = disponibles();   // null: sin saldo cargado, no se limita
    const elegidos = sel && disp !== null ? Math.min(sel.n, Math.max(0, disp)) : 0;
    let choque = null;
    if (sel) for (let d = new Date(sel.ini); d <= sel.fin && !choque; d.setDate(d.getDate() + 1)) choque = pedidos[clave(d)]?.s || null;

    let caja, valido = false;
    if (!sel) caja = `<div class="eleccion"><span class="grande">Selecciona el primer día de vacaciones</span><span class="chico">Después selecciona el último. Solo se descuentan tus días de trabajo (${t(st.vac.calendario.turno?.dias || "lunes a viernes")}); los festivos no.</span></div>`;
    else if (sel.bloq.length) caja = `<div class="eleccion error"><span class="grande">${rangoCorto(sel.bloq[0], sel.bloq.at(-1))}: ${t(BLOQUEADOS[clave(sel.bloq[0])]).toLowerCase()}. No se autorizan vacaciones.</span><span class="chico">Selecciona otras fechas.</span></div>`;
    else if (choque) caja = `<div class="eleccion error"><span class="grande">Ya tienes vacaciones ${choque.estado === "aprobada" ? "aprobadas" : "en proceso"} el ${rangoCorto(dia(choque.inicio), dia(choque.fin))}.</span><span class="chico">Selecciona otras fechas.</span></div>`;
    else if (sel.n === 0) caja = `<div class="eleccion error"><span class="grande">Las fechas seleccionadas son días de descanso.</span><span class="chico">Selecciona al menos un día laboral.</span></div>`;
    else if (disp !== null && sel.n > disp) caja = `<div class="eleccion error"><span class="grande">Seleccionaste ${sel.n} días y tienes ${fmtDias(Math.max(0, disp))} disponibles.</span><span class="chico">Reduce ${fmtDias(sel.n - Math.max(0, disp))} ${sel.n - Math.max(0, disp) === 1 ? "día" : "días"} para continuar.</span></div>`;
    else {
      valido = true;
      caja = `<div class="eleccion"><span class="chico">${st.fin ? "Fechas seleccionadas" : "1 día seleccionado. Selecciona otro día para ampliar el periodo."}</span><span class="grande">${rangoCorto(sel.ini, sel.fin)}: ${sel.n} ${sel.n === 1 ? "día" : "días"}</span><span class="chico">Regreso: ${largo(regreso(sel.fin))}</span></div>`;
    }

    v.innerHTML = `
      <section class="panel cal" aria-label="Calendario">
        ${pasos(1)}
        <div>
          <div class="cal-cab">
            <h2>${fmt(st.mes, { month: "long", year: "numeric" })}</h2>
            <div class="cal-flechas">
              <button class="flecha" id="mes-ant" aria-label="Mes anterior" ${st.mes <= MES_MIN ? "disabled" : ""}><svg><use href="#i-izq"/></svg></button>
              <button class="flecha" id="mes-sig" aria-label="Mes siguiente" ${st.mes >= MES_MAX ? "disabled" : ""}><svg><use href="#i-der"/></svg></button>
            </div>
          </div>
          <div class="semana" style="margin-top:14px">${["lun","mar","mié","jue","vie","sáb","dom"].map(s => `<span>${s}</span>`).join("")}</div>
        </div>
        <div class="dias">${celdas}</div>
        <div class="cal-leyenda">
          <span><i class="l-sel"></i>Tu selección</span>
          ${Object.values(pedidos).some(p => p.tipo === "proceso") ? '<span><i class="l-proc"></i>En proceso</span>' : ""}
          ${Object.values(pedidos).some(p => p.tipo === "aprobado") ? '<span><i class="l-apr"></i>Aprobada</span>' : ""}
          <span><i class="l-fest"></i>Festivo: no se descuenta</span>
          ${Object.keys(BLOQUEADOS).length ? '<span><i class="l-bloq"></i>No se autorizan vacaciones</span>' : ""}
        </div>
      </section>
      <aside class="panel lado vac-lado" aria-label="Tu saldo y tus solicitudes">
        <div>
          <h3>Tu saldo</h3>
          ${disp === null ? `<p class="saldo-nota">Tu saldo no está disponible por ahora. Puedes enviar tu solicitud; RH revisará tus días al aprobarla.</p>` : `
          <div class="saldo-num num"><b>${fmtDias(Math.max(0, disp) - elegidos)}</b><span>${sel && valido ? "quedarían" : "disponibles"}</span></div>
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
          <button class="boton" id="a-revisar" ${valido ? "" : "disabled"}>Revisar solicitud</button>
          ${sel ? '<button class="boton claro" id="limpiar"><span>Limpiar<span class="txt-largo"> fechas</span></span></button>' : ""}
        </div>
      </aside>`;

    $$("[data-dia]", v).forEach(b => b.addEventListener("click", () => tocarDia(b.dataset.dia)));
    $("#mes-ant", v).addEventListener("click", () => { st.mes = new Date(y, m - 1, 1); pintarVac(); });
    $("#mes-sig", v).addEventListener("click", () => { st.mes = new Date(y, m + 1, 1); pintarVac(); });
    $("#a-revisar", v).addEventListener("click", () => { st.vStep = "confirmar"; st.firma = ""; pintarVac(); });
    $("#limpiar", v)?.addEventListener("click", () => { st.ini = st.fin = null; pintarVac(); });
  }

  function tocarDia(k) {
    const [a, mm, d] = k.split("-").map(Number); const dia = new Date(a, mm - 1, d);
    if (!st.ini || st.fin) { st.ini = dia; st.fin = null; }
    else if (dia < st.ini) { st.fin = st.ini; st.ini = dia; }
    else if (mismo(dia, st.ini)) { st.ini = null; }
    else st.fin = dia;
    pintarVac();
  }

  function pintarConfirmar(v) {
    const sel = seleccion();
    v.innerHTML = `
      <section class="panel revisar" style="grid-column: 1 / -1">
        ${pasos(2)}
        <div class="revisar-cuerpo">
          <div class="resumen">
            <h2>Confirma tu solicitud</h2>
            <div class="renglones">
              <div class="renglon"><span>Primer día</span><b>${largo(sel.ini)}</b></div>
              <div class="renglon"><span>Último día</span><b>${largo(sel.fin)}</b></div>
              <div class="renglon"><span>Regreso</span><b>${largo(regreso(sel.fin))}</b></div>
              <div class="renglon"><span>Días solicitados</span><b class="num">${sel.n}</b></div>
              ${disponibles() === null ? "" : `<div class="renglon"><span>Saldo restante</span><b class="num">${fmtDias(disponibles() - sel.n)} días</b></div>`}
              <div class="renglon"><span>La revisa primero</span><b>${st.vac?.jefe ? `${t(st.vac.jefe)} (tu jefe directo)` : "RH"}</b></div>
            </div>
            <button class="boton claro" id="corregir" style="max-width:320px"><svg><use href="#i-izq"/></svg>Cambiar fechas</button>
          </div>
          <div class="firma">
            <p class="campo-titulo">Firma con tu número de seguro social para enviar la solicitud</p>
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
          const r = await api("vacaciones", { metodo: "POST", datos: { inicio: clave(sel.ini), fin: clave(sel.fin), nss: st.firma } });
          st.enviada = { ini: sel.ini, fin: sel.fin, dias: r.dias, folio: r.folio, jefe: r.jefe };
          st.vStep = "enviada"; st.ini = st.fin = null; st.firma = ""; st.vac = null;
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

  function pintarEnviada(v) {
    const e = st.enviada;
    v.innerHTML = `
      <section class="panel listo anim" style="grid-column: 1 / -1">
        <svg class="palomita" viewBox="0 0 150 150" aria-hidden="true"><circle cx="75" cy="75" r="72"/><path d="M45 78l20 20 42-44"/></svg>
        <h2>Solicitud enviada</h2>
        <div class="folio">Folio<b class="num">${e.folio}</b></div>
        <p>${rangoCorto(e.ini, e.fin)}, ${e.dias} ${e.dias === 1 ? "día" : "días"}. ${e.jefe ? `Primero la revisa tu jefe directo, ${t(e.jefe)}. Si la autoriza, pasa a RH.` : "RH revisará tu solicitud."} Puedes ver en qué va en Mis solicitudes.</p>
        <div class="acciones">
          <button class="boton" id="fin-inicio"><svg><use href="#i-casa"/></svg>Ir al inicio</button>
          <button class="boton claro" id="fin-mias"><svg><use href="#i-lista"/></svg>Ver mis solicitudes</button>
          <button class="boton claro" id="fin-salir"><svg><use href="#i-salir"/></svg>Cerrar sesión</button>
        </div>
      </section>`;
    $("#fin-inicio", v).addEventListener("click", () => { st.vStep = "elegir"; location.hash = "#inicio"; });
    $("#fin-salir", v).addEventListener("click", () => salir("Sesión cerrada."));
    $("#fin-mias", v).addEventListener("click", () => { st.vStep = "elegir"; location.hash = "#mis-vacaciones"; });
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

  // ---- Prenómina (ruta #recibos): un botón por quincena, sin vista previa. El PDF se genera al imprimir. ----
  const RECIBOS = [
    { q: 21, del: "1 al 15 de noviembre", pago: "13 nov", nuevo: true },
    { q: 20, del: "16 al 31 de octubre", pago: "30 oct" },
    { q: 19, del: "1 al 15 de octubre", pago: "15 oct" },
    { q: 18, del: "16 al 30 de septiembre", pago: "30 sep" },
    { q: 17, del: "1 al 15 de septiembre", pago: "15 sep" },
  ];
  st.impreso = null;

  function impresion(titulo, detalle, volver) {
    return `<section class="panel listo anim">${palomita}
      <h2>${titulo}</h2>
      <p>${detalle}</p>
      <div class="acciones">
        <button class="boton claro" id="${volver}">${ico("i-izq")}Imprimir otro</button>
        <button class="boton" id="doc-inicio">${ico("i-casa")}Ir al inicio</button>
      </div></section>`;
  }

  function pRecibos(v) {
    if (st.impreso?.tipo === "recibo") {
      const r = RECIBOS.find(x => x.q === st.impreso.q);
      v.innerHTML = impresion("Imprimiendo recibo", `Quincena ${r.q}, del ${r.del}. Recógelo en la bandeja de la impresora del kiosco.`, "otro-doc");
    } else {
      v.innerHTML = `<div class="documentos">
        <div class="filas">${RECIBOS.map(x => `
          <button class="fila doc" data-recibo="${x.q}">
            <span class="ic">${ico("i-doc")}</span>
            <span class="txt"><b>Quincena ${x.q}</b><span>Del ${x.del}. Pagada el ${x.pago}</span></span>
            ${x.nuevo ? '<span class="chip-nuevo">Nuevo</span>' : ""}
            <span class="imprimir">${ico("i-impresora")}Imprimir</span>
          </button>`).join("")}</div>
        <p class="nota-saldo">Se muestran las últimas 5 quincenas. Los recibos anteriores se solicitan en RH.</p>
      </div>`;
    }
    v.onclick = e => {
      const b = cerca(e, "[data-recibo]");
      if (b) { const q = +b.dataset.recibo; RECIBOS.find(x => x.q === q).nuevo = false; st.impreso = { tipo: "recibo", q }; return pRecibos(v); }
      if (cerca(e, "#otro-doc")) { st.impreso = null; return pRecibos(v); }
      if (cerca(e, "#doc-inicio")) { st.impreso = null; location.hash = "#inicio"; }
    };
  }

  // ---- Cartas y constancias: el empleado elige el trámite, no el tipo de constancia ----
  // Mucha gente no sabe qué es una "constancia con salario": dice "quiero una carta para la VISA".
  // Por eso se muestran los trámites y cada uno sale como una de las tres constancias del cliente.
  // TODO: generar el PDF al momento con la plantilla de cada constancia (falta que el cliente la mande).
  // Cartas: el empleado elige el trámite ("Carta para la VISA"); en el servidor cada trámite cae en una de las
  // tres constancias del cliente (App\Support\Cartas, mismas claves). Todas las imprime RH por tandas
  // en su oficina: aquí solo se pide y se recibe un folio.
  const CARTAS = [
    { id: "fonacot", pre: "Carta para", n: "Fonacot", ic: "i-moneda" },
    { id: "infonavit", pre: "Carta para", n: "Infonavit", ic: "i-casa" },
    { id: "guarderia", pre: "Carta para", n: "Guardería", ic: "i-libro" },
    { id: "imss", pre: "Carta para", n: "IMSS", ic: "i-salud" },
    { id: "escuela", pre: "Carta para", n: "Escuela", ic: "i-birrete" },
    { id: "viaje", pre: "Carta para", n: "Permiso de viaje", ic: "i-maleta" },
    { id: "alta", pre: "Carta para", n: "Alta", ic: "i-signo-mas" },
    { id: "vac-guarderia", pre: "Carta para", n: "Vacaciones de guardería", ic: "i-sol" },
    { id: "visa", pre: "Carta para", n: "VISA", ic: "i-gafete" },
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
    if (env) v.innerHTML = `<section class="panel listo anim">${palomita}
        <h2>Solicitud enviada</h2>
        <div class="folio">Folio<b class="num">${t(env.folio)}</b></div>
        <p>${t(env.carta)}. RH la imprime y la recoges en su oficina.</p>
        <div class="acciones"><button class="boton claro" id="otro-doc">${ico("i-izq")}Otra carta</button><button class="boton" id="doc-inicio">${ico("i-casa")}Ir al inicio</button></div></section>`;
    else if (sel) v.innerHTML = `<section class="panel listo">
        <span class="ic grande-ic">${ico(sel.ic)}</span>
        <h2>¿Solicitar tu ${nombreCarta(sel).replace(/^Carta/, "carta")}?</h2>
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
          <button class="tramite" data-carta="${x.id}">${pendiente(x.id) ? '<span class="insignia">En RH</span>' : ""}<span class="canal-ic">${ico(x.ic)}</span><span class="tramite-txt"><small>${x.pre}</small><b>${x.n}</b></span></button>`).join("")}</div>
        <div class="cartas-pie">
          <div class="mis-cartas">${recientes.map(c => `<span class="mi-carta ${c.estado === "impresa" ? "lista" : ""}"><b>${t(c.carta)}</b>${t(c.estado_nombre)}</span>`).join("")}</div>
          <button class="boton claro chico" data-ir="problema" data-cat="datos">${ico("i-chat")}Reportar un dato incorrecto</button>
        </div>
      </section>`;
    }
    v.onclick = async e => {
      const b = cerca(e, "[data-carta]");
      if (b) {
        const p = pendiente(b.dataset.carta);
        if (p) return aviso(`Ya pediste esta carta (folio ${p.folio}). RH la imprime y la recoges en su oficina.`);
        st.cartaSel = b.dataset.carta; return pCartas(v);
      }
      const pedir = cerca(e, "#pedir-carta");
      if (pedir) {
        pedir.disabled = true;
        try {
          const r = await api("cartas", { metodo: "POST", datos: { tramite: st.cartaSel } });
          st.misCartas.unshift(r); st.cartaSel = null; st.cartaEnviada = r;
        } catch (err) { if (err.status !== 401) aviso(err.message); pedir.disabled = false; return; }
        return pCartas(v);
      }
      if (cerca(e, "#otro-doc")) { st.cartaSel = null; st.cartaEnviada = null; return pCartas(v); }
      if (cerca(e, "#doc-inicio")) { st.cartaSel = null; st.cartaEnviada = null; location.hash = "#inicio"; }
    };
  }

  // ---- Te escuchamos: reportes a RH (árbol de decisiones, sin IA) ----
  const BANCO = "Cambio de cuenta bancaria";
  // los cinco temas que pidió el cliente (diciembre 2026); no hay "Otro asunto"
  const TEMAS = [
    { id: "pago", n: "Pago", ic: "i-dinero", subs: ["Pago incompleto", "Depósito no recibido", "Duda sobre un descuento", "Falta pago de tiempo extra"] },
    { id: "datos", n: "Datos personales", ic: "i-gafete", subs: ["Nombre mal escrito", "Cambio de domicilio", BANCO] },
    { id: "transporte", n: "Transporte", ic: "i-camion", subs: ["El camión no pasó o pasó tarde", "Cambio de ruta o de parada", "Problema con la unidad o el chofer"] },
    { id: "comedor", n: "Comedor", ic: "i-plato", subs: ["Calidad de la comida", "No alcanzó la comida", "Duda sobre el descuento del comedor"] },
    { id: "checadas", n: "Checadas", ic: "i-reloj", subs: ["Falta un registro de checada", "Registro con hora incorrecta", "Falta registrada por error"] },
  ];
  const PASOS_P = ["Tema", "Motivo", "Confirmar"];
  const CUANDO = ["Esta quincena", "Quincena anterior", "Antes"];
  const CON_FECHA = ["pago", "checadas"];
  function nuevoProb(paso = 1, cat = null) { return { paso, cat, sub: null, cuando: null, folio: null }; }
  st.prob = nuevoProb();
  st.tickets = [{
    folio: "TKT-0871", t: "Falta un registro de checada", fecha: "13 nov", estado: "espera",
    resp: [{ de: "Laura Méndez, RH", txt: "Se revisó con tu supervisor. El registro se corrige y el pago se refleja en la quincena 22." }],
  }];
  st.ticketAbierto = "TKT-0871";

  function pProblema(v) {
    const p = st.prob, tema = TEMAS.find(t => t.id === p.cat);
    let izq;
    if (p.paso === 1) izq = `${pasos(1, PASOS_P)}
      <h2 class="sub">Selecciona el tema</h2>
      <div class="opciones">${TEMAS.map(t => `<button class="opcion" data-tema="${t.id}"><span class="ic">${ico(t.ic)}</span><b>${t.n}</b></button>`).join("")}</div>`;
    else if (p.paso === 2) izq = `${pasos(2, PASOS_P)}
      <h2 class="sub">${tema.n}: selecciona el motivo</h2>
      <div class="filas">${tema.subs.map(s => `<button class="fila" data-sub="${s}"><span class="txt"><b>${s}</b></span>${ico("i-der")}</button>`).join("")}</div>
      <button class="boton claro chico" data-paso="1">${ico("i-izq")}Cambiar de tema</button>`;
    else if (p.paso === 3 && p.sub === BANCO) izq = `${pasos(3, PASOS_P)}
      <div class="eleccion error"><span class="grande">Por seguridad, el cambio de cuenta bancaria se realiza en RH.</span>
      <span class="chico">Presenta tu estado de cuenta e identificación oficial en la oficina de RH.</span></div>
      <button class="boton claro chico" data-paso="2">${ico("i-izq")}Seleccionar otro motivo</button>`;
    else if (p.paso === 3) {
      const pide = CON_FECHA.includes(p.cat);
      izq = `${pasos(3, PASOS_P)}
      <h2 class="sub">Confirma tu reporte</h2>
      <div class="renglones"><div class="renglon"><span>Tema</span><b>${tema.n}</b></div><div class="renglon"><span>Motivo</span><b>${p.sub}</b></div></div>
      ${pide ? `<h3>¿Cuándo ocurrió?</h3><div class="chips">${CUANDO.map(c => `<button class="chip ${p.cuando === c ? "on" : ""}" data-cuando="${c}">${c}</button>`).join("")}</div>` : ""}
      <div class="acciones-fila">
        <button class="boton claro" data-paso="2">${ico("i-izq")}Atrás</button>
        <button class="boton" id="enviar-rep" ${pide && !p.cuando ? "disabled" : ""}>Enviar a RH</button>
      </div>`;
    } else izq = `<div class="listo anim">${palomita}
      <h2>Reporte enviado</h2>
      <div class="folio">Folio<b class="num">${p.folio}</b></div>
      <p>RH responderá en un plazo aproximado de 2 días hábiles.</p>
      <div class="acciones"><button class="boton claro" id="otro-rep">Nuevo reporte</button></div></div>`;

    const der = `<h2 class="sub">Mis reportes</h2><div class="filas">${st.tickets.map(t => {
      const abierto = st.ticketAbierto === t.folio;
      const hilo = t.resp.length
        ? t.resp.map(r => `<div class="burbuja"><b>${r.de}</b>${r.txt}</div>`).join("")
        : `<p class="nota-saldo">Sin respuesta por el momento.</p>`;
      return `<div class="ticket">
        <button class="fila ${abierto ? "on" : ""}" data-ticket="${t.folio}" aria-expanded="${abierto}">
          <span class="txt"><b>${t.t}</b><span>${t.folio}, enviado el ${t.fecha}</span></span>
          <span class="estado ${t.estado}">${t.estado === "ok" ? "Resuelto" : "En revisión"}</span>
        </button>
        ${abierto ? `<div class="hilo">${hilo}</div>` : ""}
      </div>`;
    }).join("")}</div>`;

    v.innerHTML = `<div class="dos ancho-der"><section class="panel panel-pad">${izq}</section><section class="panel panel-pad">${der}</section></div>`;
    v.onclick = e => {
      let b;
      if ((b = cerca(e, "[data-tema]"))) st.prob = nuevoProb(2, b.dataset.tema);
      else if ((b = cerca(e, "[data-sub]"))) { p.sub = b.dataset.sub; p.paso = 3; p.cuando = null; }
      else if ((b = cerca(e, "[data-paso]"))) p.paso = +b.dataset.paso;
      else if ((b = cerca(e, "[data-cuando]"))) p.cuando = b.dataset.cuando;
      else if (cerca(e, "#enviar-rep")) {
        p.folio = "TKT-0" + (880 + st.tickets.length * 7); p.paso = 4;
        st.tickets.unshift({ folio: p.folio, t: p.sub, fecha: fmt(HOY, { day: "numeric", month: "short" }).replace(".", ""), estado: "espera", resp: [] });
        st.ticketAbierto = p.folio;
      }
      else if (cerca(e, "#otro-rep")) st.prob = nuevoProb();
      else if ((b = cerca(e, "[data-ticket]"))) st.ticketAbierto = st.ticketAbierto === b.dataset.ticket ? null : b.dataset.ticket;
      else return;
      pProblema(v);
    };
  }

  // ---- Comunicados: cinta de avisos en el dock ----
  // Cada aviso es un banner (imagen horizontal) que corre por la cinta; si trae cartel, al tocarlo se abre.
  // RH los sube desde el panel (PNG o JPG). En la maqueta se comparten con el panel por localStorage;
  // en el sistema real vienen del servidor. `banner` va en la cinta, `img` es el cartel que se abre.
  const LLAVE_AVISOS = "kiosko-avisos";
  const CARTELES_BASE = [
    { id: "padrinos", t: "Sonrisas al corazón", f: "Entrega el regalo el martes 15 de diciembre en Laborales", banner: "assets/carteles/banners/padrinos.jpg", img: null, desde: "2026-11-23", hasta: "2026-12-18" },
    { id: "foto", t: "Foto oficial navideña 2026", f: "Nueva fecha: miércoles 16 de diciembre", banner: "assets/carteles/banners/foto-navidena.jpg", img: null, desde: "2026-11-23", hasta: "2026-12-16" },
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

  // ---- Mis solicitudes de vacaciones: en qué va cada una (enviada → jefe directo → RH) ----
  const diaCorto = ymd => ymd ? fmt(dia(ymd), { day: "numeric", month: "short" }).replace(".", "") : "";
  function seguimiento(s) {
    const pasos = [{ n: "Enviada", e: "hecho", d: diaCorto(s.enviada) }];
    if (s.jefe) pasos.push({ n: "Tu jefe", e: s.estado === "con_jefe" ? "actual" : s.estado === "rechazada_jefe" ? "no" : "hecho",
      d: s.estado === "con_jefe" ? "La está revisando" : `${s.estado === "rechazada_jefe" ? "No autorizó" : "Autorizó"}${s.jefe_resuelto ? ` el ${diaCorto(s.jefe_resuelto)}` : ""}` });
    const rh = { con_jefe: ["espera", "Después de tu jefe"], rechazada_jefe: ["espera", "No llegó a RH"], con_rh: ["actual", "La está revisando"],
      aprobada: ["hecho", `Aprobó${s.rh_resuelto ? ` el ${diaCorto(s.rh_resuelto)}` : ""}`], rechazada_rh: ["no", `No aprobó${s.rh_resuelto ? ` el ${diaCorto(s.rh_resuelto)}` : ""}`] }[s.estado] || ["espera", ""];
    pasos.push({ n: "RH", e: rh[0], d: rh[1] });
    const marca = { hecho: "✓", no: "✕" };
    return `<ol class="mv-pasos">${pasos.map((p, i) => `<li class="${p.e}"><i>${marca[p.e] || i + 1}</i><span><b>${p.n}</b>${p.d}</span></li>`).join("")}</ol>`;
  }
  function pMisVac(v) {
    if (!st.vac) { v.innerHTML = `<section class="panel panel-pad"><p class="sub">Cargando tus solicitudes…</p></section>`; cargarVac(); return; }
    const todas = st.vac.solicitudes || [];
    const activas = todas.filter(s => s.estado === "con_jefe" || s.estado === "con_rh"), concluidas = todas.filter(s => !activas.includes(s));
    const tarjeta = s => `<article class="mv">
        <div class="mv-cab"><span class="txt"><b>${s.inicio === s.fin ? diaLargo(s.inicio) : `${rangoCorto(dia(s.inicio), dia(s.fin))}`}</b><span>${s.dias} ${s.dias === 1 ? "día" : "días"}${s.regreso ? `. Regresas el ${diaLargo(s.regreso)}` : ""}. Folio ${t(s.folio)}</span></span>
          <span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>
        ${seguimiento(s)}
        ${s.motivo ? `<div class="eleccion error"><span class="chico">Motivo</span><span class="grande">${t(s.motivo)}</span></div>` : ""}
      </article>`;
    v.innerHTML = `<section class="panel panel-pad solicitudes">
      <div class="cabeza-fila">
        <div class="resumen-fila" style="flex:1"><div><b class="num">${activas.length}</b>en proceso</div><div><b class="num">${concluidas.length}</b>concluidas</div></div>
        <button class="boton chico" data-ir="vacaciones">${ico("i-sol")}Solicitar vacaciones</button>
      </div>
      ${!todas.length ? `<div class="eleccion"><span class="grande">Aún no has solicitado vacaciones.</span><span class="chico">Cuando envíes una solicitud, aquí verás si tu jefe y RH ya la aprobaron.</span></div>` : ""}
      ${activas.length ? `<h3>En proceso</h3>${activas.map(tarjeta).join("")}` : ""}
      ${concluidas.length ? `<h3>Concluidas</h3>${concluidas.map(tarjeta).join("")}` : ""}
    </section>`;
    v.onclick = null;
  }

  // ---- Solicitudes de mi equipo (solo jefes directos) ----
  // Las vacaciones de su gente pasan primero por aquí; ya autorizadas, siguen a RH.
  const MOTIVOS_RECHAZO = ["Carga de trabajo en esas fechas", "Ya hay otras personas de vacaciones", "Inventario o auditoría", "Lo platicamos en persona"];
  const diaLargo = ymd => fmt(dia(ymd), { weekday: "long", day: "numeric", month: "long" }).replace(",", "");
  function pEquipo(v) {
    if (!st.eq) {
      v.innerHTML = `<section class="panel panel-pad"><p class="sub">Cargando solicitudes…</p></section>`;
      if (!st.eqCargando) {
        st.eqCargando = true;
        api("equipo/vacaciones").then(d => { st.eq = d; st.yo.por_autorizar = d.pendientes.length; })
          .catch(e => { if (e.status === 403) { location.hash = "#inicio"; return; } st.eq = { pendientes: [], resueltas: [], error: e.message }; })
          .finally(() => { st.eqCargando = false; if (location.hash === "#solicitudes" && st.eq) pEquipo(v); });
      }
      return;
    }
    const { pendientes, resueltas, error } = st.eq, a = st.eqAccion;
    const acciones = s => {
      if (a?.id !== s.id) return `<div class="eq-acciones"><button class="boton" data-eq="autorizar" data-id="${s.id}">${ico("i-palomita")}Autorizar</button><button class="boton claro" data-eq="rechazar" data-id="${s.id}">${ico("i-x")}Rechazar</button></div>`;
      if (a.tipo === "autorizar") return `<div class="eleccion"><span class="grande">¿Autorizas ${s.dias} ${s.dias === 1 ? "día" : "días"} a ${t(s.nombre.split(" ")[0])}?</span><span class="chico">Después pasa a RH para la aprobación final.</span></div>
        <div class="eq-acciones"><button class="boton" data-eq="si-autorizar" data-id="${s.id}" ${a.enviando ? "disabled" : ""}>${ico("i-palomita")}${a.enviando ? "Enviando…" : "Sí, autorizar"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
      return `<p class="campo-titulo">¿Por qué la rechazas? ${t(s.nombre.split(" ")[0])} verá el motivo en el kiosco.</p>
        <div class="eq-motivos">${MOTIVOS_RECHAZO.map(m => `<button class="fila ${a.motivo === m ? "on" : ""}" data-eq="motivo" data-m="${t(m)}"><span class="txt"><b>${t(m)}</b></span></button>`).join("")}</div>
        <div class="eq-acciones"><button class="boton rojo" data-eq="si-rechazar" data-id="${s.id}" ${a.motivo && !a.enviando ? "" : "disabled"}>${ico("i-x")}${a.enviando ? "Enviando…" : "Rechazar solicitud"}</button><button class="boton claro" data-eq="cancelar">Cancelar</button></div>`;
    };
    v.innerHTML = `<section class="panel panel-pad solicitudes">
      <div class="resumen-fila"><div><b class="num">${pendientes.length}</b>por autorizar</div><div><b class="num">${resueltas.length}</b>resueltas recientemente</div></div>
      ${error ? `<div class="eleccion error"><span class="grande">${t(error)}</span></div>` : ""}
      ${pendientes.length ? pendientes.map(s => `
        <article class="eq-sol ${a?.id === s.id ? "on" : ""}">
          <div class="eq-cab"><span class="ic">${ico("i-sol")}</span><span class="txt"><b>${t(s.nombre)}</b><span>${t(s.puesto)}. No. ${t(s.numero)}</span></span><span class="estado espera">Por autorizar</span></div>
          <div class="renglones">
            <div class="renglon"><span>Fechas</span><b>${s.inicio === s.fin ? diaLargo(s.inicio) : `Del ${diaLargo(s.inicio)} al ${diaLargo(s.fin)}`}</b></div>
            <div class="renglon"><span>Días</span><b class="num">${s.dias}</b></div>
            <div class="renglon"><span>Regresa</span><b>${s.regreso ? diaLargo(s.regreso) : "—"}</b></div>
            <div class="renglon"><span>Folio</span><b class="num">${t(s.folio)}</b></div>
          </div>
          ${acciones(s)}
        </article>`).join("") : `<div class="eleccion"><span class="grande">No tienes solicitudes por autorizar.</span><span class="chico">Cuando alguien de tu equipo solicite vacaciones en el kiosco, aparece aquí.</span></div>`}
      ${resueltas.length ? `<h3>Resueltas recientemente</h3><div class="historial">${resueltas.map(s => `<div class="sol"><span><b>${t(s.nombre)}</b>${rangoCorto(dia(s.inicio), dia(s.fin))}, ${s.dias} ${s.dias === 1 ? "día" : "días"}</span><span class="estado ${ESTADO_CLS[s.estado] || "espera"}">${t(s.estado_nombre)}</span></div>`).join("")}</div>` : ""}
    </section>`;
    v.onclick = async e => {
      const b = cerca(e, "[data-eq]"); if (!b || b.disabled) return;
      const id = +b.dataset.id, accion = b.dataset.eq;
      if (accion === "autorizar" || accion === "rechazar") st.eqAccion = { id, tipo: accion, motivo: null };
      else if (accion === "cancelar") st.eqAccion = null;
      else if (accion === "motivo") st.eqAccion.motivo = b.dataset.m;
      else if (accion === "si-autorizar" || accion === "si-rechazar") {
        const sol = pendientes.find(x => x.id === id), rechazo = accion === "si-rechazar";
        st.eqAccion.enviando = true; pEquipo(v);
        try {
          await api(`equipo/vacaciones/${id}/${rechazo ? "rechazar" : "autorizar"}`, { metodo: "POST", datos: rechazo ? { motivo: st.eqAccion.motivo } : {} });
          aviso(rechazo ? `Rechazada. ${sol.nombre.split(" ")[0]} verá el motivo en el kiosco.` : `Autorizada. Ahora pasa a RH.`);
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
  const canalEvaluar = $("#canal-evaluar"), canalMiEval = $("#canal-mi-eval");
  const botonAcceso = ([ic, n, d]) => `<button class="canal" data-acceso="${n}"><span class="canal-ic">${ico(ic)}</span><span class="canal-nombre">${n}</span><span class="canal-dato">${d}</span></button>`;
  function armarPaginas() {
    [...paginas.children].slice(1).forEach(p => p.remove());
    $$("[data-relleno]", pag1).forEach(b => b.remove());
    if (esJefe()) pag1.insertBefore(canalEquipo, canalDatos); else canalEquipo.remove();
    // evaluación de desempeño: "Evaluar a mi equipo" para quien tiene gente a evaluar; "Mi evaluación" cuando su jefe ya la envió
    if (st.yo?.por_evaluar != null) pag1.insertBefore(canalEvaluar, canalDatos); else canalEvaluar.remove();
    if (st.yo?.evaluacion) pag1.insertBefore(canalMiEval, canalDatos); else canalMiEval.remove();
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
    } else v.innerHTML = `<div class="documentos">
        <h2 class="doc-pregunta">Votación de ${t(st.voto.mes)}</h2>
        <div class="opciones dos-opc">${CATEGORIAS_VOTO.map(c => `
          <button class="opcion" data-votar="${c.id}" ${votos[c.id] ? "disabled" : ""}><span class="ic">${ico("i-estrella")}</span><b>${c.n}</b><span>${c.d}</span>
            <span class="tiempo">${votos[c.id] ? `Ya votaste por ${t(votos[c.id].nombre)}` : "Pendiente"}</span></button>`).join("")}</div>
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
    recibos: { t: "Prenómina", s: "Selecciona la quincena para imprimir", pintar: pRecibos, entrar() { st.impreso = null; } },
    cartas: { t: "Cartas y constancias", s: "Selecciona el trámite", pintar: pCartas, entrar() { st.cartaSel = null; st.cartaEnviada = null; st.misCartas = null; } },
    problema: { t: "Te escuchamos", s: "Envía tu reporte a RH", pintar: pProblema, entrar() { if (st.prob.paso === 4) st.prob = nuevoProb(); } },
    datos: { t: "Mis datos", s: "Información personal", pintar: pDatos },
    "mis-vacaciones": { t: "Mis solicitudes de vacaciones", s: "En qué va cada una", pintar: pMisVac, entrar() { if (st.vStep !== "elegir") st.vStep = "elegir"; } },
    solicitudes: { t: "Solicitudes de mi equipo", s: "Vacaciones por autorizar antes de pasar a RH", pintar: pEquipo, entrar() { st.eq = null; st.eqAccion = null; } },
    evaluar: { t: "Evaluar a mi equipo", s: "Evaluación de desempeño", pintar: pEvaluar, entrar() { st.privadoOk = false; st.evEq = null; st.ev = null; st.evPaso = 0; st.evEnviar = false; st.evListo = null; } },
    "mi-evaluacion": { t: "Mi evaluación", s: "Evaluación de desempeño", pintar: pMiEval, entrar() { st.privadoOk = false; st.evMia = null; st.evMiaConf = false; st.evMiaListo = false; } },
    votar: { t: "Votar", s: "Compañero y supervisor destacado del mes", pintar: pVotar, entrar() { st.voto = null; st.votoCat = null; st.votoQ = ""; st.votoRes = null; st.votoPor = null; st.votoListo = null; } },
  };

  armarPaginas();
  api("yo").then(y => { aplicarYo(y); st.logged = true; st.restante = SESION_SEG; st.ultimoPing = Date.now(); }).catch(() => {}).finally(ruta);
})();
