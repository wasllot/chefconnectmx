import { execFile } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { promisify } from 'node:util';
import { expect, test } from '@playwright/test';
import type { Result } from 'lighthouse';
import { E2E, ROOT } from '../support/env';

/**
 * Lighthouse con presupuestos sobre el front compilado de E2E. Perfil móvil con la limitación por omisión de Lighthouse
 * (simulada: 4G lenta y CPU ×4), mediana de 3 corridas tras una de calentamiento (`audit.mjs`). Cada página deja su
 * reporte HTML en `.e2e/lighthouse/` y el resumen de todas en `summary.json`; la prueba falla si se rompe cualquier
 * presupuesto (se revisan y reportan todos juntos).
 *
 * Presupuestos (docs/PLAN-PLATAFORMA-PREMIUM.md §6 y docs/E2E.md): categorías en 0–100, métricas en ms, JS en KB
 * comprimidos (lo que viaja por la red).
 */
const BUDGET = {
  performance: 80,
  accessibility: 95,
  'best-practices': 90,
  seo: 95,
  lcpMs: 2500,
  cls: 0.1,
  tbtMs: 300,
  jsKb: 250,
} as const;

const PAGES = [
  { name: 'portada', path: '/es' },
  { name: 'catalogo', path: '/es/allies' },
  { name: 'perfil', path: '/es/chef/mariana-ortega' },
  { name: 'pagina-cms', path: '/es/quienes-somos' },
] as const;

const REPORT_DIR = path.join(E2E.outputDir, 'lighthouse');
const AUDIT = path.join(ROOT, 'e2e/lighthouse/audit.mjs');
const run = promisify(execFile);

interface Summary {
  readonly page: string;
  readonly url: string;
  readonly scores: Record<string, number>;
  readonly lcpMs: number;
  readonly cls: number;
  readonly tbtMs: number;
  readonly jsKb: number;
  /** TTFB del documento (incluye las llamadas del servidor a la API de E2E). */
  readonly ttfbMs: number;
  /** HTML del documento, comprimido. */
  readonly htmlKb: number;
  /**
   * Potencia de CPU que midió Lighthouse en esta máquina: la limitación simulada multiplica el tiempo de CPU observado, así
   * que con la máquina ocupada (índice bajo) TBT y LCP salen peores. Sirve para leer los números.
   */
  readonly benchmarkIndex: number;
}

function summarize(name: string, lhr: Result): Summary {
  const score = (id: string) => Math.round((lhr.categories[id]?.score ?? 0) * 100);
  const metric = (id: string) => lhr.audits[id]?.numericValue ?? Number.NaN;
  const details = lhr.audits['network-requests']?.details as
    { items?: { resourceType?: string; transferSize?: number }[] } | undefined;
  const requests = details?.items ?? [];
  const jsBytes = requests
    .filter((request) => request.resourceType === 'Script')
    .reduce((total, request) => total + (request.transferSize ?? 0), 0);
  const html = requests.find((request) => request.resourceType === 'Document');
  return {
    page: name,
    url: lhr.finalDisplayedUrl,
    scores: {
      performance: score('performance'),
      accessibility: score('accessibility'),
      'best-practices': score('best-practices'),
      seo: score('seo'),
    },
    lcpMs: Math.round(metric('largest-contentful-paint')),
    cls: Number(metric('cumulative-layout-shift').toFixed(3)),
    tbtMs: Math.round(metric('total-blocking-time')),
    jsKb: Math.round(jsBytes / 1024),
    ttfbMs: Math.round(metric('server-response-time')),
    htmlKb: Math.round((html?.transferSize ?? 0) / 1024),
    benchmarkIndex: Math.round(lhr.environment.benchmarkIndex),
  };
}

/** Auditorías con peso que no pasaron en una categoría (para que el fallo diga qué revisar). */
function failedAudits(lhr: Result, category: string): string {
  return (lhr.categories[category]?.auditRefs ?? [])
    .filter((ref) => ref.weight > 0 && (lhr.audits[ref.id]?.score ?? 1) < 1)
    .map((ref) => `${ref.id} (${lhr.audits[ref.id]?.score})`)
    .join(', ');
}

// En serie y en un solo trabajador: primero se audita cada página y al final se revisan todos los presupuestos juntos.
test.describe.configure({ mode: 'serial' });

const audited: { summary: Summary; lhr: Result }[] = [];

test.beforeAll(() => {
  mkdirSync(REPORT_DIR, { recursive: true });
});

for (const { name, path: route } of PAGES) {
  test(`audita ${name}: ${route}`, async ({ request }) => {
    const url = `${E2E.baseUrl}${route}`;
    // Calienta la ruta (el primer render de `next start` carga sus módulos): se mide una visita normal, no un arranque.
    const html = await (await request.get(url)).text();
    // La auditoría `canonical` se omite (ver audit.mjs); aquí se comprueba que apunte a la URL pública de la página.
    expect(/<link rel="canonical" href="([^"]+)"/.exec(html)?.[1], 'canónica').toBe(
      `${E2E.appUrl}${route}`,
    );

    const htmlPath = path.join(REPORT_DIR, `${name}.html`);
    const jsonPath = path.join(REPORT_DIR, `${name}.json`);
    await run(process.execPath, [AUDIT, url, htmlPath, jsonPath], { cwd: ROOT, timeout: 420_000 });
    const lhr = JSON.parse(readFileSync(jsonPath, 'utf8')) as Result;
    expect(lhr.runtimeError, 'error de Lighthouse').toBeUndefined();

    const summary = summarize(name, lhr);
    audited.push({ summary, lhr });
    test.info().annotations.push({ type: 'lighthouse', description: JSON.stringify(summary) });
  });
}

test('presupuestos', () => {
  const summaries = audited.map((entry) => entry.summary);
  writeFileSync(path.join(REPORT_DIR, 'summary.json'), JSON.stringify(summaries, null, 2));
  const rows = [
    [
      'página',
      'rend',
      'a11y',
      'bp',
      'seo',
      'LCP ms',
      'CLS',
      'TBT ms',
      'JS KB',
      'TTFB ms',
      'HTML KB',
      'CPU',
    ],
    ...summaries.map((s) => [
      s.page,
      s.scores['performance'],
      s.scores['accessibility'],
      s.scores['best-practices'],
      s.scores['seo'],
      s.lcpMs,
      s.cls,
      s.tbtMs,
      s.jsKb,
      s.ttfbMs,
      s.htmlKb,
      s.benchmarkIndex,
    ]),
  ].map((row) => row.map(String));
  const widths = rows[0]!.map((_, i) => Math.max(...rows.map((row) => row[i]!.length)));
  console.log(
    `\n${rows.map((row) => row.map((cell, i) => cell.padEnd(widths[i]!)).join('  ')).join('\n')}\n` +
      `Reportes HTML en ${REPORT_DIR}\n`,
  );

  for (const { summary: s, lhr } of audited) {
    for (const category of ['performance', 'accessibility', 'best-practices', 'seo'] as const) {
      expect
        .soft(
          s.scores[category],
          `${s.page}: ${category} ≥ ${BUDGET[category]} (sin pasar: ${failedAudits(lhr, category)})`,
        )
        .toBeGreaterThanOrEqual(BUDGET[category]);
    }
    expect.soft(s.lcpMs, `${s.page}: LCP ≤ ${BUDGET.lcpMs} ms`).toBeLessThanOrEqual(BUDGET.lcpMs);
    expect.soft(s.cls, `${s.page}: CLS ≤ ${BUDGET.cls}`).toBeLessThanOrEqual(BUDGET.cls);
    expect.soft(s.tbtMs, `${s.page}: TBT ≤ ${BUDGET.tbtMs} ms`).toBeLessThanOrEqual(BUDGET.tbtMs);
    expect
      .soft(s.jsKb, `${s.page}: JS ≤ ${BUDGET.jsKb} KB comprimido`)
      .toBeLessThanOrEqual(BUDGET.jsKb);
  }
});
