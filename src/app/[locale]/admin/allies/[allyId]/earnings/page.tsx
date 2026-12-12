import { setRequestLocale } from 'next-intl/server';
import { AllyEarningsView } from '@/components/panel/ally-views/ally-earnings-view';
import type { Locale } from '@/domain/shared/types';
import { requireAdminAllyView } from '@/web/panel/admin-ally-view';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.earnings');

type Props = {
  params: Promise<{ locale: Locale; allyId: string }>;
  searchParams: Promise<SearchParams>;
};

/** Estado de cuenta de un aliado visto por el administrador (solo lectura; el CSV es el de ese aliado). */
export default async function AdminAllyEarningsPage({ params, searchParams }: Props) {
  const { locale, allyId } = await params;
  setRequestLocale(locale);
  const { viewer, summary } = await requireAdminAllyView(locale, allyId, 'earnings');

  return (
    <AllyEarningsView
      locale={locale}
      viewer={viewer}
      query={await searchParams}
      published={summary.published}
    />
  );
}
