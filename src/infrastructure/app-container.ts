import type { BookingOperations } from '@/application/ports/booking-operations';
import type { CmsGateway } from '@/application/ports/cms';
import type { DevTools } from '@/application/ports/dev-tools';
import type { DownloadProxy } from '@/application/ports/downloads';
import type { IdentityProvider } from '@/application/ports/identity';
import type { MoneyRisk } from '@/application/ports/money-risk';
import type { SeoGateway } from '@/application/ports/seo';
import type { Clock, Logger } from '@/application/ports/system';
import type { AdminReader } from '@/application/read-models/admin';
import type { BookingQueries } from '@/application/read-models/booking-view';
import type { CatalogReader } from '@/application/read-models/catalog';
import type { Panels } from '@/application/read-models/panels';
import type { StudioReader } from '@/application/read-models/studio';
import type { WebUseCases } from '@/application/use-cases';
import type { AppConfig } from '@/config/env';
import type { BusinessRules } from '@/domain/rules/business-rules';
import type { CookieJar } from './auth/cookie-jar';

export type { DevTools } from '@/application/ports/dev-tools';

/**
 * Lo que la capa web consume. Lo implementa el contenedor HTTP: cada pieza habla con la API de Laravel (`API_URL`),
 * que es la dueña de los datos, las reglas de negocio, los pagos, el correo y los archivos.
 */
export interface AppContainer {
  readonly config: AppConfig;
  /** Reglas de negocio vigentes (`GET /meta`): solo para mostrarlas; las aplica la API. */
  readonly rules: BusinessRules;
  /** Casos de uso que invoca la web. El webhook de pago y las tareas programadas los ejecuta Laravel. */
  readonly useCases: WebUseCases;
  readonly catalog: CatalogReader;
  readonly queries: BookingQueries;
  readonly admin: AdminReader;
  /** Lectura del panel del aliado (perfil, platillos, paquetes, disponibilidad y su lista de verificación). */
  readonly studio: StudioReader;
  /** Paneles de administración y del aliado (KPIs, cola de trabajo, tablas paginadas, calendario, ganancias…). */
  readonly panels: Panels;
  /** Operación de reservas (F5): disponibilidad pública, check-in, bandeja del aliado y plantillas de mensaje. */
  readonly operations: BookingOperations;
  /** CMS: páginas del builder, globales y medios (docs/API-CMS.md). */
  readonly cms: CmsGateway;
  /** Módulo SEO: metadatos, plantillas, ajustes, redirecciones y 404. */
  readonly seo: SeoGateway;
  /** Dinero y riesgo (F5): reclamaciones con evidencia, contracargos, antifraude de CLABE y bandeja de correos. */
  readonly moneyRisk: MoneyRisk;
  readonly clock: Clock;
  readonly logger: Logger;
  /** Base de las URL de las fotos públicas (`GET /meta`). */
  readonly mediaBaseUrl: string;
  /** Reenvío autenticado de descargas (documentos privados, CSV): el navegador nunca habla con la API. */
  readonly downloads: DownloadProxy;
  /** Comprueba que la API responde (`GET /health`); lanza si no. Para el monitoreo. */
  checkDatabase(): Promise<void>;
  /** Identidad ligada a las cookies de la petición actual. */
  identityFor(cookies: CookieJar): IdentityProvider;
  /** Solo fuera de producción: pasarela de pagos simulada y bandeja de correos de la API. */
  readonly dev: DevTools | null;
}
