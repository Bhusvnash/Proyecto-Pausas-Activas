import { useCallback, useEffect, useMemo, useState } from 'react';
import Plus from 'lucide-react/dist/esm/icons/plus.js';
import KeyRound from 'lucide-react/dist/esm/icons/key-round.js';
import Copy from 'lucide-react/dist/esm/icons/copy.js';
import Eye from 'lucide-react/dist/esm/icons/eye.js';
import EyeOff from 'lucide-react/dist/esm/icons/eye-off.js';
import Pencil from 'lucide-react/dist/esm/icons/pencil.js';
import CheckCircle2 from 'lucide-react/dist/esm/icons/check-circle-2.js';
import AlertTriangle from 'lucide-react/dist/esm/icons/alert-triangle.js';
import X from 'lucide-react/dist/esm/icons/x.js';
import { apiClient } from '../../services/apiClient.js';

function maskToken(tokenKey) {
  if (!tokenKey || tokenKey.length < 14) return '••••••••••••••••';
  return `${tokenKey.slice(0, 8)}••••••••••••${tokenKey.slice(-4)}`;
}

export default function TokensPage() {
  const [tokens, setTokens] = useState([]);
  const [empresas, setEmpresas] = useState([]);
  const [loading, setLoading] = useState(true);
  const [empresaFilter, setEmpresaFilter] = useState('');
  const [revealedIds, setRevealedIds] = useState(() => new Set());
  const [copiedId, setCopiedId] = useState(null);

  const [drawerMode, setDrawerMode] = useState(null); // 'create' | 'edit' | null
  const [editingToken, setEditingToken] = useState(null);
  const [form, setForm] = useState({
    empresa_id: '',
    etiqueta: 'Licencia Principal SST',
    max_dispositivos: '10',
    expira_en: '',
    estado: 'activo',
  });
  const [fieldErrors, setFieldErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      // vercel-react-best-practices: async-parallel
      const [empRes, tokRes] = await Promise.all([
        apiClient.get('/api/empresas'),
        apiClient.get('/api/tokens'),
      ]);
      setEmpresas(empRes.empresas || []);
      setTokens(tokRes.tokens || []);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const filteredTokens = useMemo(() => {
    if (!empresaFilter) return tokens;
    const empId = Number(empresaFilter);
    return tokens.filter((t) => Number(t.empresa_id) === empId);
  }, [tokens, empresaFilter]);

  const totals = useMemo(() => {
    let cupoTotal = 0;
    let usadosTotal = 0;
    let activos = 0;
    for (const tk of tokens) {
      cupoTotal += Number(tk.max_dispositivos || 0);
      usadosTotal += Number(tk.dispositivos_registrados || 0);
      if (tk.estado === 'activo' && Number(tk.servicio_activo) === 1) activos += 1;
    }
    return { cupoTotal, usadosTotal, activos, count: tokens.length };
  }, [tokens]);

  function toggleReveal(id) {
    setRevealedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  async function copyKey(tk) {
    try {
      await navigator.clipboard.writeText(tk.token_key);
      setCopiedId(tk.id);
      setTimeout(() => setCopiedId((cur) => (cur === tk.id ? null : cur)), 1800);
    } catch {
      setFeedback({ type: 'warn', text: 'No se pudo copiar automáticamente al portapapeles.' });
    }
  }

  function openCreate() {
    setEditingToken(null);
    setForm({
      empresa_id: empresas[0]?.id ? String(empresas[0].id) : '',
      etiqueta: 'Licencia Principal SST',
      max_dispositivos: '10',
      expira_en: '',
      estado: 'activo',
    });
    setFieldErrors({});
    setDrawerMode('create');
  }

  function openEdit(tk) {
    setEditingToken(tk);
    setForm({
      empresa_id: String(tk.empresa_id),
      etiqueta: tk.etiqueta || '',
      max_dispositivos: String(tk.max_dispositivos),
      expira_en: tk.expira_en ? String(tk.expira_en).slice(0, 10) : '',
      estado: tk.estado || 'activo',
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
        const res = await apiClient.post('/api/tokens', {
          empresa_id: Number(form.empresa_id),
          etiqueta: form.etiqueta,
          max_dispositivos: Number(form.max_dispositivos),
          expira_en: form.expira_en || null,
        });
        setTokens((prev) => [res.token, ...prev]);
        setRevealedIds((prev) => new Set(prev).add(res.token.id));
        setFeedback({
          type: 'ok',
          text: `Token generado para "${res.token.empresa_nombre}" con cupo de ${res.token.max_dispositivos} equipos.`,
        });
      } else if (editingToken) {
        const res = await apiClient.put(`/api/tokens/${editingToken.id}`, {
          etiqueta: form.etiqueta,
          max_dispositivos: Number(form.max_dispositivos),
          expira_en: form.expira_en || null,
          estado: form.estado,
        });
        setTokens((prev) => prev.map((t) => (t.id === editingToken.id ? res.token : t)));
        setFeedback({
          type: 'ok',
          text: `Token "${res.token.etiqueta}" actualizado (${res.token.estado}).`,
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

  async function quickChangeState(tk, nuevoEstado) {
    setFeedback(null);
    try {
      const res = await apiClient.put(`/api/tokens/${tk.id}`, {
        etiqueta: tk.etiqueta,
        max_dispositivos: Number(tk.max_dispositivos),
        expira_en: tk.expira_en,
        estado: nuevoEstado,
      });
      setTokens((prev) => prev.map((item) => (item.id === tk.id ? res.token : item)));
      setFeedback({
        type: nuevoEstado === 'activo' ? 'ok' : 'warn',
        text: `Estado del token "${tk.etiqueta}" cambiado a ${nuevoEstado}.`,
      });
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    }
  }

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>Tokens y cupos de dispositivos</h1>
          <p>
            Genere llaves <span className="mono">API Key</span> por empresa, ajuste el límite de
            computadores (<span className="mono">max_dispositivos</span>, 10 por defecto) y suspenda
            o revoque accesos.
          </p>
        </div>
        <div className="page-header-actions">
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            <Plus size={16} strokeWidth={2} aria-hidden="true" />
            <span>Generar nuevo token</span>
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

      <section className="ledger-strip" aria-label="Resumen global de licencias">
        <div className="ledger-cell">
          <span className="ledger-label">Tokens emitidos</span>
          <span className="ledger-value">{totals.count}</span>
          <span className="ledger-meta">{totals.activos} operativos hoy</span>
        </div>
        <div className="ledger-cell">
          <span className="ledger-label">PCs vinculados globalmente</span>
          <span className="ledger-value">
            {totals.usadosTotal} / {totals.cupoTotal}
          </span>
          <span className="ledger-meta">
            {Math.max(0, totals.cupoTotal - totals.usadosTotal)} cupos libres totales
          </span>
        </div>
      </section>

      {drawerMode ? (
        <section className="inline-drawer" aria-label="Formulario de token">
          <div className="inline-drawer-head">
            <h2>
              {drawerMode === 'create'
                ? 'Emitir token para empresa'
                : `Editar token · ${editingToken?.empresa_nombre}`}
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
                {drawerMode === 'create' ? (
                  <div className="field">
                    <label className="field-label" htmlFor="tok-empresa">
                      Empresa destino *
                    </label>
                    <select
                      id="tok-empresa"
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
                ) : (
                  <div className="field">
                    <label className="field-label" htmlFor="tok-estado">
                      Estado del token
                    </label>
                    <select
                      id="tok-estado"
                      className={fieldErrors.estado ? 'select has-error' : 'select'}
                      value={form.estado}
                      onChange={(e) => setForm((p) => ({ ...p, estado: e.target.value }))}
                    >
                      <option value="activo">Activo</option>
                      <option value="suspendido">Suspendido (temporal)</option>
                      <option value="revocado">Revocado (definitivo)</option>
                    </select>
                    {fieldErrors.estado ? (
                      <span className="field-error">{fieldErrors.estado}</span>
                    ) : null}
                  </div>
                )}

                <div className="field">
                  <label className="field-label" htmlFor="tok-etiqueta">
                    Etiqueta identificadora *
                  </label>
                  <input
                    id="tok-etiqueta"
                    type="text"
                    className={fieldErrors.etiqueta ? 'input has-error' : 'input'}
                    placeholder="Ej. Sede Administrativa Piso 3"
                    value={form.etiqueta}
                    onChange={(e) => setForm((p) => ({ ...p, etiqueta: e.target.value }))}
                  />
                  {fieldErrors.etiqueta ? (
                    <span className="field-error">{fieldErrors.etiqueta}</span>
                  ) : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="tok-max">
                    Cupo máximo de PCs (max_dispositivos) *
                  </label>
                  <input
                    id="tok-max"
                    type="number"
                    min="1"
                    step="1"
                    className={fieldErrors.max_dispositivos ? 'input has-error' : 'input'}
                    value={form.max_dispositivos}
                    onChange={(e) => setForm((p) => ({ ...p, max_dispositivos: e.target.value }))}
                  />
                  <span className="field-hint">
                    10 por defecto; puede asignarse cualquier entero positivo.
                  </span>
                  {fieldErrors.max_dispositivos ? (
                    <span className="field-error">{fieldErrors.max_dispositivos}</span>
                  ) : null}
                </div>

                <div className="field">
                  <label className="field-label" htmlFor="tok-expira">
                    Fecha de expiración (opcional)
                  </label>
                  <input
                    id="tok-expira"
                    type="date"
                    className={fieldErrors.expira_en ? 'input has-error' : 'input'}
                    value={form.expira_en}
                    onChange={(e) => setForm((p) => ({ ...p, expira_en: e.target.value }))}
                  />
                  <span className="field-hint">
                    Déjelo vacío para licencia sin vencimiento automático.
                  </span>
                  {fieldErrors.expira_en ? (
                    <span className="field-error">{fieldErrors.expira_en}</span>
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
                  ? 'Procesando...'
                  : drawerMode === 'create'
                    ? 'Emitir token'
                    : 'Guardar cambios'}
              </button>
            </div>
          </form>
        </section>
      ) : null}

      <section className="sheet">
        <div className="sheet-toolbar">
          <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
            <label htmlFor="filter-empresa-tok" style={{ fontSize: 'var(--text-sm)', fontWeight: 600 }}>
              Empresa:
            </label>
            <select
              id="filter-empresa-tok"
              className="select"
              style={{ width: 'auto', minWidth: 240 }}
              value={empresaFilter}
              onChange={(e) => setEmpresaFilter(e.target.value)}
            >
              <option value="">Todas las empresas</option>
              {empresas.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.nombre}
                </option>
              ))}
            </select>
          </div>
          <span style={{ fontSize: 'var(--text-xs)', color: 'var(--ink-muted)' }}>
            Mostrando {filteredTokens.length} token(s)
          </span>
        </div>

        {loading ? (
          <div className="sheet-padded">
            <div className="skeleton-block" />
            <div className="skeleton-block" />
          </div>
        ) : filteredTokens.length === 0 ? (
          <div className="empty-ledger">
            <KeyRound size={28} strokeWidth={1.6} />
            <h3>No hay tokens registrados</h3>
            <p>Genere un token para habilitar la activación de computadores Windows.</p>
          </div>
        ) : (
          <div className="table-scroll">
            <table className="ledger-table">
              <thead>
                <tr>
                  <th>Empresa / Etiqueta</th>
                  <th>Token (API Key)</th>
                  <th>Cupo (usados / máximo)</th>
                  <th>Estado</th>
                  <th>Expiración</th>
                  <th style={{ textAlign: 'right' }}>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {filteredTokens.map((tk) => {
                  const usados = Number(tk.dispositivos_registrados || 0);
                  const maximo = Number(tk.max_dispositivos || 1);
                  const ratio = Math.min(100, Math.round((usados / maximo) * 100));
                  const revealed = revealedIds.has(tk.id);
                  const fillClass =
                    ratio >= 100 ? 'quota-fill crit' : ratio >= 85 ? 'quota-fill warn' : 'quota-fill';

                  return (
                    <tr key={tk.id}>
                      <td>
                        <div className="cell-primary">{tk.empresa_nombre}</div>
                        <div className="cell-sub">{tk.etiqueta}</div>
                      </td>
                      <td>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
                          <code className="mono">
                            {revealed ? tk.token_key : maskToken(tk.token_key)}
                          </code>
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => toggleReveal(tk.id)}
                            aria-label={revealed ? 'Ocultar token' : 'Revelar token'}
                          >
                            {revealed ? <EyeOff size={13} /> : <Eye size={13} />}
                          </button>
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => copyKey(tk)}
                          >
                            <Copy size={13} />
                            <span>{copiedId === tk.id ? 'Copiado' : 'Copiar'}</span>
                          </button>
                        </div>
                      </td>
                      <td>
                        <div className="quota-meter">
                          <div
                            className="tabular"
                            style={{
                              display: 'flex',
                              justifyContent: 'space-between',
                              fontSize: 'var(--text-xs)',
                              fontWeight: 600,
                            }}
                          >
                            <span>
                              {usados} / {maximo} PCs
                            </span>
                            <span>{ratio}%</span>
                          </div>
                          <div className="quota-track">
                            <div className={fillClass} style={{ width: `${ratio}%` }} />
                          </div>
                        </div>
                      </td>
                      <td>
                        {tk.estado === 'activo' && Number(tk.servicio_activo) === 1 ? (
                          <span className="seal seal-ok">Activo</span>
                        ) : tk.estado === 'activo' && Number(tk.servicio_activo) === 0 ? (
                          <span className="seal seal-crit">Empresa cortada</span>
                        ) : tk.estado === 'suspendido' ? (
                          <span className="seal seal-warn">Suspendido</span>
                        ) : (
                          <span className="seal seal-crit">Revocado</span>
                        )}
                      </td>
                      <td className="mono">
                        {tk.expira_en ? String(tk.expira_en).slice(0, 10) : 'Sin vencimiento'}
                      </td>
                      <td>
                        <div className="row-actions">
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => openEdit(tk)}
                          >
                            <Pencil size={13} />
                            <span>Cupo / Editar</span>
                          </button>

                          {tk.estado === 'activo' ? (
                            <button
                              type="button"
                              className="btn btn-danger-outline btn-sm"
                              onClick={() => quickChangeState(tk, 'suspendido')}
                            >
                              Suspender
                            </button>
                          ) : (
                            <button
                              type="button"
                              className="btn btn-primary btn-sm"
                              onClick={() => quickChangeState(tk, 'activo')}
                            >
                              Reactivar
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
    </div>
  );
}
