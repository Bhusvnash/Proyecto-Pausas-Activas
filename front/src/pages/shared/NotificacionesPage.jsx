import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Send from 'lucide-react/icons/send';
import Bell from 'lucide-react/icons/bell';
import Siren from 'lucide-react/icons/siren';
import ImageUp from 'lucide-react/icons/image-up';
import Trash2 from 'lucide-react/icons/trash-2';
import TriangleAlert from 'lucide-react/icons/triangle-alert';
import BellRing from 'lucide-react/icons/bell-ring';
import { apiClient } from '../../services/apiClient.js';
import { useAuth } from '../../context/AuthContext.jsx';
import FeedbackNotice from '../../components/FeedbackNotice.jsx';
import { DAYS, DAY_SHORT } from '../../utils/format.js';

const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const INITIAL_FORM = {
  tipo: 'notificacion',
  titulo: '',
  texto_mensaje: '',
  alineacion_texto: 'izquierda',
  imagen_origen: 'ninguna',
  imagen_url: '',
  imagen_alt: '',
  programacion_modo: 'inmediato',
  fecha_hora_unica: '',
  hora_diaria: '',
  dias_semana: [],
  alcance_destinatarios: 'todos',
  dispositivo_ids: [],
};

function validate(form, pendingUpload) {
  const errors = {};
  if (!form.titulo.trim()) errors.titulo = 'Escriba un título.';
  else if (form.titulo.length > 140) errors.titulo = 'Máximo 140 caracteres.';
  if (!form.texto_mensaje.trim()) errors.texto_mensaje = 'Escriba el contenido del mensaje.';
  if (form.imagen_origen === 'url_externa' && !/^https?:\/\/\S+$/i.test(form.imagen_url.trim())) {
    errors.imagen_url = 'Ingrese una URL que empiece por http:// o https://.';
  }
  if (form.imagen_origen === 'archivo_subido' && !form.imagen_url && !pendingUpload) {
    errors.imagen_url = 'Seleccione un archivo JPG, PNG o WEBP.';
  }
  if (form.programacion_modo === 'una_vez' && !form.fecha_hora_unica) {
    errors.fecha_hora_unica = 'Seleccione fecha y hora de envío.';
  }
  if (form.programacion_modo === 'diario') {
    if (!form.hora_diaria) errors.hora_diaria = 'Indique la hora diaria.';
    if (form.dias_semana.length === 0) errors.dias_semana = 'Marque al menos un día.';
  }
  if (form.alcance_destinatarios === 'seleccionados' && form.dispositivo_ids.length === 0) {
    errors.dispositivo_ids = 'Seleccione al menos un equipo.';
  }
  return errors;
}

function parseDiasSemana(raw) {
  if (Array.isArray(raw)) return raw;
  if (typeof raw === 'string' && raw.trim().startsWith('[')) {
    try {
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }
  return [];
}

function describeSchedule(m) {
  if (m.programacion_modo === 'inmediato') return 'Inmediato';
  if (m.programacion_modo === 'una_vez') return `Una vez · ${String(m.fecha_hora_unica || '').slice(0, 16)}`;
  const dias = parseDiasSemana(m.dias_semana).map((d) => DAY_SHORT[d] || d).join(', ');
  return `Diario ${String(m.hora_diaria || '').slice(0, 5)} · ${dias}`;
}

function PreviewNotificacion({ form, imageSrc }) {
  const centered = form.alineacion_texto === 'centro';
  return (
    <div className="win-notif-card">
      <div className="win-notif-head">
        <span>NOTIFICACIÓN · SST</span>
      </div>
      <div className="win-notif-body" style={{ textAlign: centered ? 'center' : 'left' }}>
        <div className="win-notif-title">{form.titulo || 'Aviso SST'}</div>
        {imageSrc ? <img className="preview-media" src={imageSrc} alt={form.imagen_alt || ''} /> : null}
        <div style={{ fontSize: 'var(--text-sm)', whiteSpace: 'pre-wrap' }}>
          {form.texto_mensaje || 'El texto del mensaje aparecerá aquí.'}
        </div>
      </div>
      <div className="win-notif-foot">
        <span className="win-notif-btn">Cerrar</span>
      </div>
    </div>
  );
}

function PreviewAlarma({ form, imageSrc }) {
  const centered = form.alineacion_texto === 'centro';
  return (
    <div className="win-alarm-screen">
      <div className="win-alarm-head">
        <TriangleAlert size={15} strokeWidth={2} aria-hidden="true" />
        <span>ALARMA URGENTE · SEGURIDAD Y SALUD EN EL TRABAJO</span>
      </div>
      <div className="win-alarm-body">
        <div className="win-alarm-title">{form.titulo || 'Aviso prioritario SST'}</div>
        <div style={{ fontSize: 'var(--text-sm)', whiteSpace: 'pre-wrap', textAlign: centered ? 'center' : 'left' }}>
          {form.texto_mensaje || 'El texto de la alarma aparecerá aquí.'}
        </div>
        {imageSrc ? (
          <img className="preview-media" style={{ marginTop: 12, marginBottom: 0 }} src={imageSrc} alt={form.imagen_alt || ''} />
        ) : null}
      </div>
      <div className="win-alarm-foot">
        <span className="win-alarm-btn">Entendido</span>
      </div>
    </div>
  );
}

export default function NotificacionesPage() {
  const { user } = useAuth();
  const canAlarm = user?.rol === 'administrador' || user?.rol === 'root';

  const [form, setForm] = useState(INITIAL_FORM);
  const [errors, setErrors] = useState({});
  const [dispositivos, setDispositivos] = useState([]);
  const [mensajes, setMensajes] = useState([]);
  const [loading, setLoading] = useState(true);
  const [sending, setSending] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const [localFile, setLocalFile] = useState(null);
  const [localPreview, setLocalPreview] = useState('');
  const fileInputRef = useRef(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const [dispRes, msgRes] = await Promise.all([apiClient.get('/api/dispositivos'), apiClient.get('/api/mensajes')]);
      setDispositivos(dispRes.dispositivos || []);
      setMensajes(msgRes.mensajes || []);
    } catch (err) {
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  // Libera la URL temporal de la vista previa al cambiar de archivo o salir de la página.
  useEffect(() => {
    if (!localPreview) return undefined;
    return () => URL.revokeObjectURL(localPreview);
  }, [localPreview]);

  function setField(name, value) {
    setForm((prev) => ({ ...prev, [name]: value }));
    if (errors[name]) setErrors((prev) => ({ ...prev, [name]: undefined }));
  }

  function clearLocalFile() {
    setLocalFile(null);
    setLocalPreview('');
    if (fileInputRef.current) fileInputRef.current.value = '';
  }

  function changeImageOrigin(origin) {
    clearLocalFile();
    setForm((prev) => ({ ...prev, imagen_origen: origin, imagen_url: '' }));
    setErrors((prev) => ({ ...prev, imagen_url: undefined }));
  }

  function handleFileChange(e) {
    const file = e.target.files?.[0];
    if (!file) return;
    if (!ALLOWED_TYPES.includes(file.type)) {
      setErrors((prev) => ({ ...prev, imagen_url: 'Formato no permitido. Use JPG, PNG o WEBP.' }));
      e.target.value = '';
      return;
    }
    if (file.size > MAX_IMAGE_BYTES) {
      setErrors((prev) => ({
        ...prev,
        imagen_url: `La imagen pesa ${(file.size / 1048576).toFixed(1)} MB; el máximo es 10 MB.`,
      }));
      e.target.value = '';
      return;
    }
    setErrors((prev) => ({ ...prev, imagen_url: undefined }));
    setLocalFile(file);
    setLocalPreview(URL.createObjectURL(file));
    setForm((prev) => ({ ...prev, imagen_url: '' }));
  }

  function toggleDay(id) {
    const next = form.dias_semana.includes(id) ? form.dias_semana.filter((d) => d !== id) : [...form.dias_semana, id];
    setField('dias_semana', DAYS.map((d) => d.id).filter((d) => next.includes(d)));
  }

  function toggleDevice(id) {
    const next = form.dispositivo_ids.includes(id)
      ? form.dispositivo_ids.filter((x) => x !== id)
      : [...form.dispositivo_ids, id];
    setField('dispositivo_ids', next);
  }

  async function handleSubmit(e) {
    e.preventDefault();
    setFeedback(null);
    const clientErrors = validate(form, Boolean(localFile));
    setErrors(clientErrors);
    if (Object.keys(clientErrors).length > 0) {
      setFeedback({ type: 'crit', text: 'Revise los campos marcados antes de enviar.' });
      return;
    }

    setSending(true);
    try {
      let imagenUrl = form.imagen_url.trim();
      if (form.imagen_origen === 'archivo_subido' && localFile) {
        const fd = new FormData();
        fd.append('imagen', localFile);
        const up = await apiClient.upload('/api/uploads/imagen', fd);
        imagenUrl = up.imagen_url || up.url;
      }

      const res = await apiClient.post('/api/mensajes', {
        ...form,
        tipo: canAlarm ? form.tipo : 'notificacion',
        imagen_url: form.imagen_origen === 'ninguna' ? null : imagenUrl,
        hora_diaria: form.programacion_modo === 'diario' ? form.hora_diaria : null,
        fecha_hora_unica: form.programacion_modo === 'una_vez' ? form.fecha_hora_unica : null,
        dias_semana: form.programacion_modo === 'diario' ? form.dias_semana : null,
        dispositivo_ids: form.alcance_destinatarios === 'seleccionados' ? form.dispositivo_ids : [],
      });

      if (res.mensaje) setMensajes((prev) => [res.mensaje, ...prev]);
      else loadData();

      const what = form.tipo === 'alarma' ? 'Alarma' : 'Notificación';
      setFeedback({
        type: 'ok',
        text:
          form.programacion_modo === 'inmediato'
            ? `${what} enviada a ${res.total_destinatarios} equipo(s).`
            : `${what} programada para ${res.total_destinatarios} equipo(s).`,
      });
      setForm((prev) => ({ ...INITIAL_FORM, tipo: prev.tipo }));
      clearLocalFile();
    } catch (err) {
      if (err.status === 422) setErrors(err.fieldErrors || {});
      setFeedback({ type: 'crit', text: err.message });
    } finally {
      setSending(false);
    }
  }

  const imageSrc =
    form.imagen_origen === 'archivo_subido'
      ? localPreview
      : form.imagen_origen === 'url_externa' && /^https?:\/\/\S+$/i.test(form.imagen_url.trim())
        ? form.imagen_url.trim()
        : '';

  const recipientsCount = form.alcance_destinatarios === 'todos' ? dispositivos.length : form.dispositivo_ids.length;
  const isAlarm = form.tipo === 'alarma';
  const fieldClass = (base, name) => (errors[name] ? `${base} has-error` : base);

  const historial = useMemo(() => mensajes.slice(0, 20), [mensajes]);

  return (
    <div>
      <header className="page-header">
        <div className="page-header-copy">
          <h1>{canAlarm ? 'Notificaciones y alarmas' : 'Notificaciones'}</h1>
          <p>
            {canAlarm
              ? 'Avisos informativos en tarjeta o alarmas a pantalla completa que exigen confirmación del trabajador.'
              : 'Avisos informativos que aparecen como tarjeta en la esquina de la pantalla de cada equipo.'}
          </p>
        </div>
      </header>

      <FeedbackNotice feedback={feedback} />

      <div className="split-composer">
        <form className="sheet" onSubmit={handleSubmit} noValidate>
          <div className="sheet-padded composer-body">
            {canAlarm ? (
              <div className="field">
                <span className="field-label" id="lbl-tipo">Tipo de mensaje</span>
                <div className="segmented" role="radiogroup" aria-labelledby="lbl-tipo">
                  <button
                    type="button"
                    role="radio"
                    aria-checked={!isAlarm}
                    className="segmented-option"
                    onClick={() => setField('tipo', 'notificacion')}
                  >
                    <Bell size={15} strokeWidth={1.85} aria-hidden="true" />
                    <span>Notificación</span>
                  </button>
                  <button
                    type="button"
                    role="radio"
                    aria-checked={isAlarm}
                    className="segmented-option segmented-crit"
                    onClick={() => setField('tipo', 'alarma')}
                  >
                    <Siren size={15} strokeWidth={1.85} aria-hidden="true" />
                    <span>Alarma</span>
                  </button>
                </div>
                {isAlarm ? (
                  <span className="field-hint">
                    Cubre todos los monitores con sonido repetido hasta que el trabajador pulse “Entendido”.
                  </span>
                ) : null}
              </div>
            ) : null}

            <div className="field">
              <label className="field-label" htmlFor="msg-titulo">
                Título *<span className="field-hint tabular">{form.titulo.length}/140</span>
              </label>
              <input
                id="msg-titulo"
                name="titulo"
                type="text"
                autoComplete="off"
                maxLength={140}
                className={fieldClass('input', 'titulo')}
                placeholder={isAlarm ? 'Ej. Simulacro de evacuación piso 3' : 'Ej. Ajuste postural frente al monitor'}
                value={form.titulo}
                onChange={(e) => setField('titulo', e.target.value)}
              />
              {errors.titulo ? <span className="field-error">{errors.titulo}</span> : null}
            </div>

            <div className="field">
              <label className="field-label" htmlFor="msg-texto">Mensaje *</label>
              <textarea
                id="msg-texto"
                name="texto_mensaje"
                className={fieldClass('textarea', 'texto_mensaje')}
                placeholder="Texto libre que leerá el trabajador"
                value={form.texto_mensaje}
                onChange={(e) => setField('texto_mensaje', e.target.value)}
              />
              {errors.texto_mensaje ? <span className="field-error">{errors.texto_mensaje}</span> : null}
            </div>

            <div className="field">
              <span className="field-label" id="lbl-align">Alineación del texto</span>
              <div className="chip-group" role="group" aria-labelledby="lbl-align">
                {[
                  { id: 'izquierda', label: 'Izquierda' },
                  { id: 'centro', label: 'Centrado' },
                ].map((opt) => (
                  <button
                    key={opt.id}
                    type="button"
                    className="day-toggle"
                    aria-pressed={form.alineacion_texto === opt.id}
                    onClick={() => setField('alineacion_texto', opt.id)}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            <fieldset className="field-set">
              <legend className="field-label">Imagen</legend>
              <div className="chip-group">
                {[
                  { id: 'ninguna', label: 'Sin imagen' },
                  { id: 'archivo_subido', label: 'Subir archivo' },
                  { id: 'url_externa', label: 'URL externa' },
                ].map((opt) => (
                  <button
                    key={opt.id}
                    type="button"
                    className="day-toggle"
                    aria-pressed={form.imagen_origen === opt.id}
                    onClick={() => changeImageOrigin(opt.id)}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>

              {form.imagen_origen === 'archivo_subido' ? (
                <div className="file-drop">
                  <input
                    ref={fileInputRef}
                    id="msg-file"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="visually-hidden"
                    onChange={handleFileChange}
                  />
                  {localFile ? (
                    <div className="file-chosen">
                      <span className="mono">{localFile.name}</span>
                      <span className="field-hint tabular">{(localFile.size / 1048576).toFixed(2)} MB</span>
                      <button type="button" className="btn btn-secondary btn-sm" onClick={clearLocalFile}>
                        <Trash2 size={13} aria-hidden="true" />
                        <span>Quitar</span>
                      </button>
                    </div>
                  ) : (
                    <label htmlFor="msg-file" className="btn btn-secondary">
                      <ImageUp size={15} strokeWidth={1.85} aria-hidden="true" />
                      <span>Elegir imagen</span>
                    </label>
                  )}
                  <span className="field-hint">JPG, PNG o WEBP de máximo 10 MB.</span>
                </div>
              ) : null}

              {form.imagen_origen === 'url_externa' ? (
                <input
                  name="imagen_url"
                  type="url"
                  autoComplete="off"
                  spellCheck={false}
                  className={fieldClass('input', 'imagen_url')}
                  placeholder="https://…"
                  value={form.imagen_url}
                  onChange={(e) => setField('imagen_url', e.target.value)}
                  aria-label="URL de la imagen"
                />
              ) : null}

              {form.imagen_origen !== 'ninguna' ? (
                <input
                  name="imagen_alt"
                  type="text"
                  autoComplete="off"
                  className="input"
                  maxLength={180}
                  placeholder="Descripción breve de la imagen (accesibilidad)"
                  value={form.imagen_alt}
                  onChange={(e) => setField('imagen_alt', e.target.value)}
                  aria-label="Texto alternativo de la imagen"
                />
              ) : null}
              {errors.imagen_url ? <span className="field-error">{errors.imagen_url}</span> : null}
            </fieldset>

            <fieldset className="field-set">
              <legend className="field-label">Programación</legend>
              <div className="chip-group">
                {[
                  { id: 'inmediato', label: 'Inmediato' },
                  { id: 'una_vez', label: 'Una vez' },
                  { id: 'diario', label: 'Diario' },
                ].map((opt) => (
                  <button
                    key={opt.id}
                    type="button"
                    className="day-toggle"
                    aria-pressed={form.programacion_modo === opt.id}
                    onClick={() => setField('programacion_modo', opt.id)}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>

              {form.programacion_modo === 'una_vez' ? (
                <div className="field" style={{ maxWidth: 280 }}>
                  <label className="field-label" htmlFor="msg-fecha">Fecha y hora *</label>
                  <input
                    id="msg-fecha"
                    name="fecha_hora_unica"
                    type="datetime-local"
                    className={fieldClass('input', 'fecha_hora_unica')}
                    value={form.fecha_hora_unica}
                    onChange={(e) => setField('fecha_hora_unica', e.target.value)}
                  />
                  {errors.fecha_hora_unica ? <span className="field-error">{errors.fecha_hora_unica}</span> : null}
                </div>
              ) : null}

              {form.programacion_modo === 'diario' ? (
                <>
                  <div className="field" style={{ maxWidth: 200 }}>
                    <label className="field-label" htmlFor="msg-hora">Hora *</label>
                    <input
                      id="msg-hora"
                      name="hora_diaria"
                      type="time"
                      className={fieldClass('input', 'hora_diaria')}
                      value={form.hora_diaria}
                      onChange={(e) => setField('hora_diaria', e.target.value)}
                    />
                    {errors.hora_diaria ? <span className="field-error">{errors.hora_diaria}</span> : null}
                  </div>
                  <div className="chip-group" role="group" aria-label="Días de la semana">
                    {DAYS.map((d) => (
                      <button
                        key={d.id}
                        type="button"
                        className="day-toggle"
                        aria-pressed={form.dias_semana.includes(d.id)}
                        onClick={() => toggleDay(d.id)}
                      >
                        {d.short}
                      </button>
                    ))}
                  </div>
                  {errors.dias_semana ? <span className="field-error">{errors.dias_semana}</span> : null}
                </>
              ) : null}
            </fieldset>

            <fieldset className="field-set">
              <legend className="field-label">Destinatarios</legend>
              <div className="chip-group">
                <button
                  type="button"
                  className="day-toggle"
                  aria-pressed={form.alcance_destinatarios === 'todos'}
                  onClick={() => setField('alcance_destinatarios', 'todos')}
                >
                  Todos los equipos ({dispositivos.length})
                </button>
                <button
                  type="button"
                  className="day-toggle"
                  aria-pressed={form.alcance_destinatarios === 'seleccionados'}
                  onClick={() => setField('alcance_destinatarios', 'seleccionados')}
                >
                  Uno o varios equipos
                </button>
              </div>
              {form.alcance_destinatarios === 'seleccionados' ? (
                <div className="device-picker">
                  {dispositivos.map((d) => (
                    <label key={d.id} className="device-option">
                      <input
                        type="checkbox"
                        className="checkbox"
                        checked={form.dispositivo_ids.includes(d.id)}
                        onChange={() => toggleDevice(d.id)}
                      />
                      <span className="mono">{d.nombre_equipo}</span>
                    </label>
                  ))}
                </div>
              ) : null}
              {errors.dispositivo_ids ? <span className="field-error">{errors.dispositivo_ids}</span> : null}
            </fieldset>
          </div>

          <div className="inline-drawer-foot" style={{ justifyContent: 'space-between' }}>
            <span className="field-hint tabular">{recipientsCount} equipo(s) recibirán este mensaje</span>
            <button type="submit" className={isAlarm ? 'btn btn-danger' : 'btn btn-primary'} disabled={sending}>
              <Send size={15} strokeWidth={1.85} aria-hidden="true" />
              <span>
                {sending
                  ? 'Enviando…'
                  : form.programacion_modo === 'inmediato'
                    ? isAlarm
                      ? 'Lanzar alarma'
                      : 'Enviar notificación'
                    : 'Programar envío'}
              </span>
            </button>
          </div>
        </form>

        <aside className="desktop-stage" aria-label="Vista previa en el equipo">
          <div className="stage-caption">
            <span>Vista previa en el equipo</span>
            <span className="field-hint">{isAlarm ? 'Pantalla completa' : 'Esquina inferior derecha'}</span>
          </div>
          {isAlarm ? (
            <PreviewAlarma form={form} imageSrc={imageSrc} />
          ) : (
            <PreviewNotificacion form={form} imageSrc={imageSrc} />
          )}
        </aside>
      </div>

      <section className="section-heading">
        <h2>Historial de envíos</h2>
        <p>Entregas confirmadas por el agente de escritorio en cada heartbeat.</p>
      </section>

      <section className="sheet">
        {loading ? (
          <div className="sheet-padded">
            <div className="skeleton-block" />
            <div className="skeleton-block" />
          </div>
        ) : historial.length === 0 ? (
          <div className="empty-ledger">
            <BellRing size={28} strokeWidth={1.6} aria-hidden="true" />
            <h3>Todavía no se han enviado mensajes</h3>
            <p>Use el formulario de arriba para enviar el primer aviso a los equipos.</p>
          </div>
        ) : (
          <div className="table-scroll">
            <table className="ledger-table">
              <thead>
                <tr>
                  <th>Mensaje</th>
                  <th>Tipo</th>
                  <th>Programación</th>
                  <th>Entrega</th>
                  <th>Creado por</th>
                </tr>
              </thead>
              <tbody>
                {historial.map((m) => {
                  const total = Number(m.total_destinatarios || 0);
                  const ent = Number(m.total_entregados ?? m.entregados ?? 0);
                  const conf = Number(m.total_confirmados ?? m.confirmados ?? 0);
                  return (
                    <tr key={m.id}>
                      <td>
                        <div className="cell-primary">{m.titulo}</div>
                        <div className="cell-sub truncate" style={{ maxWidth: '46ch' }}>{m.texto_mensaje}</div>
                      </td>
                      <td>
                        {m.tipo === 'alarma' ? (
                          <span className="seal seal-crit">Alarma</span>
                        ) : (
                          <span className="seal seal-info">Notificación</span>
                        )}
                      </td>
                      <td className="tabular">{describeSchedule(m)}</td>
                      <td>
                        <div className="tabular">
                          {ent} / {total} entregados
                        </div>
                        {m.tipo === 'alarma' ? (
                          <div className={conf < ent ? 'cell-sub warn-text' : 'cell-sub'}>
                            {conf} confirmadas{conf < ent ? ` · ${ent - conf} pendiente(s)` : ''}
                          </div>
                        ) : ent === 0 ? (
                          <div className="cell-sub">Pendiente de despacho</div>
                        ) : null}
                      </td>
                      <td>
                        <div>{m.creado_por_nombre || '—'}</div>
                        <div className="cell-sub mono">{m.creado_en}</div>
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
