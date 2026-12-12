import { Check, FileText, UserPlus, X } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, duration } from '@/components/panel/format';
import { ActionDialog, SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { SectionTabs } from '@/components/panel/section-tabs';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { reviewApplicationAction } from '@/web/actions/admin';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.applications', 'panel.nav.allies']);

type Props = { params: Promise<{ locale: Locale }> };

/** Plazo de atención de una solicitud de alta (el mismo de la cola de trabajo). */
const SLA_HOURS = 72;

/**
 * Solicitudes de alta por revisar (la más antigua primero): datos, CURP/RFC, documentos privados y la decisión
 * (aprobar, o rechazar con un motivo que se le comunica al aliado).
 */
export default async function AdminApplicationsPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/allies/applications', ['admin']);

  const t = await getTranslations('panel.allies');
  const legacy = await getTranslations('admin.allies');
  const types = await getTranslations('allyTypes');
  const { admin, clock } = await getContainer();
  const applications = await admin.listApplications(['pending']);
  const now = clock.now();

  return (
    <>
      <PageHeader title={t('title')} description={t('applicationsDescription')}>
        <SectionTabs
          label={t('tabs')}
          tabs={[
            { href: '/admin/allies', label: t('directory') },
            {
              href: '/admin/allies/applications',
              label: t('applications'),
              count: applications.length,
            },
          ]}
        />
      </PageHeader>

      {applications.length === 0 ? (
        <EmptyState
          icon={UserPlus}
          title={legacy('noApplications')}
          description={t('noApplicationsHint')}
        />
      ) : (
        <ul className="grid gap-5 xl:grid-cols-2">
          {applications.map((app) => {
            const ageHours = (now.getTime() - app.createdAt.getTime()) / 3_600_000;
            const late = ageHours > SLA_HOURS;
            return (
              <li key={app.allyId}>
                <Card className="flex h-full flex-col">
                  <CardHeader>
                    <div className="min-w-0">
                      <p className="text-xs font-semibold tracking-wide text-brand-700 uppercase">
                        {types(app.type)}
                      </p>
                      <h2 className="mt-1 truncate text-lg font-semibold text-ink">
                        {app.displayName}
                      </h2>
                      <p className="text-sm text-stone">
                        {legacy('experience', { years: app.experienceYears })}
                        {app.languages.length > 0 && ` · ${app.languages.join(', ')}`}
                      </p>
                    </div>
                    <Badge tone={late ? 'danger' : 'warning'} dot>
                      {t('waiting', { time: duration(ageHours * 60, locale) })}
                    </Badge>
                  </CardHeader>
                  <CardContent className="flex-1 space-y-4">
                    <dl className="grid gap-2 text-sm sm:grid-cols-[7rem_1fr]">
                      <dt className="text-stone">{legacy('applicant')}</dt>
                      <dd className="text-ink">
                        {app.applicantName}
                        <span className="block text-stone">
                          {app.applicantEmail} · {app.applicantPhone}
                        </span>
                      </dd>
                      <dt className="text-stone">CURP / RFC</dt>
                      <dd className="font-mono text-xs text-ink">
                        {app.curp ?? '—'} / {app.rfc ?? '—'}
                      </dd>
                      <dt className="text-stone">{t('received')}</dt>
                      <dd className="text-ink">{dateTime(app.createdAt, locale)}</dd>
                    </dl>
                    <div>
                      <p className="mb-2 text-sm font-medium text-ink">{legacy('documents')}</p>
                      <ul className="flex flex-wrap gap-2">
                        {app.documents.map((doc) => (
                          <li key={doc.id}>
                            <a
                              href={`/api/admin/documents/${doc.id}`}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-line bg-cream px-3 text-sm font-medium text-ink hover:border-brand-300"
                            >
                              <FileText className="size-4 text-brand-700" aria-hidden="true" />
                              {legacy(`docs.${doc.type}`)}
                              <span className="sr-only">{t('opensNewTab')}</span>
                            </a>
                          </li>
                        ))}
                      </ul>
                    </div>
                  </CardContent>
                  <CardFooter className="justify-end">
                    <ActionDialog
                      triggerLabel={legacy('reject')}
                      triggerVariant="danger"
                      triggerSize="md"
                      triggerIcon={<X aria-hidden="true" />}
                      title={t('rejectTitle', { name: app.displayName })}
                      description={t('rejectDescription')}
                      action={reviewApplicationAction.bind(null, locale, app.allyId, 'reject')}
                      fields={[
                        {
                          name: 'note',
                          label: legacy('rejectNote'),
                          type: 'textarea',
                          required: true,
                          minLength: 3,
                          maxLength: 1000,
                        },
                      ]}
                      submitLabel={legacy('reject')}
                      submitVariant="danger"
                    />
                    <form
                      action={reviewApplicationAction.bind(null, locale, app.allyId, 'approve')}
                    >
                      <SubmitButton label={legacy('approve')} icon={<Check aria-hidden="true" />} />
                    </form>
                  </CardFooter>
                </Card>
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}
