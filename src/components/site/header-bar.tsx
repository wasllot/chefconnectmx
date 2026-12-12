'use client';

import Image from 'next/image';
import { useEffect, useRef, useState } from 'react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { NavLink } from '@/components/nav-link';
import { Link, usePathname } from '@/i18n/navigation';
import { hasDarkHero } from './header-routes';
import { MenuOverlay, type MenuOverlayProps } from './menu-overlay';

export interface HeaderLink {
  readonly href: string;
  readonly label: string;
  /** Tipo de aliado: el enlace apunta al catálogo filtrado. */
  readonly type?: string;
}

export interface HeaderBarProps {
  readonly labels: {
    readonly main: string;
    readonly home: string;
    readonly menu: string;
  };
  /** Chefs · Mixólogos · Sommeliers (izquierda en escritorio). */
  readonly primary: readonly HeaderLink[];
  /** Acceso rápido a la derecha (p. ej. "Quiero ser aliado", "Mis reservas", "Iniciar sesión"). */
  readonly quick: readonly HeaderLink[];
  readonly menu: Omit<MenuOverlayProps, 'open' | 'onClose' | 'id'>;
}

const SOLID_AFTER = 80;
const HIDE_AFTER = 360;

/**
 * Encabezado (02 §6.6): 3 columnas en escritorio (tipos de aliado · logotipo · idioma, accesos y "Menú").
 * Transparente sobre los héroes oscuros; al pasar los 80 px se vuelve `noche` sólido y se contrae; se oculta al bajar y
 * reaparece al subir. Todo con transform/opacity (sin cambiar el alto: CLS 0). Sin efectos en reserva y cuentas: ahí
 * es sólido desde el inicio.
 *
 * Quién decide si va transparente es el CSS (`globals.css`), para que el primer pintado ya sea el correcto: la ruta
 * (`data-overlay`, páginas en código) o la propia página del builder (`data-hero` en su raíz, que manda). Aquí solo se
 * marca si ya se bajó (`data-scrolled`) y si se oculta (`data-hidden`).
 */
export function HeaderBar({ labels, primary, quick, menu }: HeaderBarProps) {
  const pathname = usePathname();
  const overlay = hasDarkHero(pathname);
  const headerRef = useRef<HTMLElement>(null);
  const [open, setOpen] = useState(false);
  const openRef = useRef(open);
  useEffect(() => {
    openRef.current = open;
  }, [open]);

  useEffect(() => {
    const header = headerRef.current;
    if (!header) return;
    let lastY = window.scrollY;
    // Cálculo directo en el evento (pasivo): solo lee scrollY y escribe atributos cuando cambian.
    const set = (key: 'scrolled' | 'hidden', value: boolean) => {
      const next = String(value);
      if (header.dataset[key] !== next) header.dataset[key] = next;
    };
    const update = () => {
      const y = window.scrollY;
      set('scrolled', y > SOLID_AFTER);
      const delta = y - lastY;
      const keep = openRef.current || header.contains(document.activeElement);
      if (keep || y < HIDE_AFTER || delta < -6) set('hidden', false);
      else if (delta > 6) set('hidden', true);
      if (Math.abs(delta) > 6) lastY = y;
    };
    const onScroll = update;
    const onFocus = () => set('hidden', false);

    update();
    window.addEventListener('scroll', onScroll, { passive: true });
    header.addEventListener('focusin', onFocus);
    return () => {
      window.removeEventListener('scroll', onScroll);
      header.removeEventListener('focusin', onFocus);
    };
  }, [pathname]);

  return (
    <header
      ref={headerRef}
      className="site-header"
      data-overlay={overlay}
      data-scrolled="false"
      data-hidden="false"
    >
      <div className="header-solid" aria-hidden="true" />
      <div className="header-fade" aria-hidden="true" />
      <div className="header-row relative mx-auto grid h-full max-w-(--page-max) grid-cols-[1fr_auto] items-center gap-4 px-(--page-margin) lg:grid-cols-[1fr_auto_1fr]">
        <nav
          aria-label={labels.main}
          className="hidden items-center gap-7 text-[0.8125rem] font-semibold tracking-[0.08em] uppercase lg:flex"
        >
          {primary.map((link) => (
            <NavLink key={`${link.href}-${link.type ?? ''}`} href={link.href} type={link.type}>
              {link.label}
            </NavLink>
          ))}
        </nav>

        <Link
          href="/"
          aria-label={labels.home}
          className="header-logo flex min-h-11 items-center justify-self-start lg:justify-self-center"
        >
          <Image
            src="/brand/logo.png"
            alt="ChefConnectMX"
            width={600}
            height={207}
            preload
            sizes="148px"
            className="h-9 w-auto lg:h-11"
          />
        </Link>

        <div className="flex items-center justify-end gap-5">
          <div className="hidden sm:block">
            <LanguageSwitcher />
          </div>
          <div className="hidden items-center gap-5 xl:flex">
            {quick.map((link) => (
              <NavLink
                key={link.href}
                href={link.href}
                className="text-[0.8125rem] font-semibold tracking-[0.08em] uppercase"
              >
                {link.label}
              </NavLink>
            ))}
          </div>
          <button
            type="button"
            aria-expanded={open}
            aria-controls="site-menu"
            aria-haspopup="dialog"
            onClick={() => setOpen(true)}
            className="group inline-flex min-h-11 items-center gap-3 rounded-full border border-cream/30 py-2 pr-4 pl-5 text-[0.8125rem] font-semibold tracking-[0.08em] uppercase transition-colors duration-300 hover:border-brand-400 hover:text-brand-300"
          >
            {labels.menu}
            <span aria-hidden="true" className="flex w-5 flex-col gap-[5px]">
              <span className="h-px w-full bg-current transition-transform duration-300 group-hover:translate-x-0.5" />
              <span className="h-px w-3/5 self-end bg-current transition-transform duration-300 group-hover:-translate-x-0.5" />
            </span>
          </button>
        </div>
      </div>

      <MenuOverlay id="site-menu" open={open} onClose={() => setOpen(false)} {...menu} />
    </header>
  );
}
