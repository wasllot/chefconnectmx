'use client';

import {
  ChevronRight,
  Command as CommandIcon,
  ExternalLink,
  LogOut,
  Menu,
  MoreHorizontal,
  PanelLeftClose,
  PanelLeftOpen,
  Search,
  UserRound,
} from 'lucide-react';
import Image from 'next/image';
import { useTranslations } from 'next-intl';
import { NuqsAdapter } from 'nuqs/adapters/next/app';
import { Dialog as DialogPrimitive } from 'radix-ui';
import { Suspense, useState, useTransition, type ReactNode } from 'react';
import type { UserRole } from '@/application/actor';
import { LanguageSwitcher } from '@/components/language-switcher';
import { cn } from '@/components/ui/cn';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipProvider } from '@/components/ui/tooltip';
import { Link, usePathname } from '@/i18n/navigation';
import { CommandPalette, type PaletteAction } from './command-palette';
import {
  CRUMB_KEYS,
  isActive,
  SUBPAGE_CRUMBS,
  visibleNav,
  type PanelArea,
  type PanelNavGroup,
  type PanelNavItem,
} from './nav-config';
import { PANEL_ICONS } from './panel-icons';
import { PanelFlash, PanelToaster } from './panel-flash';

export const SIDEBAR_COOKIE = 'cc_panel_sidebar';

export interface PanelShellProps {
  readonly area: PanelArea;
  readonly role: UserRole;
  readonly user: { readonly name: string; readonly email: string };
  /** Números junto a cada sección (`queue`, `requests`…). */
  readonly badges?: Readonly<Partial<Record<string, number>>>;
  readonly collapsed?: boolean;
  readonly publicProfileHref?: string | null;
  readonly actions?: readonly PaletteAction[];
  readonly logout: () => Promise<void>;
  readonly children: ReactNode;
}

/**
 * Marco de los paneles: barra lateral noche con acentos dorados (colapsable; cajón en móvil), barra superior con migas,
 * paleta ⌘K, idioma y cuenta, y el área de contenido clara. En móvil, las secciones principales van en una barra
 * inferior de pestañas. Marca la página con `data-panel-shell` para que `panel.css` oculte el encabezado y el pie del
 * sitio público (el panel es una herramienta de trabajo a pantalla completa).
 */
export function PanelShell({
  area,
  role,
  user,
  badges = {},
  collapsed: initiallyCollapsed = false,
  publicProfileHref = null,
  actions = [],
  logout,
  children,
}: PanelShellProps) {
  const t = useTranslations('panel');
  const pathname = usePathname();
  const groups = visibleNav(area, role);
  // Inicio del área: el editor solo tiene Contenido, Medios y SEO.
  const home = area === 'ally' ? '/ally/today' : role === 'editor' ? '/admin/cms' : '/admin';
  const [collapsed, setCollapsed] = useState(initiallyCollapsed);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);

  const toggleCollapsed = () => {
    const next = !collapsed;
    setCollapsed(next);
    document.cookie = `${SIDEBAR_COOKIE}=${next ? 'collapsed' : 'expanded'}; path=/; max-age=31536000; samesite=lax`;
  };

  // Pestañas de la barra inferior: las marcadas para móvil; si el rol no ve ninguna (el editor solo tiene Contenido,
  // Medios y SEO), sus primeras cuatro secciones, para que la barra no quede solo con «Más».
  const visibleItems = groups.flatMap((g) => g.items);
  const flagged = visibleItems.filter((item) => item.mobile);
  const mobileItems = flagged.length > 0 ? flagged : visibleItems.slice(0, 4);

  return (
    <NuqsAdapter>
      <TooltipProvider>
        <div
          data-panel-shell={area}
          className="panel-shell flex min-h-dvh bg-cream text-ink"
          data-collapsed={collapsed}
        >
          <a href="#panel-content" className="panel-skip">
            {t('shell.skip')}
          </a>

          {/* Barra lateral (escritorio) */}
          <aside
            aria-label={t('shell.sidebar')}
            className={cn(
              'panel-sidebar tone-dark sticky top-0 hidden h-dvh shrink-0 flex-col bg-night text-cream lg:flex',
              collapsed ? 'w-[76px]' : 'w-[264px]',
            )}
          >
            <SidebarBrand area={area} home={home} collapsed={collapsed} />
            <SidebarNav groups={groups} pathname={pathname} badges={badges} collapsed={collapsed} />
            <div className="mt-auto border-t border-cream/10 p-3">
              <button
                type="button"
                onClick={toggleCollapsed}
                aria-pressed={collapsed}
                className="panel-side-link w-full"
              >
                {collapsed ? (
                  <PanelLeftOpen aria-hidden="true" />
                ) : (
                  <PanelLeftClose aria-hidden="true" />
                )}
                <span className={cn(collapsed && 'sr-only')}>
                  {collapsed ? t('shell.expand') : t('shell.collapse')}
                </span>
              </button>
            </div>
          </aside>

          {/* Cajón (móvil y tableta) */}
          <DialogPrimitive.Root open={drawerOpen} onOpenChange={setDrawerOpen}>
            <DialogPrimitive.Portal>
              <DialogPrimitive.Overlay className="panel-overlay fixed inset-0 z-50 bg-night/60 lg:hidden" />
              <DialogPrimitive.Content
                className="panel-drawer tone-dark fixed inset-y-0 left-0 z-50 flex w-[min(84vw,300px)] flex-col bg-night text-cream shadow-2xl outline-none lg:hidden"
                aria-describedby={undefined}
                // El cajón se cierra al elegir un destino.
                onClick={(event) => {
                  if ((event.target as HTMLElement).closest('a')) setDrawerOpen(false);
                }}
              >
                <DialogPrimitive.Title className="sr-only">
                  {t('shell.sidebar')}
                </DialogPrimitive.Title>
                <SidebarBrand area={area} home={home} collapsed={false} />
                <SidebarNav groups={groups} pathname={pathname} badges={badges} collapsed={false} />
                <div className="mt-auto border-t border-cream/10 p-4">
                  <LanguageSwitcher className="text-cream" />
                </div>
              </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
          </DialogPrimitive.Root>

          <div className="flex min-w-0 flex-1 flex-col">
            <header className="panel-topbar sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-line bg-white/85 px-3 backdrop-blur-md sm:gap-3 sm:px-6">
              <button
                type="button"
                onClick={() => setDrawerOpen(true)}
                className="panel-icon-button lg:hidden"
                aria-label={t('shell.openMenu')}
              >
                <Menu aria-hidden="true" />
              </button>
              <Breadcrumbs area={area} home={home} groups={groups} pathname={pathname} />
              <div className="ml-auto flex items-center gap-1.5 sm:gap-3">
                <button
                  type="button"
                  onClick={() => setPaletteOpen(true)}
                  className="panel-search-button"
                  aria-keyshortcuts="Meta+K Control+K"
                >
                  <Search aria-hidden="true" className="size-4" />
                  {/* En móvil solo se ve la lupa: el texto queda para lectores de pantalla (axe: button-name). */}
                  <span className="sr-only md:not-sr-only">{t('shell.search')}</span>
                  <kbd className="hidden items-center gap-0.5 rounded-md border border-line bg-cream px-1.5 py-0.5 text-[0.6875rem] font-semibold text-stone md:inline-flex">
                    <CommandIcon className="size-3" aria-hidden="true" />K
                  </kbd>
                </button>
                <Suspense>
                  <LanguageSwitcher className="hidden text-ink sm:flex" />
                </Suspense>
                <UserMenu
                  user={user}
                  role={role}
                  logout={logout}
                  publicProfileHref={publicProfileHref}
                />
              </div>
            </header>

            <div id="panel-content" tabIndex={-1} className="panel-content flex-1 outline-none">
              <div className="mx-auto w-full max-w-[1440px] px-4 pt-6 pb-28 sm:px-6 lg:px-10 lg:pt-8 lg:pb-16">
                {children}
              </div>
            </div>
          </div>

          {/* Barra inferior de pestañas (móvil) */}
          <nav
            aria-label={t('shell.mobileNav')}
            className="panel-tabbar tone-dark fixed inset-x-0 bottom-0 z-40 grid border-t border-cream/10 bg-night/95 pb-[env(safe-area-inset-bottom)] text-cream backdrop-blur-md lg:hidden"
            style={{ gridTemplateColumns: `repeat(${mobileItems.length + 1}, minmax(0, 1fr))` }}
          >
            {mobileItems.map((item) => {
              const Icon = PANEL_ICONS[item.icon];
              const active = isActive(item, pathname);
              const badge = badges[item.key] ?? 0;
              return (
                <Link
                  key={item.key}
                  href={item.href}
                  aria-current={active ? 'page' : undefined}
                  className="panel-tab"
                >
                  <span className="relative">
                    <Icon aria-hidden="true" />
                    {badge > 0 && <span className="panel-tab-dot" aria-hidden="true" />}
                  </span>
                  <span className="truncate">{t(`nav.${item.key}`)}</span>
                  {badge > 0 && <span className="sr-only">({badge})</span>}
                </Link>
              );
            })}
            <button type="button" onClick={() => setDrawerOpen(true)} className="panel-tab">
              <MoreHorizontal aria-hidden="true" />
              <span>{t('shell.more')}</span>
            </button>
          </nav>

          <CommandPalette
            area={area}
            groups={groups}
            actions={actions}
            open={paletteOpen}
            onOpenChange={setPaletteOpen}
          />
          <PanelToaster />
          <Suspense>
            <PanelFlash />
          </Suspense>
        </div>
      </TooltipProvider>
    </NuqsAdapter>
  );
}

function SidebarBrand({
  area,
  home,
  collapsed,
}: {
  area: PanelArea;
  home: string;
  collapsed: boolean;
}) {
  const t = useTranslations('panel');
  return (
    <div
      className={cn(
        'flex h-16 shrink-0 items-center border-b border-cream/10',
        collapsed ? 'justify-center px-2' : 'gap-3 px-5',
      )}
    >
      <Link
        href={home}
        className="flex min-h-11 items-center gap-3 rounded-lg"
        aria-label={t(`shell.area.${area}`)}
      >
        {collapsed ? (
          <Image src="/brand/pin.png" alt="" width={160} height={167} className="h-8 w-auto" />
        ) : (
          <Image src="/brand/logo.png" alt="" width={600} height={207} className="h-8 w-auto" />
        )}
      </Link>
      {!collapsed && (
        <span className="ml-auto rounded-full border border-brand-500/40 px-2 py-0.5 text-[0.625rem] font-semibold tracking-[0.14em] text-brand-300 uppercase">
          {t(`shell.areaShort.${area}`)}
        </span>
      )}
    </div>
  );
}

function SidebarNav({
  groups,
  pathname,
  badges,
  collapsed,
}: {
  groups: readonly PanelNavGroup[];
  pathname: string;
  badges: Readonly<Partial<Record<string, number>>>;
  collapsed: boolean;
}) {
  const t = useTranslations('panel');
  return (
    <nav aria-label={t('shell.mainNav')} className="panel-scroll flex-1 overflow-y-auto px-3 py-4">
      {groups.map((group) => (
        <div key={group.key} className="mb-5 last:mb-0">
          <p
            className={cn(
              'mb-1.5 px-3 text-[0.6875rem] font-semibold tracking-[0.16em] text-cream/55 uppercase',
              collapsed && 'sr-only',
            )}
          >
            {t(`navGroups.${group.key}`)}
          </p>
          <ul className="space-y-0.5">
            {group.items.map((item) => (
              <li key={item.key}>
                <SidebarLink
                  item={item}
                  active={isActive(item, pathname)}
                  badge={badges[item.key] ?? 0}
                  collapsed={collapsed}
                />
              </li>
            ))}
          </ul>
        </div>
      ))}
    </nav>
  );
}

function SidebarLink({
  item,
  active,
  badge,
  collapsed,
}: {
  item: PanelNavItem;
  active: boolean;
  badge: number;
  collapsed: boolean;
}) {
  const t = useTranslations('panel');
  const Icon = PANEL_ICONS[item.icon];
  const label = t(`nav.${item.key}`);
  const link = (
    <Link
      href={item.href}
      aria-current={active ? 'page' : undefined}
      className={cn('panel-side-link', collapsed && 'justify-center px-0')}
    >
      <Icon aria-hidden="true" />
      <span className={cn('flex-1 truncate', collapsed && 'sr-only')}>{label}</span>
      {badge > 0 &&
        (collapsed ? (
          <>
            <span className="panel-side-dot" aria-hidden="true" />
            <span className="sr-only">({badge})</span>
          </>
        ) : (
          <span className="panel-side-badge">
            {badge > 99 ? '99+' : badge}
            <span className="sr-only"> {t('shell.pending')}</span>
          </span>
        ))}
    </Link>
  );
  return collapsed ? (
    <Tooltip content={label} side="right">
      {link}
    </Tooltip>
  ) : (
    link
  );
}

/** Segmento de `/admin/seo/<segmento>` → su pestaña en `seo.nav`. */
const SEO_SECTIONS: Readonly<
  Partial<Record<string, 'entities' | 'redirects' | 'notFound' | 'templates' | 'settings'>>
> = {
  entities: 'entities',
  redirects: 'redirects',
  'not-found': 'notFound',
  templates: 'templates',
  settings: 'settings',
};

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** Vista de solo lectura del panel de un aliado: `/admin/allies/<allyId>/<pantalla>`. */
const ALLY_VIEW = /^\/admin\/allies\/([0-9a-f-]{36})(?:\/(today|calendar|earnings|reviews))?\/?$/i;

function Breadcrumbs({
  area,
  home,
  groups,
  pathname,
}: {
  area: PanelArea;
  home: string;
  groups: readonly PanelNavGroup[];
  pathname: string;
}) {
  const t = useTranslations('panel');
  const seoNav = useTranslations('seo.nav');
  const cmsPages = useTranslations('cms.pages');
  const items = groups.flatMap((g) => g.items);
  const current = items.find((item) => isActive(item, pathname));
  const crumbs: { label: string; href?: string }[] = [
    { label: t(`shell.area.${area}`), href: home },
  ];
  if (current && !(area === 'admin' && current.href === '/admin')) {
    crumbs.push({ label: t(`nav.${current.key}`), href: current.href });
  }
  const sub = Object.entries(SUBPAGE_CRUMBS).find(
    ([path]) => pathname === path || pathname.startsWith(`${path}/`),
  );
  const allyView = area === 'admin' ? ALLY_VIEW.exec(pathname) : null;
  if (sub) crumbs.push({ label: t(`crumbs.${sub[1]}`), href: sub[0] });
  else if (allyView) {
    // Administración › Aliados › Panel del aliado › Hoy (el nombre del aliado va en la barra de la vista).
    const [, allyId, section] = allyView;
    crumbs.push({ label: t('crumbs.allyPanel'), href: `/admin/allies/${allyId}/today` });
    if (section) {
      crumbs.push({
        label: t(`nav.${section.toLowerCase() as 'today' | 'calendar' | 'earnings' | 'reviews'}`),
      });
    }
  } else if (current && pathname.startsWith(`${current.href}/`)) {
    const rest = decodeURIComponent(pathname.slice(current.href.length + 1).split('/')[0] ?? '');
    const known = CRUMB_KEYS.find((key) => key === rest);
    // Subsecciones de SEO y Contenido: los mismos nombres que sus pestañas; el editor de una página es «Editar».
    const seoSection = current.href === '/admin/seo' ? SEO_SECTIONS[rest] : undefined;
    const section = seoSection
      ? seoNav(seoSection)
      : current.href === '/admin/cms' && rest === 'globals'
        ? cmsPages('globals')
        : current.href === '/admin/cms' && UUID.test(rest)
          ? cmsPages('edit')
          : null;
    const sectionHref = `${current.href}/${rest}`;
    crumbs.push(
      known
        ? { label: t(`crumbs.${known}`) }
        : section
          ? { label: section, ...(pathname !== sectionHref ? { href: sectionHref } : {}) }
          : { label: rest },
    );
  }
  if (area === 'ally' && /^\/ally\/packages\/[0-9a-f-]{36}$/.test(pathname)) {
    crumbs[crumbs.length - 1] = { label: t('crumbs.editPackage') };
  }

  return (
    <nav aria-label={t('shell.breadcrumb')} className="min-w-0">
      <ol className="flex min-w-0 items-center gap-1.5 text-sm">
        {crumbs.map((crumb, index) => {
          const last = index === crumbs.length - 1;
          return (
            <li
              key={`${crumb.label}-${index}`}
              className={cn('flex min-w-0 items-center gap-1.5', index === 0 && 'max-sm:hidden')}
            >
              {index > 0 && (
                <ChevronRight
                  className={cn('size-3.5 shrink-0 text-stone/60', index === 1 && 'max-sm:hidden')}
                  aria-hidden="true"
                />
              )}
              {last || !crumb.href ? (
                <span
                  aria-current={last ? 'page' : undefined}
                  className={cn('truncate', last ? 'font-semibold text-ink' : 'text-stone')}
                >
                  {crumb.label}
                </span>
              ) : (
                <Link href={crumb.href} className="truncate text-stone hover:text-ink">
                  {crumb.label}
                </Link>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}

function UserMenu({
  user,
  role,
  logout,
  publicProfileHref,
}: {
  user: PanelShellProps['user'];
  role: UserRole;
  logout: () => Promise<void>;
  publicProfileHref: string | null;
}) {
  const t = useTranslations('panel');
  const [signingOut, startSignOut] = useTransition();
  const initials = user.name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('');
  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        className="flex items-center gap-2 rounded-full p-0.5 outline-none focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:ring-offset-2"
        // Empieza con las iniciales que se ven: quien navega por voz dice lo que lee (WCAG 2.5.3, axe: label-content-name-mismatch).
        aria-label={initials ? `${initials} · ${t('shell.account')}` : t('shell.account')}
      >
        <span
          aria-hidden="true"
          className="flex size-9 items-center justify-center rounded-full bg-night text-xs font-semibold tracking-wide text-brand-300"
        >
          {initials || <UserRound className="size-4" />}
        </span>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-64">
        <DropdownMenuLabel className="normal-case">
          <span className="block truncate text-sm font-semibold tracking-normal text-ink">
            {user.name}
          </span>
          <span className="block truncate text-xs font-normal tracking-normal text-stone">
            {user.email}
          </span>
          <span className="mt-1.5 inline-block rounded-full bg-brand-50 px-2 py-0.5 text-[0.6875rem] font-semibold tracking-normal text-brand-800">
            {t(`roles.${role}`)}
          </span>
        </DropdownMenuLabel>
        <DropdownMenuSeparator />
        {publicProfileHref && (
          <DropdownMenuItem asChild>
            <Link href={publicProfileHref}>
              <UserRound aria-hidden="true" />
              {t('shell.publicProfile')}
            </Link>
          </DropdownMenuItem>
        )}
        <DropdownMenuItem asChild>
          <Link href="/">
            <ExternalLink aria-hidden="true" />
            {t('shell.viewSite')}
          </Link>
        </DropdownMenuItem>
        <DropdownMenuSeparator />
        {/*
          La acción se llama desde `onSelect` y no con un botón de envío dentro de un formulario: al elegir un elemento,
          el menú se cierra y desmonta su contenido, así que el formulario desaparecía antes de enviarse. Se deja el menú
          abierto (`preventDefault`) mientras la acción redirige.
        */}
        <DropdownMenuItem
          disabled={signingOut}
          onSelect={(event) => {
            event.preventDefault();
            startSignOut(async () => {
              await logout();
            });
          }}
        >
          <LogOut aria-hidden="true" />
          {t('shell.logout')}
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
