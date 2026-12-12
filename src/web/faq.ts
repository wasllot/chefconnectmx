import { getTranslations } from 'next-intl/server';
import type { FaqItem } from '@/components/sections/types';
import type { BusinessRules } from '@/domain/rules/business-rules';
import type { Locale } from '@/domain/shared/types';

/**
 * Preguntas frecuentes (P-04) para comensales y aliados. Los textos viven en `messages/*.json` (`faq.*`) y **todas las
 * cifras** (horas, días, porcentajes, mínimos) se inyectan desde las reglas de negocio del contenedor: si cambia una
 * regla, cambia el texto.
 */
export const DINER_QUESTIONS = [
  'payment',
  'included',
  'lead',
  'cancel',
  'allyCancels',
  'allergies',
  'outOfZone',
  'problem',
  'invoice',
  'contact',
  'tip',
] as const;
export const ALLY_QUESTIONS = [
  'requirements',
  'cost',
  'payout',
  'publish',
  'respond',
  'prices',
  'cancel',
  'outside',
] as const;

export type DinerQuestion = (typeof DINER_QUESTIONS)[number];
export type AllyQuestion = (typeof ALLY_QUESTIONS)[number];

/** Valores de las reglas que usan los textos legales y de ayuda. */
export function ruleValues(rules: BusinessRules) {
  return {
    commissionPercent: rules.commissionBps / 100,
    responseHours: rules.responseWindowHours,
    urgentHours: rules.urgentWindowHours,
    urgentThreshold: rules.urgentThresholdHours,
    leadHours: rules.minLeadTimeHours,
    payoutHours: rules.payoutDelayHours,
    fullRefundDays: rules.cancellation.fullRefundMoreThanDays,
    partialRefundDays: rules.cancellation.partialRefundMoreThanDays,
    partialRefundPercent: rules.cancellation.partialRefundBps / 100,
    rescheduleMonths: rules.cancellation.rescheduleWindowMonths,
    claimNoncomplianceHours: rules.claimWindowHours.noncompliance,
    claimHealthHours: rules.claimWindowHours.health,
    claimDamageHours: rules.claimWindowHours.damage,
    minExperienceYears: rules.ally.minExperienceYears,
    bioMin: rules.ally.bioWords.min,
    bioMax: rules.ally.bioWords.max,
    minPhotos: rules.ally.minGalleryPhotos,
    packagesMin: rules.packages.min,
    packagesMax: rules.packages.max,
    warningsBeforeRemoval: rules.ally.warningsBeforeRemoval,
  };
}

export async function dinerFaq(
  locale: Locale,
  rules: BusinessRules,
  keys: readonly DinerQuestion[] = DINER_QUESTIONS,
): Promise<FaqItem[]> {
  const t = await getTranslations({ locale, namespace: 'faq.diner' });
  const v = ruleValues(rules);
  const values: Record<DinerQuestion, Record<string, number>> = {
    payment: { hours: v.responseHours, urgentHours: v.urgentHours, threshold: v.urgentThreshold },
    included: {},
    lead: { hours: v.leadHours },
    cancel: {
      full: v.fullRefundDays,
      partial: v.partialRefundDays,
      percent: v.partialRefundPercent,
    },
    allyCancels: {},
    allergies: {},
    outOfZone: {},
    problem: {
      noncompliance: v.claimNoncomplianceHours,
      health: v.claimHealthHours,
      damage: v.claimDamageHours,
    },
    invoice: {},
    contact: {},
    tip: {},
  };
  return keys.map((key) => ({
    question: t(`${key}.q`),
    answer: t(`${key}.a`, values[key]),
  }));
}

export async function allyFaq(
  locale: Locale,
  rules: BusinessRules,
  keys: readonly AllyQuestion[] = ALLY_QUESTIONS,
): Promise<FaqItem[]> {
  const t = await getTranslations({ locale, namespace: 'faq.ally' });
  const v = ruleValues(rules);
  const values: Record<AllyQuestion, Record<string, number>> = {
    requirements: { years: v.minExperienceYears },
    cost: { percent: v.commissionPercent },
    payout: { payoutHours: v.payoutHours },
    publish: {
      min: v.bioMin,
      max: v.bioMax,
      photos: v.minPhotos,
      pmin: v.packagesMin,
      pmax: v.packagesMax,
    },
    respond: { hours: v.responseHours, urgentHours: v.urgentHours, threshold: v.urgentThreshold },
    prices: { pmin: v.packagesMin, pmax: v.packagesMax },
    cancel: {},
    outside: { count: v.warningsBeforeRemoval },
  };
  return keys.map((key) => ({
    question: t(`${key}.q`),
    answer: t(`${key}.a`, values[key]),
  }));
}
