'use client';

import { Command } from 'cmdk';
import { ArrowRight, CornerDownLeft, Search } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { Dialog as DialogPrimitive } from 'radix-ui';
import { useEffect, useState } from 'react';
import { useRouter } from '@/i18n/navigation';
import type { PanelArea, PanelNavGroup } from './nav-config';
import { PANEL_ICONS } from './panel-icons';

export interface PaletteAction {
  readonly key: string;
  readonly label: string;
  readonly href: string;
}

/** Destinos de «buscar …» con el texto escrito (van a la tabla con `?q=`). */
type SearchTarget = 'bookings' | 'allies' | 'users' | 'audit';
const SEARCH_TARGETS: Readonly<Record<PanelArea, readonly SearchTarget[]>> = {
  admin: ['bookings', 'allies', 'users', 'audit'],
  ally: [],
};
const SEARCH_PATHS: Readonly<Record<SearchTarget, string>> = {
  bookings: '/admin/bookings',
  allies: '/admin/allies',
  users: '/admin/users',
  audit: '/admin/audit',
};

/**
 * Paleta de comandos (⌘K / Ctrl+K): ir a cualquier sección, acciones rápidas y, en administración, buscar un folio,
 * aliado o usuario directamente en su tabla. Navegable solo con teclado (cmdk + diálogo de Radix).
 */
export function CommandPalette({
  area,
  groups,
  actions,
  open,
  onOpenChange,
}: {
  area: PanelArea;
  groups: readonly PanelNavGroup[];
  actions: readonly PaletteAction[];
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const t = useTranslations('panel');
  const router = useRouter();
  const [query, setQuery] = useState('');

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        onOpenChange(!open);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open, onOpenChange]);

  const go = (href: string) => {
    onOpenChange(false);
    setQuery('');
    router.push(href);
  };

  const trimmed = query.trim();

  return (
    <DialogPrimitive.Root
      open={open}
      onOpenChange={(next) => {
        onOpenChange(next);
        if (!next) setQuery('');
      }}
    >
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay className="panel-overlay fixed inset-0 z-50 bg-night/55 backdrop-blur-[2px]" />
        <DialogPrimitive.Content
          className="panel-dialog fixed top-[12vh] left-1/2 z-50 w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 overflow-hidden rounded-2xl border border-line bg-white shadow-2xl outline-none"
          aria-describedby={undefined}
        >
          <DialogPrimitive.Title className="sr-only">{t('command.title')}</DialogPrimitive.Title>
          <Command label={t('command.title')} className="panel-command" loop>
            <div className="flex items-center gap-3 border-b border-line px-4">
              <Search className="size-4 shrink-0 text-stone" aria-hidden="true" />
              <Command.Input
                value={query}
                onValueChange={setQuery}
                placeholder={t(`command.placeholder.${area}`)}
                className="h-14 w-full bg-transparent text-[0.9375rem] text-ink outline-none placeholder:text-stone/80"
              />
              <kbd className="hidden rounded-md border border-line px-1.5 py-0.5 text-[0.6875rem] font-semibold text-stone sm:block">
                Esc
              </kbd>
            </div>
            <Command.List className="max-h-[min(60vh,26rem)] overflow-y-auto p-2">
              <Command.Empty className="px-3 py-8 text-center text-sm text-stone">
                {t('command.empty')}
              </Command.Empty>

              {trimmed && SEARCH_TARGETS[area].length > 0 && (
                <Command.Group heading={t('command.searchGroup')}>
                  {SEARCH_TARGETS[area].map((target) => (
                    <Command.Item
                      key={target}
                      value={`search-${target}-${trimmed}`}
                      onSelect={() =>
                        go(`${SEARCH_PATHS[target]}?q=${encodeURIComponent(trimmed)}`)
                      }
                      className="panel-command-item"
                    >
                      <Search aria-hidden="true" />
                      <span className="flex-1 truncate">
                        {t('command.searchIn', {
                          query: trimmed,
                          target: t(`command.targets.${target}`),
                        })}
                      </span>
                      <CornerDownLeft
                        className="opacity-0 group-data-[selected=true]:opacity-100"
                        aria-hidden="true"
                      />
                    </Command.Item>
                  ))}
                </Command.Group>
              )}

              {groups.map((group) => (
                <Command.Group key={group.key} heading={t(`navGroups.${group.key}`)}>
                  {group.items.map((item) => {
                    const Icon = PANEL_ICONS[item.icon];
                    return (
                      <Command.Item
                        key={item.key}
                        value={`${t(`nav.${item.key}`)} ${item.href}`}
                        onSelect={() => go(item.href)}
                        className="panel-command-item"
                      >
                        <Icon aria-hidden="true" />
                        <span className="flex-1">{t(`nav.${item.key}`)}</span>
                        <ArrowRight aria-hidden="true" className="opacity-50" />
                      </Command.Item>
                    );
                  })}
                </Command.Group>
              ))}

              {actions.length > 0 && (
                <Command.Group heading={t('command.actions')}>
                  {actions.map((action) => (
                    <Command.Item
                      key={action.key}
                      value={action.label}
                      onSelect={() => go(action.href)}
                      className="panel-command-item"
                    >
                      <ArrowRight aria-hidden="true" />
                      <span className="flex-1">{action.label}</span>
                    </Command.Item>
                  ))}
                </Command.Group>
              )}
            </Command.List>
            <div className="flex items-center justify-between gap-3 border-t border-line bg-cream/60 px-4 py-2.5 text-xs text-stone">
              <span>{t('command.hint')}</span>
              <span className="font-semibold">ChefConnectMX</span>
            </div>
          </Command>
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
