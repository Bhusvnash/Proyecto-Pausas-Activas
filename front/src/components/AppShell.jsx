import { useState } from 'react';
import { NavLink, Outlet } from 'react-router-dom';
import ShieldCheck from 'lucide-react/icons/shield-check';
import Building2 from 'lucide-react/icons/building-2';
import KeyRound from 'lucide-react/icons/key-round';
import Users from 'lucide-react/icons/users';
import Clock from 'lucide-react/icons/clock';
import Monitor from 'lucide-react/icons/monitor';
import BellRing from 'lucide-react/icons/bell-ring';
import BarChart3 from 'lucide-react/icons/bar-chart-3';
import LogOut from 'lucide-react/icons/log-out';
import Menu from 'lucide-react/icons/menu';
import X from 'lucide-react/icons/x';
import { useAuth } from '../context/AuthContext.jsx';
import { USE_TEMP_MOCKS } from '../services/apiClient.js';

/**
 * RF-FE-01: Módulos estrictos por rol.
 * - Root: Empresas, Tokens y Cupos, Usuarios Administradores
 * - Administrador: Horarios de Pausas, Panel de Control y Equipos, Notificaciones y Alarmas, Empleados, Estadísticas
 * - Empleado: Horarios de Pausas, Notificaciones
 */
const NAV_BY_ROLE = {
  root: [
    { to: '/empresas', label: 'Empresas', Icon: Building2 },
    { to: '/tokens', label: 'Tokens y Cupos', Icon: KeyRound },
    { to: '/administradores', label: 'Usuarios Administradores', Icon: Users },
  ],
  administrador: [
    { to: '/equipos', label: 'Panel de Control y Equipos', Icon: Monitor },
    { to: '/horarios', label: 'Horarios de Pausas', Icon: Clock },
    { to: '/notificaciones', label: 'Notificaciones y Alarmas', Icon: BellRing },
    { to: '/empleados', label: 'Empleados', Icon: Users },
    { to: '/estadisticas', label: 'Estadísticas', Icon: BarChart3 },
  ],
  empleado: [
    { to: '/horarios', label: 'Horarios de Pausas', Icon: Clock },
    { to: '/notificaciones', label: 'Notificaciones', Icon: BellRing },
  ],
};

const ROLE_LABELS = {
  root: 'Root',
  administrador: 'Administrador',
  empleado: 'Empleado SST',
};

export default function AppShell() {
  const { user, logout } = useAuth();
  const [menuOpen, setMenuOpen] = useState(false);

  const navItems = NAV_BY_ROLE[user?.rol] || [];
  const closeMenu = () => setMenuOpen(false);

  return (
    <div className="app-layout">
      <a href="#main-content" className="skip-link">
        Ir al contenido principal
      </a>
      {menuOpen ? (
        <div
          className="sidebar-backdrop"
          onClick={closeMenu}
          aria-hidden="true"
        />
      ) : null}

      <aside
        className={menuOpen ? 'app-sidebar open' : 'app-sidebar'}
        aria-label="Navegación principal"
      >
        <div className="sidebar-brand">
          <div className="brand-mark" aria-hidden="true">
            <ShieldCheck size={20} strokeWidth={1.85} />
          </div>
          <div>
            <div className="brand-title">Pausas Activas SST</div>
            <div className="brand-sub">Bitácora Operativa v2.0</div>
          </div>
        </div>

        <div className="sidebar-scope">
          <div className="scope-company">
            <span>
              {user?.empresa_nombre ||
                (user?.rol === 'root'
                  ? 'Gobierno Global Multi-Empresa'
                  : `Empresa #${user?.empresa_id} · SG-SST`)}
            </span>
            <span className="role-tag">{ROLE_LABELS[user?.rol] || user?.rol}</span>
          </div>
          <div className="scope-user">
            {user?.nombre_completo} · <span className="mono">@{user?.username}</span>
          </div>
        </div>

        <nav className="sidebar-nav">
          {navItems.map(({ to, label, Icon }) => (
            <NavLink
              key={to}
              to={to}
              onClick={closeMenu}
              className={({ isActive }) => (isActive ? 'nav-link active' : 'nav-link')}
            >
              <Icon size={18} strokeWidth={1.85} aria-hidden="true" />
              <span>{label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="sidebar-footer">
          {USE_TEMP_MOCKS ? (
            <div className="mock-indicator">
              Datos de demostración activos (<span className="mono">src/temp-mock-data</span>).
            </div>
          ) : null}

          <button type="button" className="btn-logout" onClick={logout}>
            <LogOut size={16} strokeWidth={1.85} aria-hidden="true" />
            <span>Cerrar sesión</span>
          </button>
        </div>
      </aside>

      <div className="app-main">
        <header className="mobile-topbar">
          <div style={{ display: 'flex', alignItems: 'center', gap: '10px', fontWeight: 700 }}>
            <ShieldCheck size={19} strokeWidth={1.85} aria-hidden="true" />
            <span>Pausas Activas SST</span>
          </div>
          <button
            type="button"
            className="btn-logout"
            style={{ width: 'auto', padding: '6px 10px' }}
            onClick={() => setMenuOpen((prev) => !prev)}
            aria-label={menuOpen ? 'Cerrar menú' : 'Abrir menú'}
          >
            {menuOpen ? <X size={18} aria-hidden="true" /> : <Menu size={18} aria-hidden="true" />}
          </button>
        </header>

        <main id="main-content" className="workspace-container" tabIndex={-1}>
          <Outlet />
        </main>
      </div>
    </div>
  );
}
