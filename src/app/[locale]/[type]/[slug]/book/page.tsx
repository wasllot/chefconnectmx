import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { Alert } from '@/components/alert';
import { BookingForm, type BookingFormPackage } from '@/components/booking-form';
import { serializeAvailability } from '@/components/booking/availability-data';
import { TrackEvent } from '@/components/track';
import { toInclusionsData } from '@/components/site/package-inclusions';
import { SoberPage } from '@/components/site/sober-page';
import { ui } from '@/components/ui';
import { allyTypeFromUrlSegment } from '@/domain/ally/ally-type';
import { formatTimeOfDay } from '@/domain/catalog/availability';
import { addHours, toLocalDateTime } from '@/domain/shared/time';
import { isLocale, pickLocalized, type Locale } from '@/domain/shared/types';
import { Link, redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, loadCmsPage, requireCmsPage } from '@/web/cms/page';
import { pathFromSegments } from '@/web/cms/paths';
import { profilePath } from '@/web/site';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

type Props = {
  params: Promise<{ locale: string; type: string; slug: string }>;
  searchParams: Promise<{ package?: string | string[]; from?: string }>;
};

export async function generateMetadata({ params }: Pick<Props, 'params'>): Promise<Metadata> {
  const { locale, type: typeSegment, slug } = await params;
  // Tres segmentos que no son una reserva (`/es/guias/sayulita/book`): página del builder.
  if (isLocale(locale) && !allyTypeFromUrlSegment(typeSegment)) {
    const loaded = await loadCmsPage(locale, pathFromSegments([typeSegment, slug, 'book']));
    if (loaded.kind === 'page') return cmsMetadata(loaded);
  }
  if (!isLocale(locale)) return { robots: { index: false, follow: false } };
  const t = await getTranslations({ locale, namespace: 'booking' });
  return { title: t('title'), robots: { index: false, follow: false } };
}

export default async function BookPage({ params, searchParams }: Props) {
  const { locale: rawLocale, type: typeSegment, slug } = await params;
  if (!isLocale(rawLocale)) notFound();
  const locale: Locale = rawLocale;
  setRequestLocale(locale);

  const type = allyTypeFromUrlSegment(typeSegment);
  if (!type) {
    const { page, preview } = await requireCmsPage(
      locale,
      pathFromSegments([typeSegment, slug, 'book']),
    );
    return <CmsPageView page={page} preview={preview} />;
  }
  const profilePage = profilePath(type, slug, locale);

  const { catalog, clock, rules, queries, operations } = await getContainer();
  const profile = await catalog.getProfile(type, slug);
  if (!profile) notFound();

  const { package: packageId, from } = await searchParams;
  const pkg = profile.packages.find(
    (p) => p.id === (Array.isArray(packageId) ? packageId[0] : packageId),
  );
  if (!pkg) redirect({ href: profilePage, locale });

  const t = await getTranslations('booking');
  const user = await getSessionUser();

  const formPackage: BookingFormPackage = {
    id: pkg.id,
    name: pickLocalized(pkg.name, locale),
    minGuests: pkg.minGuests,
    maxGuests: pkg.maxGuests,
    courses: pkg.courses.map((course) => ({
      id: course.id,
      name: pickLocalized(course.name, locale),
      mode: course.mode,
      chooseCount: course.chooseCount,
      dishes: course.dishes.map((dish) => ({
        id: dish.id,
        name: pickLocalized(dish.name, locale),
      })),
    })),
    tiers: pkg.tiers.map((tier) => ({
      min: tier.minGuests,
      max: tier.maxGuests,
      pricePerPersonCents: tier.pricePerPerson.cents,
    })),
    durationMinutes: pkg.durationMinutes,
    // «Qué incluye / qué no» para el resumen lateral (P-01).
    inclusions: toInclusionsData(
      pkg.inclusions,
      pkg.inclusionsNote ? pickLocalized(pkg.inclusionsNote, locale) : null,
    ),
  };

  const nextPath = `${profilePage}/book?package=${pkg.id}${from ? `&from=${encodeURIComponent(from)}` : ''}`;
  const minDate = toLocalDateTime(addHours(clock.now(), rules.minLeadTimeHours)).date;

  // Datos de una solicitud anterior del mismo comensal (rechazada o vencida): no se vuelven a capturar.
  const previous = user && from ? await queries.getViewByFolio(from) : null;
  const reuse = previous && user && previous.diner.id === user.id ? previous.booking.props : null;
  const previousLocal = reuse ? toLocalDateTime(reuse.startsAt) : null;
  const defaults =
    reuse && previousLocal
      ? {
          date: previousLocal.date >= minDate ? previousLocal.date : '',
          time: formatTimeOfDay(previousLocal.minutesOfDay),
          address: reuse.address,
          guests: reuse.guests,
          zoneId: profile.zones.some((zone) => zone.id === reuse.zoneId) ? reuse.zoneId : null,
          restrictions: reuse.dietaryRestrictions ?? '',
          health: reuse.hasHealthRestrictions,
          allergens: reuse.allergens,
          allergySeverity: reuse.allergySeverity,
        }
      : undefined;

  // Disponibilidad del aliado para el calendario del formulario (F5). Si la API no responde, el formulario pide fecha y
  // hora libres: la API valida igual al enviar.
  const availability = user ? await operations.availability(profile.id).catch(() => null) : null;

  return (
    <SoberPage
      back={{ href: profilePage, label: profile.displayName }}
      label={pickLocalized(pkg.name, locale)}
      title={t('title')}
      width="wide"
    >
      <div>
        {user ? (
          <>
            <TrackEvent
              name="begin_booking"
              params={{ item_name: profile.displayName }}
              dedupeKey={pkg.id}
            />
            <BookingForm
              context={{ locale, type, slug, allyId: profile.id }}
              allyName={profile.displayName}
              pkg={formPackage}
              zones={profile.zones.map((zone) => ({ id: zone.id, name: zone.name }))}
              minDate={minDate}
              defaults={defaults}
              availability={availability ? serializeAvailability(availability) : null}
              responseHours={rules.responseWindowHours}
            />
          </>
        ) : (
          <div className={`${ui.card} max-w-xl space-y-5`}>
            <Alert tone="info">{t('loginRequired')}</Alert>
            <Link
              href={{ pathname: '/login', query: { next: nextPath } }}
              className={ui.buttonPrimary}
            >
              {t('loginCta')}
            </Link>
          </div>
        )}
      </div>
    </SoberPage>
  );
}
