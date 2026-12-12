'use client';

import { clsx } from 'clsx';
import { useSearchParams } from 'next/navigation';
import type { ReactNode } from 'react';
import { Link, usePathname } from '@/i18n/navigation';

/**
 * Enlace del menú principal: subrayado que se dibuja al pasar el cursor o con foco, y fijo en la página actual
 * (`aria-current`). Toma el color del texto que lo rodea (crema en el encabezado).
 * Con `type` apunta al catálogo filtrado por tipo de aliado (`/allies?type=chef`).
 */
export function NavLink({
  href,
  type,
  children,
  className,
  onNavigate,
}: {
  href: string;
  type?: string;
  children: ReactNode;
  className?: string;
  onNavigate?: () => void;
}) {
  const pathname = usePathname();
  const params = useSearchParams();
  const onPath = pathname === href || pathname.startsWith(`${href}/`);
  const active =
    type === undefined
      ? onPath && !(href === '/allies' && params.get('type'))
      : onPath && params.get('type') === type;

  return (
    <Link
      href={type ? { pathname: href, query: { type } } : href}
      aria-current={active ? 'page' : undefined}
      onClick={onNavigate}
      className={clsx(
        'link-draw inline-flex min-h-11 items-center transition-opacity duration-200',
        active ? 'opacity-100' : 'opacity-80 hover:opacity-100',
        className,
      )}
    >
      {children}
    </Link>
  );
}
