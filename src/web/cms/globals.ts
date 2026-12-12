import { z } from 'zod';
import type { CmsGlobalKey } from '@/application/read-models/cms';
import { isSafeHref } from './paths';

/**
 * Forma de los globales del sitio (encabezado, pie, aviso y contacto). La API solo exige un objeto con URLs y textos seguros
 * (API-CMS §3): **este zod manda**. Lo usan el formulario del panel (react-hook-form) y la lectura pública, que ignora un
 * global que no lo cumpla (respaldo al contenido en código).
 */

const href = z
  .string()
  .trim()
  .max(2000)
  .refine((value) => value !== '' && isSafeHref(value), { message: 'unsafe_url' });
const label = z.string().trim().min(1).max(80);
const optionalHref = z
  .string()
  .trim()
  .max(2000)
  .refine((value) => isSafeHref(value), { message: 'unsafe_url' });

export const linkItemSchema = z.object({ label, href });

export const headerGlobalSchema = z.object({
  logo: z.object({ mediaId: z.string().max(64).nullable(), alt: z.string().max(200) }),
  menu: z.array(linkItemSchema.extend({ children: z.array(linkItemSchema).max(8) })).max(10),
  /** Acceso destacado a la derecha (vacío = el de código). */
  cta: z.object({ label: z.string().trim().max(80), href: optionalHref }),
});

export const footerGlobalSchema = z.object({
  /** Dos columnas de enlaces: la estructura del pie es del diseño (F1); su contenido, del CMS. */
  columns: z.array(z.object({ title: label, links: z.array(linkItemSchema).max(10) })).max(2),
  legal: z.array(linkItemSchema).max(6),
  social: z.array(linkItemSchema).max(8),
  note: z.string().trim().max(300),
});

const isoOrNull = z.iso.datetime({ offset: true }).nullable();

export const announcementGlobalSchema = z.object({
  enabled: z.boolean(),
  text: z.string().trim().max(160),
  linkLabel: z.string().trim().max(60),
  href: optionalHref,
  startsAt: isoOrNull,
  endsAt: isoOrNull,
});

export const contactGlobalSchema = z.object({
  email: z.union([z.literal(''), z.email().max(254)]),
  /** Solo dígitos con código de país (wa.me). */
  whatsapp: z.union([z.literal(''), z.string().regex(/^\d{10,15}$/)]),
  phone: z.string().trim().max(40),
  hours: z.string().trim().max(120),
  address: z.string().trim().max(200),
});

export const GLOBAL_SCHEMAS = {
  header: headerGlobalSchema,
  footer: footerGlobalSchema,
  announcement: announcementGlobalSchema,
  contact: contactGlobalSchema,
} as const satisfies Record<CmsGlobalKey, z.ZodType>;

export type HeaderGlobal = z.infer<typeof headerGlobalSchema>;
export type FooterGlobal = z.infer<typeof footerGlobalSchema>;
export type AnnouncementGlobal = z.infer<typeof announcementGlobalSchema>;
export type ContactGlobal = z.infer<typeof contactGlobalSchema>;

export interface SiteGlobals {
  readonly header: HeaderGlobal | null;
  readonly footer: FooterGlobal | null;
  readonly announcement: AnnouncementGlobal | null;
  readonly contact: ContactGlobal | null;
}

export const NO_GLOBALS: SiteGlobals = {
  header: null,
  footer: null,
  announcement: null,
  contact: null,
};

/** Un global publicado que cumple el esquema, o `null` (se usa el contenido en código). */
export function parseGlobal<K extends CmsGlobalKey>(
  key: K,
  value: unknown,
): z.infer<(typeof GLOBAL_SCHEMAS)[K]> | null {
  if (value === null || value === undefined) return null;
  const parsed = GLOBAL_SCHEMAS[key].safeParse(value);
  return parsed.success ? (parsed.data as z.infer<(typeof GLOBAL_SCHEMAS)[K]>) : null;
}

/** ¿El aviso se muestra ahora? Encendido, con texto y dentro de su vigencia (si la tiene). */
export function announcementVisible(announcement: AnnouncementGlobal, now: Date): boolean {
  if (!announcement.enabled || announcement.text.trim() === '') return false;
  if (announcement.startsAt && new Date(announcement.startsAt) > now) return false;
  if (announcement.endsAt && new Date(announcement.endsAt) <= now) return false;
  return true;
}
