import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, type TestInfo } from '@playwright/test';

/** Reglas de WCAG 2.0, 2.1 y 2.2 en sus niveles A y AA (objetivo del proyecto: WCAG 2.2 AA). */
export const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

type AxeResults = Awaited<ReturnType<AxeBuilder['analyze']>>;
type Violation = AxeResults['violations'][number];

/** Elemento que no se audita, con su porqué (queda en el reporte). Un arreglo es una ruta dentro de un iframe. */
export interface AxeExclusion {
  readonly selector: string | string[];
  readonly reason: string;
}

const describe = (violations: readonly Violation[]): string =>
  violations
    .map(
      (v) =>
        `• [${v.impact}] ${v.id}: ${v.help} (${v.helpUrl})\n` +
        v.nodes
          .slice(0, 5)
          .map(
            (node) =>
              `    ${node.target.join(' ')} → ${node.failureSummary?.split('\n')[1]?.trim() ?? ''}`,
          )
          .join('\n'),
    )
    .join('\n');

/**
 * Deja la página como la ve quien la lee: la recorre de arriba abajo para que la capa de movimiento revele cada sección
 * (las palabras de una «Declaración» arrancan al 18 % de opacidad hasta entrar en vista) y espera a que terminen las
 * transiciones. Sin esto axe mediría el contraste de un cuadro a medio animar, no el texto que la persona lee.
 */
export async function settle(page: Page): Promise<void> {
  await page.evaluate(async () => {
    const pause = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));
    const step = Math.max(200, Math.floor(window.innerHeight * 0.75));
    for (let y = 0; y < document.documentElement.scrollHeight; y += step) {
      window.scrollTo({ top: y, behavior: 'instant' });
      await pause(80);
    }
    window.scrollTo({ top: 0, behavior: 'instant' });
    await pause(250);
    const running = document
      .getAnimations()
      .filter((animation) => animation.effect?.getTiming().iterations !== Infinity)
      .map((animation) => animation.finished.catch(() => undefined));
    await Promise.race([Promise.all(running), pause(5000)]);
  });
}

/**
 * Corre axe (WCAG 2.2 AA) sobre la página ya asentada y falla ante violaciones `serious` o `critical`. Las menores no
 * fallan, pero quedan en el reporte junto con el resultado completo. `exclude` es para casos puntuales y explicados.
 */
export async function expectAccessible(
  page: Page,
  testInfo: TestInfo,
  exclude: readonly AxeExclusion[] = [],
): Promise<void> {
  await settle(page);
  let builder = new AxeBuilder({ page }).withTags(WCAG_TAGS);
  for (const { selector, reason } of exclude) {
    builder = builder.exclude(selector);
    testInfo.annotations.push({
      type: 'axe (excluido)',
      description: `${[selector].flat().join(' ▸ ')}: ${reason}`,
    });
  }
  const results = await builder.analyze();
  const blocking = results.violations.filter(
    (v) => v.impact === 'serious' || v.impact === 'critical',
  );
  const minor = results.violations.filter((v) => !blocking.includes(v));
  await testInfo.attach('axe.json', {
    body: JSON.stringify(results.violations, null, 2),
    contentType: 'application/json',
  });
  if (minor.length > 0) {
    testInfo.annotations.push({ type: 'axe (menores)', description: describe(minor) });
  }
  expect(
    blocking,
    `Violaciones graves de accesibilidad en ${page.url()}:\n${describe(blocking)}`,
  ).toEqual([]);
}
