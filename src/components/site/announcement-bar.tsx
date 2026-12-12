import { getLocale, getTranslations } from 'next-intl/server';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { announcementVisible, type AnnouncementGlobal } from '@/web/cms/globals';
import { sectionHref } from '@/web/cms/paths';
import { siteUrl } from '@/web/site';
import { SmartLink } from './smart-link';

const BAR =
  'flex min-h-(--announce-h) items-center justify-center gap-2 bg-brand-500 px-4 py-1 text-center text-[0.6875rem] font-semibold tracking-[0.1em] whitespace-nowrap text-night uppercase sm:text-[0.6875rem] sm:tracking-[0.14em]';

/**
 * Barra dorada del aviso (texto negro sobre dorado: contraste). Con el global `announcement` del CMS se muestra su texto y
 * enlace solo si está encendido y dentro de su vigencia; sin global (sin API o nunca publicado), el lema en código.
 */
export async function AnnouncementBar({
  announcement,
  canApply,
}: {
  announcement: AnnouncementGlobal | null;
  canApply: boolean;
}) {
  const nav = await getTranslations('nav');

  if (announcement) {
    if (!announcementVisible(announcement, new Date())) return null;
    const locale = (await getLocale()) as Locale;
    const href = announcement.href ? sectionHref(announcement.href, locale, siteUrl()) : '';
    return (
      <p className={BAR}>
        <span className="truncate">{announcement.text}</span>
        {href && announcement.linkLabel && (
          <span className="hidden items-center gap-2 sm:inline-flex">
            <span aria-hidden="true">·</span>
            <SmartLink href={href} className="link-draw">
              {announcement.linkLabel}
            </SmartLink>
          </span>
        )}
      </p>
    );
  }

  return (
    <p className={BAR}>
      <span>{nav('announce')}</span>
      {canApply && (
        <span className="hidden items-center gap-2 sm:inline-flex">
          <span aria-hidden="true">·</span>
          <Link href="/become-an-ally" className="link-draw">
            {nav('announceCta')}
          </Link>
        </span>
      )}
    </p>
  );
}
