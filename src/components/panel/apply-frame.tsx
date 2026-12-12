'use client';

import type { ReactNode } from 'react';
import { ui } from '@/components/ui';
import { usePathname } from '@/i18n/navigation';

/**
 * `/ally/apply` (solicitud de alta, del frente público) conserva su marco de página de antes; el resto de `/ally/*`
 * es el panel del aliado, que dibuja su propio marco en `ally/(panel)/layout.tsx`.
 */
export function ApplyFrame({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  return pathname === '/ally/apply' || pathname.startsWith('/ally/apply/') ? (
    <div className={`${ui.container} max-w-4xl py-10`}>{children}</div>
  ) : (
    <>{children}</>
  );
}
