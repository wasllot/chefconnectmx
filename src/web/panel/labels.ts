import 'server-only';
import { getTranslations } from 'next-intl/server';
import { parseRejectionReason } from '@/application/read-models/panels';

/** Textos legibles para códigos que la API guarda tal cual (motivo de reembolso, motivo de rechazo). */
export async function refundReasonLabel(): Promise<(reason: string) => string> {
  const t = await getTranslations('panel.refundReason');
  return (reason) => {
    const match = /^cancelled_by_(diner|ally):(full|partial|none|ally_fault)$/.exec(reason);
    if (!match) return reason;
    const [, party, tier] = match as unknown as [
      string,
      'diner' | 'ally',
      'full' | 'partial' | 'none' | 'ally_fault',
    ];
    return t('format', { party: t(`party.${party}`), tier: t(`tier.${tier}`) });
  };
}

export async function rejectionReasonLabel(): Promise<(stored: string | null) => string | null> {
  const t = await getTranslations('panel.rejection');
  return (stored) => {
    const parsed = parseRejectionReason(stored);
    if (!parsed) return null;
    const label = t(`reasons.${parsed.code}`);
    return parsed.text ? `${label}: ${parsed.text}` : label;
  };
}
