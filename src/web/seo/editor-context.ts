import 'server-only';
import type { SessionUser } from '@/application/ports/identity';
import type { SeoGateway } from '@/application/ports/seo';
import type { ResolvedSeo } from '@/application/read-models/seo';
import type {
  PublicSeoSettings,
  SeoEntityType,
  SeoMeta,
  SeoTemplate,
} from '@/application/read-models/seo-admin';
import { VARIABLES_BY_ENTITY, renderTemplate, type TemplateVars } from '@/domain/seo/templates';
import type { Locale } from '@/domain/shared/types';
import { SITE_NAME, mediaUrl, siteUrl } from '@/web/site';
import type { SeoEditorContext, SharePreviewImage } from './form';

/** Plantillas de fábrica de las páginas (las mismas que siembra la API), para previsualizar sin leer las plantillas. */
export const PAGE_TEMPLATE_DEFAULTS = {
  title: '%%title%% %%sep%% %%sitename%%',
  description: '%%excerpt%%',
  schemaType: 'WebPage',
} as const;

/** Tipo de schema de fábrica por entidad (si no se pueden leer las plantillas). */
const DEFAULT_SCHEMA: Readonly<Record<SeoEntityType, string>> = {
  page: 'WebPage',
  ally: 'Service',
  zone: 'CollectionPage',
  occasion: 'CollectionPage',
  listing: 'CollectionPage',
};

const absolute = (url: string | null): string | null =>
  !url
    ? null
    : /^https?:\/\//i.test(url)
      ? url
      : `${siteUrl()}${url.startsWith('/') ? '' : '/'}${url}`;

/** Ajustes públicos o, si la API no responde, los de la marca. */
export async function settingsOrDefaults(seo: SeoGateway): Promise<PublicSeoSettings | null> {
  try {
    return await seo.publicSettings();
  } catch {
    return null;
  }
}

/** Plantilla del tipo e idioma, solo si quien edita es `admin` (la API no se las da a un editor). */
export async function templateFor(
  seo: SeoGateway,
  user: SessionUser,
  entityType: SeoEntityType,
  locale: Locale,
): Promise<SeoTemplate | null> {
  if (user.role !== 'admin') return null;
  try {
    const result = await seo.templates();
    return result.ok
      ? (result.value.find((t) => t.entityType === entityType && t.locale === locale) ?? null)
      : null;
  } catch {
    return null;
  }
}

async function shareImage(
  seo: SeoGateway,
  mediaId: string | null,
): Promise<SharePreviewImage | null> {
  if (!mediaId) return null;
  try {
    const info = await seo.mediaInfo(mediaId);
    const url = info ? absolute(mediaUrl(info.path)) : null;
    return info && url
      ? { mediaId, url, width: info.width, height: info.height, sizeBytes: info.sizeBytes }
      : null;
  } catch {
    return null;
  }
}

/**
 * Contexto del editor SEO de una página o entidad: ajustes del sitio, variables, plantillas (si se pueden leer), textos
 * de respaldo e imágenes. Lo arma el servidor una vez; después el navegador previsualiza sin volver a preguntar.
 */
export async function buildEditorContext(input: {
  readonly seo: SeoGateway;
  readonly user: SessionUser;
  readonly entityType: SeoEntityType;
  readonly entityId: string;
  readonly locale: Locale;
  readonly meta: SeoMeta;
  /** Ruta pública con idioma (`/es/zones/sayulita`). */
  readonly publicPath: string;
  readonly vars: TemplateVars;
  /** SEO resuelto hoy por la API (entidades): da el respaldo exacto cuando no hay título propio. */
  readonly resolved?: ResolvedSeo | null;
}): Promise<SeoEditorContext> {
  const { seo, user, entityType, locale, meta } = input;
  const [settings, template] = await Promise.all([
    settingsOrDefaults(seo),
    templateFor(seo, user, entityType, locale),
  ]);
  const siteName = settings?.siteName || SITE_NAME;
  const separator = settings?.separator || '·';
  const vars: TemplateVars = {
    ...input.vars,
    sitename: siteName,
    currentyear: String(new Date().getFullYear()),
  };
  const isPage = entityType === 'page';
  const titleTemplate = template?.titleTpl ?? (isPage ? PAGE_TEMPLATE_DEFAULTS.title : null);
  const descriptionTemplate =
    template?.descriptionTpl ?? (isPage ? PAGE_TEMPLATE_DEFAULTS.description : null);
  const render = (tpl: string) => renderTemplate(tpl, vars, separator);

  const fallbackTitle = titleTemplate
    ? render(titleTemplate)
    : input.resolved && meta.seoTitle === null
      ? input.resolved.title
      : render(PAGE_TEMPLATE_DEFAULTS.title);
  const fallbackDescription = descriptionTemplate
    ? render(descriptionTemplate)
    : input.resolved && meta.metaDescription === null
      ? input.resolved.description
      : '';

  const defaultImage: SharePreviewImage = settings?.defaultOgImage
    ? {
        mediaId: settings.defaultOgImage.id,
        url:
          absolute(
            mediaUrl(
              settings.defaultOgImage.variants
                .filter((v) => v.width >= 1200)
                .sort((a, b) => a.width - b.width)[0]?.path ?? settings.defaultOgImage.path,
            ),
          ) ?? `${siteUrl()}/brand/og.png`,
        width: settings.defaultOgImage.width,
        height: settings.defaultOgImage.height,
        sizeBytes: null,
      }
    : {
        mediaId: null,
        url: `${siteUrl()}/brand/og.png`,
        width: 1200,
        height: 630,
        sizeBytes: null,
      };

  return {
    entityType,
    entityId: input.entityId,
    locale,
    siteName,
    separator,
    publicUrl: `${siteUrl()}${input.publicPath}`,
    vars,
    variables: VARIABLES_BY_ENTITY[entityType],
    titleTemplate,
    descriptionTemplate,
    fallbackTitle,
    fallbackDescription,
    defaultSchemaType: template?.schemaType ?? DEFAULT_SCHEMA[entityType],
    defaultImage,
    ogImage: await shareImage(seo, meta.ogImageMediaId),
    duplicateTitles: null,
  };
}
