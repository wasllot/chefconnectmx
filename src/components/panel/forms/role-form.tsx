'use client';

import { zodResolver } from '@hookform/resolvers/zod';
import { Loader2, ShieldCheck, UserCog } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useState, useTransition } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { z } from 'zod';
import type { UserRole } from '@/application/actor';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTrigger,
} from '@/components/ui/dialog';
import { FieldError, FieldHint } from '@/components/ui/field';
import { cn } from '@/components/ui/cn';

const ROLES = ['diner', 'ally', 'admin', 'editor'] as const satisfies readonly UserRole[];

/**
 * Cambio de rol de una cuenta (react-hook-form + zod): se elige el rol nuevo, se confirma y la Server Action lo
 * guarda con su renglón en la bitácora. El rol actual no se puede «elegir» de nuevo y la cuenta propia no se edita.
 */
export function RoleForm({
  userName,
  currentRole,
  action,
}: {
  userName: string;
  currentRole: UserRole;
  action: (formData: FormData) => Promise<void>;
}) {
  const t = useTranslations('panel.users');
  const roles = useTranslations('panel.roles');
  const dialog = useTranslations('panel.dialog');
  const [open, setOpen] = useState(false);
  const [pending, startTransition] = useTransition();

  const schema = z.object({
    role: z.enum(ROLES).refine((role) => role !== currentRole, { message: t('sameRole') }),
  });
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { role: currentRole },
  });
  const selected = useWatch({ control: form.control, name: 'role' });

  const onSubmit = form.handleSubmit(({ role }) => {
    const data = new FormData();
    data.set('role', role);
    startTransition(() => action(data));
  });

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) form.reset({ role: currentRole });
      }}
    >
      <DialogTrigger asChild>
        <Button type="button" size="sm" variant="ghost">
          <UserCog aria-hidden="true" />
          {t('change')}
        </Button>
      </DialogTrigger>
      <DialogContent closeLabel={dialog('close')}>
        <DialogHeader
          title={t('changeTitle', { name: userName })}
          description={t('changeDescription')}
        />
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <fieldset>
            <legend className="mb-1.5 text-sm font-medium text-ink">{t('newRole')}</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {ROLES.map((role) => (
                <label
                  key={role}
                  className={cn(
                    'flex min-h-14 cursor-pointer items-start gap-3 rounded-xl border px-3 py-2.5 transition-colors',
                    selected === role
                      ? 'border-brand-700 bg-brand-50'
                      : 'border-line hover:border-brand-300',
                  )}
                >
                  <input
                    type="radio"
                    value={role}
                    {...form.register('role')}
                    className="mt-1 size-4 accent-brand-700"
                  />
                  <span>
                    <span className="block text-sm font-semibold text-ink">
                      {roles(role)}
                      {role === currentRole && (
                        <span className="ml-1.5 text-xs font-normal text-stone">
                          ({t('current')})
                        </span>
                      )}
                    </span>
                    <span className="block text-xs text-stone">{t(`roleHints.${role}`)}</span>
                  </span>
                </label>
              ))}
            </div>
            {form.formState.errors.role && (
              <FieldError>{form.formState.errors.role.message}</FieldError>
            )}
          </fieldset>
          {(selected === 'admin' || currentRole === 'admin') && selected !== currentRole && (
            <FieldHint className="flex items-start gap-2 rounded-lg bg-warning/8 px-3 py-2 text-warning">
              <ShieldCheck className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              {t('adminWarning')}
            </FieldHint>
          )}
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {dialog('cancel')}
            </Button>
            <Button type="submit" variant="primary" disabled={pending}>
              {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
              {t('confirm')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
