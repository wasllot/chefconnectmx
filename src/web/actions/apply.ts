'use server';

import { z } from 'zod';
import { ALLY_DOCUMENT_TYPES, type AllyDocumentType } from '@/domain/ally/ally-profile';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import type { ErrorCode } from '@/domain/shared/errors';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { fileField } from '../flash';
import { getSessionUser, toActor } from '../session';

/** Estado del formulario de alta: conserva lo que la persona escribió (los archivos hay que volver a elegirlos). */
export type ApplyFormState =
  { readonly errorCode: ErrorCode; readonly values: Readonly<Record<string, string>> } | undefined;

const schema = z.object({
  type: z.enum(ALLY_TYPES),
  displayName: z.string().trim().min(2).max(80),
  yearsOfExperience: z.coerce.number().int().min(0).max(80),
  languages: z.string().max(200),
  transport: z.string().max(200),
  certifications: z.string().max(500),
  curp: z.string().trim().max(30),
  rfc: z.string().trim().max(20),
});

export async function submitApplicationAction(
  locale: Locale,
  _previous: ApplyFormState,
  formData: FormData,
): Promise<ApplyFormState> {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });

  const values = Object.fromEntries(
    [...formData.entries()].filter(
      (entry): entry is [string, string] => typeof entry[1] === 'string',
    ),
  );
  const parsed = schema.safeParse(values);
  if (!parsed.success) return { errorCode: 'validation_failed', values };

  const files: Partial<
    Record<AllyDocumentType, NonNullable<Awaited<ReturnType<typeof fileField>>>>
  > = {};
  for (const type of ALLY_DOCUMENT_TYPES) {
    const file = await fileField(formData, `file_${type}`);
    if (file) files[type] = file;
  }

  const { useCases } = await getContainer();
  const result = await useCases.submitAllyApplication.execute({
    actor: toActor(user),
    type: parsed.data.type,
    displayName: parsed.data.displayName,
    yearsOfExperience: parsed.data.yearsOfExperience,
    languages: parsed.data.languages
      .split(',')
      .map((l) => l.trim())
      .filter(Boolean),
    transport: parsed.data.transport || null,
    certifications: parsed.data.certifications || null,
    curp: parsed.data.curp,
    rfc: parsed.data.rfc,
    files,
  });
  if (!result.ok) return { errorCode: result.error.code, values };

  redirect({ href: { pathname: '/ally/apply', query: { ok: 'submitted' } }, locale });
}
