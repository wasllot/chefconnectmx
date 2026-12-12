import { Ban, ShieldAlert } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { PayoutRisk } from '@/application/ports/money-risk';
import { cn } from '@/components/ui/cn';
import type { AllyId, Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { dateTime } from './format';

/**
 * Aviso de antifraude de la CLABE (M-06) en el panel del aliado: si su siguiente pago está retenido por un cambio reciente de
 * CLABE, o sus pagos están bloqueados (demasiados cambios o CLABE en la lista de bloqueo). Sin retención no dibuja nada. El
 * estado lo decide la API (`GET /ally/payout-status`).
 */
export async function PayoutHoldNotice({ locale, allyId }: { locale: Locale; allyId?: AllyId }) {
  const { moneyRisk, config } = await getContainer();
  const risk = await moneyRisk.payoutStatus(allyId);
  if (!risk || risk.status === 'clear') return null;

  const t = await getTranslations('panel.payoutRisk.ally');
  const { title, body } = noticeText(risk, locale, t);
  const blocked = risk.status === 'blocked';
  const Icon = blocked ? Ban : ShieldAlert;
  const email = config.env.SUPPORT_EMAIL;

  return (
    <section
      role="status"
      className={cn(
        'mb-6 flex gap-3 rounded-2xl border px-5 py-4',
        blocked ? 'border-danger/25 bg-danger/5' : 'border-warning/25 bg-warning/5',
      )}
    >
      <Icon
        className={cn('mt-0.5 size-5 shrink-0', blocked ? 'text-danger' : 'text-warning')}
        aria-hidden="true"
      />
      <div className="min-w-0">
        <h2 className="text-sm font-semibold text-ink">{title}</h2>
        <p className="mt-1 text-sm leading-relaxed text-stone">{body}</p>
        <a
          href={`mailto:${email}`}
          className="mt-2 inline-block text-sm font-medium text-brand-700 underline-offset-4 hover:underline"
        >
          {t('contact', { email })}
        </a>
      </div>
    </section>
  );
}

type NoticeTranslator = Awaited<ReturnType<typeof getTranslations<'panel.payoutRisk.ally'>>>;

function noticeText(
  risk: PayoutRisk,
  locale: Locale,
  t: NoticeTranslator,
): { title: string; body: string } {
  if (risk.status === 'held') {
    return {
      title: t('heldTitle'),
      body: t('held', {
        date: risk.heldUntil ? dateTime(risk.heldUntil, locale) : '—',
        last4: risk.clabeLast4 ?? '—',
      }),
    };
  }
  return risk.reason === 'blocklist'
    ? { title: t('blocklistTitle'), body: t('blocklist') }
    : { title: t('velocityTitle'), body: t('velocity') };
}
