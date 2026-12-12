import { CheckCheck, ShieldCheck } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { ClaimDetail } from '@/application/ports/money-risk';
import {
  ClaimAllyResponse,
  ClaimEvidenceList,
  ClaimOutcomeSummary,
  EVIDENCE_ACCEPT,
} from '@/components/claims/claim-parts';
import { Countdown } from '@/components/panel/countdown';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime } from '@/components/panel/format';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { respondToClaimAction } from '@/web/actions/money-risk';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.claims');

type Props = { params: Promise<{ locale: Locale }> };

/** ¿Puede responder todavía? (la API lo decide; aquí solo se muestra u oculta el formulario). */
const canRespond = (claim: ClaimDetail, now: Date) =>
  claim.status === 'open' &&
  claim.allyResponse === null &&
  claim.allyResponseDeadline !== null &&
  claim.allyResponseDeadline > now;

/**
 * Reclamaciones del aliado (M-03): lo que reportó el comensal con su evidencia, el plazo para responder (cuenta regresiva) y el
 * formulario para mandar su versión con fotos o PDF; debajo, las resueltas con su resultado.
 */
export default async function AllyClaimsPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/claims');

  const t = await getTranslations('panel.allyClaims');
  const types = await getTranslations('admin.claims.types');
  const { moneyRisk, clock } = await getContainer();
  const now = clock.now();
  const claims = await moneyRisk.listClaims();
  const open = claims.filter((claim) => claim.status === 'open');
  const resolved = claims.filter((claim) => claim.status === 'resolved');

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />

      <section aria-labelledby="open-claims">
        <SectionTitle id="open-claims" title={t('open')} />
        {open.length === 0 ? (
          <EmptyState
            compact
            icon={ShieldCheck}
            title={t('noneOpen')}
            description={t('noneOpenHint')}
          />
        ) : (
          <ul className="grid gap-5 xl:grid-cols-2">
            {open.map((claim) => (
              <li key={claim.id}>
                <Card className="flex h-full flex-col">
                  <CardHeader>
                    <div className="min-w-0">
                      <p className="flex flex-wrap items-center gap-2">
                        <span className="text-lg font-semibold text-ink">
                          {t('booking', { folio: claim.folio })}
                        </span>
                        <Badge tone="warning">{types(claim.type)}</Badge>
                      </p>
                      <p className="mt-1 text-sm text-stone">
                        {t('by', { name: claim.openedByName })} ·{' '}
                        {dateTime(claim.createdAt, locale)}
                      </p>
                    </div>
                    <div className="flex flex-col items-end gap-1.5">
                      <Badge tone="danger" dot>
                        {t('paused')}
                      </Badge>
                      {canRespond(claim, now) && claim.allyResponseDeadline && (
                        <Countdown
                          deadline={claim.allyResponseDeadline.toISOString()}
                          now={now.toISOString()}
                          label={t('deadline')}
                        />
                      )}
                    </div>
                  </CardHeader>
                  <CardContent className="flex-1 space-y-4">
                    <p className="rounded-xl bg-cream px-4 py-3 text-sm leading-relaxed whitespace-pre-line text-ink">
                      {claim.description}
                    </p>
                    <ClaimEvidenceList evidence={claim.evidence} locale={locale} />
                    {canRespond(claim, now) ? null : claim.allyResponse !== null ? (
                      <>
                        <ClaimAllyResponse claim={claim} locale={locale} now={now} />
                        <p className="text-sm text-stone">{t('answered')}</p>
                      </>
                    ) : (
                      <p className="text-sm text-stone">{t('closed')}</p>
                    )}
                  </CardContent>
                  {canRespond(claim, now) && (
                    <CardFooter>
                      <form
                        action={respondToClaimAction.bind(null, locale, claim.id)}
                        className="w-full space-y-3"
                      >
                        <div>
                          <Label htmlFor={`response-${claim.id}`}>{t('response')}</Label>
                          <Textarea
                            id={`response-${claim.id}`}
                            name="response"
                            required
                            minLength={10}
                            maxLength={2000}
                            rows={4}
                          />
                        </div>
                        <div>
                          <Label htmlFor={`evidence-${claim.id}`}>{t('evidence')}</Label>
                          <Input
                            id={`evidence-${claim.id}`}
                            name="evidence"
                            type="file"
                            multiple
                            accept={EVIDENCE_ACCEPT}
                            className="h-auto py-2"
                          />
                          <FieldHint>{t('evidenceHint')}</FieldHint>
                        </div>
                        <SubmitButton
                          label={t('submit')}
                          icon={<CheckCheck aria-hidden="true" />}
                        />
                      </form>
                    </CardFooter>
                  )}
                </Card>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section aria-labelledby="resolved-claims" className="mt-10">
        <SectionTitle id="resolved-claims" title={t('resolved')} />
        {resolved.length === 0 ? (
          <p className="text-sm text-stone">{t('noneResolved')}</p>
        ) : (
          <ul className="space-y-4">
            {resolved.map((claim) => (
              <li key={claim.id}>
                <Card>
                  <CardContent className="space-y-3">
                    <p className="flex flex-wrap items-center gap-2 text-sm">
                      <span className="font-semibold text-ink">
                        {t('booking', { folio: claim.folio })}
                      </span>
                      <Badge>{types(claim.type)}</Badge>
                      <span className="text-stone">{dateTime(claim.createdAt, locale)}</span>
                    </p>
                    <p className="text-sm whitespace-pre-line text-ink">{claim.description}</p>
                    <ClaimOutcomeSummary claim={claim} locale={locale} />
                  </CardContent>
                </Card>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
