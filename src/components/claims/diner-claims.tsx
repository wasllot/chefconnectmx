import { getTranslations } from 'next-intl/server';
import { ui } from '@/components/ui';
import { Badge } from '@/components/ui/badge';
import type { ClaimType } from '@/domain/booking/claims';
import type { BookingId, Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { openClaimWithEvidenceAction } from '@/web/actions/money-risk';
import { formatDateTime } from '@/web/format';
import {
  ClaimAllyResponse,
  ClaimEvidenceList,
  ClaimOutcomeSummary,
  EVIDENCE_ACCEPT,
} from './claim-parts';

/**
 * Reclamaciones del comensal en el detalle de su reserva (M-03): las que ya abrió (estado, evidencia de ambas partes, plazo del
 * aliado y resultado) y, si la ventana sigue abierta, el formulario con fotos o PDF. La API valida cantidad, tamaño, tipo real y
 * la ventana para reclamar.
 */
export async function DinerClaims({
  locale,
  folio,
  bookingId,
  claimTypes,
  now,
}: {
  locale: Locale;
  folio: string;
  bookingId: BookingId;
  /** Tipos de reclamación que todavía se pueden abrir (vacío = ventana cerrada). */
  claimTypes: readonly ClaimType[];
  now: Date;
}) {
  const t = await getTranslations('bookings.claim');
  const { moneyRisk } = await getContainer();
  const claims = await moneyRisk.listClaims({ bookingId });
  if (claims.length === 0 && claimTypes.length === 0) return null;

  return (
    <>
      {claims.length > 0 && (
        <section className={`${ui.card} mt-6 space-y-5`} aria-labelledby="claims-title">
          <h2 id="claims-title" className="font-display text-xl font-semibold">
            {t('yours')}
          </h2>
          <ul className="space-y-6">
            {claims.map((claim) => (
              <li
                key={claim.id}
                className="space-y-3 border-t border-ink/10 pt-4 first:border-0 first:pt-0"
              >
                <p className="flex flex-wrap items-center gap-2 text-sm">
                  <span className="font-semibold text-ink">{t(`types.${claim.type}`)}</span>
                  <Badge tone={claim.status === 'open' ? 'warning' : 'success'} dot>
                    {t(claim.status === 'open' ? 'statusOpen' : 'statusResolved')}
                  </Badge>
                  <span className="text-xs text-muted">
                    {formatDateTime(claim.createdAt, locale)}
                  </span>
                </p>
                <p className="text-sm leading-relaxed whitespace-pre-line">{claim.description}</p>
                <ClaimEvidenceList evidence={claim.evidence} locale={locale} />
                <ClaimAllyResponse claim={claim} locale={locale} now={now} />
                <ClaimOutcomeSummary claim={claim} locale={locale} showAllyCharge={false} />
              </li>
            ))}
          </ul>
        </section>
      )}

      {claimTypes.length > 0 && (
        <details className={`${ui.card} mt-6`}>
          <summary className="cursor-pointer font-display text-xl font-semibold">
            {t('title')}
          </summary>
          <form
            action={openClaimWithEvidenceAction.bind(null, locale, folio)}
            className="mt-4 space-y-4"
          >
            <p className="text-sm text-muted">{t('hint')}</p>
            <div>
              <label htmlFor="claim-type" className={ui.label}>
                {t('type')}
              </label>
              <select id="claim-type" name="type" className={`${ui.input} max-w-sm`}>
                {claimTypes.map((type) => (
                  <option key={type} value={type}>
                    {t(`types.${type}`)}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label htmlFor="claim-description" className={ui.label}>
                {t('description')}
              </label>
              <textarea
                id="claim-description"
                name="description"
                rows={4}
                required
                minLength={10}
                maxLength={2000}
                className={ui.input}
              />
            </div>
            <div>
              <label htmlFor="claim-evidence" className={ui.label}>
                {t('evidence')}
              </label>
              <input
                id="claim-evidence"
                name="evidence"
                type="file"
                multiple
                accept={EVIDENCE_ACCEPT}
                aria-describedby="claim-evidence-hint"
                className={`${ui.input} py-2`}
              />
              <p id="claim-evidence-hint" className="mt-1.5 text-xs text-muted">
                {t('evidenceHint')}
              </p>
            </div>
            <button type="submit" className={ui.buttonDanger}>
              {t('submit')}
            </button>
          </form>
        </details>
      )}
    </>
  );
}
