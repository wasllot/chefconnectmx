'use client';

import { XIcon } from 'lucide-react';
import { Dialog as DialogPrimitive } from 'radix-ui';
import type { ReactNode } from 'react';

/**
 * Panel lateral del editor (historial de versiones, SEO): diálogo modal de Radix anclado a la derecha, con foco atrapado y
 * Escape para cerrar. En móvil ocupa todo el ancho.
 */
export function Sheet({
  open,
  onOpenChange,
  title,
  description,
  closeLabel,
  wide = false,
  children,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: string;
  closeLabel: string;
  wide?: boolean;
  children: ReactNode;
}) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-night/40" />
        <DialogPrimitive.Content
          className={`fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l border-line bg-white shadow-2xl outline-none ${
            wide ? 'sm:max-w-xl' : 'sm:max-w-md'
          }`}
          {...(description ? {} : { 'aria-describedby': undefined })}
        >
          <header className="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div>
              <DialogPrimitive.Title className="text-base font-semibold text-ink">
                {title}
              </DialogPrimitive.Title>
              {description && (
                <DialogPrimitive.Description className="mt-1 text-sm text-stone">
                  {description}
                </DialogPrimitive.Description>
              )}
            </div>
            <DialogPrimitive.Close
              aria-label={closeLabel}
              className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-stone hover:bg-night/5 hover:text-ink focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none"
            >
              <XIcon className="size-4" aria-hidden="true" />
            </DialogPrimitive.Close>
          </header>
          <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">{children}</div>
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
