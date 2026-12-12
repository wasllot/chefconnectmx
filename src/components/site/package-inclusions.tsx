import { clsx } from 'clsx';
import { useTranslations } from 'next-intl';
import {
  splitInclusions,
  type PackageInclusion,
  type PackageInclusionItem,
} from '@/domain/catalog/package-inclusions';

/**
 * «Qué incluye / qué no» de un paquete (P-01) en datos planos (pasan del servidor al navegador): los conceptos de la lista
 * cerrada ya repartidos y la nota del aliado en el idioma de la página.
 */
export interface InclusionsData {
  readonly included: readonly PackageInclusionItem[];
  readonly excluded: readonly PackageInclusionItem[];
  readonly note: string | null;
}

export function toInclusionsData(
  inclusions: readonly PackageInclusion[],
  note: string | null,
): InclusionsData {
  const { included, excluded } = splitInclusions(inclusions);
  return { included, excluded, note: note && note.trim() !== '' ? note.trim() : null };
}

function Tick({ className }: { className?: string }) {
  return (
    <svg
      aria-hidden="true"
      viewBox="0 0 16 16"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.5"
      className={clsx('h-4 w-4 shrink-0', className)}
    >
      <circle cx="8" cy="8" r="6.5" />
      <path d="m5.2 8.2 1.9 1.9 3.7-4" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

/**
 * Bloque «Incluye / No incluye» del perfil: dos columnas con los conceptos del paquete, el traslado (dentro de sus zonas sí,
 * fuera no: es una regla de la plataforma) y la nota del aliado. `equipment` es el detalle libre del equipo, que se lee junto
 * al concepto «Equipo» cuando va incluido.
 */
export function PackageInclusions({
  data,
  equipment,
}: {
  data: InclusionsData;
  equipment?: string | null;
}) {
  const t = useTranslations('inclusions');
  return (
    <div className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
      <div>
        <p className="label text-(--tone-accent)">{t('includes')}</p>
        <ul className="mt-3 space-y-2.5 text-sm">
          {data.included.map((item) => (
            <li key={item} className="flex gap-2.5">
              <Tick className="mt-0.5 text-success" />
              <span>
                {t(`included.${item}`)}
                {item === 'cooking_equipment' && equipment && (
                  <span className="mt-0.5 block text-(--tone-muted)">{equipment}</span>
                )}
              </span>
            </li>
          ))}
          <li className="flex gap-2.5">
            <Tick className="mt-0.5 text-success" />
            <span>{t('travelIn')}</span>
          </li>
        </ul>
      </div>
      <div>
        <p className="label text-(--tone-accent)">{t('excludes')}</p>
        <ul className="mt-3 space-y-2.5 text-sm text-(--tone-muted)">
          {data.excluded.map((item) => (
            <li key={item} className="flex gap-2.5">
              <span aria-hidden="true" className="mt-2 h-px w-3 shrink-0 bg-current" />
              <span>{t(`excluded.${item}`)}</span>
            </li>
          ))}
          <li className="flex gap-2.5">
            <span aria-hidden="true" className="mt-2 h-px w-3 shrink-0 bg-current" />
            <span>{t('travelOut')}</span>
          </li>
        </ul>
      </div>
      {data.note && (
        <p className="border-l border-brand-500/70 pl-4 text-sm sm:col-span-2">
          <span className="label mb-1 block text-(--tone-accent)">{t('note')}</span>
          {data.note}
        </p>
      )}
    </div>
  );
}

/**
 * Versión compacta para el resumen de la solicitud de reserva: lo que sí y lo que no, en una línea cada uno, y la nota.
 * Sirve en componentes de cliente (solo datos planos y `useTranslations`).
 */
export function InclusionsSummary({ data }: { data: InclusionsData }) {
  const t = useTranslations('inclusions');
  const included = data.included.map((item) => t(`included.${item}`));
  const excluded = data.excluded.map((item) => t(`excluded.${item}`));
  return (
    <dl className="mt-4 space-y-3 border-t border-line pt-4 text-sm">
      {included.length > 0 && (
        <div>
          <dt className="flex items-center gap-1.5 font-semibold">
            <Tick className="h-3.5 w-3.5 text-success" />
            {t('includes')}
          </dt>
          <dd className="mt-1 text-muted">{included.join(' · ')}</dd>
        </div>
      )}
      {excluded.length > 0 && (
        <div>
          <dt className="font-semibold">{t('excludes')}</dt>
          <dd className="mt-1 text-muted">{excluded.join(' · ')}</dd>
        </div>
      )}
      {data.note && (
        <div>
          <dt className="sr-only">{t('note')}</dt>
          <dd className="border-l border-brand-500/70 pl-3 text-xs text-muted">{data.note}</dd>
        </div>
      )}
    </dl>
  );
}
