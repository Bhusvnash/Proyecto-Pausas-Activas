import { useCallback, useDeferredValue, useEffect, useMemo, useState } from 'react';
import Plus from 'lucide-react/icons/plus';
import Search from 'lucide-react/icons/search';
import Pencil from 'lucide-react/icons/pencil';
import UserCheck from 'lucide-react/icons/user-check';
import UserX from 'lucide-react/icons/user-x';
import Users from 'lucide-react/icons/users';
import CheckCircle2 from 'lucide-react/icons/check-circle-2';
import AlertTriangle from 'lucide-react/icons/alert-triangle';
import X from 'lucide-react/icons/x';
import { apiClient } from '../services/apiClient.js';

/**
 * Gestor compartido de cuentas por rol:
 * - mode="administradores" (RF-FE-06, usado por Root, incluye selector de empresa)
 * - mode="empleados" (RF-FE-08, usado por Administrador, acotado a su empresa)
 */
export default function UsuariosManager({ mode }) {
  const isRootMode = mode === 'administradores';
  const singularLabel = isRootMode ? 'Administrador' : 'Empleado';
  const pluralLabel = isRootMode ? 'Usuarios Administradores' : 'Empleados operadores SST';

  const [usuarios, setUsuarios] = useState([]);
  const [empresas, setEmpresas] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const deferredSearch = useDeferredValue(search);
  const [empresaFilter, setEmpresaFilter] = useState('');

  const [drawerMode, setDrawerMode] = useState(null); // 'create' | 'edit' | null
  const [editingUser, setEditingUser] = useState(null);
  const [form, setForm] = useState({
    empresa_id: '',
    nombre_completo: '',
    username: '',
    email: '',
    password: '',
    activo: true,
  });
  const [fieldErrors, setFieldErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      if (isRootMode) {
        const [empRes, usrRes] = await Promise.all([
          apiClient.get('/api/empresas'),
          apiClient.get('/api/usuarios'),
        ]);
        setEmpresas(empRes.empresas || []);
        setUsuarios(usrRes.usuarios || []);
      } else {
        const usrRes = await apiClient.get('/api/usuarios');
        setUsuarios(usrRes.usuarios || []);
      }
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, [isRootMode]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const empresaMap = useMemo(() => {
    const m = new Map();
    for (const emp of empresas) m.set(Number(emp.id), emp.nombre);
    return m;
  }, [empresas]);

  const filteredUsuarios = useMemo(() => {
    const q = deferredSearch.trim().toLowerCase();
    return usuarios.filter((u) => {
      if (isRootMode && empresaFilter && Number(u.empresa_id) !== Number(empresaFilter)) {
        return false;
      }
      if (!q) return true;
      return (
        u.nombre_completo.toLowerCase().includes(q) ||
        u.username.toLowerCase().includes(q) ||
        (u.email && u.email.toLowerCase().includes(q)) ||
        (u.empresa_nombre && u.empresa_nombre.toLowerCase().includes(q))
      );
    });
  }, [usuarios, deferredSearch, isRootMode, empresaFilter]);

  function openCreate() {
    setEditingUser(null);
    setForm({
      empresa_id: empresas[0]?.id ? String(empresas[0].id) : '',
      nombre_completo: '',
      username: '',
      email: '',
      password: '',
      activo: true,
    });
    setFieldErrors({});
    setDrawerMode('create');
  }

  function openEdit(u) {
    setEditingUser(u);
    setForm({
      empresa_id: u.empresa_id ? String(u.empresa_id) : '',
      nombre_completo: u.nombre_completo || '',
      username: u.username || '',
      email: u.email || '',
      password: '',
      activo: Number(u.activo) === 1,
    });
    setFieldErrors({});
    setDrawerMode('edit');
  }

  async function handleSave(e) {
    e.preventDefault();
    setFieldErrors({});
    setSaving(true);
    setFeedback(null);

    try {
      if (drawerMode === 'create') {
        const payload = {
          nombre_completo: form.nombre_completo,
          username: form.username,
          email: form.email || null,
          password: form.password,
          activo: form.activo,
        };
        if (isRootMode) payload.empresa_id = Number(form.empresa_id);

        const res = await apiClient.post('/api/usuarios', payload);
        setUsuarios((prev) => [res.usuario, ...prev]);
        setFeedback({
          type: 'ok',
          text: `Cuenta de ${singularLabel} "@${res.usuario.username}" creada.`,
        });
      } else if (editingUser) {
        const payload = {
          nombre_completo: form.nombre_completo,
          email: form.email || null,
          activo: form.activo,
        };
        if (form.password.trim()) {
          payload.password = form.password;
        }
        const res = await apiClient.put(`/api/usuarios/${editingUser.id}`, payload);
        setUsuarios((prev) => prev.map((item) => (item.id === editingUser.id ? res.usuario : item)));
        setFeedback({
          type: 'ok',
          text: `Cuenta "@${res.usuario.username}" actualizada.`,
        });
      }
      setDrawerMode(null);
    } catch (err) {
      if (err.status === 422) {
        setFieldErrors(err.fieldErrors || {});
      } else {
        setFeedback({ type: 'crit', text: err.message });
      }
    } finally {
      setSaving(false);
    }
  }

  async function toggleActivo(u) {
    setFeedback(null);
    const nextState = Number(u.activo) !== 1;
    try {
      const res = await apiClient.put(`/api/usuarios/${u.id}`, {
        nombre_completo: u.nombre_completo,
        email: u.email,
        activo: nextState,
      });
      setUsuarios((prev) => prev.map((item) => (item.id === u.id ? res.usuario : item)));
      setFeedback({
        type: nextState ? 'ok' : 'warn',
        text: `Cuenta "@${u.username}" ${nextState ? 'activada' : 'desactivada'}.`,
      });
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    }
  }

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>{pluralLabel}</h1>
          <p>
            {isRootMode
              ? 'Cree y administre las cuentas encargadas de TI y SST de cada empresa licenciada.'
              : 'Gestione las cuentas operativas de su empresa autorizadas para configurar horarios de pausas y enviar notificaciones.'}
          </p>
        </div>
        <div className="page-header-actions">
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            <Plus size={16} strokeWidth={2} aria-hidden="true" />
            <span>Crear {singularLabel}</span>
          </button>
        </div>
      </header>

      {feedback ? (
        <div className={`notice notice-${feedback.type}`} role="status">
          {feedback.type === 'ok' ? (
            <CheckCircle2 size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} />
          ) : (
            <AlertTriangle size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} />
          )}
          <span>{feedback.text}</span>
        </div>
      ) : null}

      {drawerMode ? (
        <section className="inline-drawer" aria-label={`Formulario de ${singularLabel}`}>
          <div className="inline-drawer-head">
            <h2>
              {drawerMode === 'create'
                ? `Alta de ${singularLabel}`
                : `Editar ${singularLabel} · @${editingUser?.username}`}
            </h2>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              onClick={() => setDrawerMode(null)}
            >
              <X size={15} />
              <span>Cancelar</span>
            </button>
          </div>
          <form onSubmit={handleSave} noValidate>
            <div className="inline-drawer-body">
              <div className="form-grid">
                {isRootMode && drawerMode === 'create' ? (
                  <div className="field">
                    <label className="field-label" htmlFor="usr-empresa">
                      Empresa asignada *
                    </label>
                    <select
                      id="usr-empresa"
                      className={fieldErrors.empresa_id ? 'select has-error' : 'select'}
                      value={form.empresa_id}
                      onChange={(e) => setForm((p) => ({ ...p, empresa_id: e.target.value }))}
                    >
                      <option value="">Seleccione empresa...</option>
                      {empresas.map((emp) => (
                        <option key={emp.id} value={emp.id}>
                          {emp.nombre}
                        </option>
                      ))}
                    </select>
                    {fieldErrors.empresa_id ? (
                      <span className="field-error">{fieldErrors.empresa_id}</span>
                    ) : null}
                  </div>
                ) : null}

                <div className="field">
                  <label className="field-label" htmlFor="usr-nombre">
                    Nombre completo *
                  </label>
                  <input
                    id="usr-nombre"
                    type="text"
                    className={fieldErrors.nombre_completo ? 'input has-error' : 'input'}
                    placeholder="Nombre y apellidos"
                    value={form.nombre_completo}
                    onChange={(e) => setForm((p) => ({ ...p, nombre_completo: e.target.value }))}
                  />
                  {fieldErrors.nombre_completo ? (
                    <span className="field-error">{fieldErrors.nombre_completo}</span>
                  ) : null}
                </div>

                {drawerMode === 'create' ? (
                  <div className="field">
                    <label className="field-label" htmlFor="usr-username">
                      Usuario de acceso *
                    </label>
                    <input
                      id="usr-username"
                      type="text"
                      className={fieldErrors.username ? 'input has-error' : 'input'}
                      placeholder="Ej. ngomez_sst"
                      value={form.username}
                      onChange={(e) => setForm((p) => ({ ...p, username: e.target.value }))}
                    />
                    {fieldErrors.username ? (
                      <span className="field-error">{fieldErrors.username}</span>
                    ) : null}
                  </div>
                ) : null}

                <div className="field">
                  <label className="field-label" htmlFor="usr-email">
                    Correo electrónico
                  </label>
                  <input
                    id="usr-email"
                    type="email"
                    className={fieldErrors.email ? 'input has-error' : 'input'}
                    placeholder="usuario@empresa.co"
                    value={form.email}
                    onChange={(e) => setForm((p) => ({ ...p, email: e.target.value }))}
                  />
                  {fieldErrors.email ? (
                    <span className="field-error">{fieldErrors.email}</span>
                  ) : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="usr-pass">
                    {drawerMode === 'create'
                      ? 'Contraseña inicial *'
                      : 'Nueva contraseña (opcional)'}
                  </label>
                  <input
                    id="usr-pass"
                    type="password"
                    className={fieldErrors.password ? 'input has-error' : 'input'}
                    placeholder={
                      drawerMode === 'create'
                        ? 'Mínimo 6 caracteres'
                        : 'Dejar vacío para conservar la actual'
                    }
                    value={form.password}
                    onChange={(e) => setForm((p) => ({ ...p, password: e.target.value }))}
                  />
                  {fieldErrors.password ? (
                    <span className="field-error">{fieldErrors.password}</span>
                  ) : null}
                </div>
              </div>
            </div>
            <div className="inline-drawer-foot">
              <button
                type="button"
                className="btn btn-secondary"
                onClick={() => setDrawerMode(null)}
              >
                Cancelar
              </button>
              <button type="submit" className="btn btn-primary" disabled={saving}>
                {saving
                  ? 'Guardando...'
                  : drawerMode === 'create'
                    ? `Crear ${singularLabel}`
                    : 'Guardar cambios'}
              </button>
            </div>
          </form>
        </section>
      ) : null}

      <section className="sheet">
        <div className="sheet-toolbar">
          <div className="search-box">
            <Search size={16} strokeWidth={1.85} />
            <input
              type="search"
              className="input"
              placeholder="Buscar por nombre, usuario o correo..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              aria-label={`Buscar ${singularLabel}`}
            />
          </div>

          {isRootMode ? (
            <select
              className="select"
              style={{ width: 'auto', minWidth: 220 }}
              value={empresaFilter}
              onChange={(e) => setEmpresaFilter(e.target.value)}
              aria-label="Filtrar por empresa"
            >
              <option value="">Todas las empresas</option>
              {empresas.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.nombre}
                </option>
              ))}
            </select>
          ) : null}
        </div>

        {loading ? (
          <div className="sheet-padded">
            <div className="skeleton-block" />
            <div className="skeleton-block" />
          </div>
        ) : filteredUsuarios.length === 0 ? (
          <div className="empty-ledger">
            <Users size={28} strokeWidth={1.6} />
            <h3>No hay cuentas para mostrar</h3>
            <p>Cree una cuenta de {singularLabel} con el botón superior.</p>
          </div>
        ) : (
          <div className="table-scroll">
            <table className="ledger-table">
              <thead>
                <tr>
                  <th>Nombre / Usuario</th>
                  {isRootMode ? <th>Empresa</th> : null}
                  <th>Correo</th>
                  <th>Estado</th>
                  <th>Último ingreso</th>
                  <th style={{ textAlign: 'right' }}>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {filteredUsuarios.map((u) => {
                  const activo = Number(u.activo) === 1;
                  return (
                    <tr key={u.id}>
                      <td>
                        <div className="cell-primary">{u.nombre_completo}</div>
                        <div className="cell-sub mono">@{u.username}</div>
                      </td>
                      {isRootMode ? (
                        <td>
                          {u.empresa_nombre ||
                            empresaMap.get(Number(u.empresa_id)) ||
                            `Empresa #${u.empresa_id}`}
                        </td>
                      ) : null}
                      <td>{u.email || '—'}</td>
                      <td>
                        {activo ? (
                          <span className="seal seal-ok">Activo</span>
                        ) : (
                          <span className="seal seal-neutral">Desactivado</span>
                        )}
                      </td>
                      <td className="mono">{u.ultimo_login_en || 'Nunca'}</td>
                      <td>
                        <div className="row-actions">
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => openEdit(u)}
                          >
                            <Pencil size={13} />
                            <span>Editar</span>
                          </button>
                          <button
                            type="button"
                            className={
                              activo
                                ? 'btn btn-danger-outline btn-sm'
                                : 'btn btn-primary btn-sm'
                            }
                            onClick={() => toggleActivo(u)}
                          >
                            {activo ? <UserX size={13} /> : <UserCheck size={13} />}
                            <span>{activo ? 'Desactivar' : 'Activar'}</span>
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
