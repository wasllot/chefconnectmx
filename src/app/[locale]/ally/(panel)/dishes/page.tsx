import { Archive, Pencil, Soup } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { EmptyState } from '@/components/panel/empty-state';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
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
import { Input, Label, NativeSelect, Textarea } from '@/components/ui/field';
import { DISH_CATEGORIES } from '@/domain/ally/ally-type';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { archiveDishAction, saveDishAction } from '@/web/actions/studio';
import { requireStudio } from '@/web/panel/ally-studio';
import { first, type SearchParams } from '@/web/panel/table-query';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.dishes', 'panel.nav.menu']);

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/**
 * Menú · platillos: alta y edición bilingüe (con traducción asistida) y archivo, agrupados por categoría. Los paquetes
 * se arman con estos platillos.
 */
export default async function AllyDishesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view } = await requireStudio(locale, '/ally/dishes');
  const query = await searchParams;

  const t = await getTranslations('studio.dishes');
  const p = await getTranslations('panel.menu');
  const common = await getTranslations('studio.common');
  const editing = view.dishes.find((d) => d.id === first(query['edit'])) ?? null;

  return (
    <>
      <PageHeader title={p('title')} description={p('dishesDescription')}>
        <AllyTabs section="menu" />
      </PageHeader>

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
        <section aria-labelledby="dishes-title" className="order-2 xl:order-1">
          <SectionTitle
            id="dishes-title"
            title={t('title')}
            description={p('dishCount', { count: view.dishes.length })}
          />
          {view.dishes.length === 0 ? (
            <EmptyState icon={Soup} title={t('empty')} />
          ) : (
            <div className="space-y-6">
              {DISH_CATEGORIES.map((category) => {
                const dishes = view.dishes.filter((d) => d.category === category);
                if (dishes.length === 0) return null;
                return (
                  <Card key={category}>
                    <CardHeader>
                      <CardTitle className="flex items-center gap-2">
                        {t(`categories.${category}`)} <Badge>{dishes.length}</Badge>
                      </CardTitle>
                    </CardHeader>
                    <ul className="mt-3">
                      {dishes.map((dish) => (
                        <li
                          key={dish.id}
                          className="flex flex-wrap items-center gap-3 border-t border-line/70 px-5 py-3 sm:px-6"
                        >
                          <div className="min-w-0 flex-1">
                            <p className="font-medium text-ink">
                              {pickLocalized(dish.name, locale)}
                            </p>
                            {(dish.description.es || dish.description.en) && (
                              <p className="truncate text-sm text-stone">
                                {pickLocalized(dish.description, locale)}
                              </p>
                            )}
                          </div>
                          <Button asChild size="sm" variant="ghost">
                            <Link href={{ pathname: '/ally/dishes', query: { edit: dish.id } }}>
                              <Pencil aria-hidden="true" />
                              {t('edit')}
                            </Link>
                          </Button>
                          <form action={archiveDishAction.bind(null, locale, dish.id)}>
                            <SubmitButton
                              label={t('archive')}
                              size="sm"
                              variant="ghost"
                              icon={<Archive aria-hidden="true" />}
                            />
                          </form>
                        </li>
                      ))}
                    </ul>
                  </Card>
                );
              })}
            </div>
          )}
        </section>

        <form
          key={editing?.id ?? 'new'}
          action={saveDishAction.bind(null, locale, editing?.id ?? null)}
          className="order-1 xl:order-2"
        >
          <Card className="xl:sticky xl:top-24">
            <CardHeader>
              <div>
                <CardTitle>{editing ? t('edit') : t('new')}</CardTitle>
                <CardDescription>{common('translateHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              <div>
                <Label htmlFor="category">{t('category')}</Label>
                <NativeSelect
                  id="category"
                  name="category"
                  defaultValue={editing?.category ?? 'main'}
                >
                  {DISH_CATEGORIES.map((category) => (
                    <option key={category} value={category}>
                      {t(`categories.${category}`)}
                    </option>
                  ))}
                </NativeSelect>
              </div>
              {(['es', 'en'] as const).map((lang) => (
                <div key={lang} className="space-y-3 rounded-xl border border-line p-3">
                  <p className="text-xs font-semibold tracking-wide text-stone uppercase">
                    {common(lang)}
                  </p>
                  <div>
                    <Label htmlFor={`name_${lang}`}>{t('name')}</Label>
                    <Input
                      id={`name_${lang}`}
                      name={`name_${lang}`}
                      defaultValue={editing?.name[lang] ?? ''}
                      maxLength={120}
                    />
                  </div>
                  <div>
                    <Label htmlFor={`description_${lang}`}>{t('description')}</Label>
                    <Textarea
                      id={`description_${lang}`}
                      name={`description_${lang}`}
                      rows={2}
                      defaultValue={editing?.description[lang] ?? ''}
                      maxLength={500}
                    />
                  </div>
                </div>
              ))}
              <label className="flex items-center gap-2 text-sm text-ink">
                <input type="checkbox" name="retranslate" className="size-4 accent-brand-700" />
                {common('retranslate')}
              </label>
            </CardContent>
            <CardFooter className="justify-end">
              {editing && (
                <Button asChild variant="ghost">
                  <Link href="/ally/dishes">{common('back')}</Link>
                </Button>
              )}
              <SubmitButton label={common('save')} />
            </CardFooter>
          </Card>
        </form>
      </div>
    </>
  );
}
