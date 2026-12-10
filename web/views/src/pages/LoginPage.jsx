import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import ShieldCheck from 'lucide-react/dist/esm/icons/shield-check.js';
import CheckCircle2 from 'lucide-react/dist/esm/icons/check-circle-2.js';
import AlertCircle from 'lucide-react/dist/esm/icons/alert-circle.js';
import ArrowRight from 'lucide-react/dist/esm/icons/arrow-right.js';
import { DEFAULT_ROUTE_BY_ROLE, useAuth } from '../context/AuthContext.jsx';
import { USE_TEMP_MOCKS } from '../services/apiClient.js';

const DEMO_ACCOUNTS = [
  { roleLabel: 'Root', username: 'root_sistema' },
  { roleLabel: 'Administrador', username: 'admin_demo' },
  { roleLabel: 'Empleado SST', username: 'empleado_demo' },
];

export default function LoginPage() {
  const { isAuthenticated, user, login } = useAuth();
  const navigate = useNavigate();

  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [generalError, setGeneralError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});

  if (isAuthenticated && user?.rol) {
    return <Navigate to={DEFAULT_ROUTE_BY_ROLE[user.rol] || '/horarios'} replace />;
  }

  async function handleSubmit(e) {
    e.preventDefault();
    setGeneralError('');
    setFieldErrors({});
    setSubmitting(true);

    try {
      const saved = await login(username, password);
      const target = DEFAULT_ROUTE_BY_ROLE[saved.usuario.rol] || '/horarios';
      navigate(target, { replace: true });
    } catch (err) {
      if (err.status === 422 && err.fieldErrors) {
        setFieldErrors(err.fieldErrors);
      } else {
        setGeneralError(err.message || 'No fue posible iniciar sesión.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  function applyPreset(presetUser) {
    setUsername(presetUser);
    setPassword('demo123');
    setGeneralError('');
    setFieldErrors({});
  }

  return (
    <div className="login-shell">
      <aside className="login-aside">
        <div>
          <div style={{ display: 'flex', alignItems: 'center', gap: '12px' }}>
            <div className="brand-mark" aria-hidden="true">
              <ShieldCheck size={20} strokeWidth={1.85} />
            </div>
            <div>
              <div className="brand-title">Pausas Activas SST</div>
              <div className="brand-sub">Sistema Multi-Empresa v2.0</div>
            </div>
          </div>

          <h1>Control ergonómico y cumplimiento verificable por computador</h1>
          <p>
            Gestione cupos licenciados por token, horarios obligatorios a pantalla completa,
            notificaciones preventivas, alarmas críticas y evidencia auditable SG-SST.
          </p>

          <ul className="login-ledger-points">
            <li>
              <CheckCircle2 size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 2 }} />
              <span>
                Configuración gobernada 100 % desde la API con sincronización automática por
                heartbeat y caché resiliente ante caídas de red.
              </span>
            </li>
            <li>
              <CheckCircle2 size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 2 }} />
              <span>
                Control estricto de saltos diarios (<span className="mono">max_saltos_dia</span>)
                y posposiciones en pausas programadas y forzadas.
              </span>
            </li>
            <li>
              <CheckCircle2 size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 2 }} />
              <span>
                Permisos aislados por rol y empresa para Root, Administrador TI/SST y Empleado
                operador.
              </span>
            </li>
          </ul>
        </div>

        <div style={{ fontSize: '0.78rem', color: 'var(--ink-on-dark-secondary)' }}>
          Plataforma de Seguridad y Salud en el Trabajo · Agente Windows + Panel Web
        </div>
      </aside>

      <main className="login-main">
        <div className="login-box">
          <h2>Ingreso a la bitácora</h2>
          <p className="sub">Autentíquese con las credenciales asignadas a su rol operativo.</p>

          {generalError ? (
            <div className="notice notice-crit" role="alert" style={{ marginTop: 16, marginBottom: 0 }}>
              <AlertCircle size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} />
              <span>{generalError}</span>
            </div>
          ) : null}

          <form onSubmit={handleSubmit} style={{ marginTop: 20, display: 'grid', gap: 15 }} noValidate>
            <div className="field">
              <label className="field-label" htmlFor="login-username">
                Usuario
              </label>
              <input
                id="login-username"
                type="text"
                autoComplete="username"
                className={fieldErrors.username ? 'input has-error' : 'input'}
                placeholder="Ej. admin_demo"
                value={username}
                onChange={(e) => setUsername(e.target.value)}
                disabled={submitting}
              />
              {fieldErrors.username ? (
                <span className="field-error">{fieldErrors.username}</span>
              ) : null}
            </div>

            <div className="field">
              <label className="field-label" htmlFor="login-password">
                Contraseña
              </label>
              <input
                id="login-password"
                type="password"
                autoComplete="current-password"
                className={fieldErrors.password ? 'input has-error' : 'input'}
                placeholder="••••••••"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                disabled={submitting}
              />
              {fieldErrors.password ? (
                <span className="field-error">{fieldErrors.password}</span>
              ) : null}
            </div>

            <button
              type="submit"
              className="btn btn-primary"
              style={{ width: '100%', padding: '11px 16px', marginTop: 4 }}
              disabled={submitting}
            >
              <span>{submitting ? 'Verificando acceso...' : 'Iniciar sesión'}</span>
              <ArrowRight size={16} strokeWidth={1.85} aria-hidden="true" />
            </button>
          </form>

          {USE_TEMP_MOCKS ? (
            <div className="demo-presets">
              <div className="demo-presets-title">
                Acceso rápido de prueba (datos JSON temporales):
              </div>
              <div className="demo-preset-list">
                {DEMO_ACCOUNTS.map((acc) => (
                  <button
                    key={acc.username}
                    type="button"
                    className="preset-btn"
                    onClick={() => applyPreset(acc.username)}
                  >
                    <span className="preset-role">{acc.roleLabel}</span>
                    <span className="preset-user">{acc.username}</span>
                  </button>
                ))}
              </div>
            </div>
          ) : null}
        </div>
      </main>
    </div>
  );
}
