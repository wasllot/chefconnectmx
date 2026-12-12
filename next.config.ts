import type { NextConfig } from 'next';
import createNextIntlPlugin from 'next-intl/plugin';

const withNextIntl = createNextIntlPlugin('./src/i18n/request.ts');

const securityHeaders = [
  { key: 'X-Content-Type-Options', value: 'nosniff' },
  { key: 'X-Frame-Options', value: 'DENY' },
  { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
  { key: 'Permissions-Policy', value: 'camera=(), microphone=(), geolocation=(), payment=()' },
  { key: 'Strict-Transport-Security', value: 'max-age=63072000; includeSubDomains; preload' },
];

// Fotos públicas servidas por la API de Laravel (medios del CMS y de aliados: `{API_URL}/storage/…`).
const apiUrl = process.env['API_URL'] ? new URL(process.env['API_URL']) : null;
const apiImages = apiUrl
  ? [
      {
        protocol: apiUrl.protocol.replace(':', '') as 'http' | 'https',
        hostname: apiUrl.hostname,
        ...(apiUrl.port ? { port: apiUrl.port } : {}),
        pathname: '/storage/**',
      },
    ]
  : [];

const nextConfig: NextConfig = {
  env: {
    // Host de las fotos que `next/image` puede optimizar (el de `remotePatterns`); ver src/lib/remote-images.ts.
    CC_IMAGE_HOST: apiUrl ? apiUrl.host : '',
  },
  experimental: {
    // La solicitud de alta sube hasta 5 documentos de 8 MB cada uno.
    serverActions: { bodySizeLimit: '45mb' },
  },
  images: {
    // AVIF primero (≈ 30–50 % menos que WebP en las fotos del sitio) y WebP como respaldo.
    formats: ['image/avif', 'image/webp'],
    remotePatterns: apiImages,
  },
  reactStrictMode: true,
  poweredByHeader: false,
  async headers() {
    return [{ source: '/:path*', headers: securityHeaders }];
  },
};

export default withNextIntl(nextConfig);
