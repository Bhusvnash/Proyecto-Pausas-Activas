import { memo, useCallback, useEffect, useMemo, useState, useTransition } from 'react';
import Download from 'lucide-react/icons/download';
import BarChart3 from 'lucide-react/icons/chart-column';
import { apiClient } from '../../services/apiClient.js';
import FeedbackNotice from '../../components/FeedbackNotice.jsx';
import { DAYS, DAY_LABEL, formatSeconds, referenceNow } from '../../utils/format.js';

const RANGES = [
  { id: 'hoy', label: 'Hoy', days: 0 },
  { id: '7d', label: '7 días', days: 6 },
  { id: '30d', label: '30 días', days: 29 },
  { id: 'custom', label: 'Personalizado' },
];

function isoDate(d) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function rangeDates(rangeId, custom) {
  if (rangeId === 'custom') return { desde: custom.desde, hasta: custom.hasta };
  const r = RANGES.find((x) => x.id === rangeId);
  const end = referenceNow();
  const start = new Date(end);
  start.setDate(start.getDate() - r.days);
  // Sin tope superior `hasta` en rangos relativos para no excluir registros de hoy cuando el servidor MySQL opera en UTC/+1
  return { desde: isoDate(start), hasta: '' };
}

function pctTone(pct) {
  if (pct >= 85) return 'var(--ok-ink)';
  if (pct >= 65) return 'var(--warn-ink)';
  return 'var(--crit-ink)';
}

/** Celda del mapa de calor según % de pausas saltadas o perdidas. */
function heatStyle(pct) {
  if (pct === null) return { background: 'var(--bg-ground)', color: 'var(--ink-muted)', borderStyle: 'dashed' };
  if (pct === 0) return { background: 'var(--ok-bg)', color: 'var(--ok-ink)', borderColor: 'var(--ok-border)' };
  if (pct < 34) return { background: '#fbf3e3', color: 'var(--warn-ink)', borderColor: '#e9cfa3' };
  if (pct < 67) return { background: 'var(--warn-bg)', color: 'var(--warn-ink)', borderColor: 'var(--warn-border)' };
  return { background: 'var(--crit-bg)', color: 'var(--crit-ink)', borderColor: 'var(--crit-border)' };
}

const TrendChart = memo(function TrendChart({ points }) {
  if (points.length === 0) {
    return <p className="field-hint">Sin pausas evaluadas en el período.</p>;
  }
  const W = 560;
  const H = 210;
  const pad = { l: 36, r: 26, t: 12, b: 28 };
  const iw = W - pad.l - pad.r;
  const ih = H - pad.t - pad.b;
  const x = (i) => pad.l + (points.length === 1 ? iw / 2 : (i / (points.length - 1)) * iw);
  const y = (v) => pad.t + ih - (Number(v) / 100) * ih;
  const path = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(p.porcentaje_cumplimiento).toFixed(1)}`).join(' ');
  const labelEvery = Math.max(1, Math.ceil(points.length / 7));

  return (
    <svg className="trend-chart" viewBox={`0 0 ${W} ${H}`} role="img" aria-label="Tendencia diaria del porcentaje de cumplimiento">
      {[0, 50, 80, 100].map((v) => (
        <g key={v}>
          <line
            x1={pad.l}
            x2={W - pad.r}
            y1={y(v)}
            y2={y(v)}
            stroke={v === 80 ? '#9bc4b0' : '#dcd8cb'}
            strokeDasharray={v === 80 ? '4 4' : undefined}
          />
          <text x={pad.l - 6} y={y(v) + 4} textAnchor="end" fontSize="10" fill="#506359" fontFamily="JetBrains Mono, monospace">
            {v}%
          </text>
        </g>
      ))}
      <path d={path} fill="none" stroke="#1c4532" strokeWidth="2" strokeLinejoin="round" />
      {points.map((p, i) => (
        <g key={p.fecha}>
          <circle cx={x(i)} cy={y(p.porcentaje_cumplimiento)} r="3.5" fill="#fcfbf8" stroke="#1c4532" strokeWidth="2">
            <title>{`${p.fecha}: ${p.porcentaje_cumplimiento}% (${p.cumplidas}/${p.evaluadas})`}</title>
          </circle>
          {i % labelEvery === 0 || i === points.length - 1 ? (
            <text x={x(i)} y={H - 8} textAnchor="middle" fontSize="10" fill="#506359" fontFamily="JetBrains Mono, monospace">
              {p.fecha.slice(5)}
            </text>
          ) : null}
        </g>
      ))}
    </svg>
  );
});

const Heatmap = memo(function Heatmap({ cells }) {
  const { days, hours, map } = useMemo(() => {
    const m = new Map();
    const hourSet = new Set();
    const daySet = new Set();
    for (const c of cells) {
      m.set(`${c.dia_semana}:${c.hora}`, c);
      hourSet.add(Number(c.hora));
      daySet.add(c.dia_semana);
    }
    return {
      days: DAYS.filter((d) => daySet.has(d.id) || ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'].includes(d.id)),
      hours: Array.from(hourSet).sort((a, b) => a - b),
      map: m,
    };
  }, [cells]);

  if (hours.length === 0) return <p className="field-hint">Sin datos para el período.</p>;

  return (
    <div className="table-scroll">
      <div
        className="heatmap-grid"
        style={{ gridTemplateColumns: `52px repeat(${hours.length}, minmax(48px, 1fr))` }}
        role="table"
        aria-label="Porcentaje de pausas saltadas o perdidas por día y hora"
      >
        <span role="columnheader" />
        {hours.map((h) => (
          <span key={h} role="columnheader" className="mono heat-head">
            {String(h).padStart(2, '0')}:00
          </span>
        ))}
        {days.map((d) => (
          <div key={d.id} role="row" style={{ display: 'contents' }}>
            <span role="rowheader" className="heat-day">{d.short}</span>
            {hours.map((h) => {
              const c = map.get(`${d.id}:${h}`);
              const pct = c ? Number(c.porcentaje_no_cumplidas) : null;
              return (
                <span
                  key={h}
                  role="cell"
                  className="heatmap-cell"
                  style={heatStyle(pct)}
                  title={c ? `${DAY_LABEL[d.id]} ${h}:00 · ${c.no_cumplidas}/${c.total} no cumplidas` : 'Sin pausas'}
                >
                  {c ? `${Math.round(pct)}%` : '·'}
                </span>
              );
            })}
          </div>
        ))}
      </div>
      <div className="heat-legend">
        <span><i style={heatStyle(0)} />0 %</span>
        <span><i style={heatStyle(20)} />1–33 %</span>
        <span><i style={heatStyle(50)} />34–66 %</span>
        <span><i style={heatStyle(80)} />67–100 %</span>
      </div>
    </div>
  );
});

function csvCell(v) {
  const s = v === null || v === undefined ? '' : String(v);
  return /[\r\n;"]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}

function buildCsv(data, filtros) {
  const rows = [];
  const c = data.cumplimiento;
  const e = data.estado_equipos;
  const m = data.mensajes;
  rows.push(['Reporte de cumplimiento de pausas activas SST']);
  rows.push(['Desde', filtros.desde || 'inicio', 'Hasta', filtros.hasta || 'hoy']);
  rows.push(['Equipo', filtros.equipo || 'Todos', 'Origen', filtros.origen || 'Todos', 'Resultado', filtros.resultado || 'Todos']);
  rows.push([]);
  rows.push(['Indicador', 'Valor']);
  rows.push(['Pausas evaluadas', c.pausas_evaluadas]);
  rows.push(['Cumplidas', c.cumplidas]);
  rows.push(['Saltadas', c.saltadas]);
  rows.push(['Perdidas', c.perdidas]);
  rows.push(['% de cumplimiento', c.porcentaje_cumplimiento]);
  rows.push(['Minutos de pausa realizados', c.minutos_pausa_realizados]);
  rows.push(['Promedio de posposiciones por pausa', c.promedio_posposiciones]);
  rows.push(['Tiempo medio de reacción (s)', c.tiempo_medio_reaccion_segundos ?? '']);
  rows.push(['Pausas forzadas', c.pausas_forzadas.total]);
  rows.push(['% cumplimiento pausas forzadas', c.pausas_forzadas.porcentaje_cumplimiento]);
  rows.push(['Pausas sin conexión', c.pausas_sin_conexion]);
  rows.push(['Equipos en línea', e.en_linea]);
  rows.push(['Equipos fuera de línea', e.fuera_de_linea]);
  rows.push(['Equipos con configuración desactualizada', e.configuracion_desactualizada]);
  rows.push(['Notificaciones enviadas', m.mensajes_por_tipo.notificacion]);
  rows.push(['Alarmas enviadas', m.mensajes_por_tipo.alarma]);
  rows.push(['% de entrega', m.porcentaje_entrega]);
  rows.push(['% alarmas confirmadas', m.porcentaje_alarmas_confirmadas]);
  rows.push(['Tiempo medio de confirmación (s)', m.tiempo_medio_confirmacion_segundos ?? '']);
  rows.push(['Alarmas pendientes de confirmar', m.alarmas_pendientes_confirmar]);
  rows.push([]);
  rows.push(['Tendencia diaria']);
  rows.push(['Fecha', 'Evaluadas', 'Cumplidas', '% cumplimiento']);
  for (const t of data.tendencia_cumplimiento) rows.push([t.fecha, t.evaluadas, t.cumplidas, t.porcentaje_cumplimiento]);
  rows.push([]);
  rows.push(['Ranking de equipos']);
  rows.push(['Equipo', 'Evaluadas', 'Cumplidas', 'Saltadas', 'Perdidas', '% cumplimiento']);
  for (const r of data.ranking_equipos) rows.push([r.nombre_equipo, r.evaluadas, r.cumplidas, r.saltadas, r.perdidas, r.porcentaje_cumplimiento]);
  rows.push([]);
  rows.push(['Mapa de calor (no cumplidas)']);
  rows.push(['Día', 'Hora', 'Total', 'No cumplidas', '% no cumplidas']);
  for (const h of data.mapa_calor_dia_hora) rows.push([DAY_LABEL[h.dia_semana] || h.dia_semana, `${h.hora}:00`, h.total, h.no_cumplidas, h.porcentaje_no_cumplidas]);
  rows.push([]);
  rows.push(['Equipos que agotaron los saltos']);
  rows.push(['Fecha', 'Equipo', 'Eventos']);
  for (const a of data.equipos_agotan_saltos) rows.push([a.fecha, a.nombre_equipo, a.eventos]);

  return '\uFEFF' + rows.map((r) => r.map(csvCell).join(';')).join('\r\n');
}

export default function EstadisticasPage() {
  const [range, setRange] = useState('30d');
  const [custom, setCustom] = useState(() => rangeDates('30d', {}));
  const [equipo, setEquipo] = useState('');
  const [origen, setOrigen] = useState('');
  const [resultado, setResultado] = useState('');

  const [dispositivos, setDispositivos] = useState([]);
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [isPending, startTransition] = useTransition();
  const [feedback, setFeedback] = useState(null);

  const { desde, hasta } = rangeDates(range, custom);
  const customInvalid = range === 'custom' && desde && hasta && desde > hasta;

  useEffect(() => {
    apiClient
      .get('/api/dispositivos')
      .then((res) => setDispositivos(res.dispositivos || []))
      .catch(() => {});
  }, []);

  const load = useCallback(async () => {
    if (customInvalid) return;
    const params = new URLSearchParams();
    if (desde) params.set('desde', desde);
    if (hasta) params.set('hasta', hasta);
    if (equipo) params.set('dispositivo_id', equipo);
    if (origen) params.set('origen', origen);
    if (resultado) params.set('resultado', resultado);
    try {
      const res = await apiClient.get(`/api/estadisticas?${params.toString()}`);
      startTransition(() => setData(res.estadisticas || res));
      setFeedback(null);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, [desde, hasta, equipo, origen, resultado, customInvalid]);

  useEffect(() => {
    load();
  }, [load]);

  function exportCsv() {
    if (!data) return;
    const equipoNombre = dispositivos.find((d) => String(d.id) === equipo)?.nombre_equipo;
    const csv = buildCsv(data, { desde, hasta, equipo: equipoNombre, origen, resultado });
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `cumplimiento-pausas-sst_${desde || 'inicio'}_${hasta || 'hoy'}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  const c = data?.cumplimiento;
  const e = data?.estado_equipos;
  const m = data?.mensajes;
  const cupo = e?.cupos_tokens?.[0];

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>Estadísticas de cumplimiento</h1>
          <p>Resultados por equipo (no por persona): el trabajador no inicia sesión en el agente.</p>
        </div>
        <div className="page-header-actions">
          <button type="button" className="btn btn-primary" onClick={exportCsv} disabled={!data || isPending}>
            <Download size={16} strokeWidth={1.85} aria-hidden="true" />
            <span>Exportar CSV</span>
          </button>
        </div>
      </header>

      <FeedbackNotice feedback={feedback} />

      <section className="sheet filters-bar" aria-label="Filtros">
        <div className="field">
          <span className="field-label" id="lbl-rango">Período</span>
          <div className="chip-group" role="group" aria-labelledby="lbl-rango">
            {RANGES.map((r) => (
              <button key={r.id} type="button" className="day-toggle" aria-pressed={range === r.id} onClick={() => setRange(r.id)}>
                {r.label}
              </button>
            ))}
          </div>
          {range === 'custom' ? (
            <div style={{ display: 'flex', gap: 8, marginTop: 6, flexWrap: 'wrap' }}>
              <input name="desde" type="date" className={customInvalid ? 'input has-error' : 'input'} style={{ width: 'auto' }} value={custom.desde || ''} onChange={(ev) => setCustom((p) => ({ ...p, desde: ev.target.value }))} aria-label="Desde" />
              <input name="hasta" type="date" className={customInvalid ? 'input has-error' : 'input'} style={{ width: 'auto' }} value={custom.hasta || ''} onChange={(ev) => setCustom((p) => ({ ...p, hasta: ev.target.value }))} aria-label="Hasta" />
            </div>
          ) : null}
          {customInvalid ? <span className="field-error">La fecha inicial debe ser anterior a la final.</span> : null}
        </div>

        <div className="field">
          <label className="field-label" htmlFor="f-equipo">Equipo</label>
          <select id="f-equipo" className="select" value={equipo} onChange={(ev) => setEquipo(ev.target.value)}>
            <option value="">Todos los equipos</option>
            {dispositivos.map((d) => (
              <option key={d.id} value={d.id}>{d.nombre_equipo}</option>
            ))}
          </select>
        </div>
        <div className="field">
          <label className="field-label" htmlFor="f-origen">Origen</label>
          <select id="f-origen" className="select" value={origen} onChange={(ev) => setOrigen(ev.target.value)}>
            <option value="">Programadas y forzadas</option>
            <option value="programada">Programadas</option>
            <option value="forzada">Forzadas</option>
          </select>
        </div>
        <div className="field">
          <label className="field-label" htmlFor="f-resultado">Resultado</label>
          <select id="f-resultado" className="select" value={resultado} onChange={(ev) => setResultado(ev.target.value)}>
            <option value="">Todos</option>
            <option value="cumplida">Cumplidas</option>
            <option value="saltada">Saltadas</option>
            <option value="perdida">Perdidas</option>
          </select>
        </div>
      </section>

      {loading || !data ? (
        <div>
          <div className="skeleton-block" style={{ height: 96 }} />
          <div className="skeleton-block" style={{ height: 220 }} />
        </div>
      ) : (
        <div style={{ opacity: isPending ? 0.6 : 1, transition: 'opacity var(--dur-fast)' }}>
          {c.pausas_evaluadas === 0 ? (
            <div className="sheet empty-ledger" style={{ marginBottom: 22 }}>
              <BarChart3 size={28} strokeWidth={1.6} aria-hidden="true" />
              <h3>No hay pausas evaluadas con estos filtros</h3>
              <p>Amplíe el período o quite el filtro de equipo, origen o resultado.</p>
            </div>
          ) : null}

          <section className="ledger-strip" aria-label="Cumplimiento de pausas">
            <div className="ledger-cell">
              <span className="ledger-label">% de cumplimiento</span>
              <span className="ledger-value" style={{ color: pctTone(c.porcentaje_cumplimiento) }}>
                {c.porcentaje_cumplimiento}%
              </span>
              <span className="ledger-meta">{c.cumplidas} de {c.pausas_evaluadas} pausas evaluadas</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Resultado</span>
              <div className="result-split tabular">
                <span><b style={{ color: 'var(--ok-ink)' }}>{c.cumplidas}</b> cumplidas</span>
                <span><b style={{ color: 'var(--warn-ink)' }}>{c.saltadas}</b> saltadas</span>
                <span><b style={{ color: 'var(--crit-ink)' }}>{c.perdidas}</b> perdidas</span>
              </div>
              <div className="stack-bar" aria-hidden="true">
                <i style={{ flex: Number(c.cumplidas), background: 'var(--accent-pine)' }} />
                <i style={{ flex: Number(c.saltadas), background: '#b45309' }} />
                <i style={{ flex: Number(c.perdidas), background: 'var(--crit-solid)' }} />
              </div>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Minutos de pausa realizados</span>
              <span className="ledger-value">{c.minutos_pausa_realizados}</span>
              <span className="ledger-meta">Evidencia para auditoría SG-SST</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Equipos en línea</span>
              <span className="ledger-value">{e.en_linea} / {e.total_activos}</span>
              <span className="ledger-meta">{e.configuracion_desactualizada} con configuración desactualizada</span>
            </div>
          </section>

          <div className="stats-two-col">
            <section className="sheet sheet-padded">
              <div className="panel-head">
                <h2>Tendencia de cumplimiento</h2>
                <span className="field-hint">Línea punteada: meta de referencia 80 %</span>
              </div>
              <TrendChart points={data.tendencia_cumplimiento} />
            </section>
            <section className="sheet sheet-padded">
              <div className="panel-head">
                <h2>Comportamiento de la pausa</h2>
              </div>
              <dl className="metric-list">
                <div><dt>Promedio de posposiciones por pausa</dt><dd className="tabular">{c.promedio_posposiciones}</dd></div>
                <div><dt>Tiempo medio de reacción</dt><dd className="tabular">{formatSeconds(c.tiempo_medio_reaccion_segundos)}</dd></div>
                <div><dt>Pausas forzadas</dt><dd className="tabular">{c.pausas_forzadas.total} · {c.pausas_forzadas.porcentaje_cumplimiento}% cumplidas</dd></div>
                <div>
                  <dt>Pausas sin conexión</dt>
                  <dd className="tabular" style={{ color: c.pausas_sin_conexion ? 'var(--warn-ink)' : undefined }}>{c.pausas_sin_conexion}</dd>
                </div>
                <div>
                  <dt>Cupo del token</dt>
                  <dd className="tabular">{cupo ? `${cupo.dispositivos_registrados} / ${cupo.max_dispositivos} (${cupo.cupos_disponibles} libres)` : '—'}</dd>
                </div>
              </dl>
            </section>
          </div>

          <section className="sheet sheet-padded" style={{ marginBottom: 22 }}>
            <div className="panel-head">
              <h2>Mapa de calor día × hora</h2>
              <span className="field-hint">% de pausas saltadas o perdidas en cada franja programada</span>
            </div>
            <Heatmap cells={data.mapa_calor_dia_hora} />
          </section>

          <div className="stats-two-col">
            <section className="sheet">
              <div className="sheet-toolbar">
                <h2 style={{ fontSize: 'var(--text-md)' }}>Ranking de equipos</h2>
                <span className="field-hint">Menor cumplimiento primero</span>
              </div>
              {data.ranking_equipos.length === 0 ? (
                <div className="empty-ledger"><p>Sin datos.</p></div>
              ) : (
                <div className="table-scroll">
                  <table className="ledger-table">
                    <thead>
                      <tr>
                        <th>Equipo</th>
                        <th style={{ textAlign: 'right' }}>Evaluadas</th>
                        <th style={{ textAlign: 'right' }}>Saltadas</th>
                        <th style={{ textAlign: 'right' }}>Perdidas</th>
                        <th style={{ textAlign: 'right' }}>Cumplimiento</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.ranking_equipos.map((r) => (
                        <tr key={r.nombre_equipo}>
                          <td className="mono cell-primary">{r.nombre_equipo}</td>
                          <td className="tabular" style={{ textAlign: 'right' }}>{r.evaluadas}</td>
                          <td className="tabular" style={{ textAlign: 'right' }}>{r.saltadas}</td>
                          <td className="tabular" style={{ textAlign: 'right' }}>{r.perdidas}</td>
                          <td className="tabular" style={{ textAlign: 'right', fontWeight: 700, color: pctTone(r.porcentaje_cumplimiento) }}>
                            {r.porcentaje_cumplimiento}%
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>

            <section className="sheet">
              <div className="sheet-toolbar">
                <h2 style={{ fontSize: 'var(--text-md)' }}>Equipos que agotan los saltos</h2>
                <span className="field-hint">Saltaron con 0 saltos restantes</span>
              </div>
              {data.equipos_agotan_saltos.length === 0 ? (
                <div className="empty-ledger">
                  <p>Ningún equipo agotó sus saltos en el período: el límite diario parece bien calibrado.</p>
                </div>
              ) : (
                <div className="table-scroll">
                  <table className="ledger-table">
                    <thead>
                      <tr>
                        <th>Fecha</th>
                        <th>Equipo</th>
                        <th style={{ textAlign: 'right' }}>Eventos</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.equipos_agotan_saltos.map((a) => (
                        <tr key={`${a.nombre_equipo}-${a.fecha}`}>
                          <td className="mono">{a.fecha}</td>
                          <td className="mono cell-primary">{a.nombre_equipo}</td>
                          <td className="tabular" style={{ textAlign: 'right' }}>{a.eventos}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </div>

          <section className="section-heading">
            <h2>Notificaciones y alarmas</h2>
          </section>
          <section className="ledger-strip" aria-label="Indicadores de mensajes">
            <div className="ledger-cell">
              <span className="ledger-label">Mensajes enviados</span>
              <span className="ledger-value">{Number(m.mensajes_por_tipo.notificacion) + Number(m.mensajes_por_tipo.alarma)}</span>
              <span className="ledger-meta">{m.mensajes_por_tipo.notificacion} notificaciones · {m.mensajes_por_tipo.alarma} alarmas</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">% de entrega</span>
              <span className="ledger-value">{m.porcentaje_entrega}%</span>
              <span className="ledger-meta">Entregados / destinatarios</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">% alarmas confirmadas</span>
              <span className="ledger-value" style={{ color: pctTone(m.porcentaje_alarmas_confirmadas) }}>{m.porcentaje_alarmas_confirmadas}%</span>
              <span className="ledger-meta">Confirmación media {formatSeconds(m.tiempo_medio_confirmacion_segundos)}</span>
            </div>
            <div className="ledger-cell">
              <span className="ledger-label">Alarmas sin confirmar</span>
              <span className="ledger-value" style={{ color: m.alarmas_pendientes_confirmar ? 'var(--crit-ink)' : undefined }}>
                {m.alarmas_pendientes_confirmar}
              </span>
              <span className="ledger-meta">Entregadas, sin “Entendido”</span>
            </div>
          </section>

          {m.alarmas_pendientes_detalle?.length ? (
            <section className="sheet">
              <div className="sheet-toolbar">
                <h2 style={{ fontSize: 'var(--text-md)' }}>Alarmas pendientes de confirmar</h2>
              </div>
              <div className="table-scroll">
                <table className="ledger-table">
                  <thead>
                    <tr>
                      <th>Alarma</th>
                      <th>Equipo</th>
                      <th>Entregada</th>
                    </tr>
                  </thead>
                  <tbody>
                    {m.alarmas_pendientes_detalle.map((p) => (
                      <tr key={p.entrega_id}>
                        <td className="cell-primary">{p.titulo}</td>
                        <td className="mono">{p.nombre_equipo}</td>
                        <td className="mono">{p.entregado_en}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          ) : null}
        </div>
      )}
    </div>
  );
}
