import { z } from 'zod';

/** Las variables vacías de un .env ("FOO=") se tratan como no definidas. */
const optionalString = z.preprocess(
  (v) => (v === '' ? undefined : v),
  z.string().min(1).optional(),
);

/** URL base de la API de Laravel: obligatoria y sin barra final (la ruta `/api/v1` la agrega el cliente). */
const apiUrl = z.preprocess(
  (v) =>
    v === '' || v === undefined ? undefined : typeof v === 'string' ? v.replace(/\/+$/, '') : v,
  // `localhost:8000` (sin esquema) también es una URL válida para `new URL`: se exige http o https.
  z.url({
    protocol: /^https?$/,
    error: (issue) =>
      issue.input === undefined
        ? 'es obligatoria: la URL base de la API de Laravel (p. ej. http://127.0.0.1:8000; ver .env.example)'
        : 'debe ser una URL http(s), p. ej. http://127.0.0.1:8000',
  }),
);

const schema = z
  .object({
    NODE_ENV: z.enum(['development', 'test', 'production']).default('development'),
    APP_URL: z.url().default('http://localhost:3000'),

    // Back-end: la API de Laravel (backend/). Es la dueña de los datos, las reglas, los pagos, el correo y los
    // archivos; sus credenciales (base de datos, Mercado Pago, SMTP, Claude…) viven en backend/.env, no aquí.
    API_URL: apiUrl,

    // Respaldo en desarrollo si `GET /meta` no responde; con la API arriba mandan los valores de la API.
    SUPPORT_EMAIL: z.string().default('ayuda@chefconnectmx.com'),
    // Número oficial de WhatsApp Business (solo dígitos, con código de país).
    WHATSAPP_NUMBER: z.preprocess(
      (v) => (v === '' ? undefined : v),
      z
        .string()
        .regex(/^\d{10,15}$/)
        .optional(),
    ),

    // Analítica y publicidad (opcionales; solo se activan si la persona acepta las cookies).
    GA_MEASUREMENT_ID: optionalString,
    META_PIXEL_ID: optionalString,
    GOOGLE_ADS_ID: optionalString,

    // Versiones vigentes de los textos legales (respaldo de `GET /meta`; se guardan al aceptarlos, RF-21).
    TERMS_VERSION: z.string().default('terms-2026-12'),
    PRIVACY_VERSION: z.string().default('privacy-2026-12'),

    // CMS y SEO. Los dos secretos son los mismos que en backend/.env.
    // Firma HMAC-SHA256 con la que la API avisa a POST /api/revalidate al publicar. Sin él, la ruta rechaza todo.
    REVALIDATE_SECRET: optionalString,
    // Clave de servicio (cabecera X-Internal-Key) con la que este servidor reporta los 404 a la API. Sin ella no se reportan.
    INTERNAL_API_KEY: optionalString,
  })
  .superRefine((env, ctx) => {
    if (env.NODE_ENV !== 'production') return;
    for (const key of ['REVALIDATE_SECRET', 'INTERNAL_API_KEY'] as const) {
      if (env[key] === undefined) {
        ctx.addIssue({
          code: 'custom',
          path: [key],
          message: `${key} es obligatoria en producción`,
        });
      }
    }
    if (!env.APP_URL.startsWith('https://')) {
      ctx.addIssue({
        code: 'custom',
        path: ['APP_URL'],
        message: 'APP_URL debe usar https en producción',
      });
    }
    // El token de sesión viaja en cada llamada a la API: solo se permite sin TLS hacia la propia máquina.
    if (typeof env.API_URL === 'string' && !isSecureOrLoopback(env.API_URL)) {
      ctx.addIssue({
        code: 'custom',
        path: ['API_URL'],
        message: 'API_URL debe usar https en producción (o apuntar a localhost)',
      });
    }
  });

function isSecureOrLoopback(url: string): boolean {
  const { protocol, hostname } = new URL(url);
  return (
    protocol === 'https:' ||
    hostname === 'localhost' ||
    hostname === '127.0.0.1' ||
    hostname === '[::1]'
  );
}

export type Env = z.infer<typeof schema>;

export interface AppConfig {
  readonly env: Env;
  readonly isProduction: boolean;
  /** Base de la API de Laravel (sin `/api/v1` ni barra final). */
  readonly apiUrl: string;
}

export function loadConfig(source: Record<string, string | undefined> = process.env): AppConfig {
  const parsed = schema.safeParse(source);
  if (!parsed.success) {
    const details = parsed.error.issues
      .map((i) => `  - ${i.path.join('.')}: ${i.message}`)
      .join('\n');
    throw new Error(`Configuración de entorno inválida:\n${details}`);
  }
  const env = parsed.data;
  return {
    env,
    isProduction: env.NODE_ENV === 'production',
    apiUrl: env.API_URL,
  };
}
