import Image from 'next/image';
import { mediaUrl } from '@/web/site';
import { canOptimizeRemoteImage } from '@/lib/remote-images';

const GRADIENTS = [
  'from-brand-500 to-brand-800',
  'from-brand-600 to-brand-900',
  'from-stone-500 to-stone-800',
  'from-zinc-600 to-zinc-900',
  'from-brand-700 to-stone-800',
];

function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]!.toUpperCase())
    .join('');
}

/** Foto del aliado; si aún no tiene, un círculo con sus iniciales (color estable por nombre). */
export function AllyAvatar({
  name,
  path,
  size = 64,
}: {
  name: string;
  path: string | null;
  size?: number;
}) {
  const url = mediaUrl(path);
  const gradient =
    GRADIENTS[[...name].reduce((sum, ch) => sum + ch.charCodeAt(0), 0) % GRADIENTS.length]!;

  if (url) {
    return (
      <Image
        src={url}
        alt={name}
        width={size}
        height={size}
        className="rounded-full object-cover"
        style={{ width: size, height: size }}
        // Fotos de la API de Laravel: se optimizan solo si su host lo permite (en local, la API es `localhost`).
        unoptimized={!canOptimizeRemoteImage(url)}
      />
    );
  }
  return (
    <span
      aria-hidden="true"
      className={`inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br font-display font-semibold text-white ${gradient}`}
      style={{ width: size, height: size, fontSize: size * 0.36 }}
    >
      {initials(name)}
    </span>
  );
}
