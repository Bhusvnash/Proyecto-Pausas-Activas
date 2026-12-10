import { useCallback, useDeferredValue, useEffect, useMemo, useState } from 'react';
import Plus from 'lucide-react/dist/esm/icons/plus.js';
import Search from 'lucide-react/dist/esm/icons/search.js';
import Pencil from 'lucide-react/dist/esm/icons/pencil.js';
import Power from 'lucide-react/dist/esm/icons/power.js';
import PowerOff from 'lucide-react/dist/esm/icons/power-off.js';
import CheckCircle2 from 'lucide-react/dist/esm/icons/check-circle-2.js';
import AlertTriangle from 'lucide-react/dist/esm/icons/alert-triangle.js';
import Building2 from 'lucide-react/dist/esm/icons/building-2.js';
import X from 'lucide-react/dist/esm/icons/x.js';
import { apiClient } from '../../services/apiClient.js';

const EMPTY_FORM = {
  nombre: '',
  nit: '',
  contacto_nombre: '',
  contacto_email: '',
};

export default function EmpresasPage() {
  const [empresas, setEmpresas] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const deferredSearch = useDeferredValue(search);
  const [statusFilter, setStatusFilter] = useState('todas');

  const [drawerMode, setDrawerMode] = useState(null); // 'create' | 'edit' | null
  const [editingId, setEditingId] = useState(null);
  const [form, setForm] = useState(EMPTY_FORM);
  const [fieldErrors, setFieldErrors] = useState({});
  const [saving, setSaving] = useState(false);

  const [cutTarget, setCutTarget] = useState(null);
  const [cutMotivo, setCutMotivo] = useState('');
  const [cutError, setCutError] = useState('');
  const [cutting, setCutting] = useState(false);

  const [feedback, setFeedback] = useState(null);

  const loadEmpresas = useCallback(async () => {
    setLoading(true);
    try {
      const res = await apiClient.get('/api/empresas');
      setEmpresas(res.empresas || []);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadEmpresas();
  }, [loadEmpresas]);

  const stats = useMemo(() => {
    let activas = 0;
    let cortadas = 0;
    for (const emp of empresas) {
      if (Number(emp.servicio_activo) === 1) activas += 1;
      else cortadas += 1;
    }
    return { total: empresas.length, activas, cortadas };
  }, [empresas]);

  const filteredEmpresas = useMemo(() => {
    const q = deferredSearch.trim().toLowerCase();
    return empresas.filter((emp) => {
      if (statusFilter === 'activas' && Number(emp.servicio_activo) !== 1) return false;
      if (statusFilter === 'cortadas' && Number(emp.servicio_activo) === 1) return false;
      if (!q) return true;
      return (
        emp.nombre.toLowerCase().includes(q) ||
        (emp.nit && emp.nit.toLowerCase().includes(q)) ||
        (emp.contacto_nombre && emp.contacto_nombre.toLowerCase().includes(q))
      );
    });
  }, [empresas, deferredSearch, statusFilter]);

  function openCreate() {
    setEditingId(null);
    setForm(EMPTY_FORM);
    setFieldErrors({});
    setDrawerMode('create');
  }

  function openEdit(emp) {
    setEditingId(emp.id);
    setForm({
      nombre: emp.nombre || '',
      nit: emp.nit || '',
      contacto_nombre: emp.contacto_nombre || '',
      contacto_email: emp.contacto_email || '',
    });
    setFieldErrors({});
    setDrawerMode('edit');
  }

  function closeDrawer() {
    setDrawerMode(null);
    setEditingId(null);
    setFieldErrors({});
  }

  async function handleSave(e) {
    e.preventDefault();
    setFieldErrors({});
    setSaving(true);
    setFeedback(null);

    try {
      if (drawerMode === 'create') {
        const res = await apiClient.post('/api/empresas', form);
        setEmpresas((prev) => [res.empresa, ...prev]);
        setFeedback({ type: 'ok', text: `Empresa "${res.empresa.nombre}" registrada.` });
      } else {
        const res = await apiClient.put(`/api/empresas/${editingId}`, form);
        setEmpresas((prev) => prev.map((item) => (item.id === editingId ? res.empresa : item)));
        setFeedback({ type: 'ok', text: `Datos de "${res.empresa.nombre}" actualizados.` });
      }
      closeDrawer();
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

  async function handleReactivate(emp) {
    setFeedback(null);
    try {
      const res = await apiClient.patch(`/api/empresas/${emp.id}/servicio`, {
        servicio_activo: true,
        motivo_suspension: null,
      });
      setEmpresas((prev) => prev.map((item) => (item.id === emp.id ? res.empresa : item)));
      setFeedback({
        type: 'ok',
        text: `Servicio reactivado para "${emp.nombre}". Los equipos retomarán operación en el siguiente heartbeat.`,
      });
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    }
  }

  async function confirmCutService(e) {
    e.preventDefault();
    if (!cutTarget) return;
    setCutError('');
    setCutting(true);

    try {
      const res = await apiClient.patch(`/api/empresas/${cutTarget.id}/servicio`, {
        servicio_activo: false,
        motivo_suspension: cutMotivo,
      });
      setEmpresas((prev) =>
        prev.map((item) => (item.id === cutTarget.id ? res.empresa : item)),
      );
      setFeedback({
        type: 'warn',
        text: `Servicio cortado para "${cutTarget.nombre}". La API responderá 403 y los PCs limpiarán su caché local.`,
      });
      setCutTarget(null);
      setCutMotivo('');
    } catch (err) {
      if (err.status === 422 && err.fieldErrors?.motivo_suspension) {
        setCutError(err.fieldErrors.motivo_suspension);
      } else {
        setCutError(err.message);
      }
    } finally {
      setCutting(false);
    }
  }

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>Empresas licenciadas</h1>
          <p>
            Alta de organizaciones clientes, datos de contacto SST y control inmediato de corte o
            reactivación del servicio.
          </p>
        </div>
        <div className="page-header-actions">
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            <Plus size={16} strokeWidth={2} aria-hidden="true" />
            <span>Registrar empresa</span>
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

      <section className="ledger-strip" aria-label="Resumen de empresas">
        <div className="ledger-cell">
          <span className="ledger-label">Empresas registradas</span>
          <span className="ledger-value">{stats.total}</span>
          <span className="ledger-meta">Alcance global Root</span>
        </div>
        <div className="ledger-cell">
          <span className="ledger-label">Servicio activo</span>
          <span className="ledger-value" style={{ color: 'var(--ok-ink)' }}>
            {stats.activas}
          </span>
          <span className="ledger-meta">Heartbeat habilitado</span>
        </div>
        <div className="ledger-cell">
          <span className="ledger-label">Servicio cortado</span>
          <span className="ledger-value" style={{ color: 'var(--crit-ink)' }}>
            {stats.cortadas}
          </span>
          <span className="ledger-meta">Respuesta inmediata 403</span>
        </div>
      </section>

      {drawerMode ? (
        <section className="inline-drawer" aria-label="Formulario de empresa">
          <div className="inline-drawer-head">
            <h2>{drawerMode === 'create' ? 'Registrar nueva empresa' : 'Editar empresa'}</h2>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              onClick={closeDrawer}
              aria-label="Cerrar formulario"
            >
              <X size={15} />
              <span>Cancelar</span>
            </button>
          </div>
          <form onSubmit={handleSave} noValidate>
            <div className="inline-drawer-body">
              <div className="form-grid">
                <div className="field">
                  <label className="field-label" htmlFor="emp-nombre">
                    Razón social / Nombre *
                  </label>
                  <input
                    id="emp-nombre"
                    type="text"
                    className={fieldErrors.nombre ? 'input has-error' : 'input'}
                    placeholder="Ej. Manufacturas Andinas S.A.S."
                    value={form.nombre}
                    onChange={(e) => setForm((p) => ({ ...p, nombre: e.target.value }))}
                  />
                  {fieldErrors.nombre ? (
                    <span className="field-error">{fieldErrors.nombre}</span>
                  ) : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="emp-nit">
                    NIT / Identificación tributaria
                  </label>
                  <input
                    id="emp-nit"
                    type="text"
                    className={fieldErrors.nit ? 'input has-error' : 'input'}
                    placeholder="Ej. 900.412.889-3"
                    value={form.nit}
                    onChange={(e) => setForm((p) => ({ ...p, nit: e.target.value }))}
                  />
                  {fieldErrors.nit ? <span className="field-error">{fieldErrors.nit}</span> : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="emp-contacto">
                    Responsable SST / TI
                  </label>
                  <input
                    id="emp-contacto"
                    type="text"
                    className={fieldErrors.contacto_nombre ? 'input has-error' : 'input'}
                    placeholder="Nombre completo del contacto"
                    value={form.contacto_nombre}
                    onChange={(e) => setForm((p) => ({ ...p, contacto_nombre: e.target.value }))}
                  />
                  {fieldErrors.contacto_nombre ? (
                    <span className="field-error">{fieldErrors.contacto_nombre}</span>
                  ) : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="emp-email">
                    Correo de contacto
                  </label>
                  <input
                    id="emp-email"
                    type="email"
                    className={fieldErrors.contacto_email ? 'input has-error' : 'input'}
                    placeholder="sst@empresa.co"
                    value={form.contacto_email}
                    onChange={(e) => setForm((p) => ({ ...p, contacto_email: e.target.value }))}
                  />
                  {fieldErrors.contacto_email ? (
                    <span className="field-error">{fieldErrors.contacto_email}</span>
                  ) : null}
                </div>
              </div>
            </div>
            <div className="inline-drawer-foot">
              <button type="button" className="btn btn-secondary" onClick={closeDrawer}>
                Descartar
              </button>
              <button type="submit" className="btn btn-primary" disabled={saving}>
                {saving
                  ? 'Guardando...'
                  : drawerMode === 'create'
                    ? 'Crear empresa'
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
              placeholder="Buscar por nombre, NIT o responsable..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              aria-label="Buscar empresa"
            />
          </div>

          <div className="chip-group" role="group" aria-label="Filtrar por estado de servicio">
            {[
              { id: 'todas', label: 'Todas' },
              { id: 'activas', label: 'Servicio activo' },
              { id: 'cortadas', label: 'Servicio cortado' },
            ].map((tab) => (
              <button
                key={tab.id}
                type="button"
                className="day-toggle"
                aria-pressed={statusFilter === tab.id}
                onClick={() => setStatusFilter(tab.id)}
              >
                {tab.label}
              </button>
            ))}
          </div>
        </div>

        {loading ? (
          <div className="sheet-padded">
            <div className="skeleton-block" />
            <div className="skeleton-block" />
            <div className="skeleton-block" />
          </div>
        ) : filteredEmpresas.length === 0 ? (
          <div className="empty-ledger">
            <Building2 size={28} strokeWidth={1.6} />
            <h3>Sin empresas para este criterio</h3>
            <p>Ajuste el término de búsqueda o registre una nueva empresa cliente.</p>
          </div>
        ) : (
          <div className="table-scroll">
            <table className="ledger-table">
              <thead>
                <tr>
                  <th>Empresa / NIT</th>
                  <th>Contacto SST</th>
                  <th>Estado del servicio</th>
                  <th>Última actualización</th>
                  <th style={{ textAlign: 'right' }}>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {filteredEmpresas.map((emp) => {
                  const activa = Number(emp.servicio_activo) === 1;
                  return (
                    <tr key={emp.id}>
                      <td>
                        <div className="cell-primary">{emp.nombre}</div>
                        <div className="cell-sub mono">{emp.nit || 'Sin NIT registrado'}</div>
                      </td>
                      <td>
                        <div>{emp.contacto_nombre || '—'}</div>
                        <div className="cell-sub">{emp.contacto_email || 'Sin correo'}</div>
                      </td>
                      <td>
                        {activa ? (
                          <span className="seal seal-ok">Servicio activo</span>
                        ) : (
                          <div>
                            <span className="seal seal-crit">Servicio cortado</span>
                            {emp.motivo_suspension ? (
                              <div className="cell-sub" style={{ maxWidth: '30ch' }}>
                                Motivo: {emp.motivo_suspension}
                              </div>
                            ) : null}
                          </div>
                        )}
                      </td>
                      <td className="mono">{emp.actualizado_en || emp.creado_en}</td>
                      <td>
                        <div className="row-actions">
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => openEdit(emp)}
                          >
                            <Pencil size={14} strokeWidth={1.85} />
                            <span>Editar</span>
                          </button>

                          {activa ? (
                            <button
                              type="button"
                              className="btn btn-danger-outline btn-sm"
                              onClick={() => {
                                setCutTarget(emp);
                                setCutMotivo('');
                                setCutError('');
                              }}
                            >
                              <PowerOff size={14} strokeWidth={1.85} />
                              <span>Cortar servicio</span>
                            </button>
                          ) : (
                            <button
                              type="button"
                              className="btn btn-primary btn-sm"
                              onClick={() => handleReactivate(emp)}
                            >
                              <Power size={14} strokeWidth={1.85} />
                              <span>Reactivar</span>
                            </button>
                          )}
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

      {cutTarget ? (
        <div className="confirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="cut-title">
          <form className="confirm-dialog" onSubmit={confirmCutService} noValidate>
            <h2 id="cut-title">Cortar servicio a {cutTarget.nombre}</h2>
            <p style={{ fontSize: 'var(--text-sm)', color: 'var(--ink-secondary)' }}>
              El efecto es inmediato: la API responderá <span className="mono">403 Servicio suspendido</span>{' '}
              en el próximo heartbeat y todos los computadores vinculados borrarán su caché de
              configuración.
            </p>

            <div className="field">
              <label className="field-label" htmlFor="cut-motivo">
                Motivo de suspensión *
              </label>
              <textarea
                id="cut-motivo"
                className={cutError ? 'textarea has-error' : 'textarea'}
                placeholder="Ej. Finalización de contrato anual o mantenimiento administrativo..."
                value={cutMotivo}
                onChange={(e) => setCutMotivo(e.target.value)}
                autoFocus
              />
              {cutError ? <span className="field-error">{cutError}</span> : null}
            </div>

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
              <button
                type="button"
                className="btn btn-secondary"
                onClick={() => setCutTarget(null)}
                disabled={cutting}
              >
                Cancelar
              </button>
              <button type="submit" className="btn btn-danger" disabled={cutting}>
                {cutting ? 'Aplicando corte...' : 'Confirmar corte inmediato'}
              </button>
            </div>
          </form>
        </div>
      ) : null}
    </div>
  );
}
