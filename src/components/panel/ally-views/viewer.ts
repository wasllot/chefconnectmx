import type { AllyScope } from '@/application/read-models/panels';

/**
 * Quién mira las pantallas del panel de un aliado («Hoy», «Calendario», «Ganancias» y «Reseñas»):
 *
 * - `ally`: el propio aliado en `/ally/*`, con todas sus acciones;
 * - `admin`: el administrador en `/admin/allies/<allyId>/*`, en **solo lectura** (sin aceptar, rechazar, check-in ni enlaces
 *   a las pantallas de edición del aliado). La API decide el permiso con `?allyId=`; la página también lo verifica.
 */
export type AllyPanelViewer =
  { readonly kind: 'ally' } | { readonly kind: 'admin'; readonly allyId: string };

export const ALLY_SECTIONS = ['today', 'calendar', 'earnings', 'reviews'] as const;
export type AllyPanelSection = (typeof ALLY_SECTIONS)[number];

export const SELF: AllyPanelViewer = { kind: 'ally' };

/** Identificador de aliado aceptable en la URL de la vista del administrador (la API vuelve a validarlo). */
const ALLY_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const isAllyId = (value: string): boolean => ALLY_ID.test(value);

export const adminViewer = (allyId: string): AllyPanelViewer => ({
  kind: 'admin',
  allyId: allyId.toLowerCase(),
});

export const isReadOnly = (viewer: AllyPanelViewer): boolean => viewer.kind === 'admin';

/** Alcance de las lecturas de la API: el administrador pide el panel de ese aliado; el aliado, el suyo. */
export const scopeOf = (viewer: AllyPanelViewer): AllyScope | undefined =>
  viewer.kind === 'admin' ? { allyId: viewer.allyId } : undefined;

/** Ruta de una pantalla del panel para quien mira. */
export const sectionHref = (viewer: AllyPanelViewer, section: AllyPanelSection): string =>
  viewer.kind === 'admin' ? `/admin/allies/${viewer.allyId}/${section}` : `/ally/${section}`;

/** Prefijo del detalle de una reserva para quien mira. */
export const bookingsPath = (viewer: AllyPanelViewer): '/bookings' | '/admin/bookings' =>
  viewer.kind === 'admin' ? '/admin/bookings' : '/bookings';

export const bookingHref = (viewer: AllyPanelViewer, folio: string): string =>
  `${bookingsPath(viewer)}/${folio}`;
