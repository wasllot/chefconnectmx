import { getContainer } from '@/infrastructure/container';
import { buildRobotsTxt } from '@/web/seo/robots';
import { siteUrl } from '@/web/site';

export const dynamic = 'force-dynamic';

/**
 * `robots.txt` editable desde los ajustes SEO (`robotsTxt`): reglas propias que se suman a las de siempre, o el archivo
 * completo. Si la API no responde quedan las reglas por defecto. Siempre incluye la ubicación del sitemap.
 */
export async function GET(): Promise<Response> {
  let custom = '';
  try {
    const { seo } = await getContainer();
    custom = (await seo.publicSettings()).robotsTxt;
  } catch {
    // Sin ajustes: reglas por defecto.
  }
  return new Response(buildRobotsTxt(custom, siteUrl()), {
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'public, max-age=300',
    },
  });
}
