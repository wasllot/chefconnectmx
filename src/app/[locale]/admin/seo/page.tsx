import { FileSearch, FileWarning, Link2, Signpost } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, integer } from '@/components/panel/format';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { AuditCard } from '@/components/seo/admin/audit-list';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { requireSeoUser } from '@/web/seo/access';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.seo');

type Props = { params: Promise<{ locale: Locale }> };

/**
 * Resumen SEO y auditoría (docs/API-CMS.md §5, `GET /admin/seo/audit`): títulos y descripciones que faltan o se repiten,
 * páginas fuera de Google, sin traducción, huérfanas, con puntaje bajo y cadenas de redirecciones, cada una con su
 * enlace para corregir.
 */
export default async function SeoOverviewPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo');
  const t = await getTranslations('seo.admin.overview');
  const { seo } = await getContainer();

  const header = (
    <PageHeader eyebrow={t('eyebrow')} title={t('title')} description={t('description')}>
      <SeoTabs user={user} />
    </PageHeader>
  );

  const [audit, openNotFound] = await Promise.all([
    seo.audit().catch(() => null),
    seo.listNotFound({ status: 'open', page: 1, perPage: 1 }).catch(() => null),
  ]);
  if (!audit) {
    return (
      <>
        {header}
        <EmptyState
          icon={FileWarning}
          title={t('auditFailed')}
          description={t('auditFailedHint')}
        />
      </>
    );
  }

  const duplicateItems = (groups: typeof audit.duplicateTitles) =>
    groups.flatMap((group) =>
      group.items.map((item) => ({ ...item, label: `${item.label} — «${group.value}»` })),
    );
  const issues =
    audit.missingTitle.length +
    audit.missingDescription.length +
    audit.duplicateTitles.length +
    audit.duplicateDescriptions.length +
    audit.lowScores.length +
    audit.redirectChains.length;

  return (
    <>
      {header}

      <div className="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard
          label={t('kpis.pages')}
          value={integer(audit.totals.publishedPages, locale)}
          icon={FileSearch}
          href="/admin/cms"
        />
        <KpiCard
          label={t('kpis.issues')}
          value={integer(issues, locale)}
          icon={FileWarning}
          hint={t('kpis.issuesHint')}
          emphasis={issues > 0}
        />
        <KpiCard
          label={t('kpis.redirects')}
          value={integer(audit.totals.activeRedirects, locale)}
          icon={Signpost}
          href="/admin/seo/redirects"
        />
        <KpiCard
          label={t('kpis.notFound')}
          value={openNotFound ? integer(openNotFound.total, locale) : '—'}
          icon={Link2}
          href="/admin/seo/not-found"
        />
      </div>

      <SectionTitle
        title={t('auditTitle')}
        description={t('generatedAt', { date: dateTime(audit.generatedAt, locale) })}
      />
      <div className="grid gap-4 xl:grid-cols-2">
        <AuditCard
          title={t('missingTitle')}
          description={t('missingTitleHint')}
          items={audit.missingTitle}
        />
        <AuditCard
          title={t('missingDescription')}
          description={t('missingDescriptionHint')}
          items={audit.missingDescription}
        />
        <AuditCard
          title={t('duplicateTitles')}
          description={t('duplicateTitlesHint')}
          items={duplicateItems(audit.duplicateTitles)}
          tone="danger"
        />
        <AuditCard
          title={t('duplicateDescriptions')}
          description={t('duplicateDescriptionsHint')}
          items={duplicateItems(audit.duplicateDescriptions)}
        />
        <AuditCard
          title={t('lowScores')}
          description={t('lowScoresHint')}
          items={audit.lowScores}
          tone="danger"
        />
        <AuditCard
          title={t('noindex')}
          description={t('noindexHint')}
          items={audit.noindex}
          tone="info"
        />
        <AuditCard
          title={t('missingTranslation')}
          description={t('missingTranslationHint')}
          items={audit.missingTranslation}
          tone="info"
        />
        <AuditCard
          title={t('orphans')}
          description={t('orphansHint')}
          items={audit.orphans}
          tone="info"
        />

        <Card className="xl:col-span-2">
          <CardHeader>
            <div className="min-w-0 flex-1">
              <CardTitle>{t('redirectChains')}</CardTitle>
              <p className="mt-1 text-sm text-stone">{t('redirectChainsHint')}</p>
            </div>
            <Badge tone={audit.redirectChains.length === 0 ? 'success' : 'danger'}>
              {audit.redirectChains.length}
            </Badge>
          </CardHeader>
          <CardContent>
            {audit.redirectChains.length === 0 ? (
              <p className="text-sm text-success">{t('noChains')}</p>
            ) : (
              <ul className="divide-y divide-line">
                {audit.redirectChains.map((chain) => (
                  <li key={chain.from} className="flex flex-wrap items-center gap-2 py-2.5 text-sm">
                    {chain.loop && <Badge tone="danger">{t('loop')}</Badge>}
                    <code className="rounded bg-cream px-1.5 py-0.5 text-xs">{chain.from}</code>
                    {chain.chain.map((hop, index) => (
                      <span
                        key={`${hop.from}-${index}`}
                        className="inline-flex items-center gap-2 text-xs text-stone"
                      >
                        → <span className="text-[0.6875rem] text-brand-700">{hop.status}</span>
                        <code className="rounded bg-cream px-1.5 py-0.5 text-ink">
                          {hop.to || '∅'}
                        </code>
                      </span>
                    ))}
                    <Link
                      href={{ pathname: '/admin/seo/redirects', query: { q: chain.from } }}
                      className="ml-auto text-xs font-semibold text-brand-700 hover:underline"
                    >
                      {t('fixChain')}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  );
}
