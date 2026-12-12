'use client';

import { Loader2, Plus, Save, X } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useId, useState, useTransition, type ReactNode } from 'react';
import { toast } from 'sonner';
import type { SeoSettings } from '@/application/read-models/seo-admin';
import { MediaPicker } from '@/components/cms/media/media-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import { mediaPreviewAction, saveSettingsAction } from '@/web/seo/actions';
import type { SharePreviewImage } from '@/web/seo/form';
import { buildRobotsTxt } from '@/web/seo/robots';
import { useErrorMessage } from '../editor/parts';

type Draft = {
  -readonly [K in keyof SeoSettings]: K extends 'organization'
    ? { -readonly [O in keyof SeoSettings['organization']]: SeoSettings['organization'][O] }
    : SeoSettings[K];
};

/** Ajustes SEO del sitio (solo `admin`): nombre, separador, imagen por omisión, organización, robots, llms y verificaciones. */
export function SettingsForm({
  initial,
  images,
  siteUrl,
}: {
  initial: SeoSettings;
  images: { readonly defaultOg: SharePreviewImage | null; readonly logo: SharePreviewImage | null };
  siteUrl: string;
}) {
  const t = useTranslations('seo.admin.settings');
  const errorMessage = useErrorMessage();
  const [draft, setDraft] = useState<Draft>({
    ...initial,
    organization: { ...initial.organization, sameAs: [...initial.organization.sameAs] },
    verification: { google: '', bing: '', ...initial.verification },
  });
  const [defaultOg, setDefaultOg] = useState(images.defaultOg);
  const [logo, setLogo] = useState(images.logo);
  const [saving, startSaving] = useTransition();

  const set = <K extends keyof Draft>(key: K, value: Draft[K]) =>
    setDraft((d) => ({ ...d, [key]: value }));
  const setOrg = <K extends keyof Draft['organization']>(key: K, value: Draft['organization'][K]) =>
    setDraft((d) => ({ ...d, organization: { ...d.organization, [key]: value } }));
  const previewOf = async (mediaId: string | null) => {
    if (!mediaId) return null;
    const result = await mediaPreviewAction(mediaId);
    return result.ok ? result.value : null;
  };

  const save = () =>
    startSaving(async () => {
      const result = await saveSettingsAction({
        ...draft,
        organization: {
          ...draft.organization,
          sameAs: draft.organization.sameAs.filter((u) => u.trim()),
        },
        verification: Object.fromEntries(
          Object.entries(draft.verification).map(([engine, code]) => [engine, code.trim()]),
        ),
      });
      if (result.ok) toast.success(t('saved'));
      else toast.error(errorMessage(result.code, result.reason));
    });

  return (
    <div className="space-y-5">
      <div className="grid gap-5 xl:grid-cols-2">
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('site')}</CardTitle>
              <CardDescription className="mt-1">{t('siteHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            <Field label={t('siteName')} hint={t('siteNameHint')}>
              {(id) => (
                <Input
                  id={id}
                  value={draft.siteName}
                  maxLength={60}
                  onChange={(e) => set('siteName', e.target.value)}
                />
              )}
            </Field>
            <Field label={t('separator')} hint={t('separatorHint')}>
              {(id) => (
                <div className="flex flex-wrap gap-2">
                  {['·', '|', '–', '—', '-', '•'].map((sep) => (
                    <button
                      key={sep}
                      type="button"
                      aria-pressed={draft.separator === sep}
                      onClick={() => set('separator', sep)}
                      className={`size-10 rounded-lg border text-lg ${draft.separator === sep ? 'border-night bg-night text-cream' : 'border-line bg-white text-ink hover:border-brand-300'}`}
                    >
                      {sep}
                    </button>
                  ))}
                  <Input
                    id={id}
                    aria-label={t('separatorCustom')}
                    className="w-20"
                    value={draft.separator}
                    maxLength={3}
                    onChange={(e) => set('separator', e.target.value)}
                  />
                </div>
              )}
            </Field>
            <ImageSetting
              label={t('defaultOgImage')}
              hint={t('defaultOgImageHint')}
              image={defaultOg}
              mediaId={draft.defaultOgImageMediaId}
              onChange={async (mediaId) => {
                set('defaultOgImageMediaId', mediaId);
                setDefaultOg(await previewOf(mediaId));
              }}
            />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('organization')}</CardTitle>
              <CardDescription className="mt-1">{t('organizationHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('orgName')}>
                {(id) => (
                  <Input
                    id={id}
                    value={draft.organization.name}
                    maxLength={190}
                    onChange={(e) => setOrg('name', e.target.value)}
                  />
                )}
              </Field>
              <Field label={t('orgLegalName')}>
                {(id) => (
                  <Input
                    id={id}
                    value={draft.organization.legalName}
                    maxLength={190}
                    onChange={(e) => setOrg('legalName', e.target.value)}
                  />
                )}
              </Field>
              <Field label={t('orgUrl')}>
                {(id) => (
                  <Input
                    id={id}
                    type="url"
                    value={draft.organization.url}
                    placeholder={siteUrl}
                    maxLength={190}
                    onChange={(e) => setOrg('url', e.target.value)}
                  />
                )}
              </Field>
              <Field label={t('orgEmail')}>
                {(id) => (
                  <Input
                    id={id}
                    type="email"
                    value={draft.organization.email}
                    maxLength={190}
                    onChange={(e) => setOrg('email', e.target.value)}
                  />
                )}
              </Field>
              <Field label={t('orgPhone')}>
                {(id) => (
                  <Input
                    id={id}
                    type="tel"
                    value={draft.organization.phone}
                    maxLength={190}
                    onChange={(e) => setOrg('phone', e.target.value)}
                  />
                )}
              </Field>
            </div>
            <ImageSetting
              label={t('orgLogo')}
              hint={t('orgLogoHint')}
              image={logo}
              mediaId={draft.organization.logoMediaId}
              onChange={async (mediaId) => {
                setOrg('logoMediaId', mediaId);
                setLogo(await previewOf(mediaId));
              }}
            />
            <fieldset>
              <legend className="mb-1.5 text-sm font-medium text-ink">{t('sameAs')}</legend>
              <div className="space-y-2">
                {draft.organization.sameAs.map((url, index) => (
                  <div key={index} className="flex gap-2">
                    <Input
                      type="url"
                      value={url}
                      placeholder="https://instagram.com/chefconnectmx"
                      aria-label={t('sameAsItem', { number: index + 1 })}
                      onChange={(e) =>
                        setOrg(
                          'sameAs',
                          draft.organization.sameAs.map((u, i) =>
                            i === index ? e.target.value : u,
                          ),
                        )
                      }
                    />
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      aria-label={t('removeSameAs', { number: index + 1 })}
                      onClick={() =>
                        setOrg(
                          'sameAs',
                          draft.organization.sameAs.filter((_, i) => i !== index),
                        )
                      }
                    >
                      <X aria-hidden="true" />
                    </Button>
                  </div>
                ))}
              </div>
              {draft.organization.sameAs.length < 10 && (
                <Button
                  type="button"
                  variant="link"
                  size="sm"
                  className="mt-2"
                  onClick={() => setOrg('sameAs', [...draft.organization.sameAs, ''])}
                >
                  <Plus aria-hidden="true" />
                  {t('addSameAs')}
                </Button>
              )}
              <FieldHint>{t('sameAsHint')}</FieldHint>
            </fieldset>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('robots')}</CardTitle>
              <CardDescription className="mt-1">{t('robotsHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            <Field label={t('robotsTxt')} hint={t('robotsTxtHint')}>
              {(id) => (
                <Textarea
                  id={id}
                  rows={6}
                  spellCheck={false}
                  className="font-mono text-xs"
                  value={draft.robotsTxt}
                  maxLength={5000}
                  placeholder={'Disallow: /borradores/'}
                  onChange={(e) => set('robotsTxt', e.target.value)}
                />
              )}
            </Field>
            <div>
              <p className="mb-1.5 text-xs font-semibold tracking-[0.12em] text-stone uppercase">
                {t('robotsPreview')}
              </p>
              <pre className="max-h-64 overflow-auto rounded-xl border border-line bg-night p-3 text-[0.6875rem] leading-relaxed text-cream">
                {buildRobotsTxt(draft.robotsTxt, siteUrl)}
              </pre>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('llms')}</CardTitle>
              <CardDescription className="mt-1">{t('llmsHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            <Field label={t('llmsTxt')} hint={t('llmsTxtHint')}>
              {(id) => (
                <Textarea
                  id={id}
                  rows={8}
                  spellCheck={false}
                  className="font-mono text-xs"
                  value={draft.llmsTxt}
                  maxLength={20000}
                  placeholder={'# ChefConnectMX\n\n> …'}
                  onChange={(e) => set('llmsTxt', e.target.value)}
                />
              )}
            </Field>
            <a
              href="/llms.txt"
              target="_blank"
              rel="noopener"
              className="text-xs font-semibold text-brand-700 hover:underline"
            >
              {t('llmsOpen')}
            </a>
          </CardContent>
        </Card>

        <Card className="xl:col-span-2">
          <CardHeader>
            <div>
              <CardTitle>{t('verification')}</CardTitle>
              <CardDescription className="mt-1">{t('verificationHint')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            {(['google', 'bing'] as const).map((engine) => (
              <Field key={engine} label={t(`engines.${engine}`)} hint={t(`engineHints.${engine}`)}>
                {(id) => (
                  <Input
                    id={id}
                    value={draft.verification[engine] ?? ''}
                    maxLength={120}
                    spellCheck={false}
                    className="font-mono text-xs"
                    onChange={(e) =>
                      set('verification', {
                        ...draft.verification,
                        [engine]: e.target.value.replace(/[<>"]/g, ''),
                      })
                    }
                  />
                )}
              </Field>
            ))}
          </CardContent>
        </Card>
      </div>

      <div className="sticky bottom-4 z-10 flex items-center justify-end gap-3 rounded-2xl border border-line bg-white/95 px-4 py-3 shadow-sm backdrop-blur">
        <Button type="button" variant="primary" size="sm" onClick={save} disabled={saving}>
          {saving ? (
            <Loader2 className="animate-spin" aria-hidden="true" />
          ) : (
            <Save aria-hidden="true" />
          )}
          {t('save')}
        </Button>
      </div>
    </div>
  );
}

function Field({
  label,
  hint,
  children,
}: {
  label: string;
  hint?: string;
  children: (id: string) => ReactNode;
}) {
  const id = useId();
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      {children(id)}
      {hint && <FieldHint>{hint}</FieldHint>}
    </div>
  );
}

function ImageSetting({
  label,
  hint,
  image,
  mediaId,
  onChange,
}: {
  label: string;
  hint: string;
  image: SharePreviewImage | null;
  mediaId: string | null;
  onChange: (mediaId: string | null) => void | Promise<void>;
}) {
  const t = useTranslations('seo.admin.settings');
  return (
    <div>
      <p className="mb-1.5 text-sm font-medium text-ink">{label}</p>
      <div className="flex flex-wrap items-start gap-3">
        {image ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={image.url}
            alt=""
            className="h-16 w-[122px] rounded-lg border border-line bg-cream object-contain"
          />
        ) : (
          <div className="flex h-16 w-[122px] items-center justify-center rounded-lg border border-dashed border-line bg-cream px-2 text-center text-[0.6875rem] text-stone">
            {t('noImage')}
          </div>
        )}
        <div className="flex flex-col gap-2">
          <MediaPicker
            value={mediaId}
            onChange={(id) => void onChange(id)}
            accept="image"
            label={t('chooseImage')}
          />
          {mediaId && (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              className="self-start"
              onClick={() => void onChange(null)}
            >
              <X aria-hidden="true" />
              {t('removeImage')}
            </Button>
          )}
        </div>
      </div>
      <FieldHint>{hint}</FieldHint>
    </div>
  );
}
