const SESSION_KEY = 'pausas_sst_session:v2';

let memoryCache = undefined;

export function readSession() {
  if (memoryCache !== undefined) {
    return memoryCache;
  }
  try {
    const raw = window.localStorage.getItem(SESSION_KEY);
    if (!raw) {
      memoryCache = null;
      return null;
    }
    const parsed = JSON.parse(raw);
    if (!parsed || typeof parsed.token !== 'string' || !parsed.usuario) {
      memoryCache = null;
      return null;
    }
    memoryCache = parsed;
    return parsed;
  } catch {
    memoryCache = null;
    return null;
  }
}

export function writeSession(session) {
  const minimal = {
    token: session.token,
    expira_en: session.expira_en ?? null,
    usuario: {
      id: session.usuario.id,
      empresa_id: session.usuario.empresa_id ?? null,
      empresa_nombre: session.usuario.empresa_nombre ?? null,
      rol: session.usuario.rol,
      nombre_completo: session.usuario.nombre_completo,
      username: session.usuario.username,
    },
  };
  memoryCache = minimal;
  try {
    window.localStorage.setItem(SESSION_KEY, JSON.stringify(minimal));
  } catch {
    // Incognito o cuota agotada: se mantiene en memoria durante la pestaña activa
  }
  return minimal;
}

export function clearSession() {
  memoryCache = null;
  try {
    window.localStorage.removeItem(SESSION_KEY);
  } catch {
    // Ignorar errores de acceso a almacenamiento
  }
}
