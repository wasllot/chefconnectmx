'use server';

import { z } from 'zod';
import { DISH_CATEGORIES } from '@/domain/ally/ally-type';
import { PACKAGE_INCLUSION_ITEMS } from '@/domain/catalog/package-inclusions';
import { parseTimeOfDay } from '@/domain/catalog/availability';
import type { ErrorCode } from '@/domain/shared/errors';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, fileField, field, fields, intField } from '../flash';
import { getSessionUser, toActor } from '../session';

export type StudioFormState = { readonly errorCode?: ErrorCode } | undefined;

async function actorFor(locale: Locale) {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  return toActor(user);
}

const splitList = (value: string) =>
  value
    .split(',')
    .map((v) => v.trim())
    .filter(Boolean);

// ---- Perfil ----------------------------------------------------------------------------------

export async function saveProfileAction(locale: Locale, formData: FormData): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  const result = await useCases.updateAllyProfile.execute({
    actor,
    sourceLocale: locale,
    headline: { es: field(formData, 'headline_es'), en: field(formData, 'headline_en') },
    bio: { es: field(formData, 'bio_es'), en: field(formData, 'bio_en') },
    languages: splitList(field(formData, 'languages')),
    transport: field(formData, 'transport') || null,
    certifications: field(formData, 'certifications') || null,
    specialConditions: field(formData, 'specialConditions') || null,
    maxEventsPerWeek: intField(formData, 'maxEvents'),
    zoneIds: fields(formData, 'zone'),
    cuisineIds: fields(formData, 'cuisine'),
    retranslate: field(formData, 'retranslate') === 'on',
  });
  backWith(
    locale,
    '/ally/profile',
    result,
    result.ok && result.value.unpublished ? 'unpublished' : 'saved',
  );
}

export async function saveClabeAction(locale: Locale, formData: FormData): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/ally/profile',
    await useCases.setPayoutAccount.execute({ actor, clabe: field(formData, 'clabe') }),
    'payout',
  );
}

export async function publishProfileAction(locale: Locale): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/ally/profile',
    await useCases.publishAllyProfile.execute({ actor }),
    'published',
  );
}

export async function unpublishProfileAction(locale: Locale): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/ally/profile',
    await useCases.unpublishAllyProfile.execute({ actor }),
    // Despublicar a propósito no es el aviso de «quedó incompleto» (`unpublished`).
    'unpublishedOk',
  );
}

// ---- Platillos -------------------------------------------------------------------------------

export async function saveDishAction(
  locale: Locale,
  dishId: string | null,
  formData: FormData,
): Promise<void> {
  const actor = await actorFor(locale);
  const category = DISH_CATEGORIES.find((c) => c === field(formData, 'category'));
  if (!category) failWith(locale, '/ally/dishes', 'validation_failed');
  const { useCases } = await getContainer();
  const result = await useCases.saveDish.execute({
    actor,
    sourceLocale: locale,
    dishId,
    category: category!,
    name: { es: field(formData, 'name_es'), en: field(formData, 'name_en') },
    description: { es: field(formData, 'description_es'), en: field(formData, 'description_en') },
    retranslate: field(formData, 'retranslate') === 'on',
  });
  backWith(locale, '/ally/dishes', result);
}

export async function archiveDishAction(locale: Locale, dishId: string): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  const result = await useCases.archiveDish.execute({ actor, dishId });
  backWith(
    locale,
    '/ally/dishes',
    result,
    result.ok && result.value.unpublished ? 'unpublished' : 'archived',
  );
}

// ---- Paquetes --------------------------------------------------------------------------------

const localizedSchema = z.object({ es: z.string().max(2000), en: z.string().max(2000) });
const packageSchema = z.object({
  name: localizedSchema,
  description: localizedSchema,
  pairing: localizedSchema,
  includedEquipment: localizedSchema,
  durationMinutes: z.number().int(),
  minGuests: z.number().int(),
  maxGuests: z.number().int(),
  retranslate: z.boolean().default(false),
  /** «Qué incluye / qué no» (P-01): cada concepto de la lista cerrada, sin faltar ni sobrar. */
  inclusions: z.record(z.enum(PACKAGE_INCLUSION_ITEMS), z.boolean()).optional(),
  inclusionsNote: localizedSchema.optional(),
  courses: z
    .array(
      z.object({
        name: localizedSchema,
        mode: z.enum(['all_included', 'choose_n']),
        chooseCount: z.number().int().nullable(),
        dishIds: z.array(z.uuid()),
      }),
    )
    .max(8),
  tiers: z
    .array(
      z.object({
        minGuests: z.number().int(),
        maxGuests: z.number().int(),
        pricePesos: z.number().min(0).max(1_000_000),
      }),
    )
    .max(12),
});

/** Guarda un paquete. El editor es un formulario de cliente que manda todo como JSON en el campo `payload`. */
export async function savePackageAction(
  locale: Locale,
  packageId: string | null,
  _previous: StudioFormState,
  formData: FormData,
): Promise<StudioFormState> {
  const actor = await actorFor(locale);
  let parsed: z.infer<typeof packageSchema>;
  try {
    parsed = packageSchema.parse(JSON.parse(field(formData, 'payload')));
  } catch {
    return { errorCode: 'validation_failed' };
  }
  const { useCases } = await getContainer();
  const result = await useCases.savePackage.execute({
    actor,
    sourceLocale: locale,
    packageId,
    name: parsed.name,
    description: parsed.description,
    pairing: parsed.pairing,
    includedEquipment: parsed.includedEquipment,
    durationMinutes: parsed.durationMinutes,
    minGuests: parsed.minGuests,
    maxGuests: parsed.maxGuests,
    courses: parsed.courses,
    tiers: parsed.tiers.map((t) => ({
      minGuests: t.minGuests,
      maxGuests: t.maxGuests,
      priceCents: Math.round(t.pricePesos * 100),
    })),
    retranslate: parsed.retranslate,
    ...(parsed.inclusions ? { inclusions: parsed.inclusions } : {}),
    ...(parsed.inclusionsNote ? { inclusionsNote: parsed.inclusionsNote } : {}),
  });
  if (!result.ok) return { errorCode: result.error.code };
  backWith(locale, '/ally/packages', result);
}

export async function archivePackageAction(locale: Locale, packageId: string): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  const result = await useCases.archivePackage.execute({ actor, packageId });
  backWith(
    locale,
    '/ally/packages',
    result,
    result.ok && result.value.unpublished ? 'unpublished' : 'archived',
  );
}

// ---- Disponibilidad --------------------------------------------------------------------------

export async function saveAvailabilityAction(locale: Locale, formData: FormData): Promise<void> {
  const actor = await actorFor(locale);
  const days = fields(formData, 'day');
  const starts = fields(formData, 'start');
  const ends = fields(formData, 'end');

  const windows = days.flatMap((day, index) => {
    const start = parseTimeOfDay(starts[index] ?? '');
    // "00:00" como hora de fin significa el cierre del día (24:00).
    const rawEnd = parseTimeOfDay(ends[index] ?? '');
    const end = rawEnd === 0 ? 24 * 60 : rawEnd;
    return start !== null && end !== null
      ? [{ isoWeekday: Number(day), startMinute: start, endMinute: end }]
      : [];
  });
  // Una fila con horas ilegibles se rechaza completa en vez de ignorarse en silencio.
  if (windows.length !== days.length)
    failWith(locale, '/ally/availability', 'availability_invalid');

  const blockedDates = field(formData, 'blocked')
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean);

  const { useCases } = await getContainer();
  const result = await useCases.saveAvailability.execute({ actor, windows, blockedDates });
  backWith(
    locale,
    '/ally/availability',
    result,
    result.ok && result.value.unpublished ? 'unpublished' : 'saved',
  );
}

// ---- Fotos -----------------------------------------------------------------------------------

export async function uploadPhotoAction(
  locale: Locale,
  kind: 'avatar' | 'gallery',
  formData: FormData,
): Promise<void> {
  const actor = await actorFor(locale);
  const file = await fileField(formData, 'file');
  if (!file) failWith(locale, '/ally/photos', 'upload_invalid');

  const { useCases } = await getContainer();
  const result =
    kind === 'avatar'
      ? await useCases.setAvatar.execute({ actor, file: file! })
      : await useCases.addGalleryPhoto.execute({ actor, file: file! });
  backWith(locale, '/ally/photos', result, 'uploaded');
}

export async function removePhotoAction(locale: Locale, path: string): Promise<void> {
  const actor = await actorFor(locale);
  const { useCases } = await getContainer();
  const result = await useCases.removeGalleryPhoto.execute({ actor, path });
  backWith(
    locale,
    '/ally/photos',
    result,
    result.ok && result.value.unpublished ? 'unpublished' : 'removed',
  );
}
