import empresasSeed from './empresas.json';
import tokensSeed from './tokens.json';
import usuariosSeed from './usuarios.json';
import dispositivosSeed from './dispositivos.json';
import configuracionesSeed from './configuraciones.json';
import mensajesSeed from './mensajes.json';
import estadisticasSeed from './estadisticas.json';

const VALID_DAYS = [
  'Monday',
  'Tuesday',
  'Wednesday',
  'Thursday',
  'Friday',
  'Saturday',
  'Sunday',
];

const clone = (v) => JSON.parse(JSON.stringify(v));

const db = {
  empresas: clone(empresasSeed),
  tokens: clone(tokensSeed),
  usuarios: clone(usuariosSeed),
  dispositivos: clone(dispositivosSeed),
  configuraciones: clone(configuracionesSeed),
  mensajes: clone(mensajesSeed),
  eventos: clone(estadisticasSeed.eventos),
  mensajesResumen: clone(estadisticasSeed.mensajes_resumen),
  sessions: new Map(),
};

function nowSql() {
  const d = new Date();
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

function response(status, payload) {
  return { status, payload };
}

function resolveActor(headers) {
  const auth = headers?.Authorization || headers?.authorization || '';
  const token = auth.startsWith('Bearer ') ? auth.slice(7).trim() : '';
  if (!token) return null;

  if (db.sessions.has(token)) {
    const userId = db.sessions.get(token);
    return db.usuarios.find((u) => u.id === userId && u.activo === 1) || null;
  }

  // Rehidratar sesiones previas del navegador durante recargas de Vite
  if (token.startsWith('mock_tok_')) {
    const parts = token.split('_');
    const userId = Number(parts[2]);
    const found = db.usuarios.find((u) => u.id === userId && u.activo === 1);
    if (found) {
      db.sessions.set(token, found.id);
      return found;
    }
  }
  return null;
}

function computeDashboard(empresaId, query) {
  const desde = query.get('desde') || '';
  const hasta = query.get('hasta') || '';
  const dispRaw = query.get('dispositivo_id');
  const dispositivoId = dispRaw ? Number(dispRaw) : null;
  const origen = query.get('origen') || '';
  const resultado = query.get('resultado') || '';

  const filtered = db.eventos.filter((ev) => {
    if (desde && ev.fecha < desde) return false;
    if (hasta && ev.fecha > hasta) return false;
    if (dispositivoId && ev.dispositivo_id !== dispositivoId) return false;
    if (origen && ev.origen !== origen) return false;
    if (resultado && ev.resultado !== resultado) return false;
    return true;
  });

  let cumplidas = 0;
  let saltadas = 0;
  let perdidas = 0;
  let segundosCumplidos = 0;
  let sumaPosposiciones = 0;
  let sumaReaccion = 0;
  let conteoReaccion = 0;
  let forzadasTotal = 0;
  let forzadasCumplidas = 0;
  let sinConexion = 0;

  const agotanMap = new Map();
  const tendenciaMap = new Map();
  const calorMap = new Map();
  const rankingMap = new Map();

  for (const ev of filtered) {
    if (ev.resultado === 'cumplida') {
      cumplidas += 1;
      segundosCumplidos += ev.duracion_configurada_segundos;
    } else if (ev.resultado === 'saltada') {
      saltadas += 1;
    } else if (ev.resultado === 'perdida') {
      perdidas += 1;
    }

    sumaPosposiciones += ev.posposiciones_usadas;
    if (typeof ev.reaccion_segundos === 'number') {
      sumaReaccion += ev.reaccion_segundos;
      conteoReaccion += 1;
    }
    if (ev.origen === 'forzada') {
      forzadasTotal += 1;
      if (ev.resultado === 'cumplida') forzadasCumplidas += 1;
    }
    if (ev.sin_conexion === 1) sinConexion += 1;

    if (ev.resultado === 'saltada' && ev.saltos_restantes_dia === 0) {
      const k = `${ev.dispositivo_id}:${ev.fecha}`;
      const cur = agotanMap.get(k) || {
        dispositivo_id: ev.dispositivo_id,
        nombre_equipo: ev.nombre_equipo,
        fecha: ev.fecha,
        eventos: 0,
      };
      cur.eventos += 1;
      agotanMap.set(k, cur);
    }

    const t = tendenciaMap.get(ev.fecha) || { fecha: ev.fecha, evaluadas: 0, cumplidas: 0 };
    t.evaluadas += 1;
    if (ev.resultado === 'cumplida') t.cumplidas += 1;
    tendenciaMap.set(ev.fecha, t);

    const ck = `${ev.dia_semana}:${ev.hora}`;
    const c = calorMap.get(ck) || {
      dia_semana: ev.dia_semana,
      hora: ev.hora,
      total: 0,
      no_cumplidas: 0,
    };
    c.total += 1;
    if (ev.resultado === 'saltada' || ev.resultado === 'perdida') c.no_cumplidas += 1;
    calorMap.set(ck, c);

    const r = rankingMap.get(ev.nombre_equipo) || {
      dispositivo_id: ev.dispositivo_id,
      nombre_equipo: ev.nombre_equipo,
      evaluadas: 0,
      cumplidas: 0,
      saltadas: 0,
      perdidas: 0,
    };
    r.evaluadas += 1;
    if (ev.resultado === 'cumplida') r.cumplidas += 1;
    if (ev.resultado === 'saltada') r.saltadas += 1;
    if (ev.resultado === 'perdida') r.perdidas += 1;
    rankingMap.set(ev.nombre_equipo, r);
  }

  const evaluadas = filtered.length;
  const pct = (num, den) => (den > 0 ? Number(((num / den) * 100).toFixed(1)) : 0);

  const devices = db.dispositivos.filter((d) => d.empresa_id === empresaId && d.activo === 1);
  const globalCfg = db.configuraciones.find((c) => c.empresa_id === empresaId && c.dispositivo_id === null);
  let enLinea = 0;
  let desactualizados = 0;

  for (const d of devices) {
    // En datos mock, consideramos en línea los que reportaron en los últimos minutos de la fecha semilla (18:20+)
    const online = typeof d.ultimo_heartbeat_en === 'string' && d.ultimo_heartbeat_en >= '2026-12-09 18:19:00';
    if (online) enLinea += 1;

    const devCfg = db.configuraciones.find((c) => c.empresa_id === empresaId && c.dispositivo_id === d.id);
    const targetVersion = devCfg ? devCfg.version : globalCfg ? globalCfg.version : 0;
    if (targetVersion > d.version_config_reportada) {
      desactualizados += 1;
    }
  }

  const tokensEmpresa = db.tokens
    .filter((tk) => tk.empresa_id === empresaId)
    .map((tk) => ({
      api_key_id: tk.id,
      etiqueta: tk.etiqueta,
      dispositivos_registrados: tk.dispositivos_registrados,
      max_dispositivos: tk.max_dispositivos,
      cupos_disponibles: Math.max(0, tk.max_dispositivos - tk.dispositivos_registrados),
      estado_token: tk.estado,
    }));

  const msgs = db.mensajes.filter((m) => m.empresa_id === empresaId);
  let totalNotif = 0;
  let totalAlarmas = 0;
  let totalDest = 0;
  let totalEnt = 0;
  let alarmEnt = 0;
  let alarmConf = 0;
  let alarmPend = 0;

  for (const m of msgs) {
    if (m.tipo === 'notificacion') totalNotif += 1;
    if (m.tipo === 'alarma') totalAlarmas += 1;
    totalDest += m.total_destinatarios || 0;
    totalEnt += m.entregados || 0;
    if (m.tipo === 'alarma') {
      alarmEnt += m.entregados || 0;
      alarmConf += m.confirmados || 0;
      alarmPend += Math.max(0, (m.entregados || 0) - (m.confirmados || 0));
    }
  }

  return {
    cumplimiento: {
      pausas_evaluadas: evaluadas,
      cumplidas,
      saltadas,
      perdidas,
      porcentaje_cumplimiento: pct(cumplidas, evaluadas),
      minutos_pausa_realizados: Number((segundosCumplidos / 60).toFixed(1)),
      promedio_posposiciones: evaluadas > 0 ? Number((sumaPosposiciones / evaluadas).toFixed(2)) : 0,
      tiempo_medio_reaccion_segundos:
        conteoReaccion > 0 ? Number((sumaReaccion / conteoReaccion).toFixed(1)) : null,
      pausas_forzadas: {
        total: forzadasTotal,
        cumplidas: forzadasCumplidas,
        porcentaje_cumplimiento: pct(forzadasCumplidas, forzadasTotal),
      },
      pausas_sin_conexion: sinConexion,
    },
    equipos_agotan_saltos: Array.from(agotanMap.values()).sort((a, b) =>
      b.fecha.localeCompare(a.fecha),
    ),
    tendencia_cumplimiento: Array.from(tendenciaMap.values())
      .sort((a, b) => a.fecha.localeCompare(b.fecha))
      .map((item) => ({
        ...item,
        porcentaje_cumplimiento: pct(item.cumplidas, item.evaluadas),
      })),
    mapa_calor_dia_hora: Array.from(calorMap.values()).map((item) => ({
      ...item,
      porcentaje_no_cumplidas: pct(item.no_cumplidas, item.total),
    })),
    ranking_equipos: Array.from(rankingMap.values())
      .map((item) => ({
        ...item,
        porcentaje_cumplimiento: pct(item.cumplidas, item.evaluadas),
      }))
      .sort((a, b) => a.porcentaje_cumplimiento - b.porcentaje_cumplimiento || b.saltadas - a.saltadas),
    estado_equipos: {
      total_activos: devices.length,
      en_linea: enLinea,
      fuera_de_linea: Math.max(0, devices.length - enLinea),
      configuracion_desactualizada: desactualizados,
      cupos_tokens: tokensEmpresa,
    },
    mensajes: {
      mensajes_por_tipo: {
        notificacion: totalNotif,
        alarma: totalAlarmas,
      },
      porcentaje_entrega: pct(totalEnt, totalDest),
      porcentaje_alarmas_confirmadas: pct(alarmConf, alarmEnt),
      tiempo_medio_confirmacion_segundos: db.mensajesResumen.tiempo_medio_confirmacion_segundos,
      alarmas_pendientes_confirmar: alarmPend,
      alarmas_pendientes_detalle:
        alarmPend > 0 ? db.mensajesResumen.alarmas_pendientes_detalle : [],
    },
  };
}

export async function handleMockRequest({ method, path, body, headers }) {
  await new Promise((r) => setTimeout(r, 90));

  const url = new URL(path, 'http://localhost');
  const pathname = url.pathname;
  const query = url.searchParams;

  // POST /api/auth/login
  if (method === 'POST' && pathname === '/api/auth/login') {
    const errors = {};
    const username = String(body?.username || '').trim();
    const password = String(body?.password || '');
    if (!username) errors.username = 'Ingrese su usuario.';
    if (!password) errors.password = 'Ingrese su contraseña.';
    if (Object.keys(errors).length > 0) {
      return response(422, { ok: false, message: 'Revise los campos indicados.', errors });
    }

    const user = db.usuarios.find((u) => u.username.toLowerCase() === username.toLowerCase());
    if (!user || user.activo !== 1 || password.length < 4) {
      return response(401, {
        ok: false,
        message: 'Credenciales inválidas o cuenta desactivada.',
      });
    }

    const empresa = user.empresa_id
      ? db.empresas.find((e) => e.id === user.empresa_id)
      : null;

    const token = `mock_tok_${user.id}_${Date.now()}`;
    db.sessions.set(token, user.id);
    user.ultimo_login_en = nowSql();

    return response(200, {
      ok: true,
      token,
      expira_en: '2026-12-10 18:30:00',
      usuario: {
        id: user.id,
        empresa_id: user.empresa_id,
        empresa_nombre: empresa ? empresa.nombre : null,
        rol: user.rol,
        nombre_completo: user.nombre_completo,
        username: user.username,
      },
    });
  }

  // POST /api/auth/logout
  if (method === 'POST' && pathname === '/api/auth/logout') {
    const auth = headers?.Authorization || '';
    if (auth.startsWith('Bearer ')) {
      db.sessions.delete(auth.slice(7).trim());
    }
    return response(200, { ok: true, message: 'Sesión cerrada.' });
  }

  const actor = resolveActor(headers);
  if (!actor) {
    return response(401, { ok: false, message: 'Sesión inválida o expirada.' });
  }

  // GET /api/auth/me
  if (method === 'GET' && pathname === '/api/auth/me') {
    const empresa = actor.empresa_id
      ? db.empresas.find((e) => e.id === actor.empresa_id)
      : null;
    return response(200, {
      ok: true,
      usuario: {
        id: actor.id,
        empresa_id: actor.empresa_id,
        empresa_nombre: empresa ? empresa.nombre : null,
        rol: actor.rol,
        nombre_completo: actor.nombre_completo,
        username: actor.username,
      },
    });
  }

  // EMPRESAS (Root)
  if (pathname === '/api/empresas') {
    if (actor.rol !== 'root') {
      return response(403, { ok: false, message: 'Solo Root gestiona empresas.' });
    }
    if (method === 'GET') {
      return response(200, { ok: true, empresas: clone(db.empresas) });
    }
    if (method === 'POST') {
      const errors = {};
      const nombre = String(body?.nombre || '').trim();
      const nit = String(body?.nit || '').trim() || null;
      const contactoNombre = String(body?.contacto_nombre || '').trim() || null;
      const contactoEmail = String(body?.contacto_email || '').trim() || null;

      if (!nombre) errors.nombre = 'El nombre de la empresa es obligatorio.';
      if (contactoEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactoEmail)) {
        errors.contacto_email = 'Ingrese un correo electrónico válido.';
      }
      if (nit && db.empresas.some((e) => e.nit && e.nit.toLowerCase() === nit.toLowerCase())) {
        errors.nit = 'Ya existe una empresa registrada con este NIT.';
      }
      if (Object.keys(errors).length > 0) {
        return response(422, { ok: false, message: 'Datos de empresa inválidos.', errors });
      }

      const nueva = {
        id: Math.max(0, ...db.empresas.map((e) => e.id)) + 1,
        nombre,
        nit,
        contacto_nombre: contactoNombre,
        contacto_email: contactoEmail,
        servicio_activo: 1,
        motivo_suspension: null,
        creado_en: nowSql(),
        actualizado_en: nowSql(),
      };
      db.empresas.unshift(nueva);
      return response(201, { ok: true, empresa: clone(nueva) });
    }
  }

  const empMatch = pathname.match(/^\/api\/empresas\/(\d+)(\/servicio)?$/);
  if (empMatch) {
    if (actor.rol !== 'root') {
      return response(403, { ok: false, message: 'Solo Root modifica empresas.' });
    }
    const id = Number(empMatch[1]);
    const isServicio = Boolean(empMatch[2]);
    const emp = db.empresas.find((e) => e.id === id);
    if (!emp) return response(404, { ok: false, message: 'Empresa no encontrada.' });

    if (isServicio && method === 'PATCH') {
      const activo = Boolean(body?.servicio_activo);
      const motivo = String(body?.motivo_suspension || '').trim() || null;
      if (!activo && !motivo) {
        return response(422, {
          ok: false,
          message: 'Indique el motivo de corte del servicio.',
          errors: { motivo_suspension: 'El motivo de suspensión es obligatorio al cortar el servicio.' },
        });
      }
      emp.servicio_activo = activo ? 1 : 0;
      emp.motivo_suspension = activo ? null : motivo;
      emp.actualizado_en = nowSql();
      for (const tk of db.tokens) {
        if (tk.empresa_id === emp.id) tk.servicio_activo = emp.servicio_activo;
      }
      return response(200, { ok: true, empresa: clone(emp) });
    }

    if (!isServicio && method === 'PUT') {
      const errors = {};
      const nombre = String(body?.nombre || '').trim();
      const nit = String(body?.nit || '').trim() || null;
      const contactoNombre = String(body?.contacto_nombre || '').trim() || null;
      const contactoEmail = String(body?.contacto_email || '').trim() || null;
      if (!nombre) errors.nombre = 'El nombre de la empresa es obligatorio.';
      if (contactoEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactoEmail)) {
        errors.contacto_email = 'Ingrese un correo electrónico válido.';
      }
      if (Object.keys(errors).length > 0) {
        return response(422, { ok: false, message: 'Datos inválidos.', errors });
      }
      emp.nombre = nombre;
      emp.nit = nit;
      emp.contacto_nombre = contactoNombre;
      emp.contacto_email = contactoEmail;
      emp.actualizado_en = nowSql();
      for (const tk of db.tokens) {
        if (tk.empresa_id === emp.id) tk.empresa_nombre = nombre;
      }
      for (const u of db.usuarios) {
        if (u.empresa_id === emp.id) u.empresa_nombre = nombre;
      }
      return response(200, { ok: true, empresa: clone(emp) });
    }
  }

  // TOKENS (Root gestiona, Admin consulta los de su empresa)
  if (pathname === '/api/tokens') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Sin permiso para consultar tokens.' });
    }
    if (method === 'GET') {
      const filterEmpresa =
        actor.rol === 'root'
          ? query.get('empresa_id')
            ? Number(query.get('empresa_id'))
            : null
          : actor.empresa_id;
      const list = filterEmpresa
        ? db.tokens.filter((t) => t.empresa_id === filterEmpresa)
        : db.tokens;
      return response(200, { ok: true, tokens: clone(list) });
    }
    if (method === 'POST') {
      if (actor.rol !== 'root') {
        return response(403, { ok: false, message: 'Solo Root genera tokens.' });
      }
      const errors = {};
      const empresaId = Number(body?.empresa_id || 0);
      const etiqueta = String(body?.etiqueta || 'Token principal').trim();
      const maxDisp = Number(body?.max_dispositivos);
      const expiraEn = String(body?.expira_en || '').trim() || null;
      const emp = db.empresas.find((e) => e.id === empresaId);

      if (!emp) errors.empresa_id = 'Seleccione una empresa válida.';
      if (!etiqueta) errors.etiqueta = 'Indique una etiqueta descriptiva.';
      if (!Number.isInteger(maxDisp) || maxDisp < 1) {
        errors.max_dispositivos = 'El cupo debe ser un entero mayor o igual a 1.';
      }
      if (Object.keys(errors).length > 0) {
        return response(422, { ok: false, message: 'Revise los parámetros del token.', errors });
      }

      const randomHex = Array.from({ length: 16 }, () =>
        Math.floor(Math.random() * 16).toString(16),
      ).join('');
      const nuevo = {
        id: Math.max(0, ...db.tokens.map((t) => t.id)) + 1,
        empresa_id: emp.id,
        empresa_nombre: emp.nombre,
        servicio_activo: emp.servicio_activo,
        token_key: `tok_sst_${maxDisp}pcs_${randomHex}`,
        etiqueta,
        max_dispositivos: maxDisp,
        dispositivos_registrados: 0,
        estado: 'activo',
        expira_en: expiraEn ? (expiraEn.length === 10 ? `${expiraEn} 23:59:59` : expiraEn) : null,
        ultimo_uso_en: null,
        creado_en: nowSql(),
      };
      db.tokens.unshift(nuevo);
      return response(201, { ok: true, token: clone(nuevo) });
    }
  }

  const tokMatch = pathname.match(/^\/api\/tokens\/(\d+)$/);
  if (tokMatch && method === 'PUT') {
    if (actor.rol !== 'root') {
      return response(403, { ok: false, message: 'Solo Root edita tokens.' });
    }
    const id = Number(tokMatch[1]);
    const tk = db.tokens.find((t) => t.id === id);
    if (!tk) return response(404, { ok: false, message: 'Token no encontrado.' });

    const errors = {};
    const etiqueta =
      body?.etiqueta !== undefined ? String(body.etiqueta).trim() : tk.etiqueta;
    const maxDisp =
      body?.max_dispositivos !== undefined ? Number(body.max_dispositivos) : tk.max_dispositivos;
    const estado = body?.estado || tk.estado;
    const expiraRaw = body?.expira_en !== undefined ? body.expira_en : tk.expira_en;

    if (!etiqueta) errors.etiqueta = 'La etiqueta no puede quedar vacía.';
    if (!Number.isInteger(maxDisp) || maxDisp < 1) {
      errors.max_dispositivos = 'El cupo debe ser un entero ≥ 1.';
    }
    if (!['activo', 'suspendido', 'revocado'].includes(estado)) {
      errors.estado = 'Estado de token inválido.';
    }
    if (Object.keys(errors).length > 0) {
      return response(422, { ok: false, message: 'Error de validación.', errors });
    }

    tk.etiqueta = etiqueta;
    tk.max_dispositivos = maxDisp;
    tk.estado = estado;
    tk.expira_en = expiraRaw
      ? String(expiraRaw).length === 10
        ? `${expiraRaw} 23:59:59`
        : String(expiraRaw)
      : null;
    return response(200, { ok: true, token: clone(tk) });
  }

  // USUARIOS (Root -> administrador, Administrador -> empleado)
  if (pathname === '/api/usuarios') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Sin permiso para gestionar usuarios.' });
    }
    const targetRol = actor.rol === 'root' ? 'administrador' : 'empleado';

    if (method === 'GET') {
      const filterEmpresa =
        actor.rol === 'root'
          ? query.get('empresa_id')
            ? Number(query.get('empresa_id'))
            : null
          : actor.empresa_id;
      const list = db.usuarios.filter(
        (u) => u.rol === targetRol && (!filterEmpresa || u.empresa_id === filterEmpresa),
      );
      return response(200, { ok: true, usuarios: clone(list) });
    }

    if (method === 'POST') {
      const errors = {};
      const empresaId =
        actor.rol === 'root' ? Number(body?.empresa_id || 0) : actor.empresa_id;
      const nombreCompleto = String(body?.nombre_completo || '').trim();
      const username = String(body?.username || '').trim();
      const email = String(body?.email || '').trim() || null;
      const password = String(body?.password || '');
      const emp = db.empresas.find((e) => e.id === empresaId);

      if (!emp) errors.empresa_id = 'Seleccione una empresa válida.';
      if (!nombreCompleto) errors.nombre_completo = 'El nombre completo es obligatorio.';
      if (!username) errors.username = 'El nombre de usuario es obligatorio.';
      else if (db.usuarios.some((u) => u.username.toLowerCase() === username.toLowerCase())) {
        errors.username = 'Este nombre de usuario ya está en uso.';
      }
      if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        errors.email = 'Ingrese un correo electrónico válido.';
      }
      if (password.length < 6) {
        errors.password = 'La contraseña debe tener al menos 6 caracteres.';
      }
      if (Object.keys(errors).length > 0) {
        return response(422, { ok: false, message: 'Revise los datos del usuario.', errors });
      }

      const nuevo = {
        id: Math.max(0, ...db.usuarios.map((u) => u.id)) + 1,
        empresa_id: emp.id,
        empresa_nombre: emp.nombre,
        nombre_completo: nombreCompleto,
        username,
        email,
        rol: targetRol,
        activo: body?.activo === false ? 0 : 1,
        ultimo_login_en: null,
        creado_en: nowSql(),
      };
      db.usuarios.unshift(nuevo);
      return response(201, { ok: true, usuario: clone(nuevo) });
    }
  }

  const usrMatch = pathname.match(/^\/api\/usuarios\/(\d+)$/);
  if (usrMatch && method === 'PUT') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Sin permiso.' });
    }
    const targetRol = actor.rol === 'root' ? 'administrador' : 'empleado';
    const id = Number(usrMatch[1]);
    const usr = db.usuarios.find((u) => u.id === id);
    if (!usr) return response(404, { ok: false, message: 'Usuario no encontrado.' });
    if (usr.rol !== targetRol || (actor.rol !== 'root' && usr.empresa_id !== actor.empresa_id)) {
      return response(403, { ok: false, message: 'No puede modificar este usuario.' });
    }

    const errors = {};
    const nombreCompleto =
      body?.nombre_completo !== undefined
        ? String(body.nombre_completo).trim()
        : usr.nombre_completo;
    const email =
      body?.email !== undefined ? String(body.email || '').trim() || null : usr.email;
    const password = body?.password ? String(body.password) : null;

    if (!nombreCompleto) errors.nombre_completo = 'El nombre completo es obligatorio.';
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      errors.email = 'Correo inválido.';
    }
    if (password !== null && password.length < 6) {
      errors.password = 'Mínimo 6 caracteres.';
    }
    if (Object.keys(errors).length > 0) {
      return response(422, { ok: false, message: 'Datos inválidos.', errors });
    }

    usr.nombre_completo = nombreCompleto;
    usr.email = email;
    if (body?.activo !== undefined) usr.activo = body.activo ? 1 : 0;
    return response(200, { ok: true, usuario: clone(usr) });
  }

  // DISPOSITIVOS
  if (pathname === '/api/dispositivos' && method === 'GET') {
    const empresaId =
      actor.rol === 'root' ? Number(query.get('empresa_id') || 1) : actor.empresa_id;
    let list = clone(db.dispositivos.filter((d) => d.empresa_id === empresaId && d.activo === 1));
    if (actor.rol === 'empleado') {
      // RF-FE-13: ocultar IP, huella ni parámetros técnicos al rol Empleado
      list = list.map(({ ip_local, huella_dispositivo, api_key_id, ...safe }) => safe);
    }
    return response(200, { ok: true, dispositivos: list });
  }

  if (pathname === '/api/dispositivos/pausa-forzada' && method === 'POST') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Solo el Administrador o Root lanzan pausas forzadas.' });
    }
    const empresaId = actor.rol === 'root' ? Number(body?.empresa_id || 1) : actor.empresa_id;
    const alcance = body?.alcance || 'todos';
    const ids = Array.isArray(body?.dispositivo_ids) ? body.dispositivo_ids.map(Number) : [];

    if (alcance === 'seleccionados' && ids.length === 0) {
      return response(422, {
        ok: false,
        message: 'Seleccione al menos un equipo.',
        errors: { dispositivo_ids: 'Debe marcar al menos un equipo destino.' },
      });
    }

    let count = 0;
    for (const d of db.dispositivos) {
      if (d.empresa_id === empresaId && d.activo === 1) {
        if (alcance === 'todos' || ids.includes(d.id)) {
          d.comando_pendiente = 'pausa_forzada';
          count += 1;
        }
      }
    }
    return response(200, { ok: true, dispositivos_notificados: count });
  }

  const dispDelMatch = pathname.match(/^\/api\/dispositivos\/(\d+)$/);
  if (dispDelMatch && method === 'DELETE') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Sin permiso para liberar cupos.' });
    }
    const id = Number(dispDelMatch[1]);
    const idx = db.dispositivos.findIndex(
      (d) => d.id === id && (actor.rol === 'root' || d.empresa_id === actor.empresa_id),
    );
    if (idx === -1) {
      return response(404, { ok: false, message: 'Equipo no encontrado.' });
    }
    const [removed] = db.dispositivos.splice(idx, 1);
    const tk = db.tokens.find((t) => t.id === removed.api_key_id);
    if (tk && tk.dispositivos_registrados > 0) {
      tk.dispositivos_registrados -= 1;
    }
    db.configuraciones = db.configuraciones.filter((c) => c.dispositivo_id !== id);
    return response(200, {
      ok: true,
      message: 'Dispositivo desvinculado y cupo liberado.',
    });
  }

  // DESCARGA EJECUTABLE (RF-API-16 / RF-FE-07)
  if (pathname === '/api/descargas/ejecutable' && method === 'GET') {
    if (actor.rol === 'empleado') {
      return response(403, { ok: false, message: 'Sin permiso para descargar el instalador.' });
    }
    return response(200, {
      ok: true,
      __mockDownload: true,
      filename: 'PausasActivas.exe',
    });
  }

  // CONFIGURACIÓN DE PAUSAS (RF-API-10 / RF-FE-09)
  if (pathname === '/api/configuracion') {
    const empresaId =
      actor.rol === 'root'
        ? Number(query.get('empresa_id') || body?.empresa_id || 1)
        : actor.empresa_id;

    if (method === 'GET') {
      const dispParam = query.get('dispositivo_id');
      const dispId = dispParam ? Number(dispParam) : null;
      const cfg =
        db.configuraciones.find(
          (c) => c.empresa_id === empresaId && c.dispositivo_id === dispId,
        ) || null;
      return response(200, { ok: true, configuracion: clone(cfg) });
    }

    if (method === 'PUT') {
      const errors = {};
      const dispId = body?.dispositivo_id ? Number(body.dispositivo_id) : null;
      const horas = Array.isArray(body?.horas_pausa) ? body.horas_pausa : [];
      const dias = Array.isArray(body?.dias_laborables) ? body.dias_laborables : [];
      const duracion = Number(body?.duracion_segundos);
      const posponerMin = Number(body?.posponer_minutos);
      const maxPosp =
        body?.max_posposiciones === '' || body?.max_posposiciones === undefined
          ? NaN
          : Number(body.max_posposiciones);
      const maxSaltosRaw = body?.max_saltos_dia;
      const maxSaltos =
        maxSaltosRaw === '' || maxSaltosRaw === null || maxSaltosRaw === undefined
          ? NaN
          : Number(maxSaltosRaw);

      if (horas.length === 0 || horas.some((h) => !/^([01]\d|2[0-3]):[0-5]\d$/.test(h))) {
        errors.horas_pausa = 'Indique al menos una hora válida en formato HH:mm.';
      }
      if (dias.length === 0 || dias.some((d) => !VALID_DAYS.includes(d))) {
        errors.dias_laborables = 'Seleccione al menos un día laborable (Lunes a Domingo).';
      }
      if (!Number.isInteger(duracion) || duracion < 5 || duracion > 3600) {
        errors.duracion_segundos = 'La duración debe estar entre 5 y 3600 segundos.';
      }
      if (!Number.isInteger(posponerMin) || posponerMin < 1 || posponerMin > 60) {
        errors.posponer_minutos = 'Los minutos de posposición deben estar entre 1 y 60.';
      }
      if (!Number.isInteger(maxPosp) || maxPosp < 0 || maxPosp > 10) {
        errors.max_posposiciones = 'Las posposiciones permitidas deben estar entre 0 y 10.';
      }
      if (!Number.isInteger(maxSaltos) || maxSaltos < 0 || maxSaltos > 255) {
        errors.max_saltos_dia =
          'Campo obligatorio: defina un entero entre 0 (no se puede saltar) y 255.';
      }

      if (Object.keys(errors).length > 0) {
        return response(422, {
          ok: false,
          message: 'Corrija los campos marcados antes de guardar el horario.',
          errors,
        });
      }

      const uniqueHoras = Array.from(new Set(horas)).sort();
      let existing = db.configuraciones.find(
        (c) => c.empresa_id === empresaId && c.dispositivo_id === dispId,
      );

      if (existing) {
        existing.version += 1;
        existing.horas_pausa = uniqueHoras;
        existing.dias_laborables = dias;
        existing.duracion_segundos = duracion;
        existing.posponer_minutos = posponerMin;
        existing.max_posposiciones = maxPosp;
        existing.max_saltos_dia = maxSaltos;
        existing.bloqueo_pantalla_completa = 1;
        existing.actualizado_por_usuario_id = actor.id;
        existing.actualizado_en = nowSql();
      } else {
        existing = {
          id: Math.max(0, ...db.configuraciones.map((c) => c.id)) + 1,
          empresa_id: empresaId,
          dispositivo_id: dispId,
          version: 1,
          horas_pausa: uniqueHoras,
          dias_laborables: dias,
          duracion_segundos: duracion,
          posponer_minutos: posponerMin,
          max_posposiciones: maxPosp,
          max_saltos_dia: maxSaltos,
          bloqueo_pantalla_completa: 1,
          actualizado_por_usuario_id: actor.id,
          actualizado_en: nowSql(),
        };
        db.configuraciones.push(existing);
      }

      if (dispId !== null) {
        const dev = db.dispositivos.find((d) => d.id === dispId);
        if (dev) dev.tiene_excepcion = 1;
      } else if (body?.aplicar_a_todos) {
        db.configuraciones = db.configuraciones.filter(
          (c) => !(c.empresa_id === empresaId && c.dispositivo_id !== null),
        );
        for (const d of db.dispositivos) {
          if (d.empresa_id === empresaId) d.tiene_excepcion = 0;
        }
      }

      return response(200, { ok: true, configuracion: clone(existing) });
    }
  }

  // UPLOAD IMAGEN (RF-API-14 / RF-FE-10)
  if (pathname === '/api/uploads/imagen' && method === 'POST') {
    const file = body instanceof FormData ? body.get('imagen') : null;
    if (!file || typeof file !== 'object') {
      return response(422, {
        ok: false,
        message: 'Adjunte una imagen válida.',
        errors: { imagen: 'Seleccione un archivo JPG, PNG o WEBP.' },
      });
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      return response(422, {
        ok: false,
        message: 'Formato no permitido.',
        errors: { imagen: 'Solo se admiten imágenes JPG, PNG o WEBP.' },
      });
    }
    if (file.size > 10 * 1024 * 1024) {
      return response(422, {
        ok: false,
        message: 'Archivo demasiado grande.',
        errors: { imagen: 'La imagen no debe superar los 10 MB.' },
      });
    }
    const objectUrl = URL.createObjectURL(file);
    return response(201, { ok: true, imagen_url: objectUrl });
  }

  // MENSAJES: NOTIFICACIONES Y ALARMAS (RF-API-11 / RF-FE-10)
  if (pathname === '/api/mensajes') {
    const empresaId =
      actor.rol === 'root'
        ? Number(query.get('empresa_id') || body?.empresa_id || 1)
        : actor.empresa_id;

    if (method === 'GET') {
      const list = db.mensajes.filter((m) => m.empresa_id === empresaId);
      return response(200, { ok: true, mensajes: clone(list) });
    }

    if (method === 'POST') {
      const errors = {};
      const tipo = body?.tipo || 'notificacion';
      if (tipo === 'alarma' && actor.rol === 'empleado') {
        return response(403, {
          ok: false,
          message: 'El rol Empleado solo puede enviar notificaciones informativas.',
        });
      }

      const titulo = String(body?.titulo || '').trim();
      const texto = String(body?.texto_mensaje || '').trim();
      const alineacion = body?.alineacion_texto || 'izquierda';
      const imagenOrigen = body?.imagen_origen || 'ninguna';
      const imagenUrl = String(body?.imagen_url || '').trim() || null;
      const modo = body?.programacion_modo || 'inmediato';
      const alcance = body?.alcance_destinatarios || 'todos';
      const dispIds = Array.isArray(body?.dispositivo_ids)
        ? body.dispositivo_ids.map(Number)
        : [];

      if (!titulo) errors.titulo = 'El título del mensaje es obligatorio.';
      if (!texto) errors.texto_mensaje = 'Escriba el contenido del mensaje.';
      if (imagenOrigen === 'url_externa' && (!imagenUrl || !/^https?:\/\/.+/i.test(imagenUrl))) {
        errors.imagen_url = 'Ingrese una URL externa válida con http:// o https://.';
      }
      if (imagenOrigen === 'archivo_subido' && !imagenUrl) {
        errors.imagen_url = 'Suba primero el archivo de imagen.';
      }
      if (modo === 'una_vez' && !String(body?.fecha_hora_unica || '').trim()) {
        errors.fecha_hora_unica = 'Seleccione la fecha y hora de envío.';
      }
      if (modo === 'diario') {
        if (!/^([01]\d|2[0-3]):[0-5]\d/.test(String(body?.hora_diaria || ''))) {
          errors.hora_diaria = 'Indique la hora diaria (HH:mm).';
        }
        if (!Array.isArray(body?.dias_semana) || body.dias_semana.length === 0) {
          errors.dias_semana = 'Marque al menos un día de la semana.';
        }
      }
      if (alcance === 'seleccionados' && dispIds.length === 0) {
        errors.dispositivo_ids = 'Seleccione al menos un computador destinatario.';
      }

      if (Object.keys(errors).length > 0) {
        return response(422, {
          ok: false,
          message: 'Revise los campos del mensaje antes de programar el envío.',
          errors,
        });
      }

      const activeDevices = db.dispositivos.filter(
        (d) => d.empresa_id === empresaId && d.activo === 1,
      );
      const totalDest =
        alcance === 'todos'
          ? activeDevices.length
          : activeDevices.filter((d) => dispIds.includes(d.id)).length;

      const nuevo = {
        id: Math.max(0, ...db.mensajes.map((m) => m.id)) + 1,
        empresa_id: empresaId,
        creado_por_usuario_id: actor.id,
        creado_por_nombre: actor.nombre_completo,
        tipo,
        prioridad: tipo === 'alarma' ? 'critica' : body?.prioridad || 'normal',
        titulo,
        texto_mensaje: texto,
        alineacion_texto: alineacion,
        imagen_origen: imagenOrigen,
        imagen_url: imagenOrigen === 'ninguna' ? null : imagenUrl,
        imagen_alt: String(body?.imagen_alt || '').trim() || null,
        programacion_modo: modo,
        fecha_hora_unica: modo === 'una_vez' ? body.fecha_hora_unica.replace('T', ' ') : null,
        hora_diaria: modo === 'diario' ? body.hora_diaria : null,
        dias_semana: modo === 'diario' ? body.dias_semana : null,
        alcance_destinatarios: alcance,
        total_destinatarios: totalDest,
        entregados: modo === 'inmediato' ? totalDest : 0,
        confirmados: 0,
        activo: 1,
        creado_en: nowSql(),
      };
      db.mensajes.unshift(nuevo);

      return response(201, {
        ok: true,
        mensaje_id: nuevo.id,
        total_destinatarios: totalDest,
        mensaje: clone(nuevo),
      });
    }
  }

  // ESTADÍSTICAS (Exclusivo Administrador - RF-FE-12 / RF-API-17)
  if (pathname === '/api/estadisticas' && method === 'GET') {
    if (actor.rol !== 'administrador') {
      return response(403, {
        ok: false,
        message: 'El dashboard de estadísticas es exclusivo para el Administrador de empresa.',
      });
    }
    return response(200, {
      ok: true,
      ...computeDashboard(actor.empresa_id, query),
    });
  }

  return response(404, { ok: false, message: `Ruta no encontrada: ${method} ${pathname}` });
}
