import type { Metadata } from 'next';
import type { ReactNode } from 'react';
import '../globals.css';

// Herramientas de desarrollo: nunca deben indexarse.
export const metadata: Metadata = {
  title: 'ChefConnectMX · Desarrollo',
  robots: { index: false, follow: false },
};

export default function DevLayout({ children }: { children: ReactNode }) {
  return (
    <html lang="es">
      <body className="min-h-screen">
        <p className="bg-amber-100 px-4 py-1.5 text-center text-xs font-medium text-amber-900">
          Herramientas de desarrollo: solo disponibles sin credenciales reales.
        </p>
        <main className="mx-auto max-w-2xl px-5 py-12">{children}</main>
      </body>
    </html>
  );
}
