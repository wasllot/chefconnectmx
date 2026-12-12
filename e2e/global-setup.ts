import { startStack } from './stack/stack';

/**
 * Levanta la API y el front de E2E con datos recién hechos antes de cualquier prueba y los apaga al final (la función
 * que devuelve es el cierre global de Playwright). Detalle en `e2e/stack/stack.ts` y docs/E2E.md.
 */
export default async function globalSetup(): Promise<() => Promise<void>> {
  const stack = await startStack();
  return () => stack.stop();
}
