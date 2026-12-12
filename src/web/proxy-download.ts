import { NextResponse } from 'next/server';

/** Encabezados de la respuesta de la API que se reenvían al navegador en una descarga. */
const FORWARDED_HEADERS = ['Content-Type', 'Content-Disposition'] as const;

/**
 * Reenvía al navegador una descarga que la API de Laravel entregó al servidor web (documentos privados, CSV): el
 * cuerpo en flujo y los encabezados `Content-Type`/`Content-Disposition`. Para quien descarga, el archivo solo existe
 * o no existe: un rechazo de la API (sesión, permisos, no encontrado) es 404 y un fallo de la API es 502.
 */
export function forwardDownload(upstream: Response): NextResponse {
  if (upstream.status >= 500) return new NextResponse(null, { status: 502 });
  if (!upstream.ok) return new NextResponse(null, { status: 404 });

  const headers = new Headers({ 'Cache-Control': 'no-store' });
  for (const name of FORWARDED_HEADERS) {
    const value = upstream.headers.get(name);
    if (value) headers.set(name, value);
  }
  return new NextResponse(upstream.body, { headers });
}
