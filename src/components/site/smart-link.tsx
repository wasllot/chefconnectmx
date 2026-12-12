import type { ReactNode } from 'react';
import { Link } from '@/i18n/navigation';

/** Un destino es externo (o un ancla) si no es una ruta del sitio: se pinta como `<a>` sin prefijo de idioma. */
export const isExternalHref = (href: string): boolean => /^(https?:|mailto:|tel:|#)/.test(href);

/**
 * Enlace que decide solo: rutas del sitio (`/allies`, `/zones/sayulita`) con el `Link` de next-intl, que añade el
 * idioma; URL externas, `mailto:`, `tel:` y anclas con `<a>`. Las externas abren en la misma pestaña con `noopener`.
 */
export function SmartLink({
  href,
  className,
  children,
  ariaLabel,
  ariaCurrent,
}: {
  href: string;
  className?: string;
  children: ReactNode;
  ariaLabel?: string;
  ariaCurrent?: 'page' | 'true';
}) {
  if (isExternalHref(href)) {
    return (
      <a
        href={href}
        className={className}
        aria-label={ariaLabel}
        aria-current={ariaCurrent}
        rel={href.startsWith('http') ? 'noopener' : undefined}
      >
        {children}
      </a>
    );
  }
  return (
    <Link href={href} className={className} aria-label={ariaLabel} aria-current={ariaCurrent}>
      {children}
    </Link>
  );
}

/** Flecha de línea fina (decorativa) para enlaces y botones. */
export function Arrow({ className }: { className?: string }) {
  return (
    <svg
      aria-hidden="true"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.25"
      className={className ?? 'h-4 w-4'}
    >
      <path d="M4 12h15M13 6l6 6-6 6" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
