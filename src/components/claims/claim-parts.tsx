import { FileText, Image as ImageIcon, Paperclip } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { ClaimDetail, ClaimEvidence } from '@/application/ports/money-risk';
import { dateTime, money } from '@/components/panel/format';
import { Badge } from '@/components/ui/badge';
import type { Locale } from '@/domain/shared/types';

/**
 * Piezas de una reclamación que comparten el comensal (detalle de la reserva), el aliado (`/ally/claims`) y el administrador
 * (`/admin/claims`): la evidencia de ambas partes, la versión del aliado con su plazo y el resultado. Los archivos se abren por
 * `/api/claims/evidence/{id}` (proxy autenticado: nunca hay una URL pública).
 */

const kilobytes = (bytes: number) => Math.max(1, Math.round(bytes / 1024));

export async function ClaimEvidenceList({
  evidence,
  locale,
}: {
  evidence: readonly ClaimEvidence[];
  locale: Locale;
}) {
  const t = await getTranslations('panel.claimParts');
  if (evidence.length === 0) {
    return (
      <p className="inline-flex items-center gap-1.5 text-xs text-stone">
        <Paperclip className="size-3.5" aria-hidden="true" />
        {t('noEvidence')}
      </p>
    );
  }
  return (
    <ul className="space-y-1.5" aria-label={t('evidenceTitle')}>
      {evidence.map((file) => {
        const Icon = file.contentType === 'application/pdf' ? FileText : ImageIcon;
        return (
          <li key={file.id} className="flex flex-wrap items-center gap-2 text-sm">
            <Badge tone={file.party === 'diner' ? 'info' : 'gold'}>
              {t(`party.${file.party}`)}
            </Badge>
            <a
              href={`/api/claims/evidence/${file.id}`}
              target="_blank"
              rel="noopener"
              className="inline-flex min-w-0 items-center gap-1.5 font-medium text-brand-700 hover:underline"
            >
              <Icon className="size-4 shrink-0" aria-hidden="true" />
              <span className="truncate">{file.fileName}</span>
            </a>
            <span className="text-xs text-stone">
              {t('size', { kb: kilobytes(file.sizeBytes) })} · {dateTime(file.createdAt, locale)}
            </span>
          </li>
        );
      })}
    </ul>
  );
}

/** La versión del aliado o, si aún no responde, su plazo. */
export async function ClaimAllyResponse({
  claim,
  locale,
  now,
}: {
  claim: ClaimDetail;
  locale: Locale;
  now: Date;
}) {
  const t = await getTranslations('panel.claimParts');
  if (claim.allyResponse !== null) {
    return (
      <div className="space-y-1">
        <p className="text-xs font-semibold tracking-wide text-stone uppercase">
          {t('allyResponseTitle')}
          {claim.allyRespondedAt && (
            <span className="ml-2 font-normal normal-case">
              {t('respondedAt', { date: dateTime(claim.allyRespondedAt, locale) })}
            </span>
          )}
        </p>
        <p className="rounded-xl bg-brand-50 px-4 py-3 text-sm leading-relaxed whitespace-pre-line text-ink">
          {claim.allyResponse}
        </p>
      </div>
    );
  }
  if (claim.status !== 'open' || claim.allyResponseDeadline === null) {
    return <p className="text-sm text-stone">{t('noResponse')}</p>;
  }
  return (
    <p className="text-sm text-stone">
      {claim.allyResponseDeadline > now
        ? t('responseDeadline', { date: dateTime(claim.allyResponseDeadline, locale) })
        : t('responseClosed', { date: dateTime(claim.allyResponseDeadline, locale) })}
    </p>
  );
}

/** El resultado de una reclamación resuelta, con sus montos. */
export async function ClaimOutcomeSummary({
  claim,
  locale,
  showAllyCharge = true,
}: {
  claim: ClaimDetail;
  locale: Locale;
  /** El comensal no necesita ver el descuento al aliado. */
  showAllyCharge?: boolean;
}) {
  const t = await getTranslations('panel.claimParts');
  if (claim.status !== 'resolved') return null;
  return (
    <div className="space-y-2 rounded-xl border border-line bg-cream/60 px-4 py-3 text-sm">
      <p className="flex flex-wrap items-center gap-2">
        <span className="font-semibold text-ink">{t('outcomeTitle')}</span>
        <Badge
          tone={claim.outcome === 'no_change' || claim.outcome === null ? 'neutral' : 'success'}
        >
          {t(`outcome.${claim.outcome ?? 'no_change'}`)}
        </Badge>
        {claim.resolvedAt && (
          <span className="text-xs text-stone">
            {t('resolvedAt', { date: dateTime(claim.resolvedAt, locale) })}
          </span>
        )}
      </p>
      {claim.refundAmount && <p>{t('refund', { amount: money(claim.refundAmount, locale) })}</p>}
      {claim.creditAmount && <p>{t('credit', { amount: money(claim.creditAmount, locale) })}</p>}
      {showAllyCharge && claim.allyCharge.isPositive() && (
        <p>{t('allyCharge', { amount: money(claim.allyCharge, locale) })}</p>
      )}
      {claim.resolution && <p className="whitespace-pre-line text-stone">{claim.resolution}</p>}
    </div>
  );
}

/** Tipos de archivo que acepta la API como evidencia (se validan otra vez por su firma). */
export const EVIDENCE_ACCEPT = 'image/jpeg,image/png,image/webp,application/pdf';
