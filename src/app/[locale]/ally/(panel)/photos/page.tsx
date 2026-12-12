import { ImagePlus, Trash2, Upload } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { AllyAvatar } from '@/components/ally-avatar';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { EmptyState } from '@/components/panel/empty-state';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { removePhotoAction, uploadPhotoAction } from '@/web/actions/studio';
import { requireStudio } from '@/web/panel/ally-studio';
import { mediaUrl } from '@/web/site';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.photos', 'panel.nav.profile']);

const ACCEPT = 'image/jpeg,image/png,image/webp';

/** Fotos del aliado: foto de perfil y galería (mínimo para publicar y máximo de 12), subida y retiro. */
export default async function AllyPhotosPage({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view } = await requireStudio(locale, '/ally/photos');

  const t = await getTranslations('studio.photos');
  const p = await getTranslations('panel.photos');
  const profile = await getTranslations('studio.profile');
  const { rules } = await getContainer();
  const enough = view.galleryPaths.length >= rules.ally.minGalleryPhotos;

  const uploadForm = (kind: 'avatar' | 'gallery') => (
    <form
      action={uploadPhotoAction.bind(null, locale, kind)}
      className="flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-line bg-cream/60 p-4"
    >
      <label className="min-w-0 flex-1">
        <span className="sr-only">{p(kind === 'avatar' ? 'chooseAvatar' : 'chooseGallery')}</span>
        <input
          type="file"
          name="file"
          accept={ACCEPT}
          required
          className="block w-full text-sm text-stone file:mr-3 file:rounded-lg file:border-0 file:bg-night file:px-3 file:py-2 file:text-sm file:font-semibold file:text-cream hover:file:bg-charcoal"
        />
      </label>
      <SubmitButton label={t('upload')} variant="secondary" icon={<Upload aria-hidden="true" />} />
    </form>
  );

  return (
    <>
      <PageHeader title={profile('title')} description={p('description')}>
        <AllyTabs section="profile" />
      </PageHeader>

      <div className="grid gap-6 xl:grid-cols-[360px_minmax(0,1fr)]">
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('avatar')}</CardTitle>
              <CardDescription>{p('avatarHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-5">
            <div className="flex justify-center">
              <AllyAvatar name={view.displayName} path={view.avatarPath} size={128} />
            </div>
            {uploadForm('avatar')}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div>
              <CardTitle className="flex flex-wrap items-center gap-2">
                {t('gallery')}
                <Badge tone={enough ? 'success' : 'warning'}>
                  {p('count', {
                    count: view.galleryPaths.length,
                    min: rules.ally.minGalleryPhotos,
                  })}
                </Badge>
              </CardTitle>
              <CardDescription>{t('galleryHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-5">
            {view.galleryPaths.length === 0 ? (
              <EmptyState
                compact
                icon={ImagePlus}
                title={t('empty')}
                description={p('emptyHint')}
              />
            ) : (
              <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                {view.galleryPaths.map((path, index) => (
                  <li
                    key={path}
                    className="group relative overflow-hidden rounded-xl border border-line"
                  >
                    {/* eslint-disable-next-line @next/next/no-img-element -- fotos de usuarios con URL firmada o local: no se optimizan */}
                    <img
                      src={mediaUrl(path) ?? ''}
                      alt={p('photoAlt', { number: index + 1 })}
                      className="aspect-square w-full object-cover"
                    />
                    <form
                      action={removePhotoAction.bind(null, locale, path)}
                      className="absolute inset-x-2 bottom-2 flex justify-end"
                    >
                      <SubmitButton
                        label={t('remove')}
                        variant="danger"
                        size="sm"
                        icon={<Trash2 aria-hidden="true" />}
                      />
                    </form>
                  </li>
                ))}
              </ul>
            )}
            {uploadForm('gallery')}
          </CardContent>
        </Card>
      </div>
    </>
  );
}
