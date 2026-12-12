import { Archive, Clock, Pencil, Plus, UtensilsCrossed, Users } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { EmptyState } from '@/components/panel/empty-state';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Money } from '@/domain/shared/money';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { archivePackageAction } from '@/web/actions/studio';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.menu');

/**
 * Menú · paquetes: de 3 a 4 paquetes con precio por persona y escalones por número de invitados. Editar un paquete
 * con reservas crea una versión nueva (las reservas conservan lo contratado).
 */
export default async function AllyPackagesPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view, readiness } = await requireStudio(locale, '/ally/packages');

  const t = await getTranslations('studio.packages');
  const p = await getTranslations('panel.menu');
  const { rules } = await getContainer();
  const canAdd = view.packages.length < rules.packages.max;
  const inRange =
    view.packages.length >= rules.packages.min && view.packages.length <= rules.packages.max;

  return (
    <>
      <PageHeader
        title={p('title')}
        description={t('intro')}
        actions={
          canAdd ? (
            <Button asChild variant="primary">
              <Link href="/ally/packages/new">
                <Plus aria-hidden="true" />
                {t('new')}
              </Link>
            </Button>
          ) : undefined
        }
      >
        <AllyTabs section="menu" />
      </PageHeader>

      <p className="mb-5 flex flex-wrap items-center gap-2 text-sm text-stone">
        <Badge tone={inRange ? 'success' : 'warning'} dot>
          {t('count', { count: view.packages.length })}
        </Badge>
        {!inRange && p('packagesRange', { min: rules.packages.min, max: rules.packages.max })}
      </p>

      {view.packages.length === 0 ? (
        <EmptyState
          icon={UtensilsCrossed}
          title={t('empty')}
          description={view.dishes.length === 0 ? p('noDishesFirst') : p('firstPackage')}
          action={
            view.dishes.length === 0 ? (
              <Button asChild variant="primary">
                <Link href="/ally/dishes">{p('createDishes')}</Link>
              </Button>
            ) : (
              <Button asChild variant="primary">
                <Link href="/ally/packages/new">{t('new')}</Link>
              </Button>
            )
          }
        />
      ) : (
        <ul className="grid gap-5 md:grid-cols-2">
          {view.packages.map((pkg) => {
            const invalid = readiness.invalidPackages.includes(pkg.id);
            const from = pkg.tiers.reduce<number | null>(
              (min, tier) => (min === null || tier.priceCents < min ? tier.priceCents : min),
              null,
            );
            return (
              <li key={pkg.id}>
                <Card className="flex h-full flex-col">
                  <CardHeader>
                    <div className="min-w-0">
                      <h2 className="text-lg font-semibold text-ink">
                        {pickLocalized(pkg.name, locale)}
                      </h2>
                      <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-stone">
                        <span className="inline-flex items-center gap-1.5">
                          <Clock className="size-4" aria-hidden="true" />
                          {p('hours', { hours: pkg.durationMinutes / 60 })}
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                          <Users className="size-4" aria-hidden="true" />
                          {pkg.minGuests}–{pkg.maxGuests}
                        </span>
                      </p>
                    </div>
                    <div className="text-right">
                      {from !== null && (
                        <>
                          <p className="text-xs text-stone">{p('from')}</p>
                          <p className="text-xl font-semibold text-ink tabular-nums">
                            {Money.fromCents(from).format(locale)}
                          </p>
                          <p className="text-xs text-stone">{p('perPerson')}</p>
                        </>
                      )}
                    </div>
                  </CardHeader>
                  <CardContent className="flex-1 space-y-4">
                    <div className="flex flex-wrap gap-2">
                      {invalid && <Badge tone="danger">{p('invalid')}</Badge>}
                      {pkg.hasBookings && <Badge tone="info">{p('hasBookings')}</Badge>}
                    </div>
                    <ol className="space-y-1 text-sm">
                      {pkg.courses.map((course) => (
                        <li key={course.position} className="flex gap-2">
                          <span className="font-semibold text-brand-700 tabular-nums">
                            {course.position}.
                          </span>
                          <span className="text-ink">{pickLocalized(course.name, locale)}</span>
                          <span className="text-stone">
                            ·{' '}
                            {course.mode === 'all_included'
                              ? t('allIncluded')
                              : p('chooseOf', {
                                  n: course.chooseCount ?? 1,
                                  of: course.dishIds.length,
                                })}
                          </span>
                        </li>
                      ))}
                    </ol>
                    <table className="w-full text-sm">
                      <caption className="sr-only">{t('tiersTitle')}</caption>
                      <thead>
                        <tr className="text-left text-xs text-stone">
                          <th scope="col" className="pb-1 font-medium">
                            {p('guests')}
                          </th>
                          <th scope="col" className="pb-1 text-right font-medium">
                            {p('perPerson')}
                          </th>
                        </tr>
                      </thead>
                      <tbody>
                        {pkg.tiers.map((tier) => (
                          <tr key={tier.minGuests} className="border-t border-line/70">
                            <td className="py-1.5 text-ink">
                              {tier.minGuests}–{tier.maxGuests}
                            </td>
                            <td className="py-1.5 text-right font-semibold text-ink tabular-nums">
                              {Money.fromCents(tier.priceCents).format(locale)}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </CardContent>
                  <CardFooter className="justify-end">
                    <form action={archivePackageAction.bind(null, locale, pkg.id)}>
                      <SubmitButton
                        label={t('archive')}
                        variant="ghost"
                        size="sm"
                        icon={<Archive aria-hidden="true" />}
                      />
                    </form>
                    <Button asChild size="sm" variant="secondary">
                      <Link href={`/ally/packages/${pkg.id}`}>
                        <Pencil aria-hidden="true" />
                        {t('edit')}
                      </Link>
                    </Button>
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
