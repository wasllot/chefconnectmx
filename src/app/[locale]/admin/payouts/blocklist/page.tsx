import { ArrowLeft, Ban, ShieldCheck } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime } from '@/components/panel/format';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { MoneyTabs } from '@/components/panel/money-tabs';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { blockClabeAction, unblockClabeAction } from '@/web/actions/money-risk';
import { panelMetadata } from '@/web/panel/page-metadata';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.blocklist', 'panel.nav.money']);

type Props = { params: Promise<{ locale: Locale }> };

/**
 * Lista de bloqueo de CLABEs (M-06): una CLABE bloqueada no se puede registrar y el aliado que ya la tiene queda con los pagos
 * bloqueados. Solo se guarda la huella (HMAC), la clave del banco y los 4 últimos dígitos; la API valida la CLABE y lo registra en
 * la bitácora.
 */
export default async function AdminClabeBlocklistPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/payouts/blocklist', ['admin']);

  const t = await getTranslations('panel.blocklist');
  const { moneyRisk } = await getContainer();
  const entries = await moneyRisk.blocklist();

  const columns: DataTableColumn[] = [
    { id: 'clabe', header: t('columns.clabe'), hideable: false },
    { id: 'reason', header: t('columns.reason') },
    { id: 'createdAt', header: t('columns.createdAt') },
    { id: 'createdBy', header: t('columns.createdBy') },
    { id: 'actions', header: t('columns.actions'), align: 'end' },
  ];

  return (
    <>
      <PageHeader
        title={t('title')}
        description={t('description')}
        actions={
          <Button asChild variant="ghost" size="sm">
            <Link href="/admin/payouts">
              <ArrowLeft aria-hidden="true" />
              {t('back')}
            </Link>
          </Button>
        }
      >
        <MoneyTabs />
      </PageHeader>

      <Card className="mb-10">
        <CardHeader>
          <div>
            <CardTitle>{t('add')}</CardTitle>
            <CardDescription className="mt-1">{t('addHint')}</CardDescription>
          </div>
        </CardHeader>
        <CardContent>
          <form action={blockClabeAction.bind(null, locale)} className="grid gap-4 md:grid-cols-2">
            <div>
              <Label htmlFor="blocklist-clabe">{t('clabe')}</Label>
              <Input
                id="blocklist-clabe"
                name="clabe"
                required
                inputMode="numeric"
                autoComplete="off"
                minLength={18}
                maxLength={24}
                className="font-mono"
              />
            </div>
            <div>
              <Label htmlFor="blocklist-reason">{t('reason')}</Label>
              <Textarea
                id="blocklist-reason"
                name="reason"
                required
                minLength={3}
                maxLength={500}
                rows={2}
              />
            </div>
            <div className="flex flex-wrap items-center gap-3 md:col-span-2">
              <SubmitButton
                label={t('submit')}
                variant="danger"
                icon={<Ban aria-hidden="true" />}
              />
              <FieldHint className="mt-0">{t('removeHint')}</FieldHint>
            </div>
          </form>
        </CardContent>
      </Card>

      <section aria-labelledby="blocklist-entries">
        <SectionTitle id="blocklist-entries" title={t('entries')} />
        <DataTable
          caption={t('entries')}
          columns={columns}
          total={entries.length}
          page={1}
          perPage={Math.max(1, entries.length)}
          paginated={false}
          empty={
            <EmptyState compact icon={ShieldCheck} title={t('none')} description={t('noneHint')} />
          }
          rows={entries.map((entry) => ({
            id: entry.id,
            cells: {
              clabe: (
                <span className="whitespace-nowrap">
                  <span className="font-mono font-semibold text-ink">
                    {t('masked', { last4: entry.last4 })}
                  </span>
                  <span className="block text-xs text-stone">
                    {t('bank', { code: entry.bankCode })}
                  </span>
                </span>
              ),
              reason: <span className="block max-w-96 whitespace-pre-line">{entry.reason}</span>,
              createdAt: (
                <span className="whitespace-nowrap">{dateTime(entry.createdAt, locale)}</span>
              ),
              createdBy: entry.createdByName ?? t('system'),
              actions: (
                <form action={unblockClabeAction.bind(null, locale, entry.id)}>
                  <SubmitButton label={t('remove')} variant="secondary" size="sm" />
                </form>
              ),
            },
          }))}
        />
      </section>
    </>
  );
}
