import { ArrowLeft, Eye } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { AllyPanelSummary } from '@/application/read-models/panels';
import { SectionTabs } from '@/components/panel/section-tabs';
import { AllyStatusPill } from '@/components/panel/status-pill';
import { Link } from '@/i18n/navigation';
import { ALLY_SECTIONS, adminViewer, sectionHref } from './viewer';

/**
 * Barra de la vista del administrador sobre el panel de un aliado: «Viendo el panel de Mariana Ortega · solo lectura ·
 * Volver a aliados», el estado del aliado si no está aprobado y las pestañas Hoy · Calendario · Ganancias · Reseñas.
 * Va arriba de cada pantalla (la dibuja el diseño de `/admin/allies/<allyId>`).
 */
export async function AllyReadOnlyBar({ summary }: { summary: AllyPanelSummary }) {
  const t = await getTranslations('panel.allyView');
  const nav = await getTranslations('panel.nav');
  const viewer = adminViewer(summary.allyId);

  return (
    <div className="mb-6">
      <section
        aria-labelledby="ally-view-title"
        className="tone-dark flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl bg-night px-4 py-3.5 text-cream sm:px-5"
      >
        <span
          aria-hidden="true"
          className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/15 text-brand-300"
        >
          <Eye className="size-4" />
        </span>
        {/* En pantallas angostas el texto ocupa el renglón y «Volver» baja al siguiente. */}
        <div className="min-w-[min(100%,15rem)] flex-1">
          <p id="ally-view-title" className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
            <span className="font-semibold">
              {t('viewing', { name: summary.displayName })}
              <span aria-hidden="true" className="ml-2 font-normal text-cream/50">
                ·
              </span>
            </span>
            <span className="rounded-full border border-brand-500/40 px-2 py-0.5 text-[0.6875rem] font-semibold tracking-[0.12em] text-brand-300 uppercase">
              {t('readOnly')}
            </span>
            {summary.status !== 'approved' && <AllyStatusPill status={summary.status} />}
          </p>
          <p className="mt-0.5 text-xs text-cream/75">{t('hint')}</p>
        </div>
        <Link
          href="/admin/allies"
          className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-3 text-sm font-semibold text-brand-300 hover:bg-cream/10 hover:text-cream"
        >
          <ArrowLeft className="size-4" aria-hidden="true" />
          {t('back')}
        </Link>
      </section>
      <SectionTabs
        label={t('tabs', { name: summary.displayName })}
        tabs={ALLY_SECTIONS.map((section) => ({
          href: sectionHref(viewer, section),
          label: nav(section),
        }))}
      />
    </div>
  );
}
