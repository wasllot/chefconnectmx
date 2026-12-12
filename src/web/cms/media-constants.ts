/** Tipos que acepta la API de medios (por firma real del archivo): JPEG, PNG, WebP, AVIF y PDF. Nunca SVG. */
export const MEDIA_ACCEPT = [
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/avif',
  'application/pdf',
] as const;

/** Tamaño máximo por archivo (`CMS_MAX_UPLOAD_MB` de la API). */
export const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

/** Archivos por subida (la API acepta de 1 a 20). */
export const MAX_UPLOAD_FILES = 20;
