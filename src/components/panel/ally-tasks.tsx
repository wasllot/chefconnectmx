import { ArrowRight, CircleCheck, ListChecks } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import { Link } from '@/i18n/navigation';

/** Dónde se resuelve cada pendiente del perfil (claves de la API: `PublishIssue` + `invalid_packages`, `publish`, `hidden`). */
const TASK_HREF: Readonly<Record<string, string>> = {
  bio_too_short: '/ally/profile',
  bio_too_long: '/ally/profile',
  missing_gallery_photos: '/ally/photos',
  package_count_out_of_range: '/ally/packages',
  no_zones: '/ally/profile',
  no_payout_account: '/ally/profile#payout',
  no_availability: '/ally/availability',
  invalid_packages: '/ally/packages',
  publish: '/ally/profile',
  hidden: '/ally/help',
};

const ISSUES = [
  'bio_too_short',
  'bio_too_long',
  'missing_gallery_photos',
  'package_count_out_of_range',
  'no_zones',
  'no_payout_account',
  'no_availability',
] as const;

/**
 * Lista de tareas del aliado: cada pendiente con su enlace a la pantalla donde se resuelve. Con `readOnly` (el administrador
 * viendo su panel) es solo la lista, sin enlaces a las pantallas de edición del aliado.
 */
export async function AllyTasks({
  tasks,
  readOnly = false,
}: {
  tasks: ReadonlyArray<{ readonly key: string }>;
  readOnly?: boolean;
}) {
  const t = await getTranslations('panel.today');
  const issues = await getTranslations('studio.issues');

  const label = (key: string): string => {
    const issue = ISSUES.find((i) => i === key);
    if (issue) return issues(issue);
    if (key === 'invalid_packages') return issues('invalidPackages');
    if (key === 'publish') return t('tasks.publish');
    if (key === 'hidden') return t('tasks.hidden');
    return key;
  };

  if (tasks.length === 0) {
    return (
      <div className="flex items-start gap-3 rounded-xl bg-success/8 px-4 py-3 text-sm text-success">
        <CircleCheck className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <p>{t('tasks.allDone')}</p>
      </div>
    );
  }

  if (readOnly) {
    return (
      <ul className="space-y-2">
        {tasks.map(({ key }) => (
          <li
            key={key}
            className="flex min-h-12 items-center gap-3 rounded-xl border border-line bg-white px-3.5 py-2.5 text-sm text-ink"
          >
            <ListChecks className="size-4 shrink-0 text-brand-700" aria-hidden="true" />
            {label(key)}
          </li>
        ))}
      </ul>
    );
  }

  return (
    <ul className="space-y-2">
      {tasks.map(({ key }) => (
        <li key={key}>
          <Link
            href={TASK_HREF[key] ?? '/ally/profile'}
            className="group flex min-h-12 items-center gap-3 rounded-xl border border-line bg-white px-3.5 py-2.5 text-sm transition-colors hover:border-brand-300"
          >
            <ListChecks className="size-4 shrink-0 text-brand-700" aria-hidden="true" />
            <span className="flex-1 text-ink">{label(key)}</span>
            <ArrowRight
              className="size-4 text-stone transition-transform group-hover:translate-x-0.5"
              aria-hidden="true"
            />
          </Link>
        </li>
      ))}
    </ul>
  );
}
