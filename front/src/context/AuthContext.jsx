import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { apiClient, setUnauthorizedHandler } from '../services/apiClient.js';
import { clearSession, readSession, writeSession } from '../services/sessionStorage.js';

const AuthContext = createContext(null);

export const DEFAULT_ROUTE_BY_ROLE = {
  root: '/empresas',
  administrador: '/equipos',
  empleado: '/horarios',
};

export function AuthProvider({ children }) {
  const [session, setSession] = useState(() => readSession());

  const forceLogout = useCallback(() => {
    clearSession();
    setSession(null);
  }, []);

  useEffect(() => {
    setUnauthorizedHandler(forceLogout);
    return () => setUnauthorizedHandler(null);
  }, [forceLogout]);

  const login = useCallback(async (username, password) => {
    const res = await apiClient.post(
      '/api/auth/login',
      { username, password },
      { skipAuthRedirect: true },
    );
    const saved = writeSession(res);
    setSession(saved);
    return saved;
  }, []);

  const logout = useCallback(async () => {
    try {
      await apiClient.post('/api/auth/logout', {}, { skipAuthRedirect: true });
    } catch {
      // Incluso si el servidor ya expiró el token, limpiamos la sesión local
    } finally {
      clearSession();
      setSession(null);
    }
  }, []);

  const value = useMemo(
    () => ({
      session,
      user: session?.usuario ?? null,
      isAuthenticated: Boolean(session?.token && session?.usuario),
      login,
      logout,
    }),
    [session, login, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth debe usarse dentro de AuthProvider');
  }
  return ctx;
}
