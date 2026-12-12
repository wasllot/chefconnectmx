import { Eye, EyeOff, Landmark, Rocket, ShieldAlert } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { QualityMeter, type QualityItem } from '@/components/panel/quality-meter';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import { countWords } from '@/domain/ally/ally-profile';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import {
  publishProfileAction,
  saveClabeAction,
  saveProfileAction,
  unpublishProfileAction,
} from '@/web/actions/studio';
import { requireStudio } from '@/web/panel/ally-studio';
import { profilePath } from '@/web/site';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.profile');

/**
 * Perfil del aliado: medidor de calidad (lo obligatorio para publicar, calculado por el back-end, y sugerencias),
 * publicar/despublicar, el perfil bilingüe con zonas y estilos, y la CLABE para recibir pagos.
 */
export default async function AllyProfilePage({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view, readiness } = await requireStudio(locale, '/ally/profile');

  const t = await getTranslations('studio.profile');
  const p = await getTranslations('panel.profile');
  const common = await getTranslations('studio.common');
  const issues = await getTranslations('studio.issues');
  const { catalog, rules } = await getContainer();
  const [zones, cuisines] = await Promise.all([catalog.listZones(), catalog.listCuisines()]);
  const published = view.publishedAt !== null && view.status === 'approved';
  const bioWords = countWords(view.bio[locale] || view.bio.es || view.bio.en);
  const has = (issue: (typeof readiness.issues)[number]) => readiness.issues.includes(issue);

  const quality: QualityItem[] = [
    {
      key: 'bio',
      label: has('bio_too_long') ? issues('bio_too_long') : issues('bio_too_short'),
      done: !has('bio_too_short') && !has('bio_too_long'),
      required: true,
      href: '#bio',
    },
    {
      key: 'gallery',
      label: issues('missing_gallery_photos'),
      done: !has('missing_gallery_photos'),
      required: true,
      href: '/ally/photos',
    },
    {
      key: 'packages',
      label: issues('package_count_out_of_range'),
      done: !has('package_count_out_of_range') && readiness.invalidPackages.length === 0,
      required: true,
      href: '/ally/packages',
    },
    {
      key: 'zones',
      label: issues('no_zones'),
      done: !has('no_zones'),
      required: true,
      href: '#zones',
    },
    {
      key: 'clabe',
      label: issues('no_payout_account'),
      done: !has('no_payout_account'),
      required: true,
      href: '#payout',
    },
    {
      key: 'availability',
      label: issues('no_availability'),
      done: !has('no_availability'),
      required: true,
      href: '/ally/availability',
    },
    {
      key: 'avatar',
      label: p('suggestions.avatar'),
      done: view.avatarPath !== null,
      required: false,
      href: '/ally/photos',
    },
    {
      key: 'headline',
      label: p('suggestions.headline'),
      done: view.headline.es.trim() !== '' && view.headline.en.trim() !== '',
      required: false,
      href: '#headline_es',
    },
    {
      key: 'bilingual',
      label: p('suggestions.bilingual'),
      done: view.bio.es.trim() !== '' && view.bio.en.trim() !== '',
      required: false,
      href: '#bio',
    },
    {
      key: 'moreGallery',
      label: p('suggestions.moreGallery', { count: rules.ally.minGalleryPhotos + 3 }),
      done: view.galleryPaths.length >= rules.ally.minGalleryPhotos + 3,
      required: false,
      href: '/ally/photos',
    },
  ];

  const statusBadge = published ? (
    <Badge tone="success" dot>
      {p('status.published')}
    </Badge>
  ) : view.status === 'hidden' ? (
    <Badge tone="danger" dot>
      {p('status.hidden')}
    </Badge>
  ) : (
    <Badge tone="warning" dot>
      {p('status.draft')}
    </Badge>
  );

  return (
    <>
      <PageHeader
        title={t('title')}
        description={p('description')}
        actions={
          published ? (
            <Button asChild variant="secondary">
              <Link href={profilePath(view.type, view.slug, locale)}>
                <Eye aria-hidden="true" />
                {t('viewPublic')}
              </Link>
            </Button>
          ) : undefined
        }
      >
        <AllyTabs section="profile" />
      </PageHeader>

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
        <div className="space-y-6">
          <Card>
            <CardHeader>
              <div>
                <CardTitle className="flex flex-wrap items-center gap-2">
                  {t('checklistTitle')} {statusBadge}
                </CardTitle>
                <CardDescription>{published ? t('published') : t('notPublished')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              {view.status === 'hidden' && (
                <p className="mb-5 flex items-start gap-2 rounded-xl border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-ink">
                  <ShieldAlert className="mt-0.5 size-4 shrink-0 text-danger" aria-hidden="true" />
                  {t('hiddenByTeam')}
                </p>
              )}
              <QualityMeter
                items={quality}
                title={readiness.ready ? t('ready') : p('meterTitle')}
                scoreLabel={(score) => p('score', { score })}
                requiredLabel={p('required')}
                suggestedLabel={p('suggested')}
              />
            </CardContent>
            <CardFooter className="justify-end">
              {published ? (
                <form action={unpublishProfileAction.bind(null, locale)}>
                  <SubmitButton
                    label={t('unpublish')}
                    variant="secondary"
                    icon={<EyeOff aria-hidden="true" />}
                  />
                </form>
              ) : (
                view.status === 'approved' && (
                  <form action={publishProfileAction.bind(null, locale)}>
                    {readiness.ready ? (
                      <SubmitButton label={t('publish')} icon={<Rocket aria-hidden="true" />} />
                    ) : (
                      <Button
                        type="button"
                        variant="primary"
                        disabled
                        aria-describedby="publish-why"
                      >
                        <Rocket aria-hidden="true" />
                        {t('publish')}
                      </Button>
                    )}
                  </form>
                )
              )}
              {!published && !readiness.ready && (
                <p id="publish-why" className="w-full text-right text-xs text-stone">
                  {p('publishBlocked')}
                </p>
              )}
            </CardFooter>
          </Card>

          <form action={saveProfileAction.bind(null, locale)}>
            <Card>
              <CardHeader>
                <div>
                  <CardTitle>{p('publicProfile')}</CardTitle>
                  <CardDescription>{common('translateHint')}</CardDescription>
                </div>
              </CardHeader>
              <CardContent className="space-y-6">
                <div className="grid gap-4 md:grid-cols-2">
                  {(['es', 'en'] as const).map((lang) => (
                    <div key={lang}>
                      <Label htmlFor={`headline_${lang}`}>
                        {t('headline')} · {common(lang)}
                      </Label>
                      <Input
                        id={`headline_${lang}`}
                        name={`headline_${lang}`}
                        defaultValue={view.headline[lang]}
                        maxLength={160}
                      />
                    </div>
                  ))}
                </div>
                <div id="bio" className="grid scroll-mt-24 gap-4 md:grid-cols-2">
                  {(['es', 'en'] as const).map((lang) => (
                    <div key={lang}>
                      <Label htmlFor={`bio_${lang}`}>
                        {t('bio')} · {common(lang)}
                      </Label>
                      <Textarea
                        id={`bio_${lang}`}
                        name={`bio_${lang}`}
                        rows={8}
                        defaultValue={view.bio[lang]}
                      />
                      {lang === locale && (
                        <FieldHint>
                          {t('bioWords', { count: bioWords })} ·{' '}
                          {p('bioRange', {
                            min: rules.ally.bioWords.min,
                            max: rules.ally.bioWords.max,
                          })}
                        </FieldHint>
                      )}
                    </div>
                  ))}
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                  <div>
                    <Label htmlFor="languages">{t('languages')}</Label>
                    <Input
                      id="languages"
                      name="languages"
                      defaultValue={view.languages.join(', ')}
                    />
                  </div>
                  <div>
                    <Label htmlFor="maxEvents">{t('maxEvents')}</Label>
                    <Input
                      id="maxEvents"
                      name="maxEvents"
                      type="number"
                      min={1}
                      max={14}
                      defaultValue={view.maxEventsPerWeek}
                      required
                    />
                  </div>
                  <div>
                    <Label htmlFor="transport">{t('transport')}</Label>
                    <Input id="transport" name="transport" defaultValue={view.transport ?? ''} />
                  </div>
                  <div>
                    <Label htmlFor="certifications">{t('certifications')}</Label>
                    <Input
                      id="certifications"
                      name="certifications"
                      defaultValue={view.certifications ?? ''}
                    />
                  </div>
                </div>
                <div>
                  <Label htmlFor="specialConditions">{t('specialConditions')}</Label>
                  <Textarea
                    id="specialConditions"
                    name="specialConditions"
                    rows={2}
                    defaultValue={view.specialConditions ?? ''}
                  />
                </div>
                <fieldset id="zones" className="scroll-mt-24">
                  <legend className="mb-2 text-sm font-medium text-ink">{t('zones')}</legend>
                  <div className="flex flex-wrap gap-2">
                    {zones.map((zone) => (
                      <label
                        key={zone.id}
                        className="flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-line bg-white px-3.5 text-sm has-checked:border-brand-700 has-checked:bg-brand-50"
                      >
                        <input
                          type="checkbox"
                          name="zone"
                          value={zone.id}
                          defaultChecked={view.zoneIds.includes(zone.id)}
                          className="size-4 accent-brand-700"
                        />
                        {zone.name}
                      </label>
                    ))}
                  </div>
                </fieldset>
                <fieldset>
                  <legend className="mb-2 text-sm font-medium text-ink">{t('cuisines')}</legend>
                  <div className="flex flex-wrap gap-2">
                    {cuisines.map((cuisine) => (
                      <label
                        key={cuisine.id}
                        className="flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-line bg-white px-3.5 text-sm has-checked:border-brand-700 has-checked:bg-brand-50"
                      >
                        <input
                          type="checkbox"
                          name="cuisine"
                          value={cuisine.id}
                          defaultChecked={view.cuisineIds.includes(cuisine.id)}
                          className="size-4 accent-brand-700"
                        />
                        {cuisine.name[locale]}
                      </label>
                    ))}
                  </div>
                </fieldset>
              </CardContent>
              <CardFooter className="justify-between">
                <label className="flex items-center gap-2 text-sm text-ink">
                  <input type="checkbox" name="retranslate" className="size-4 accent-brand-700" />
                  {common('retranslate')}
                </label>
                <SubmitButton label={common('save')} />
              </CardFooter>
            </Card>
          </form>
        </div>

        <div>
          <form
            action={saveClabeAction.bind(null, locale)}
            id="payout"
            className="scroll-mt-24 xl:sticky xl:top-24"
          >
            <Card>
              <CardHeader>
                <div>
                  <CardTitle className="flex items-center gap-2">
                    <Landmark className="size-4 text-brand-700" aria-hidden="true" />
                    {t('payoutTitle')}
                  </CardTitle>
                  <CardDescription>
                    {p('payoutHint', {
                      rate: `${rules.commissionBps / 100} %`,
                      hours: rules.payoutDelayHours,
                    })}
                  </CardDescription>
                </div>
              </CardHeader>
              <CardContent className="space-y-3">
                {view.clabe ? (
                  <p className="rounded-xl bg-cream px-4 py-3 font-mono text-sm text-ink">
                    {t('clabeCurrent', { last: view.clabe.slice(-4) })}
                  </p>
                ) : (
                  <Badge tone="danger">{issues('no_payout_account')}</Badge>
                )}
                <div>
                  <Label htmlFor="clabe">{view.clabe ? p('clabeReplace') : t('clabe')}</Label>
                  <Input
                    id="clabe"
                    name="clabe"
                    inputMode="numeric"
                    autoComplete="off"
                    required
                    minLength={18}
                    maxLength={22}
                    className="font-mono"
                  />
                  <FieldHint>{p('clabeHint')}</FieldHint>
                </div>
              </CardContent>
              <CardFooter className="justify-end">
                <SubmitButton label={common('save')} variant="dark" />
              </CardFooter>
            </Card>
          </form>
        </div>
      </div>
    </>
  );
}
