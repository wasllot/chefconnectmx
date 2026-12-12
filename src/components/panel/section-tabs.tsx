'use client';

import { cn } from '@/components/ui/cn';
import { Link, usePathname } from '@/i18n/navigation';

export interface SectionTab {
  readonly href: string;
  readonly label: string;
  readonly count?: number;
  /** Activa también en subrutas (`/ally/packages/…`). */
  readonly prefix?: boolean;
}

/**
 * Pestañas de una sección que viven en URLs propias (Platillos · Paquetes, Reembolsos · Liquidaciones…). Son enlaces
 * con `aria-current`, no un `tablist`: cada pestaña es una página distinta.
 */
export function SectionTabs({ tabs, label }: { tabs: readonly SectionTab[]; label: string }) {
  const pathname = usePathname();
  return (
    <nav
      aria-label={label}
      className="panel-tabs mt-6 -mb-px flex gap-1 overflow-x-auto border-b border-line"
    >
      {tabs.map((tab) => {
        const active =
          pathname === tab.href || (tab.prefix === true && pathname.startsWith(`${tab.href}/`));
        return (
          <Link
            key={tab.href}
            href={tab.href}
            aria-current={active ? 'page' : undefined}
            className={cn(
              'relative inline-flex min-h-11 shrink-0 items-center gap-2 px-3 text-sm font-medium whitespace-nowrap transition-colors',
              active ? 'text-ink' : 'text-stone hover:text-ink',
            )}
          >
            {tab.label}
            {tab.count !== undefined && tab.count > 0 && (
              <span
                className={cn(
                  'rounded-full px-1.5 py-px text-[0.6875rem] font-semibold',
                  active ? 'bg-night text-brand-300' : 'bg-bone text-stone',
                )}
              >
                {tab.count}
              </span>
            )}
            <span
              aria-hidden="true"
              className={cn(
                'absolute inset-x-2 -bottom-px h-0.5 rounded-full transition-colors',
                active ? 'bg-brand-700' : 'bg-transparent',
              )}
            />
          </Link>
        );
      })}
    </nav>
  );
}
