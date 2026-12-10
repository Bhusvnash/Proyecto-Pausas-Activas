import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import AlertCircle from 'lucide-react/icons/alert-circle';
import Info from 'lucide-react/icons/info';
import ArrowRight from 'lucide-react/icons/arrow-right';
import Eye from 'lucide-react/icons/eye';
import EyeOff from 'lucide-react/icons/eye-off';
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
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [generalError, setGeneralError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [showRecovery, setShowRecovery] = useState(false);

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
              <div className="password-input-wrap">
                <input
                  id="login-password"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  className={fieldErrors.password ? 'input has-error' : 'input'}
                  placeholder="••••••••"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  disabled={submitting}
                />
                <button
                  type="button"
                  className="password-toggle"
                  onClick={() => setShowPassword((prev) => !prev)}
                  aria-label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                  aria-pressed={showPassword}
                  disabled={submitting}
                >
                  {showPassword ? (
                    <EyeOff size={16} strokeWidth={1.85} aria-hidden="true" />
                  ) : (
                    <Eye size={16} strokeWidth={1.85} aria-hidden="true" />
                  )}
                </button>
              </div>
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

            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
              <button
                type="button"
                className="btn-link"
                onClick={() => setShowRecovery((prev) => !prev)}
              >
                Recuperar contraseña
              </button>
            </div>
          </form>

          {showRecovery ? (
            <div className="notice notice-info" role="status" style={{ marginTop: 14, marginBottom: 0 }}>
              <Info size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} />
              <span>
                Para restablecer tu contraseña, solicita el cambio al administrador SST de tu empresa
                o escribe a{' '}
                <a href="mailto:bmarulandah@gmail.com?subject=Recuperaci%C3%B3n%20de%20contrase%C3%B1a">
                  bmarulandah@gmail.com
                </a>
                .
              </span>
            </div>
          ) : null}

          {import.meta.env.DEV || USE_TEMP_MOCKS ? (
            <div className="demo-presets">
              <div className="demo-presets-title">
                {USE_TEMP_MOCKS
                  ? 'Acceso rápido de prueba (datos JSON temporales):'
                  : 'Cuentas sembradas para pruebas (clave: demo123):'}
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
