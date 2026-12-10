export const APP_NAME = 'SST Pausas';

/**
 * Configuración centralizada de imágenes para la Landing Page.
 *
 * Para usar archivos locales:
 * 1. Descarga cada imagen usando los términos de búsqueda indicados abajo.
 * 2. Guárdalas en `web/views/public/images/` (ej. `hero-oficina.jpg`).
 * 3. Reemplaza el valor de `src` por `/images/<nombre-archivo>.jpg`.
 */
export const LANDING_IMAGES = {
  hero: {
    // Búsqueda Unsplash/Pexels: "modern office team working ergonomics laptop bright"
    // Reemplazo local sugerido: '/images/hero-oficina.jpg'
    src: 'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=1200&q=80',
    alt: 'Equipo de trabajo en oficina moderna con iluminación natural y escritorios ergonómicos',
    aspectRatio: '4 / 3',
  },
  pilarPrevencion: {
    // Búsqueda Unsplash/Pexels: "office worker stretching desk ergonomics posture"
    // Reemplazo local sugerido: '/images/pilar-prevencion.jpg'
    src: 'https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?auto=format&fit=crop&w=1000&q=80',
    alt: 'Colaboradora en puesto de trabajo con computador manteniendo postura saludable',
    aspectRatio: '4 / 3',
  },
  pilarCultura: {
    // Búsqueda Unsplash/Pexels: "colleagues wellness break office conversation team"
    // Reemplazo local sugerido: '/images/pilar-cultura.jpg'
    src: 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?auto=format&fit=crop&w=1000&q=80',
    alt: 'Equipo laboral compartiendo una pausa activa en un ambiente respetuoso y colaborativo',
    aspectRatio: '4 / 3',
  },
  pilarTrazabilidad: {
    // Búsqueda Unsplash/Pexels: "health safety manager reviewing analytics report tablet"
    // Reemplazo local sugerido: '/images/pilar-trazabilidad.jpg'
    src: 'https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=1000&q=80',
    alt: 'Panel de seguimiento con indicadores y registros de cumplimiento para auditoría SST',
    aspectRatio: '4 / 3',
  },
};
