import { ACCOUNTS, DEMO_PASSWORD, E2E } from '../support/env';

/**
 * Contenido que las E2E necesitan y que los seeders no traen: la página del CMS `/es/quienes-somos` (la misma
 * estructura que la de desarrollo, con fotos de la marca en vez de medios subidos). Se crea por la API, como lo haría la
 * cuenta de edición desde el editor: crear → guardar borrador → publicar.
 */
export const CMS_PAGE = { locale: 'es', path: '/quienes-somos', title: 'Nosotros' } as const;

const content = {
  schema: 1,
  puck: {
    root: { props: { title: CMS_PAGE.title } },
    content: [
      {
        type: 'EditorialHero',
        props: {
          id: 'EditorialHero-e2e',
          label: 'Quiénes somos',
          title: 'Cocina privada con alma de Bahía de Banderas',
          intro:
            'Somos un equipo local que conecta a chefs, mixólogos y sommeliers verificados con mesas que merecen una noche inolvidable.',
          background: 'night',
          imageLayout: 'arch',
          image: {
            mediaId: null,
            photo: 'archSunset',
            alt: 'Arco de piedra frente al mar al atardecer',
          },
        },
      },
      {
        type: 'TextImage',
        props: {
          id: 'TextImage-e2e',
          label: 'Nuestra historia',
          title: 'Nacimos en la cocina, no en una oficina',
          body: '<p>Empezamos organizando cenas para amigos en Sayulita. Hoy cuidamos cada detalle para que solo te preocupes por disfrutar.</p>',
          bullets: [],
          imageSide: 'right',
          ratio: '4/5',
          arch: false,
          offset: true,
          background: 'cream',
          spacing: 'm',
          animation: 'slide',
          image: { mediaId: null, photo: 'longTable', alt: 'Mesa larga con flores y velas' },
        },
      },
      {
        type: 'Faq',
        props: {
          id: 'Faq-e2e',
          title: 'Lo que nos preguntan',
          items: [
            {
              question: '¿Atienden fuera de Bahía de Banderas?',
              answer:
                '<p>Por ahora no: nuestros aliados trabajan en Bahía de Banderas y Puerto Vallarta.</p>',
            },
          ],
          layout: 'split',
          schema: false,
          background: 'cream',
          spacing: 'm',
          animation: 'slide',
        },
      },
      {
        type: 'Cta',
        props: {
          id: 'Cta-e2e',
          title: 'Tu próxima cena empieza aquí',
          imageMode: 'none',
          background: 'charcoal',
          spacing: 'm',
          animation: 'slide',
          primary: { label: 'Ver aliados', href: '/allies' },
        },
      },
    ],
    zones: {},
  },
  editor: { puck: '0.24.2' },
};

interface Envelope<T> {
  readonly data?: T;
  readonly error?: { readonly code: string; readonly message: string };
}

/** Llamada a la API de E2E; lanza con el código de error si no responde 2xx. */
export async function api<T>(
  method: string,
  route: string,
  options: { token?: string; json?: unknown } = {},
): Promise<T> {
  const response = await fetch(`${E2E.apiUrl}/api/v1${route}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(options.json === undefined ? {} : { 'Content-Type': 'application/json' }),
      ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
    },
    ...(options.json === undefined ? {} : { body: JSON.stringify(options.json) }),
  });
  const body = (await response.json().catch(() => ({}))) as Envelope<T>;
  if (!response.ok) {
    throw new Error(
      `${method} ${route} → ${response.status} ${body.error?.code ?? ''} ${body.error?.message ?? ''}`,
    );
  }
  return body.data as T;
}

/** Token de Sanctum de una cuenta de demostración. */
export async function apiToken(email: string): Promise<string> {
  const session = await api<{ token: string }>('POST', '/auth/login', {
    json: { email, password: DEMO_PASSWORD },
  });
  return session.token;
}

export async function seedContent(): Promise<void> {
  const existing = await fetch(
    `${E2E.apiUrl}/api/v1/cms/pages/resolve?locale=${CMS_PAGE.locale}&path=${CMS_PAGE.path}`,
    { headers: { Accept: 'application/json' } },
  );
  if (existing.ok) return;

  const token = await apiToken(ACCOUNTS.editor);
  const { pageId } = await api<{ pageId: string }>('POST', '/admin/cms/pages', {
    token,
    json: { locale: CMS_PAGE.locale, path: CMS_PAGE.path, title: CMS_PAGE.title },
  });
  const detail = await api<{ page: { latestVersionNo: number } }>(
    'GET',
    `/admin/cms/pages/${pageId}`,
    { token },
  );
  await api('PUT', `/admin/cms/pages/${pageId}/draft`, {
    token,
    json: { content, baseVersionNo: detail.page.latestVersionNo, autosave: false },
  });
  await api('POST', `/admin/cms/pages/${pageId}/publish`, { token, json: {} });
}
