'use client';

import { useTranslations } from 'next-intl';
import Script from 'next/script';
import { useSyncExternalStore } from 'react';
import { Link } from '@/i18n/navigation';
import { CONSENT_EVENT, CONSENT_KEY, readConsent, type Consent } from '@/lib/analytics';
import { ui } from './ui';

export interface AnalyticsIds {
  /** Google Analytics 4 (G-XXXXXXX). */
  readonly gaId: string | null;
  /** Píxel de Meta. */
  readonly metaPixelId: string | null;
  /** Google Ads (AW-XXXXXXX). */
  readonly adsId: string | null;
}

// Los identificadores se interpolan en un <script>: solo se aceptan caracteres inofensivos.
const SAFE_ID = /^[A-Za-z0-9-]{4,30}$/;
const safe = (id: string | null) => (id && SAFE_ID.test(id) ? id : null);

const subscribe = (onChange: () => void) => {
  window.addEventListener(CONSENT_EVENT, onChange);
  window.addEventListener('storage', onChange);
  return () => {
    window.removeEventListener(CONSENT_EVENT, onChange);
    window.removeEventListener('storage', onChange);
  };
};

/** Estado de consentimiento: `undefined` en el servidor (para no mostrar nada antes de hidratar). */
function useConsent(): Consent | undefined {
  return useSyncExternalStore(subscribe, readConsent, () => undefined);
}

function decide(value: Exclude<Consent, null>) {
  window.localStorage.setItem(CONSENT_KEY, value);
  window.dispatchEvent(new Event(CONSENT_EVENT));
}

/**
 * Analítica y publicidad (GA4, Meta Pixel, Google Ads): nada se carga hasta que la persona acepta. Si rechaza,
 * no se instala ningún script de seguimiento. Los eventos de conversión viven en `lib/analytics.ts`.
 */
export function Analytics({ ids }: { ids: AnalyticsIds }) {
  const consent = useConsent();
  const t = useTranslations('consent');
  const gaId = safe(ids.gaId);
  const adsId = safe(ids.adsId);
  const pixelId = safe(ids.metaPixelId);
  const configured = Boolean(gaId || adsId || pixelId);

  if (!configured || consent === undefined) return null;

  return (
    <>
      {consent === 'granted' && (gaId || adsId) && (
        <>
          <Script
            src={`https://www.googletagmanager.com/gtag/js?id=${gaId ?? adsId}`}
            strategy="afterInteractive"
          />
          <Script id="gtag-init" strategy="afterInteractive">
            {`window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}window.gtag=gtag;gtag('js',new Date());${
              gaId ? `gtag('config','${gaId}');` : ''
            }${adsId ? `gtag('config','${adsId}');` : ''}`}
          </Script>
        </>
      )}
      {consent === 'granted' && pixelId && (
        <Script id="meta-pixel" strategy="afterInteractive">
          {`!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','${pixelId}');fbq('track','PageView');`}
        </Script>
      )}

      {consent === null && (
        <div
          role="dialog"
          aria-label={t('text')}
          className="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-3xl rounded-2xl border border-line bg-white p-4 shadow-lg"
        >
          <p className="text-sm text-ink">
            {t('text')}{' '}
            <Link href="/legal/privacy" className="font-medium text-brand-800 underline">
              {t('privacy')}
            </Link>
          </p>
          <div className="mt-3 flex gap-3">
            <button type="button" onClick={() => decide('denied')} className={ui.buttonSecondary}>
              {t('decline')}
            </button>
            <button type="button" onClick={() => decide('granted')} className={ui.buttonPrimary}>
              {t('accept')}
            </button>
          </div>
        </div>
      )}
    </>
  );
}
