import CheckCircle2 from 'lucide-react/dist/esm/icons/check-circle-2.js';
import AlertTriangle from 'lucide-react/dist/esm/icons/alert-triangle.js';

/** Aviso de resultado de una acción (éxito, precaución o error). */
export default function FeedbackNotice({ feedback }) {
  if (!feedback) return null;
  const Icon = feedback.type === 'ok' ? CheckCircle2 : AlertTriangle;
  return (
    <div
      className={`notice notice-${feedback.type}`}
      role={feedback.type === 'crit' ? 'alert' : 'status'}
    >
      <Icon size={17} strokeWidth={1.85} style={{ flexShrink: 0, marginTop: 1 }} />
      <span>{feedback.text}</span>
    </div>
  );
}
