import 'server-only';
import { cookies } from 'next/headers';
import type { SessionUser } from '@/application/ports/identity';
import { QUEUE_KINDS } from '@/application/read-models/panels';
import { getContainer } from '@/infrastructure/container';

/** Datos del marco del panel que dependen de la petición: barra lateral plegada e insignias de pendientes. */
export async function sidebarCollapsed(): Promise<boolean> {
  return (await cookies()).get('cc_panel_sidebar')?.value === 'collapsed';
}

/**
 * Pendientes del administrador junto a «Cola de trabajo»: los mismos contadores de la cola (`GET /panel/admin/queue`),
 * así la insignia coincide con lo que se ve al abrirla (incluida la asistencia sin confirmar). Un fallo de lectura no
 * tumba el marco: se muestra sin insignias.
 */
export async function adminBadges(user: SessionUser): Promise<Record<string, number>> {
  if (user.role !== 'admin') return {};
  try {
    const { panels } = await getContainer();
    const { counts } = await panels.queue();
    return {
      queue: QUEUE_KINDS.reduce((sum, kind) => sum + (counts[kind] ?? 0), 0),
      claims: counts.claim ?? 0,
      allies: counts.ally_application ?? 0,
    };
  } catch {
    return {};
  }
}

/** Solicitudes por responder del aliado (junto a «Solicitudes»). */
export async function allyBadges(user: SessionUser): Promise<Record<string, number>> {
  if (user.role !== 'ally') return {};
  try {
    const { queries, clock } = await getContainer();
    const now = clock.now();
    const views = await queries.listForAllyUser(user.id);
    const pending = views.filter(
      (v) => v.booking.status === 'requested' && v.booking.props.acceptanceDeadline > now,
    ).length;
    return { requests: pending, today: pending };
  } catch {
    return {};
  }
}
