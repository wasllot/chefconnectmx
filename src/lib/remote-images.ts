const LOCAL_HOST = /^(localhost|127(?:\.\d{1,3}){3}|\[::1\]|0\.0\.0\.0)$/i;

/**
 * ¿Puede `next/image` optimizar esta foto remota (tamaños por pantalla, AVIF/WebP)?
 *
 * Solo las de `/storage/` del host de la API que se registró en `images.remotePatterns` al compilar (`CC_IMAGE_HOST`, ver
 * `next.config.ts`), y nunca desde una dirección local: Next 16 no optimiza imágenes que resuelven a una IP local (en
 * desarrollo la API es `localhost`). Si no se puede, la foto se sirve tal cual, así que una configuración distinta nunca
 * deja una imagen rota.
 */
export function canOptimizeRemoteImage(
  src: string,
  allowedHost = process.env.CC_IMAGE_HOST,
): boolean {
  if (!allowedHost) return false;
  let url: URL;
  try {
    url = new URL(src);
  } catch {
    return false;
  }
  return (
    /^https?:$/.test(url.protocol) &&
    url.host === allowedHost &&
    !LOCAL_HOST.test(url.hostname) &&
    url.pathname.startsWith('/storage/')
  );
}
