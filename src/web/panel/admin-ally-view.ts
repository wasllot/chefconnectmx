import 'server-only';
import { notFound } from 'next/navigation';
import { cache } from 'react';
import type { AllyPanelSummary } from '@/application/read-models/panels';
import {
  adminViewer,
  isAllyId,
  type AllyPanelSection,
  type AllyPanelViewer,
} from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { getSessionUser, requireUser } from '../session';

/**
 * Vista del administrador sobre el panel de un aliado (`/admin/allies/<allyId>/*`, solo lectura).
 *
 * El resumen del aliado (nombre, estado) lo piden el diseño, el título de la pestaña y cada pantalla: `cache` lo lee una
 * sola vez por petición. Solo se consulta con sesión de administrador; la API vuelve a decidir el permiso (`?allyId=`).
 */
export const adminAllySummary = cache(async (allyId: string): Promise<AllyPanelSummary | null> => {
  if (!isAllyId(allyId)) return null;
  const user = await getSessionUser();
  if (user?.role !== 'admin') return null;
  const { panels } = await getContainer();
  return panels.allySummary({ allyId: allyId.toLowerCase() });
});

/**
 * Guardia de cada pantalla de la vista: exige sesión de administrador (si no, al inicio de sesión o al inicio del sitio,
 * como el resto de administración) y un aliado que exista (si no, 404).
 */
export async function requireAdminAllyView(
  locale: Locale,
  allyId: string,
  section: AllyPanelSection,
): Promise<{ readonly viewer: AllyPanelViewer; readonly summary: AllyPanelSummary }> {
  await requireUser(locale, `/admin/allies/${allyId}/${section}`, ['admin']);
  const summary = await adminAllySummary(allyId);
  if (!summary) notFound();
  return { viewer: adminViewer(allyId), summary };
}
