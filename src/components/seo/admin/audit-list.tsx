import { ArrowRight } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { ReactNode } from 'react';
import type { SeoAuditItem } from '@/application/read-models/seo-admin';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Link } from '@/i18n/navigation';

/** Pantalla donde se corrige cada tipo de elemento de la auditoría. */
export function fixHref(item: Pick<SeoAuditItem, 'entityType' | 'entityId' | 'locale'>): string {
  return item.entityType === 'page'
    ? `/admin/cms/${encodeURIComponent(item.entityId)}`
    : `/admin/seo/entities/${item.entityType}/${encodeURIComponent(item.entityId)}?locale=${item.locale}`;
}

/** Tarjeta de un hallazgo de la auditoría: lista de páginas o entidades con enlace para corregir. */
export async function AuditCard({
  title,
  description,
  items,
  tone = 'warning',
  extra,
}: {
  title: string;
  description: string;
  items: readonly SeoAuditItem[];
  tone?: 'warning' | 'danger' | 'info';
  extra?: (item: SeoAuditItem) => ReactNode;
}) {
  const t = await getTranslations('seo.admin.audit');
  const types = await getTranslations('seo.entityTypes');
  return (
    <Card>
      <CardHeader>
        <div className="min-w-0 flex-1">
          <CardTitle>{title}</CardTitle>
          <CardDescription className="mt-1">{description}</CardDescription>
        </div>
        <Badge tone={items.length === 0 ? 'success' : tone}>{items.length}</Badge>
      </CardHeader>
      <CardContent>
        {items.length === 0 ? (
          <p className="text-sm text-success">{t('none')}</p>
        ) : (
          <ul className="divide-y divide-line">
            {items.slice(0, 12).map((item) => (
              <li
                key={`${item.entityType}:${item.entityId}:${item.locale}`}
                className="flex items-center gap-3 py-2.5"
              >
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium text-ink">{item.label}</p>
                  <p className="truncate text-xs text-stone">
                    {types(item.entityType)} · {item.path}
                  </p>
                  {extra?.(item)}
                </div>
                <Badge tone="neutral">{item.locale.toUpperCase()}</Badge>
                <Link
                  href={fixHref(item)}
                  className="inline-flex min-h-9 shrink-0 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                >
                  {t('fix')}
                  <ArrowRight className="size-3.5" aria-hidden="true" />
                </Link>
              </li>
            ))}
          </ul>
        )}
        {items.length > 12 && (
          <p className="mt-2 text-xs text-stone">{t('more', { count: items.length - 12 })}</p>
        )}
      </CardContent>
    </Card>
  );
}
