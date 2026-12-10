import { useCallback, useEffect, useMemo, useState } from 'react';
import Download from 'lucide-react/icons/download';
import Copy from 'lucide-react/icons/copy';
import Eye from 'lucide-react/icons/eye';
import EyeOff from 'lucide-react/icons/eye-off';
import Monitor from 'lucide-react/icons/monitor';
import Unlink from 'lucide-react/icons/unlink';
import Zap from 'lucide-react/icons/zap';
import RefreshCw from 'lucide-react/icons/refresh-cw';
import { apiClient } from '../../services/apiClient.js';
import FeedbackNotice from '../../components/FeedbackNotice.jsx';
import { isOnline, referenceNow, relativeFrom } from '../../utils/format.js';

function maskToken(tokenKey) {
  if (!tokenKey || tokenKey.length < 14) return '••••••••••••••••';
  return `${tokenKey.slice(0, 8)}••••••••••••${tokenKey.slice(-4)}`;
}

export default function EquiposPage() {
  const [tokens, setTokens] = useState([]);
  const [dispositivos, setDispositivos] = useState([]);
  const [configVersion, setConfigVersion] = useState(null);
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState(null);

  const [revealed, setRevealed] = useState(false);
  const [copied, setCopied] = useState(false);
  const [downloading, setDownloading] = useState(false);

  const [selected, setSelected] = useState(() => new Set());
  const [forcing, setForcing] = useState(false);
  const [releaseTarget, setReleaseTarget] = useState(null);
  const [releasing, setReleasing] = useState(false);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const [tokRes, dispRes, cfgRes] = await Promise.all([
        apiClient.get('/api/tokens'),
        apiClient.get('/api/dispositivos'),
        apiClient.get('/api/configuracion'),
      ]);
      setTokens(tokRes.tokens || []);
      setDispositivos(dispRes.dispositivos || []);
      setConfigVersion(cfgRes.configuracion?.version ?? null);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  useEffect(() => {
    if (!releaseTarget) return undefined;
    const onKeyDown = (e) => {
      if (e.key === 'Escape' && !releasing) setReleaseTarget(null);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [releaseTarget, releasing]);

  const token = tokens[0] || null;

  const resumen = useMemo(() => {
    const now = referenceNow();
    let enLinea = 0;
    let desactualizados = 0;
    for (const d of dispositivos) {
      if (isOnline(d.ultimo_heartbeat_en, now, d.segundos_desde_heartbeat)) enLinea += 1;
      if (!d.tiene_excepcion && configVersion && d.version_config_reportada < configVersion) {
        desactualizados += 1;
      }
    }
    return { enLinea, fuera: dispositivos.length - enLinea, desactualizados };
  }, [dispositivos, configVersion]);

  const usados = Number(token?.dispositivos_registrados || 0);
  const maximo = Number(token?.max_dispositivos || 0);
  const ratio = maximo > 0 ? Math.min(100, Math.round((usados / maximo) * 100)) : 0;
  const allSelected = dispositivos.length > 0 && selected.size === dispositivos.length;

  async function copyToken() {
    if (!token) return;
    try {
      await navigator.clipboard.writeText(token.token_key);
      setCopied(true);
      setTimeout(() => setCopied(false), 1800);
    } catch {
      setFeedback({ type: 'warn', text: 'No se pudo copiar al portapapeles. Revele el token y cópielo manualmente.' });
    }
  }

  async function downloadExe() {
    setDownloading(true);
    setFeedback(null);
    try {
      await apiClient.downloadExecutable();
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setDownloading(false);
    }
  }

  function toggleOne(id) {
    setSelected((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function toggleAll() {
    setSelected(allSelected ? new Set() : new Set(dispositivos.map((d) => d.id)));
  }

  async function launchForcedPause(alcance) {
    setForcing(true);
    setFeedback(null);
    try {
      const res = await apiClient.post('/api/dispositivos/pausa-forzada', {
        alcance,
        dispositivo_ids: alcance === 'seleccionados' ? Array.from(selected) : [],
      });
      setFeedback({
        type: 'ok',
        text: `Pausa forzada encolada en ${res.dispositivos_notificados} equipo(s). Se abrirá en el próximo heartbeat (≈15 s).`,
      });
      setSelected(new Set());
    } catch (err) {
      setFeedback({ type: 'crit', text: err.fieldErrors?.dispositivo_ids || err.message });
    } finally {
      setForcing(false);
    }
  }

  async function confirmRelease() {
    if (!releaseTarget) return;
    setReleasing(true);
    try {
      await apiClient.delete(`/api/dispositivos/${releaseTarget.id}`);
      setDispositivos((prev) => prev.filter((d) => d.id !== releaseTarget.id));
      setTokens((prev) =>
        prev.map((t) =>
          t.id === releaseTarget.api_key_id
            ? { ...t, dispositivos_registrados: Math.max(0, t.dispositivos_registrados - 1) }
            : t,
        ),
      );
      setSelected((prev) => {
        const next = new Set(prev);
        next.delete(releaseTarget.id);
        return next;
      });
      setFeedback({
        type: 'ok',
        text: `${releaseTarget.nombre_equipo} desvinculado. Cupo liberado; el equipo dejará de recibir servicio.`,
      });
      setReleaseTarget(null);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setReleasing(false);
    }
  }

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>Panel de control y equipos</h1>
          <p>
            Cupo de su licencia, estado de cada computador por heartbeat, liberación de cupos y
            pausas forzadas.
          </p>
        </div>
        <div className="page-header-actions">
          <button type="button" className="btn btn-secondary" onClick={loadData} disabled={loading}>
            <RefreshCw size={15} strokeWidth={1.85} aria-hidden="true" />
            <span>Actualizar</span>
          </button>
          <button type="button" className="btn btn-primary" onClick={downloadExe} disabled={downloading}>
            <Download size={16} strokeWidth={1.85} aria-hidden="true" />
            <span>{downloading ? 'Preparando…' : 'Descargar PausasActivas.exe'}</span>
          </button>
        </div>
      </header>

      <FeedbackNotice feedback={feedback} />

      {loading ? (
        <div>
          <div className="skeleton-block" style={{ height: 96 }} />
          <div className="skeleton-block" />
          <div className="skeleton-block" />
        </div>
      ) : (
        <>
          <section className="sheet sheet-padded" style={{ marginBottom: 22 }} aria-label="Licencia de la empresa">
            {token ? (
              <div className="license-band">
                <div>
                  <div className="ledger-label">Token de activación · {token.etiqueta}</div>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 8, flexWrap: 'wrap' }}>
                    <code className="mono token-code">{revealed ? token.token_key : maskToken(token.token_key)}</code>
                    <button
                      type="button"
                      className="btn btn-secondary btn-sm"
                      onClick={() => setRevealed((v) => !v)}
                      aria-pressed={revealed}
                    >
                      {revealed ? <EyeOff size={13} aria-hidden="true" /> : <Eye size={13} aria-hidden="true" />}
                      <span>{revealed ? 'Ocultar' : 'Revelar'}</span>
                    </button>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={copyToken}>
                      <Copy size={13} aria-hidden="true" />
                      <span>{copied ? 'Copiado' : 'Copiar'}</span>
                    </button>
                  </div>
                  <p className="field-hint" style={{ marginTop: 8 }}>
                    Ingrese este token en el .exe al instalarlo en cada computador. No lo comparta fuera del equipo SST/TI.
                  </p>
                </div>

                <div className="quota-meter" style={{ minWidth: 220 }}>
                  <div className="ledger-label">Cupo de equipos</div>
                  <div className="ledger-value tabular">
                    {usados} / {maximo}
                  </div>
                  <div className="quota-track">
                    <div
                      className={ratio >= 100 ? 'quota-fill crit' : ratio >= 85 ? 'quota-fill warn' : 'quota-fill'}
                      style={{ width: `${ratio}%` }}
                    />
                  </div>
                  <div className="ledger-meta">
                    {Math.max(0, maximo - usados)} cupos libres
                    {token.expira_en ? ` · vence ${String(token.expira_en).slice(0, 10)}` : ''}
                  </div>
                </div>

                <div className="license-status">
                  {token.estado === 'activo' && Number(token.servicio_activo) === 1 ? (
                    <span className="seal seal-ok">Licencia operativa</span>
                  ) : (
                    <span className="seal seal-crit">Servicio suspendido</span>
                  )}
                </div>
              </div>
            ) : (
              <p>Su empresa aún no tiene un token asignado. Solicítelo al administrador Root.</p>
            )}
          </section>

          <section className="ledger-strip" aria-label="Estado de los equipos">
            <div className="ledger-cell">
              <span className="ledger-label">En línea</span>
              <span className="ledger-value" style={{ color: 'var(--ok-ink)' }}>{resumen.enLinea}</span>
              <span className="ledger-meta">Heartbeat en los últimos 5 min</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Fuera de línea</span>
              <span className="ledger-value" style={{ color: resumen.fuera ? 'var(--warn-ink)' : undefined }}>
                {resumen.fuera}
              </span>
              <span className="ledger-meta">No están recibiendo pausas</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Configuración desactualizada</span>
              <span className="ledger-value" style={{ color: resumen.desactualizados ? 'var(--warn-ink)' : undefined }}>
                {resumen.desactualizados}
              </span>
              <span className="ledger-meta">Versión vigente v{configVersion ?? '—'}</span>
            </div>
          </section>

          <section className="sheet">
            <div className="sheet-toolbar">
              <div>
                <h2 style={{ fontSize: 'var(--text-md)' }}>Equipos vinculados</h2>
                <span className="field-hint">
                  {selected.size > 0 ? `${selected.size} seleccionado(s)` : 'Seleccione equipos para lanzar una pausa forzada'}
                </span>
              </div>
              <div className="row-actions">
                <button
                  type="button"
                  className="btn btn-secondary"
                  disabled={forcing || selected.size === 0}
                  onClick={() => launchForcedPause('seleccionados')}
                >
                  <Zap size={15} strokeWidth={1.85} aria-hidden="true" />
                  <span>Pausa forzada a seleccionados</span>
                </button>
                <button
                  type="button"
                  className="btn btn-primary"
                  disabled={forcing || dispositivos.length === 0}
                  onClick={() => launchForcedPause('todos')}
                >
                  <Zap size={15} strokeWidth={1.85} aria-hidden="true" />
                  <span>{forcing ? 'Enviando…' : 'Pausa forzada a todos'}</span>
                </button>
              </div>
            </div>

            {dispositivos.length === 0 ? (
              <div className="empty-ledger">
                <Monitor size={28} strokeWidth={1.6} aria-hidden="true" />
                <h3>Ningún computador activado todavía</h3>
                <p>Descargue el .exe, instálelo en cada PC y actívelo con el token de arriba.</p>
              </div>
            ) : (
              <div className="table-scroll">
                <table className="ledger-table">
                  <thead>
                    <tr>
                      <th style={{ width: 44 }}>
                        <input
                          type="checkbox"
                          className="checkbox"
                          checked={allSelected}
                          onChange={toggleAll}
                          aria-label="Seleccionar todos los equipos"
                        />
                      </th>
                      <th>Equipo</th>
                      <th>Estado</th>
                      <th>Último heartbeat</th>
                      <th>Configuración</th>
                      <th>IP local</th>
                      <th style={{ textAlign: 'right' }}>Cupo</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(() => {
                      const now = referenceNow();
                      return dispositivos.map((d) => {
                      const online = isOnline(d.ultimo_heartbeat_en, now, d.segundos_desde_heartbeat);
                      const outdated = !d.tiene_excepcion && configVersion && d.version_config_reportada < configVersion;
                      return (
                        <tr key={d.id} className={selected.has(d.id) ? 'row-selected' : undefined}>
                          <td>
                            <input
                              type="checkbox"
                              className="checkbox"
                              checked={selected.has(d.id)}
                              onChange={() => toggleOne(d.id)}
                              aria-label={`Seleccionar ${d.nombre_equipo}`}
                            />
                          </td>
                          <td>
                            <div className="cell-primary mono">{d.nombre_equipo}</div>
                            <div className="cell-sub">Registrado {String(d.registrado_en).slice(0, 10)}</div>
                          </td>
                          <td>
                            {online ? (
                              Number(d.sesion_desbloqueada) === 1 ? (
                                <span className="seal seal-ok">En línea</span>
                              ) : (
                                <span className="seal seal-info">Sesión bloqueada</span>
                              )
                            ) : (
                              <span className="seal seal-warn">Fuera de línea</span>
                            )}
                            {d.comando_pendiente ? (
                              <div className="cell-sub">Pausa forzada en cola</div>
                            ) : null}
                          </td>
                          <td>
                            <div className="tabular">{relativeFrom(d.ultimo_heartbeat_en, now, d.segundos_desde_heartbeat)}</div>
                            <div className="cell-sub mono">{d.ultimo_heartbeat_en || '—'}</div>
                          </td>
                          <td>
                            {d.tiene_excepcion ? (
                              <span className="seal seal-info">Horario propio</span>
                            ) : outdated ? (
                              <span className="seal seal-warn">v{d.version_config_reportada} · pendiente</span>
                            ) : (
                              <span className="seal seal-neutral">v{d.version_config_reportada} · al día</span>
                            )}
                          </td>
                          <td className="mono">{d.ip_local || '—'}</td>
                          <td>
                            <div className="row-actions">
                              <button
                                type="button"
                                className="btn btn-danger-outline btn-sm"
                                onClick={() => setReleaseTarget(d)}
                              >
                                <Unlink size={13} aria-hidden="true" />
                                <span>Desvincular</span>
                              </button>
                            </div>
                          </td>
                        </tr>
                      );
                    });
                    })()}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}

      {releaseTarget ? (
        <div className="confirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="release-title">
          <div className="confirm-dialog">
            <h2 id="release-title">Desvincular {releaseTarget.nombre_equipo}</h2>
            <p style={{ fontSize: 'var(--text-sm)', color: 'var(--ink-secondary)' }}>
              Se libera 1 cupo de la licencia. En su próximo heartbeat el equipo borrará su activación
              y caché, y dejará de mostrar pausas hasta que se active de nuevo. El historial de
              estadísticas se conserva.
            </p>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
              <button type="button" className="btn btn-secondary" onClick={() => setReleaseTarget(null)} disabled={releasing}>
                Cancelar
              </button>
              <button type="button" className="btn btn-danger" onClick={confirmRelease} disabled={releasing}>
                {releasing ? 'Liberando…' : 'Desvincular y liberar cupo'}
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
