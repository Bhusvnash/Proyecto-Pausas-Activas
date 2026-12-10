import { useState } from 'react';
import ImageIcon from 'lucide-react/icons/image';

export default function LandingImage({ src, alt, aspectRatio = '4 / 3', priority = false, className = '' }) {
  const [hasError, setHasError] = useState(!src);

  return (
    <figure className={`lp-media ${className}`} style={{ aspectRatio }}>
      {hasError ? (
        <div className="lp-media-fallback" role="img" aria-label={alt}>
          <span className="lp-media-fallback-icon" aria-hidden="true">
            <ImageIcon size={24} strokeWidth={1.75} />
          </span>
          <span className="lp-media-fallback-text">{alt}</span>
        </div>
      ) : (
        <img
          src={src}
          alt={alt}
          className="lp-media-img"
          loading={priority ? 'eager' : 'lazy'}
          decoding="async"
          onError={() => setHasError(true)}
        />
      )}
    </figure>
  );
}
