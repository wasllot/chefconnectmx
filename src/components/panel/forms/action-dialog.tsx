'use client';

import { Loader2 } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useId, useState, type ReactNode } from 'react';
import { useFormStatus } from 'react-dom';
import { Button, type ButtonProps } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTrigger,
} from '@/components/ui/dialog';
import { FieldHint, Input, Label, NativeSelect, Textarea } from '@/components/ui/field';

export interface ActionField {
  readonly name: string;
  readonly label: string;
  readonly type?: 'text' | 'textarea' | 'select';
  readonly required?: boolean;
  readonly minLength?: number;
  readonly maxLength?: number;
  readonly defaultValue?: string;
  readonly hint?: string;
  readonly options?: ReadonlyArray<{ readonly value: string; readonly label: string }>;
}

/**
 * Botón que abre un diálogo con un formulario corto enviado a una Server Action (avisar a un aliado, rechazar una
 * solicitud de alta, resolver una reclamación…). La acción valida otra vez en el servidor y redirige con el resultado;
 * aquí solo hay validación nativa del navegador y el estado «enviando».
 */
export function ActionDialog({
  triggerLabel,
  triggerVariant = 'secondary',
  triggerSize = 'sm',
  triggerIcon,
  title,
  description,
  action,
  fields = [],
  submitLabel,
  submitVariant = 'primary',
  children,
}: {
  triggerLabel: string;
  triggerVariant?: ButtonProps['variant'];
  triggerSize?: ButtonProps['size'];
  triggerIcon?: ReactNode;
  title: string;
  description?: string;
  action: (formData: FormData) => Promise<void>;
  fields?: readonly ActionField[];
  submitLabel: string;
  submitVariant?: ButtonProps['variant'];
  children?: ReactNode;
}) {
  const t = useTranslations('panel.dialog');
  const [open, setOpen] = useState(false);
  const id = useId();
  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <Button type="button" variant={triggerVariant} size={triggerSize}>
          {triggerIcon}
          {triggerLabel}
        </Button>
      </DialogTrigger>
      <DialogContent closeLabel={t('close')}>
        <DialogHeader title={title} description={description} />
        <form action={action} className="space-y-4">
          {children}
          {fields.map((field) => {
            const fieldId = `${id}-${field.name}`;
            return (
              <div key={field.name}>
                <Label htmlFor={fieldId}>{field.label}</Label>
                {field.type === 'textarea' ? (
                  <Textarea
                    id={fieldId}
                    name={field.name}
                    required={field.required}
                    minLength={field.minLength}
                    maxLength={field.maxLength}
                    defaultValue={field.defaultValue}
                    rows={4}
                  />
                ) : field.type === 'select' ? (
                  <NativeSelect
                    id={fieldId}
                    name={field.name}
                    required={field.required}
                    defaultValue={field.defaultValue}
                  >
                    {field.options?.map((option) => (
                      <option key={option.value} value={option.value}>
                        {option.label}
                      </option>
                    ))}
                  </NativeSelect>
                ) : (
                  <Input
                    id={fieldId}
                    name={field.name}
                    required={field.required}
                    minLength={field.minLength}
                    maxLength={field.maxLength}
                    defaultValue={field.defaultValue}
                  />
                )}
                {field.hint && <FieldHint>{field.hint}</FieldHint>}
              </div>
            );
          })}
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {t('cancel')}
            </Button>
            <SubmitButton label={submitLabel} variant={submitVariant} />
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/** Botón de envío con estado «enviando» (deshabilitado mientras corre la Server Action). */
export function SubmitButton({
  label,
  variant = 'primary',
  size = 'md',
  className,
  icon,
}: {
  label: string;
  variant?: ButtonProps['variant'];
  size?: ButtonProps['size'];
  className?: string;
  icon?: ReactNode;
}) {
  const { pending } = useFormStatus();
  return (
    <Button type="submit" variant={variant} size={size} disabled={pending} className={className}>
      {pending ? <Loader2 className="animate-spin" aria-hidden="true" /> : icon}
      {label}
    </Button>
  );
}
