import { getLocale, getTranslations } from 'next-intl/server';
import { loadConfig } from '@/config/env';
import type { Locale } from '@/domain/shared/types';
import { logoutAction } from '@/web/actions/auth';
import { sectionHref } from '@/web/cms/paths';
import { loadSiteGlobals } from '@/web/cms/site-globals';
import { getSessionUser } from '@/web/session';
import { siteUrl } from '@/web/site';
import { AnnouncementBar } from './announcement-bar';
import { HeaderBar, type HeaderLink } from './header-bar';
import type { ImageRef } from './photo';
import type { MenuLink } from './menu-overlay';
import { ALLY_TYPE_PHOTOS, photo } from './photos';

/**
 * Foto de cada destino conocido del menú superpuesto (la misma con menú en código o del CMS): la del oficio, la de la página
 * o una de la bahía; nunca la misma foto repetida.
 */
const MENU_PHOTOS: Readonly<Record<string, ImageRef | null>> = {
  '/allies?type=chef': photo(ALLY_TYPE_PHOTOS.chef, ''),
  '/allies?type=mixologist': photo(ALLY_TYPE_PHOTOS.mixologist, ''),
  '/allies?type=sommelier': photo(ALLY_TYPE_PHOTOS.sommelier, ''),
  '/#zonas': photo('vallartaMalecon', ''),
  '/#ocasiones': photo('newYearChampagne', ''),
  '/how-it-works': photo('archSunset', ''),
  '/guarantee': photo('setTable', ''),
  '/become-an-ally': photo('kitchenFire', ''),
  '/faq': photo('cocktailSpotlight', ''),
};
/** Destinos que agregue el CMS al menú: fotos del registro en orden. */
const CYCLE: readonly ImageRef[] = [
  photo('longTable', ''),
  photo('candlelitGlasses', ''),
  photo('terraceCandle', ''),
  photo('homeDinnerTable', ''),
];

/**
 * Encabezado de la marca: barra dorada del aviso y el encabezado con menú superpuesto. El menú, el acceso destacado y el
 * contacto salen de los globales del CMS (`header`, `contact`) con respaldo a la navegación en código si no hay API o el
 * global no existe. Los enlaces de la cuenta dependen del rol: comensal (mis reservas), aliado, edición o administración
 * (su panel).
 */
export async function SiteHeader() {
  const locale = (await getLocale()) as Locale;
  const nav = await getTranslations('nav');
  const t = await getTranslations('site');
  const panel = await getTranslations('cms.site.panel');
  const user = await getSessionUser();
  const { env } = loadConfig();
  const globals = await loadSiteGlobals(locale);
  const origin = siteUrl();

  // El equipo (administración y edición de contenido) y los aliados ya tienen su lugar: no se les invita a ser aliados.
  const canApply = user === null || user.role === 'diner';

  const primary: HeaderLink[] = [
    { href: '/allies', type: 'chef', label: t('links.chefs') },
    { href: '/allies', type: 'mixologist', label: t('links.mixologists') },
    { href: '/allies', type: 'sommelier', label: t('links.sommeliers') },
  ];

  // Con sesión, el acceso rápido lleva al panel de cada rol (nunca "iniciar sesión / crear cuenta").
  const account: MenuLink[] =
    user?.role === 'diner'
      ? [{ href: '/bookings', label: nav('bookings') }]
      : user?.role === 'ally'
        ? [{ href: '/ally', label: panel('ally') }]
        : user?.role === 'admin'
          ? [{ href: '/admin', label: panel('admin') }]
          : user?.role === 'editor'
            ? [{ href: '/admin/cms', label: panel('editor') }]
            : [
                { href: '/login', label: nav('login') },
                { href: '/register', label: nav('register') },
              ];

  const header = globals.header;
  const cta =
    header && header.cta.label && header.cta.href
      ? { label: header.cta.label, href: sectionHref(header.cta.href, locale, origin) }
      : null;
  const quick: HeaderLink[] = [
    ...(cta ? [cta] : canApply ? [{ href: '/become-an-ally', label: t('links.becomeAlly') }] : []),
    account[0]!,
  ];

  const codeLinks: MenuLink[] = [
    { href: '/allies?type=chef', label: t('links.chefs') },
    { href: '/allies?type=mixologist', label: t('links.mixologists') },
    { href: '/allies?type=sommelier', label: t('links.sommeliers') },
    { href: '/#zonas', label: t('links.zones') },
    { href: '/#ocasiones', label: t('links.occasions') },
    { href: '/how-it-works', label: t('links.howItWorks') },
    { href: '/guarantee', label: t('links.guarantee') },
    ...(canApply ? [{ href: '/become-an-ally', label: t('links.becomeAlly') }] : []),
    { href: '/faq', label: t('links.faq') },
  ];
  const cmsLinks: MenuLink[] | null =
    header && header.menu.length > 0
      ? header.menu
          .flatMap((item) => [item, ...item.children])
          .filter((item) => canApply || item.href !== '/become-an-ally')
          .map((item) => ({ href: sectionHref(item.href, locale, origin), label: item.label }))
      : null;
  const links: MenuLink[] = (cmsLinks ?? codeLinks).map((link, i) => ({
    ...link,
    photo: link.href in MENU_PHOTOS ? MENU_PHOTOS[link.href]! : CYCLE[i % CYCLE.length]!,
  }));

  const contact = globals.contact;
  return (
    <>
      <AnnouncementBar announcement={globals.announcement} canApply={canApply} />
      <HeaderBar
        labels={{ main: nav('main'), home: t('header.home'), menu: nav('menu') }}
        primary={primary}
        quick={quick}
        menu={{
          labels: {
            title: t('menu.title'),
            close: t('menu.close'),
            home: t('header.home'),
            contact: t('menu.contact'),
            account: t('menu.account'),
          },
          links,
          account,
          contact: {
            email: contact?.email || env.SUPPORT_EMAIL,
            whatsapp: contact?.whatsapp || env.WHATSAPP_NUMBER || null,
          },
          logout: user ? { action: logoutAction.bind(null, locale), label: nav('logout') } : null,
          fallbackPhoto: photo('chefAndMixologist', ''),
        }}
      />
    </>
  );
}
