'use client';

import { clsx } from 'clsx';
import Image from 'next/image';
import { useEffect, useRef, useState, type CSSProperties } from 'react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Link, usePathname } from '@/i18n/navigation';
import type { ImageRef } from './photo';

export interface MenuLink {
  readonly href: string;
  readonly label: string;
  /** Foto que se muestra en el arco al pasar el cursor o con foco (opcional). */
  readonly photo?: ImageRef | null;
}

export interface MenuOverlayProps {
  readonly id: string;
  readonly open: boolean;
  readonly onClose: () => void;
  readonly labels: {
    readonly title: string;
    readonly close: string;
    readonly home: string;
    readonly contact: string;
    readonly account: string;
  };
  readonly links: readonly MenuLink[];
  /** Enlaces de cuenta (iniciar sesión / mis reservas / panel). */
  readonly account: readonly MenuLink[];
  readonly contact: { readonly email: string; readonly whatsapp: string | null };
  /** Acción para cerrar sesión (Server Action enlazada), si hay sesión. */
  readonly logout: { readonly action: () => void | Promise<void>; readonly label: string } | null;
  readonly fallbackPhoto: ImageRef;
}

const CLOSE_MS = 500;

/**
 * Menú superpuesto a pantalla completa (02 §6.6). Es un `<dialog>` modal: el navegador atrapa el foco, deja inerte el
 * resto de la página y cierra con Esc (aquí se intercepta para animar el cierre). El panel se abre con `clip-path`
 * (800 ms) y los enlaces suben desde su máscara en cascada de 70 ms; con movimiento reducido todo es instantáneo.
 */
export function MenuOverlay({
  id,
  open,
  onClose,
  labels,
  links,
  account,
  contact,
  logout,
  fallbackPhoto,
}: MenuOverlayProps) {
  const ref = useRef<HTMLDialogElement>(null);
  const [active, setActive] = useState(0);
  const pathname = usePathname();
  const onCloseRef = useRef(onClose);
  useEffect(() => {
    onCloseRef.current = onClose;
  }, [onClose]);

  // Abrir / cerrar con animación.
  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) {
      dialog.showModal();
      // Forzar el cálculo del estado cerrado para que la transición de apertura arranque desde él.
      void dialog.getBoundingClientRect();
      dialog.dataset['open'] = 'true';
      return;
    }
    if (!open && dialog.open) {
      dialog.dataset['open'] = 'false';
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const timer = window.setTimeout(() => dialog.close(), reduced ? 0 : CLOSE_MS);
      return () => window.clearTimeout(timer);
    }
  }, [open]);

  // Esc: el navegador dispara `cancel`; se anima el cierre en lugar de cerrar de golpe.
  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    const onCancel = (event: Event) => {
      event.preventDefault();
      onCloseRef.current();
    };
    dialog.addEventListener('cancel', onCancel);
    return () => dialog.removeEventListener('cancel', onCancel);
  }, []);

  // Al navegar, el menú se cierra sin animación (la transición de página toma el relevo).
  useEffect(() => {
    const dialog = ref.current;
    if (dialog?.open) {
      dialog.dataset['open'] = 'false';
      dialog.close();
    }
    onCloseRef.current();
  }, [pathname]);

  const closeNow = () => {
    const dialog = ref.current;
    if (dialog?.open) {
      dialog.dataset['open'] = 'false';
      dialog.close();
    }
    onClose();
  };

  const photos = links.map((link) => link.photo ?? fallbackPhoto);

  return (
    <dialog ref={ref} id={id} aria-label={labels.title} className="menu-dialog" data-open="false">
      <div className="menu-panel grain tone-dark flex h-full flex-col overflow-y-auto bg-night">
        <div className="mx-auto flex h-(--header-h) w-full max-w-(--page-max) shrink-0 items-center justify-between px-(--page-margin)">
          <Link
            href="/"
            onClick={closeNow}
            aria-label={labels.home}
            className="flex min-h-11 items-center"
          >
            <Image
              src="/brand/logo.png"
              alt="ChefConnectMX"
              width={600}
              height={207}
              sizes="148px"
              className="h-9 w-auto lg:h-11"
            />
          </Link>
          <button
            type="button"
            onClick={onClose}
            className="group inline-flex min-h-11 items-center gap-3 rounded-full border border-cream/30 py-2 pr-4 pl-5 text-[0.8125rem] font-semibold tracking-[0.08em] uppercase transition-colors duration-300 hover:border-brand-400 hover:text-brand-300"
          >
            {labels.close}
            <span aria-hidden="true" className="relative block h-4 w-4">
              <span className="absolute top-1/2 left-0 h-px w-full rotate-45 bg-current" />
              <span className="absolute top-1/2 left-0 h-px w-full -rotate-45 bg-current" />
            </span>
          </button>
        </div>
        <span aria-hidden="true" className="block h-px w-full bg-brand-500/60" />

        <div className="page-grid flex-1 items-center gap-y-10 py-10 lg:py-14">
          <nav aria-label={labels.title} className="lg:col-span-7 lg:col-start-2">
            <ol className="space-y-1 lg:space-y-2">
              {links.map((link, index) => (
                <li key={link.href} className="flex items-baseline gap-4 lg:gap-6">
                  <span
                    aria-hidden="true"
                    className="numeral w-8 shrink-0 text-sm text-brand-400 tabular-nums lg:text-base"
                  >
                    {String(index + 1).padStart(2, '0')}
                  </span>
                  <Link
                    href={link.href}
                    onClick={closeNow}
                    onPointerEnter={() => setActive(index)}
                    onFocus={() => setActive(index)}
                    aria-current={pathname === link.href ? 'page' : undefined}
                    className="menu-link group block overflow-hidden py-1"
                    style={{ '--i': index } as CSSProperties}
                  >
                    <span className="font-display text-display-m font-light transition-colors duration-300 group-hover:text-brand-300 group-focus-visible:text-brand-300 group-aria-[current=page]:text-brand-400">
                      {link.label}
                    </span>
                  </Link>
                </li>
              ))}
            </ol>
          </nav>

          <div aria-hidden="true" className="relative hidden lg:col-span-4 lg:col-start-9 lg:block">
            <div className="arch relative aspect-[3/4] w-full overflow-hidden bg-graphite">
              {photos.map((image, index) => (
                <div
                  key={index}
                  data-active={index === active}
                  className="menu-photo absolute inset-0"
                >
                  <Image
                    src={image.src}
                    alt=""
                    fill
                    sizes="(min-width: 1024px) 30vw, 1px"
                    className="object-cover"
                    style={image.position ? { objectPosition: image.position } : undefined}
                  />
                </div>
              ))}
            </div>
          </div>
        </div>

        <div className="menu-foot border-t border-cream/15">
          <div className="mx-auto flex w-full max-w-(--page-max) flex-wrap items-center gap-x-8 gap-y-3 px-(--page-margin) py-5 text-sm">
            <p className="label text-brand-400">{labels.contact}</p>
            <a href={`mailto:${contact.email}`} className="link-draw min-h-11 content-center">
              {contact.email}
            </a>
            {contact.whatsapp && (
              <a
                href={`https://wa.me/${contact.whatsapp}`}
                rel="noopener"
                className="link-draw min-h-11 content-center"
              >
                WhatsApp
              </a>
            )}
            <span className="hidden flex-1 sm:block" />
            <p className="sr-only">{labels.account}</p>
            {account.map((link) => (
              <Link
                key={link.href}
                href={link.href}
                onClick={closeNow}
                className={clsx('link-draw min-h-11 content-center font-semibold')}
              >
                {link.label}
              </Link>
            ))}
            {logout && (
              <form action={logout.action}>
                <button
                  type="submit"
                  className="link-draw min-h-11 font-semibold text-cream/80 hover:text-cream"
                >
                  {logout.label}
                </button>
              </form>
            )}
            <LanguageSwitcher />
          </div>
        </div>
      </div>
    </dialog>
  );
}
