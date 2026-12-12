import type { ComponentProps } from 'react';
import { cn } from './cn';

/** Campos de formulario del panel: 40 px de alto (44 px en táctil), filete `line` y anillo de foco `brand-700`. */
const control =
  'w-full rounded-lg border border-line bg-white px-3 text-sm text-ink shadow-xs transition-[border-color,box-shadow] duration-150 outline-none placeholder:text-stone/70 hover:border-stone/40 focus-visible:border-brand-700 focus-visible:ring-2 focus-visible:ring-brand-700/20 disabled:cursor-not-allowed disabled:opacity-60 aria-invalid:border-danger aria-invalid:ring-danger/15';

export function Input({ className, ...props }: ComponentProps<'input'>) {
  return <input data-slot="input" className={cn(control, 'h-10 py-2', className)} {...props} />;
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
  return (
    <textarea data-slot="textarea" className={cn(control, 'min-h-20 py-2', className)} {...props} />
  );
}

/** `select` nativo con flecha propia: accesible por teclado y en lectores de pantalla sin trucos. */
export function NativeSelect({ className, ...props }: ComponentProps<'select'>) {
  return (
    <select
      data-slot="select"
      className={cn(
        control,
        "h-10 appearance-none bg-[url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' stroke='%235c564c' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m4 6 4 4 4-4'/%3E%3C/svg%3E\")] bg-[length:16px] bg-[right_0.6rem_center] bg-no-repeat py-2 pr-9",
        className,
      )}
      {...props}
    />
  );
}

export function Label({ className, ...props }: ComponentProps<'label'>) {
  return (
    <label
      data-slot="label"
      className={cn('mb-1.5 block text-sm font-medium text-ink', className)}
      {...props}
    />
  );
}

export function FieldHint({ className, ...props }: ComponentProps<'p'>) {
  return <p data-slot="hint" className={cn('mt-1.5 text-xs text-stone', className)} {...props} />;
}

export function FieldError({ className, ...props }: ComponentProps<'p'>) {
  return (
    <p
      data-slot="error"
      role="alert"
      className={cn('mt-1.5 text-xs font-medium text-danger', className)}
      {...props}
    />
  );
}
