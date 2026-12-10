import { lazy, Suspense } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { DEFAULT_ROUTE_BY_ROLE, useAuth } from './context/AuthContext.jsx';
import AppShell from './components/AppShell.jsx';
import LoginPage from './pages/LoginPage.jsx';

// vercel-react-best-practices: bundle-dynamic-imports (una vista por chunk)
const LandingPage = lazy(() => import('./pages/LandingPage.jsx'));
const EmpresasPage = lazy(() => import('./pages/root/EmpresasPage.jsx'));
const TokensPage = lazy(() => import('./pages/root/TokensPage.jsx'));
const AdministradoresPage = lazy(() => import('./pages/root/AdministradoresPage.jsx'));
const EquiposPage = lazy(() => import('./pages/admin/EquiposPage.jsx'));
const EmpleadosPage = lazy(() => import('./pages/admin/EmpleadosPage.jsx'));
const EstadisticasPage = lazy(() => import('./pages/admin/EstadisticasPage.jsx'));
const HorariosPage = lazy(() => import('./pages/shared/HorariosPage.jsx'));
const NotificacionesPage = lazy(() => import('./pages/shared/NotificacionesPage.jsx'));

const pageFallback = (
  <div aria-busy="true" aria-label="Cargando vista">
    <div className="skeleton-block" style={{ height: 64, marginBottom: 22 }} />
    <div className="skeleton-block" />
    <div className="skeleton-block" />
    <div className="skeleton-block" />
  </div>
);

/** RF-FE-01: si la ruta no corresponde al rol, redirige a su módulo por defecto. */
function RequireRole({ roles, children }) {
  const { user } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  if (!roles.includes(user.rol)) {
    return <Navigate to={DEFAULT_ROUTE_BY_ROLE[user.rol] || '/login'} replace />;
  }
  return <Suspense fallback={pageFallback}>{children}</Suspense>;
}

function RequireAuth({ children }) {
  const { isAuthenticated } = useAuth();
  return isAuthenticated ? children : <Navigate to="/login" replace />;
}

function HomeRedirect() {
  const { user } = useAuth();
  return <Navigate to={user ? DEFAULT_ROUTE_BY_ROLE[user.rol] : '/'} replace />;
}

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<Suspense fallback={pageFallback}><LandingPage /></Suspense>} />
      <Route path="/login" element={<LoginPage />} />
      <Route
        element={
          <RequireAuth>
            <AppShell />
          </RequireAuth>
        }
      >
        <Route path="/empresas" element={<RequireRole roles={['root']}><EmpresasPage /></RequireRole>} />
        <Route path="/tokens" element={<RequireRole roles={['root']}><TokensPage /></RequireRole>} />
        <Route path="/administradores" element={<RequireRole roles={['root']}><AdministradoresPage /></RequireRole>} />
        <Route path="/equipos" element={<RequireRole roles={['administrador']}><EquiposPage /></RequireRole>} />
        <Route path="/empleados" element={<RequireRole roles={['administrador']}><EmpleadosPage /></RequireRole>} />
        <Route path="/estadisticas" element={<RequireRole roles={['administrador']}><EstadisticasPage /></RequireRole>} />
        <Route path="/horarios" element={<RequireRole roles={['administrador', 'empleado']}><HorariosPage /></RequireRole>} />
        <Route path="/notificaciones" element={<RequireRole roles={['administrador', 'empleado']}><NotificacionesPage /></RequireRole>} />
      </Route>
      <Route path="*" element={<HomeRedirect />} />
    </Routes>
  );
}
