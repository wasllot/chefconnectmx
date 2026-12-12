/**
 * Corre Lighthouse sobre una URL en un Chrome propio (instalado, sin cabeza) y escribe el reporte HTML y el JSON de la
 * corrida mediana.
 *
 *   node e2e/lighthouse/audit.mjs <url> <reporte.html> <resultado.json> [corridas=3]
 *
 * - Va en su propio proceso de Node: dentro del cargador de módulos de Playwright, Lighthouse no arranca (su evaluador de
 *   CSP falla al importarse).
 * - Configuración por omisión de Lighthouse: móvil con limitación simulada (4G lenta, CPU ×4).
 * - Una corrida de calentamiento que se descarta (el optimizador de imágenes de `next start` genera cada tamaño la primera
 *   vez que se pide: ≈ 2 s por imagen que ningún visitante real paga dos veces) y luego `corridas` mediciones, de las que se
 *   toma la mediana (`computeMedianRun`, como recomienda Lighthouse): en esta máquina la CPU disponible varía entre corridas.
 * - Se omite solo la auditoría `canonical`: el front de E2E se sirve por http://localhost:3100, pero su `APP_URL` es
 *   https://localhost:3100 (producción exige https), así que la canónica nunca coincide con la URL medida. La prueba la
 *   verifica aparte: que apunte a `APP_URL` + la ruta, que es lo que vería Google en producción.
 */
import { writeFileSync } from 'node:fs';
import { launch } from 'chrome-launcher';
import lighthouse, { generateReport } from 'lighthouse';
import { computeMedianRun } from 'lighthouse/core/lib/median-run.js';

const [url, htmlPath, jsonPath, runsArg] = process.argv.slice(2);
if (!url || !htmlPath || !jsonPath) {
  console.error(
    'Uso: node e2e/lighthouse/audit.mjs <url> <reporte.html> <resultado.json> [corridas]',
  );
  process.exit(2);
}
const runs = Math.max(1, Number(runsArg ?? 3) || 3);

const chrome = await launch({ chromeFlags: ['--headless=new', '--disable-gpu'] });
try {
  const audit = async (output) => {
    const result = await lighthouse(url, {
      port: chrome.port,
      output,
      logLevel: 'error',
      skipAudits: ['canonical'],
    });
    if (!result) throw new Error('Lighthouse no devolvió resultado');
    return result;
  };

  await audit('json'); // calentamiento
  const results = [];
  for (let i = 0; i < runs; i += 1) results.push((await audit('json')).lhr);
  const median = computeMedianRun(results);
  writeFileSync(htmlPath, generateReport(median, 'html'));
  writeFileSync(jsonPath, JSON.stringify(median));
} finally {
  chrome.kill();
}
