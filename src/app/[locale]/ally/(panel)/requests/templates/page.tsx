import { ArrowLeft, MessageSquareText, Pencil, Plus, Trash2 } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { TEMPLATE_LIMITS, type MessageTemplate } from '@/application/ports/booking-operations';
import { REJECTION_REASONS } from '@/application/read-models/panels';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly } from '@/components/panel/format';
import { ActionDialog, type ActionField } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { deleteTemplateAction, saveTemplateAction } from '@/web/actions/panel';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.templates.title', 'panel.nav.requests']);

/**
 * Plantillas de mensaje del aliado para rechazar solicitudes (A-02): nombre, motivo sugerido y el texto en español y en
 * inglés. Al rechazar se elige una, se rellena en el idioma del comensal y se puede editar antes de enviar.
 */
export default async function AllyTemplatesPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/requests/templates');

  const t = await getTranslations('panel.templates');
  const reasons = await getTranslations('panel.rejection');
  const { operations } = await getContainer();
  const templates = await operations.listTemplates();
  const full = templates.length >= TEMPLATE_LIMITS.perAlly;

  const fields = (template?: MessageTemplate): ActionField[] => [
    {
      name: 'name',
      label: t('name'),
      required: true,
      maxLength: TEMPLATE_LIMITS.name,
      defaultValue: template?.name ?? '',
      hint: t('nameHint'),
    },
    {
      name: 'reasonCode',
      label: t('reason'),
      type: 'select',
      defaultValue: template?.reasonCode ?? '',
      options: [
        { value: '', label: t('noReason') },
        ...REJECTION_REASONS.map((code) => ({ value: code, label: reasons(`reasons.${code}`) })),
      ],
    },
    {
      name: 'bodyEs',
      label: t('bodyEs'),
      type: 'textarea',
      maxLength: TEMPLATE_LIMITS.body,
      defaultValue: template?.body.es ?? '',
      hint: t('bodyHint'),
    },
    {
      name: 'bodyEn',
      label: t('bodyEn'),
      type: 'textarea',
      maxLength: TEMPLATE_LIMITS.body,
      defaultValue: template?.body.en ?? '',
    },
  ];

  const newTemplate = (
    <ActionDialog
      triggerLabel={t('new')}
      triggerVariant="primary"
      triggerSize="md"
      triggerIcon={<Plus aria-hidden="true" />}
      title={t('new')}
      description={t('description')}
      action={saveTemplateAction.bind(null, locale, null)}
      fields={fields()}
      submitLabel={t('save')}
    />
  );

  return (
    <>
      <PageHeader
        eyebrow={
          <Link href="/ally/requests" className="inline-flex items-center gap-1.5 hover:underline">
            <ArrowLeft className="size-3.5" aria-hidden="true" />
            {t('back')}
          </Link>
        }
        title={t('title')}
        description={t('description')}
        actions={full ? undefined : newTemplate}
      />

      <p className="mb-4 text-sm text-stone" aria-live="polite">
        {full
          ? t('limitReached', { max: TEMPLATE_LIMITS.perAlly })
          : t('count', { count: templates.length, max: TEMPLATE_LIMITS.perAlly })}
      </p>

      {templates.length === 0 ? (
        <EmptyState
          icon={MessageSquareText}
          title={t('empty')}
          description={t('emptyHint')}
          action={newTemplate}
        />
      ) : (
        <ul className="grid gap-4 lg:grid-cols-2">
          {templates.map((template) => (
            <li
              key={template.id}
              className="flex flex-col gap-3 rounded-2xl border border-line bg-white p-5"
            >
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <h2 className="text-base font-semibold text-ink">{template.name}</h2>
                  <p className="text-xs text-stone">
                    {t('updated', { date: dateOnly(template.updatedAt, locale) })}
                  </p>
                </div>
                {template.reasonCode && (
                  <Badge tone="gold">{reasons(`reasons.${template.reasonCode}`)}</Badge>
                )}
              </div>
              <dl className="grid gap-3 text-sm sm:grid-cols-2">
                {(['es', 'en'] as const).map((language) => (
                  <div key={language}>
                    <dt className="text-xs font-semibold text-stone">
                      {language === 'es' ? t('bodyEs') : t('bodyEn')}
                    </dt>
                    <dd className="mt-1 whitespace-pre-line text-ink">
                      {template.body[language] || (
                        <span className="text-warning">
                          {t('missing', { language: reasons(`languages.${language}`) })}
                        </span>
                      )}
                    </dd>
                  </div>
                ))}
              </dl>
              <div className="mt-auto flex flex-wrap justify-end gap-2 border-t border-line pt-3">
                <ActionDialog
                  triggerLabel={t('delete')}
                  triggerVariant="ghost"
                  triggerIcon={<Trash2 aria-hidden="true" />}
                  title={t('deleteTitle')}
                  description={t('deleteDescription', { name: template.name })}
                  action={deleteTemplateAction.bind(null, locale, template.id)}
                  submitLabel={t('delete')}
                  submitVariant="danger"
                />
                <ActionDialog
                  triggerLabel={t('edit')}
                  triggerIcon={<Pencil aria-hidden="true" />}
                  title={t('edit')}
                  description={template.name}
                  action={saveTemplateAction.bind(null, locale, template.id)}
                  fields={fields(template)}
                  submitLabel={t('save')}
                />
              </div>
            </li>
          ))}
        </ul>
      )}
      <div className="mt-8">
        <Button asChild variant="link">
          <Link href="/ally/requests">{t('back')}</Link>
        </Button>
      </div>
    </>
  );
}
