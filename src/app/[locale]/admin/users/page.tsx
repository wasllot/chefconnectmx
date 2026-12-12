import { BadgeCheck, MailWarning } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { UserRole } from '@/application/actor';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { dateOnly, integer } from '@/components/panel/format';
import { RoleForm } from '@/components/panel/forms/role-form';
import { PageHeader } from '@/components/panel/page-header';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { changeUserRoleAction } from '@/web/actions/panel';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.users');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const ROLES = ['diner', 'ally', 'admin', 'editor'] as const satisfies readonly UserRole[];
const ROLE_TONES: Readonly<Record<UserRole, BadgeTone>> = {
  diner: 'neutral',
  ally: 'gold',
  admin: 'dark',
  editor: 'info',
};

const SPEC = {
  sorts: ['createdAt', 'name', 'email', 'role'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { role: [...ROLES] },
} as const;

/**
 * Usuarios y roles: todas las cuentas con búsqueda y filtro por rol; el cambio de rol queda en la bitácora y nadie
 * puede cambiar el suyo. Qué puede hacer cada rol se resume arriba.
 */
export default async function AdminUsersPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const me = await requireUser(locale, '/admin/users', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.users');
  const roles = await getTranslations('panel.roles');
  const { panels } = await getContainer();

  const header = <PageHeader title={t('title')} description={t('description')} />;
  const page = await panels.table('users', query);

  const columns: DataTableColumn[] = [
    { id: 'name', header: t('columns.name'), sortKey: 'name', hideable: false },
    { id: 'email', header: t('columns.email'), sortKey: 'email' },
    { id: 'phone', header: t('columns.phone') },
    { id: 'role', header: t('columns.role'), sortKey: 'role' },
    { id: 'verified', header: t('columns.verified') },
    { id: 'bookings', header: t('columns.bookings'), align: 'end' },
    { id: 'createdAt', header: t('columns.createdAt'), sortKey: 'createdAt', firstDir: 'desc' },
    {
      id: 'actions',
      header: t('columns.actions'),
      srOnlyHeader: true,
      hideable: false,
      align: 'end',
    },
  ];

  return (
    <>
      {header}

      <Card className="mb-6">
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {ROLES.map((role) => (
              <div key={role}>
                <dt>
                  <Badge tone={ROLE_TONES[role]}>{roles(role)}</Badge>
                </dt>
                <dd className="mt-2 text-sm leading-relaxed text-stone">
                  {t(`roleHints.${role}`)}
                </dd>
              </div>
            ))}
          </dl>
        </CardContent>
      </Card>

      <DataTable
        caption={t('title')}
        columns={columns}
        total={page.total}
        page={query.page}
        perPage={query.perPage}
        sort={query.sort}
        dir={query.dir}
        rows={page.items.map((user) => ({
          id: user.id,
          cells: {
            name: (
              <span className="font-medium whitespace-nowrap text-ink">
                {user.fullName}
                {user.id === me.id && (
                  <span className="ml-1.5 text-xs text-stone">({t('you')})</span>
                )}
              </span>
            ),
            email: <span className="whitespace-nowrap">{user.email}</span>,
            phone: <span className="whitespace-nowrap text-stone">{user.phone || '—'}</span>,
            role: <Badge tone={ROLE_TONES[user.role]}>{roles(user.role)}</Badge>,
            verified: user.emailVerified ? (
              <span className="inline-flex items-center gap-1 text-success">
                <BadgeCheck className="size-4" aria-hidden="true" />
                {t('verified')}
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 text-warning">
                <MailWarning className="size-4" aria-hidden="true" />
                {t('unverified')}
              </span>
            ),
            bookings: integer(user.bookings, locale),
            createdAt: (
              <span className="whitespace-nowrap text-stone">
                {dateOnly(user.createdAt, locale)}
              </span>
            ),
            actions:
              user.id === me.id ? (
                <span className="text-xs text-stone">{t('selfLocked')}</span>
              ) : (
                <RoleForm
                  userName={user.fullName}
                  currentRole={user.role}
                  action={changeUserRoleAction.bind(null, locale, user.id)}
                />
              ),
          },
        }))}
        toolbar={
          <TableToolbar
            searchLabel={t('search')}
            exportHref="/api/panel/export/users"
            filters={[
              {
                key: 'role',
                label: t('columns.role'),
                options: ROLES.map((role) => ({ value: role, label: roles(role) })),
              },
            ]}
          />
        }
      />
    </>
  );
}
