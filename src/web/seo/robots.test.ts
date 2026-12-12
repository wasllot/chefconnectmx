import { describe, expect, it } from 'vitest';
import { buildLlmsTxt, buildRobotsTxt } from './robots';

const SITE = 'https://chefconnectmx.com';

describe('buildRobotsTxt', () => {
  it('sin ajustes: reglas por defecto y sitemap', () => {
    const text = buildRobotsTxt('', SITE);
    expect(text).toContain('User-agent: *');
    expect(text).toContain('Disallow: /api/');
    expect(text).toContain('Disallow: /*/admin');
    expect(text.trimEnd().endsWith(`Sitemap: ${SITE}/sitemap.xml`)).toBe(true);
  });

  it('reglas propias sin User-agent se agregan al grupo por defecto', () => {
    const text = buildRobotsTxt('Disallow: /tmp/\r\nDisallow: /borradores/', SITE);
    expect(text).toContain('Disallow: /*/reset-password\nDisallow: /tmp/\nDisallow: /borradores/');
    expect(text.match(/User-agent/g)).toHaveLength(1);
  });

  it('un archivo completo reemplaza las reglas por defecto', () => {
    const text = buildRobotsTxt('User-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nAllow: /', SITE);
    expect(text).not.toContain('/api/');
    expect(text).toContain('User-agent: GPTBot');
    expect(text).toContain(`Sitemap: ${SITE}/sitemap.xml`);
  });

  it('no duplica la línea Sitemap si ya viene', () => {
    const text = buildRobotsTxt('User-agent: *\nAllow: /\nSitemap: https://otro/sitemap.xml', SITE);
    expect(text.match(/Sitemap:/g)).toHaveLength(1);
  });
});

describe('buildLlmsTxt', () => {
  const defaults = {
    siteName: 'ChefConnectMX',
    description: 'Chefs privados verificados.',
    sections: [
      {
        title: 'Páginas',
        links: [{ label: 'Aliados', url: `${SITE}/es/allies`, note: 'catálogo' }],
      },
    ],
  };

  it('usa el texto de los ajustes si existe', () => {
    expect(buildLlmsTxt('# Propio\n', defaults)).toBe('# Propio\n');
  });

  it('si no, genera uno en Markdown', () => {
    expect(buildLlmsTxt('', defaults)).toBe(
      `# ChefConnectMX\n\n> Chefs privados verificados.\n\n## Páginas\n\n- [Aliados](${SITE}/es/allies): catálogo\n`,
    );
  });
});
