import { Link } from 'react-router-dom';
import LogIn from 'lucide-react/icons/log-in';
import Mail from 'lucide-react/icons/mail';
import ShieldCheck from 'lucide-react/icons/shield-check';
import Activity from 'lucide-react/icons/activity';
import HeartHandshake from 'lucide-react/icons/heart-handshake';
import ClipboardCheck from 'lucide-react/icons/clipboard-check';
import Scale from 'lucide-react/icons/scale';
import FileCheck2 from 'lucide-react/icons/file-check-2';
import BookOpenCheck from 'lucide-react/icons/book-open-check';
import Landmark from 'lucide-react/icons/landmark';
import Info from 'lucide-react/icons/info';
import BarChart3 from 'lucide-react/icons/bar-chart-3';
import CheckCircle2 from 'lucide-react/icons/check-circle-2';
import ArrowDown from 'lucide-react/icons/arrow-down';
import BrandLogo from '../components/BrandLogo.jsx';
import LandingImage from '../components/LandingImage.jsx';
import { LANDING_IMAGES } from '../config/landingImages.js';
import '../styles/landing.css';

const PILARES = [
  {
    id: 'prevencion',
    icon: Activity,
    title: 'Prevención de riesgos laborales y bienestar físico',
    description:
      'Las pausas activas programadas ayudan a reducir la fatiga visual, la tensión osteomuscular y el sedentarismo en puestos de trabajo con uso intensivo de computador.',
    image: LANDING_IMAGES.pilarPrevencion,
    reverse: false,
  },
  {
    id: 'cultura',
    icon: HeartHandshake,
    title: 'Cultura de cuidado, no de imposición',
    description:
      'Las pausas forman parte de la jornada laboral y su promoción respeta las condiciones de salud y creencias individuales, mediante alternativas y excepciones configurables por el administrador SST.',
    image: LANDING_IMAGES.pilarCultura,
    reverse: true,
  },
  {
    id: 'trazabilidad',
    icon: ClipboardCheck,
    title: 'Trazabilidad y soporte para auditorías',
    description:
      'Sustituye planillas manuales dispersas por registros organizados de ejecución, programación y novedades que respaldan la gestión documental del área de SST.',
    image: LANDING_IMAGES.pilarTrazabilidad,
    reverse: false,
  },
];

const NORMAS = [
  {
    icon: Scale,
    title: 'Ley 1562 de 2012',
    description:
      'Consolida la transición del programa de salud ocupacional hacia el Sistema de Gestión de Seguridad y Salud en el Trabajo (SG-SST).',
  },
  {
    icon: FileCheck2,
    title: 'Decreto 1072 de 2015 (Cap. 6, arts. 2.2.4.6.20–22)',
    description:
      'Establece las obligaciones del empleador y los lineamientos para evaluar el SG-SST mediante indicadores de estructura, proceso y resultado.',
  },
  {
    icon: BookOpenCheck,
    title: 'Resolución 0312 de 2019',
    description:
      'Define los Estándares Mínimos del SG-SST aplicables a las organizaciones según su tamaño y nivel de riesgo.',
  },
  {
    icon: Landmark,
    title: 'Ley 1355 de 2009 (Art. 5)',
    description:
      'Fundamenta la promoción de pausas activas en los entornos laborales con el apoyo de las Administradoras de Riesgos Laborales (ARL).',
  },
];

export default function LandingPage() {
  const currentYear = new Date().getFullYear();

  return (
    <div className="lp-page">
      <a href="#contenido-principal" className="skip-link">
        Saltar al contenido principal
      </a>

      <header className="lp-nav">
        <div className="lp-container lp-nav-inner">
          <a href="#inicio" className="lp-brand" aria-label="Inicio SST Pausas">
            <BrandLogo />
          </a>

          <nav className="lp-nav-links" aria-label="Secciones principales">
            <a href="#importancia-sst" className="lp-nav-link">
              Importancia SST
            </a>
            <a href="#marco-normativo" className="lp-nav-link">
              Marco normativo
            </a>
            <a href="#indicadores" className="lp-nav-link">
              Indicadores
            </a>
          </nav>

          <Link to="/login" className="lp-btn lp-btn--primary">
            <LogIn size={17} strokeWidth={1.75} aria-hidden="true" />
            <span>Iniciar sesión</span>
          </Link>
        </div>
      </header>

      <main id="contenido-principal">
        <section id="inicio" className="lp-hero">
          <div className="lp-container lp-hero-grid">
            <div>
              <div className="lp-badge">
                <ShieldCheck size={16} strokeWidth={1.75} aria-hidden="true" />
                <span>Gestión y promoción del SG-SST</span>
              </div>

              <h1 className="lp-hero-title">
                Promueve pausas activas y respalda tu SG-SST con evidencia verificable.
              </h1>

              <p className="lp-hero-sub">
                Fomenta hábitos saludables durante la jornada laboral, gestiona recordatorios y
                excepciones por equipo y consolida la trazabilidad necesaria para tus informes y
                auditorías internas.
              </p>

              <div className="lp-hero-actions">
                <a
                  href="mailto:bmarulandah@gmail.com?subject=Consulta%20SST%20Pausas"
                  className="lp-btn lp-btn--primary lp-btn--lg"
                >
                  <Mail size={18} strokeWidth={1.75} aria-hidden="true" />
                  <span>Escríbenos</span>
                </a>
                <a href="#marco-normativo" className="lp-btn lp-btn--secondary lp-btn--lg">
                  <span>Conocer el marco SST</span>
                  <ArrowDown size={17} strokeWidth={1.75} aria-hidden="true" />
                </a>
              </div>
            </div>

            <div className="lp-hero-media-wrap">
              <LandingImage
                src={LANDING_IMAGES.hero.src}
                alt={LANDING_IMAGES.hero.alt}
                aspectRatio={LANDING_IMAGES.hero.aspectRatio}
                priority
              />

              <div className="lp-float-card">
                <span className="lp-float-icon" aria-hidden="true">
                  <BarChart3 size={19} strokeWidth={1.75} />
                </span>
                <div>
                  <div className="lp-float-label">Seguimiento mensual de actividades</div>
                  <div className="lp-float-value">Cumplimiento trazable 92 %</div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <section id="importancia-sst" className="lp-section lp-section--sheet">
          <div className="lp-container">
            <div className="lp-section-head">
              <h2 className="lp-section-title">¿Por qué importa el SST y las pausas activas?</h2>
              <p className="lp-section-desc">
                Integrar pausas activas en la rutina operativa protege la salud osteomuscular y
                visual del equipo, a la vez que ordena el respaldo documental para el área de SST.
              </p>
            </div>

            <div className="lp-pillars">
              {PILARES.map((pilar) => {
                const Icon = pilar.icon;
                return (
                  <article
                    key={pilar.id}
                    className={`lp-pillar ${pilar.reverse ? 'lp-pillar--reverse' : ''}`}
                  >
                    <div className="lp-pillar-media">
                      <LandingImage
                        src={pilar.image.src}
                        alt={pilar.image.alt}
                        aspectRatio={pilar.image.aspectRatio}
                      />
                    </div>
                    <div className="lp-pillar-body">
                      <div className="lp-icon-box" aria-hidden="true">
                        <Icon size={20} strokeWidth={1.75} />
                      </div>
                      <h3 className="lp-pillar-title">{pilar.title}</h3>
                      <p className="lp-pillar-text">{pilar.description}</p>
                    </div>
                  </article>
                );
              })}
            </div>
          </div>
        </section>

        <section id="marco-normativo" className="lp-section lp-section--ground">
          <div className="lp-container">
            <div className="lp-section-head">
              <h2 className="lp-section-title">Respaldo normativo en Colombia</h2>
              <p className="lp-section-desc">
                Referencias vigentes que enmarcan la gestión del SG-SST, la evaluación por
                indicadores y la promoción de pausas activas en entornos laborales.
              </p>
            </div>

            <div className="lp-norm-grid">
              {NORMAS.map((norma) => {
                const Icon = norma.icon;
                return (
                  <article key={norma.title} className="lp-norm-card">
                    <div className="lp-norm-card-head">
                      <span className="lp-icon-box" aria-hidden="true">
                        <Icon size={20} strokeWidth={1.75} />
                      </span>
                      <h3 className="lp-norm-title">{norma.title}</h3>
                    </div>
                    <p className="lp-norm-text">{norma.description}</p>
                  </article>
                );
              })}
            </div>

            <aside className="lp-callout" aria-label="Nota sobre enfoque respetuoso">
              <Info size={20} strokeWidth={1.75} className="lp-callout-icon" aria-hidden="true" />
              <div>
                <div className="lp-callout-title">
                  Enfoque respetuoso de derechos (Sentencia T-073 de 2025)
                </div>
                <p className="lp-callout-text">
                  La normativa promueve las pausas activas respetando los derechos y creencias del
                  trabajador. Por ello, una gestión adecuada contempla alternativas y excepciones
                  administrables por el responsable de SST sin afectar la trazabilidad del sistema.
                </p>
              </div>
            </aside>
          </div>
        </section>

        <section id="indicadores" className="lp-section lp-section--sheet">
          <div className="lp-container lp-indicator-grid">
            <div>
              <h2 className="lp-section-title">Del bienestar al indicador de gestión</h2>
              <p className="lp-section-desc">
                Cada pausa ejecutada o justificada aporta datos estructurados para los informes de
                ejecución del SG-SST, evitando consolidaciones manuales de última hora.
              </p>

              <ul className="lp-indicator-points">
                <li>
                  <CheckCircle2 size={18} strokeWidth={1.75} aria-hidden="true" />
                  <span>
                    Registro por franja horaria y equipo para medir cobertura real de las jornadas.
                  </span>
                </li>
                <li>
                  <CheckCircle2 size={18} strokeWidth={1.75} aria-hidden="true" />
                  <span>
                    Diferenciación clara entre actividades completadas, pospuestas y excepciones
                    autorizadas.
                  </span>
                </li>
                <li>
                  <CheckCircle2 size={18} strokeWidth={1.75} aria-hidden="true" />
                  <span>
                    Base consistente para indicadores de proceso del plan de trabajo anual.
                  </span>
                </li>
              </ul>
            </div>

            <div className="lp-formula-card">
              <div className="lp-formula-label">
                <BarChart3 size={16} strokeWidth={1.75} aria-hidden="true" />
                <span>Fórmula estándar de cumplimiento</span>
              </div>

              <div className="lp-formula-box">
                Cumplimiento (%) = (Actividades realizadas × 100) / Actividades programadas
              </div>

              <div className="lp-formula-example">
                <div>
                  <div className="lp-metric-label">Realizadas</div>
                  <div className="lp-metric-val">184</div>
                </div>
                <div>
                  <div className="lp-metric-label">Programadas</div>
                  <div className="lp-metric-val">200</div>
                </div>
                <div>
                  <div className="lp-metric-label">Cumplimiento</div>
                  <div className="lp-metric-val lp-metric-val--ok">92,0 %</div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <section className="lp-section lp-section--ground">
          <div className="lp-container">
            <div className="lp-cta-box">
              <div>
                <h2 className="lp-cta-title">Administra las pausas activas de tu organización</h2>
                <p className="lp-cta-sub">
                  Ingresa al panel operativo para configurar horarios, mensajes preventivos,
                  excepciones y consultar tus indicadores de cumplimiento.
                </p>
              </div>
              <a
                href="mailto:bmarulandah@gmail.com?subject=Consulta%20SST%20Pausas"
                className="lp-btn lp-cta-btn lp-btn--lg"
              >
                <Mail size={18} strokeWidth={1.75} aria-hidden="true" />
                <span>Escríbenos</span>
              </a>
            </div>
          </div>
        </section>
      </main>

      <footer className="lp-footer">
        <div className="lp-container lp-footer-inner">
          <BrandLogo />
          <p className="lp-footer-note">
            © {currentYear} SST Pausas. Las referencias normativas incluidas tienen carácter
            informativo; consulta siempre los textos oficiales vigentes en Función Pública y
            SUIN-Juriscol.
          </p>
        </div>
      </footer>
    </div>
  );
}
