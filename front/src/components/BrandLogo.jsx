import ShieldCheck from 'lucide-react/icons/shield-check';
import { APP_NAME } from '../config/landingImages.js';

export default function BrandLogo({ variant = 'light' }) {
  return (
    <span className={`lp-brand lp-brand--${variant}`}>
      <span className="lp-brand-mark" aria-hidden="true">
        <ShieldCheck size={19} strokeWidth={1.75} />
      </span>
      <span className="lp-brand-text">{APP_NAME}</span>
    </span>
  );
}
