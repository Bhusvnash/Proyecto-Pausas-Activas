import { useCallback, useEffect, useMemo, useState } from 'react';
import Plus from 'lucide-react/icons/plus';
import X from 'lucide-react/icons/x';
import Save from 'lucide-react/icons/save';
import Info from 'lucide-react/icons/info';
import { apiClient } from '../../services/apiClient.js';
import FeedbackNotice from '../../components/FeedbackNotice.jsx';
import { DAYS, formatSeconds } from '../../utils/format.js';

const HHMM = /^([01]\d|2[0-3]):[0-5]\d$/;
const DAY_START = 6 * 60;
const DAY_END = 20 * 60;
const AXIS_HOURS = ['06:00', '09:00', '12:00', '15:00', '18:00', '20:00'];

const EMPTY_FORM = {
  horas_pausa: [],
  dias_laborables: [],
  duracion_segundos: '',
  posponer_minutos: '',
  max_posposiciones: '',
  max_saltos_dia: '',
};

function toForm(cfg) {
  return {
    horas_pausa: [...cfg.horas_pausa].sort(),
    dias_laborables: [...cfg.dias_laborables],
    duracion_segundos: String(cfg.duracion_segundos),
    posponer_minutos: String(cfg.posponer_minutos),
    max_posposiciones: String(cfg.max_posposiciones),
    max_saltos_dia: String(cfg.max_saltos_dia),
  };
}

function isIntInRange(raw, min, max) {
  if (raw === '' || raw === null || raw === undefined) return false;
  const n = Number(raw);
  return Number.isInteger(n) && n >= min && n <= max;
}

/** Mismos rangos que RF-API-10, validados antes de enviar (RF-FE-09). */
function validate(form) {
  const errors = {};
  if (form.horas_pausa.length === 0) errors.horas_pausa = 'Agregue al menos una hora de pausa (HH:mm).';
  if (form.dias_laborables.length === 0) errors.dias_laborables = 'Seleccione al menos un día laborable.';
  if (!isIntInRange(form.duracion_segundos, 5, 3600)) errors.duracion_segundos = 'Entre 5 y 3600 segundos.';
  if (!isIntInRange(form.posponer_minutos, 1, 60)) errors.posponer_minutos = 'Entre 1 y 60 minutos.';
  if (!isIntInRange(form.max_posposiciones, 0, 10)) errors.max_posposiciones = 'Entre 0 y 10 posposiciones.';
  if (form.max_saltos_dia === '') {
    errors.max_saltos_dia = 'Obligatorio: defina cuántos saltos se permiten por día (0 = ninguno).';
  } else if (!isIntInRange(form.max_saltos_dia, 0, 255)) {
    errors.max_saltos_dia = 'Debe ser un entero entre 0 y 255.';
  }
  return errors;
}

function minutesOf(hhmm) {
  const [h, m] = hhmm.split(':').map(Number);
  return h * 60 + m;
}

export default function HorariosPage() {
  const [dispositivos, setDispositivos] = useState([]);
  const [globalCfg, setGlobalCfg] = useState(null);
  const [scope, setScope] = useState('global'); // 'global' | id de dispositivo (string)
  const [currentCfg, setCurrentCfg] = useState(null);
  const [form, setForm] = useState(EMPTY_FORM);
  const [newHour, setNewHour] = useState('');
  const [errors, setErrors] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const loadScope = useCallback(async (targetScope, globalSnapshot) => {
    setLoading(true);
    setErrors({});
    try {
      const query = targetScope === 'global' ? '' : `?dispositivo_id=${targetScope}`;
      const res = await apiClient.get(`/api/configuracion${query}`);
      const cfg = res.configuracion;
      setCurrentCfg(cfg);
      if (cfg) {
        setForm(toForm(cfg));
      } else if (targetScope !== 'global' && globalSnapshot) {
        // Nueva excepción: parte del horario global, pero los saltos quedan vacíos (sin valor sugerido).
        setForm({ ...toForm(globalSnapshot), max_saltos_dia: '' });
      } else {
        setForm(EMPTY_FORM);
      }
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const [dispRes, cfgRes] = await Promise.all([
          apiClient.get('/api/dispositivos'),
          apiClient.get('/api/configuracion'),
        ]);
        if (cancelled) return;
        setDispositivos(dispRes.dispositivos || []);
        setGlobalCfg(cfgRes.configuracion);
        setCurrentCfg(cfgRes.configuracion);
        setForm(cfgRes.configuracion ? toForm(cfgRes.configuracion) : EMPTY_FORM);
      } catch (err) {
        if (!cancelled) setFeedback({ type: 'crit', text: err.message });
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, []);

  function changeScope(next) {
    setScope(next);
    setFeedback(null);
    loadScope(next, globalCfg);
  }

  const isNew = !currentCfg;
  const isDeviceScope = scope !== 'global';
  const selectedDevice = isDeviceScope ? dispositivos.find((d) => String(d.id) === scope) : null;
  const exceptionCount = useMemo(() => dispositivos.filter((d) => Number(d.tiene_excepcion) === 1).length, [dispositivos]);

  function setField(name, value) {
    setForm((prev) => ({ ...prev, [name]: value }));
    if (errors[name]) setErrors((prev) => ({ ...prev, [name]: undefined }));
  }

  function addHour() {
    if (!HHMM.test(newHour)) {
      setErrors((prev) => ({ ...prev, horas_pausa: 'Use el formato HH:mm (por ejemplo 10:30).' }));
      return;
    }
    if (form.horas_pausa.includes(newHour)) {
      setErrors((prev) => ({ ...prev, horas_pausa: `La hora ${newHour} ya está programada.` }));
      return;
    }
    setField('horas_pausa', [...form.horas_pausa, newHour].sort());
    setNewHour('');
  }

  function removeHour(h) {
    setField('horas_pausa', form.horas_pausa.filter((x) => x !== h));
  }

  function toggleDay(id) {
    const has = form.dias_laborables.includes(id);
    const next = has ? form.dias_laborables.filter((d) => d !== id) : [...form.dias_laborables, id];
    setField('dias_laborables', DAYS.map((d) => d.id).filter((d) => next.includes(d)));
  }

  async function save(aplicarATodos) {
    setFeedback(null);
    const clientErrors = validate(form);
    setErrors(clientErrors);
    if (Object.keys(clientErrors).length > 0) {
      setFeedback({ type: 'crit', text: 'Corrija los campos marcados antes de guardar.' });
      return;
    }

    setSaving(true);
    try {
      const res = await apiClient.put('/api/configuracion', {
        dispositivo_id: isDeviceScope ? Number(scope) : null,
        horas_pausa: form.horas_pausa,
        dias_laborables: form.dias_laborables,
        duracion_segundos: Number(form.duracion_segundos),
        posponer_minutos: Number(form.posponer_minutos),
        max_posposiciones: Number(form.max_posposiciones),
        max_saltos_dia: Number(form.max_saltos_dia),
        aplicar_a_todos: aplicarATodos,
      });
      const cfg = res.configuracion;
      setCurrentCfg(cfg);
      setForm(toForm(cfg));
      if (!isDeviceScope) setGlobalCfg(cfg);

      if (isDeviceScope) {
        setDispositivos((prev) => prev.map((d) => (String(d.id) === scope ? { ...d, tiene_excepcion: 1 } : d)));
      } else if (aplicarATodos) {
        setDispositivos((prev) => prev.map((d) => ({ ...d, tiene_excepcion: 0 })));
      }

      setFeedback({
        type: 'ok',
        text: aplicarATodos
          ? `Horario global guardado (v${cfg.version}) y aplicado a todos los equipos; se eliminaron las excepciones.`
          : `Horario guardado (v${cfg.version}). Los equipos lo aplicarán en caliente en su próximo heartbeat.`,
      });
    } catch (err) {
      if (err.status === 422) setErrors(err.fieldErrors || {});
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setSaving(false);
    }
  }

  const fieldClass = (base, name) => (errors[name] ? `${base} has-error` : base);

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>Horarios de pausas</h1>
          <p>
            Horas, días, duración, posposiciones y saltos permitidos. El horario global aplica a toda la
            empresa; una excepción por equipo prevalece sobre él.
          </p>
        </div>
      </header>

      <FeedbackNotice feedback={feedback} />

      <section className="sheet" style={{ marginBottom: 22 }}>
        <div className="sheet-toolbar">
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
            <label htmlFor="scope-select" style={{ fontSize: 'var(--text-sm)', fontWeight: 600 }}>
              Alcance:
            </label>
            <select
              id="scope-select"
              className="select"
              style={{ width: 'auto', minWidth: 300 }}
              value={scope}
              onChange={(e) => changeScope(e.target.value)}
              disabled={saving}
            >
              <option value="global">Horario global de la empresa</option>
              <optgroup label="Excepción por equipo">
                {dispositivos.map((d) => (
                  <option key={d.id} value={String(d.id)}>
                    {d.nombre_equipo}
                    {Number(d.tiene_excepcion) === 1 ? ' · horario propio' : ''}
                  </option>
                ))}
              </optgroup>
            </select>
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            {currentCfg ? (
              <span className="seal seal-neutral mono">v{currentCfg.version} · {currentCfg.actualizado_en}</span>
            ) : (
              <span className="seal seal-warn">Sin configuración guardada</span>
            )}
            {!isDeviceScope && exceptionCount > 0 ? (
              <span className="seal seal-info">{exceptionCount} equipo(s) con horario propio</span>
            ) : null}
          </div>
        </div>

        {loading ? (
          <div className="sheet-padded">
            <div className="skeleton-block" />
            <div className="skeleton-block" />
            <div className="skeleton-block" />
          </div>
        ) : (
          <form
            className="sheet-padded"
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              save(false);
            }}
          >
            {isNew ? (
              <div className="notice notice-info">
                <Info size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} aria-hidden="true" />
                <span>
                  {isDeviceScope
                    ? `${selectedDevice?.nombre_equipo} usa hoy el horario global. Se precargó como punto de partida; defina los saltos por día para crear su excepción.`
                    : 'La empresa aún no tiene horario. Mientras no se guarde, los equipos activados no mostrarán pausas.'}
                </span>
              </div>
            ) : null}

            <div className="form-section">
              <div className="field">
                <span className="field-label" id="lbl-horas">Horas de pausa *</span>
                <div className="chip-group" aria-labelledby="lbl-horas">
                  {form.horas_pausa.length === 0 ? (
                    <span className="field-hint">Ninguna hora programada.</span>
                  ) : (
                    form.horas_pausa.map((h) => (
                      <span key={h} className="time-chip">
                        {h}
                        <button type="button" onClick={() => removeHour(h)} aria-label={`Quitar ${h}`}>
                          <X size={13} aria-hidden="true" />
                        </button>
                      </span>
                    ))
                  )}
                </div>
                <div style={{ display: 'flex', gap: 8, marginTop: 6, maxWidth: 300 }}>
                  <input
                    name="new_hour"
                    type="time"
                    className={fieldClass('input', 'horas_pausa')}
                    value={newHour}
                    onChange={(e) => setNewHour(e.target.value)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') {
                        e.preventDefault();
                        addHour();
                      }
                    }}
                    aria-label="Nueva hora de pausa"
                  />
                  <button type="button" className="btn btn-secondary" onClick={addHour}>
                    <Plus size={15} aria-hidden="true" />
                    <span>Agregar</span>
                  </button>
                </div>
                {errors.horas_pausa ? <span className="field-error">{errors.horas_pausa}</span> : null}

                <div className="cadence-strip" aria-label="Distribución de pausas en la jornada">
                  <div className="field-hint">Jornada 06:00 – 20:00</div>
                  <div className="cadence-axis">
                    {form.horas_pausa.map((h) => {
                      const m = minutesOf(h);
                      if (m < DAY_START || m > DAY_END) return null;
                      const left = ((m - DAY_START) / (DAY_END - DAY_START)) * 100;
                      return <span key={h} className="cadence-tick" style={{ left: `${left}%` }} title={h} />;
                    })}
                  </div>
                  <div className="cadence-hours">
                    {AXIS_HOURS.map((h) => (
                      <span key={h}>{h}</span>
                    ))}
                  </div>
                </div>
              </div>

              <div className="field">
                <span className="field-label" id="lbl-dias">Días laborables *</span>
                <div className="chip-group" role="group" aria-labelledby="lbl-dias">
                  {DAYS.map((d) => (
                    <button
                      key={d.id}
                      type="button"
                      className="day-toggle"
                      aria-pressed={form.dias_laborables.includes(d.id)}
                      onClick={() => toggleDay(d.id)}
                    >
                      {d.label}
                    </button>
                  ))}
                </div>
                {errors.dias_laborables ? <span className="field-error">{errors.dias_laborables}</span> : null}
              </div>
            </div>

            <div className="form-grid" style={{ marginTop: 24 }}>
              <div className="field">
                <label className="field-label" htmlFor="cfg-duracion">
                  Duración de la pausa (segundos) *
                </label>
                <input
                  id="cfg-duracion"
                  name="duracion_segundos"
                  type="number"
                  min="5"
                  max="3600"
                  className={fieldClass('input', 'duracion_segundos')}
                  value={form.duracion_segundos}
                  onChange={(e) => setField('duracion_segundos', e.target.value)}
                />
                <span className="field-hint">
                  Entre 5 y 3600.{' '}
                  {isIntInRange(form.duracion_segundos, 5, 3600) ? `Equivale a ${formatSeconds(form.duracion_segundos)}.` : ''}
                </span>
                {errors.duracion_segundos ? <span className="field-error">{errors.duracion_segundos}</span> : null}
              </div>

              <div className="field">
                <label className="field-label" htmlFor="cfg-saltos">
                  Saltos permitidos por día *
                </label>
                <input
                  id="cfg-saltos"
                  name="max_saltos_dia"
                  type="number"
                  min="0"
                  max="255"
                  placeholder="Defina un valor"
                  className={fieldClass('input', 'max_saltos_dia')}
                  value={form.max_saltos_dia}
                  onChange={(e) => setField('max_saltos_dia', e.target.value)}
                />
                <span className="field-hint">
                  0 deshabilita el botón “Saltar”. Aplica a pausas programadas y forzadas con el mismo contador diario.
                </span>
                {errors.max_saltos_dia ? <span className="field-error">{errors.max_saltos_dia}</span> : null}
              </div>

              <div className="field">
                <label className="field-label" htmlFor="cfg-posponer">
                  Minutos por posposición *
                </label>
                <input
                  id="cfg-posponer"
                  name="posponer_minutos"
                  type="number"
                  min="1"
                  max="60"
                  className={fieldClass('input', 'posponer_minutos')}
                  value={form.posponer_minutos}
                  onChange={(e) => setField('posponer_minutos', e.target.value)}
                />
                <span className="field-hint">Entre 1 y 60 minutos.</span>
                {errors.posponer_minutos ? <span className="field-error">{errors.posponer_minutos}</span> : null}
              </div>

              <div className="field">
                <label className="field-label" htmlFor="cfg-maxposp">
                  Posposiciones permitidas por pausa *
                </label>
                <input
                  id="cfg-maxposp"
                  name="max_posposiciones"
                  type="number"
                  min="0"
                  max="10"
                  className={fieldClass('input', 'max_posposiciones')}
                  value={form.max_posposiciones}
                  onChange={(e) => setField('max_posposiciones', e.target.value)}
                />
                <span className="field-hint">Entre 0 y 10. Con 0 no se puede posponer.</span>
                {errors.max_posposiciones ? <span className="field-error">{errors.max_posposiciones}</span> : null}
              </div>
            </div>

            <div className="form-actions">
              <span className="field-hint">
                La pausa siempre se muestra a pantalla completa en todos los monitores.
              </span>
              <div className="row-actions">
                {!isDeviceScope ? (
                  <button
                    type="button"
                    className="btn btn-secondary"
                    disabled={saving}
                    onClick={() => save(true)}
                    title="Guarda el horario global y elimina las excepciones por equipo"
                  >
                    Guardar y aplicar a todos
                  </button>
                ) : null}
                <button type="submit" className="btn btn-primary" disabled={saving}>
                  <Save size={15} strokeWidth={1.85} aria-hidden="true" />
                  <span>
                    {saving ? 'Guardando…' : isDeviceScope ? 'Guardar excepción del equipo' : 'Guardar horario global'}
                  </span>
                </button>
              </div>
            </div>
          </form>
        )}
      </section>
    </div>
  );
}
