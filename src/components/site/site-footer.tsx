import Image from 'next/image';
import { getLocale, getTranslations } from 'next-intl/server';
import { loadConfig } from '@/config/env';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { LanguageSwitcher } from '@/components/language-switcher';
import { ui } from '@/components/ui';
import { listZones } from '@/web/catalog-data';
import { sectionHref } from '@/web/cms/paths';
import { loadSiteGlobals } from '@/web/cms/site-globals';
import { siteUrl } from '@/web/site';
import { Reveal, RevealText, Rule } from './reveal';
import { Arrow, SmartLink } from './smart-link';

async function loadZones() {
  try {
    // Compartidas con la página (portada, catálogo, zonas…): una sola llamada a la API por petición.
    return await listZones();
  } catch {
    // El pie nunca debe tumbar la página: sin zonas, el buscador del pie ofrece "cualquier zona".
    return [];
  }
}

const linkClass = 'link-draw inline-flex min-h-11 items-center text-cream/80 hover:text-cream';

/**
 * Pie gigante (02 §6.6): título de cierre con el botón dorado, tres columnas de enlaces con filetes, un buscador de
 * líneas subrayadas ("Planea tu experiencia": zona e invitados → catálogo) y la fila legal. La palabra gigante en
 * contorno deriva con el scroll donde el navegador lo permite (CSS, sin JS) y es decorativa.
 *
 * Nota: el sitio aún no tiene endpoint de boletín; cuando exista, el mismo estilo de campo de línea sirve para él.
 */
export async function SiteFooter() {
  const locale = (await getLocale()) as Locale;
  const t = await getTranslations('site');
  const footer = await getTranslations('footer');
  const { env } = loadConfig();
  const zones = await loadZones();
  // Contenido del pie desde los globales del CMS (`footer`, `contact`); sin ellos, el de código.
  const globals = await loadSiteGlobals(locale);
  const origin = siteUrl();
  const fromCms = (links: readonly { label: string; href: string }[]) =>
    links.map((link) => ({ label: link.label, href: sectionHref(link.href, locale, origin) }));
  const [cmsExplore, cmsCompany] = globals.footer?.columns ?? [];

  const explore = cmsExplore
    ? fromCms(cmsExplore.links)
    : [
        { href: '/allies?type=chef', label: t('links.chefs') },
        { href: '/allies?type=mixologist', label: t('links.mixologists') },
        { href: '/allies?type=sommelier', label: t('links.sommeliers') },
        { href: '/allies', label: t('links.allAllies') },
      ];
  const company = cmsCompany
    ? fromCms(cmsCompany.links)
    : [
        { href: '/how-it-works', label: t('links.howItWorks') },
        { href: '/guarantee', label: t('links.guarantee') },
        { href: '/verification', label: t('links.verification') },
        { href: '/faq', label: t('links.faq') },
        { href: '/become-an-ally', label: t('links.becomeAlly') },
      ];
  const legal = globals.footer
    ? fromCms(globals.footer.legal)
    : [
        { href: '/legal/terms', label: footer('terms') },
        { href: '/legal/privacy', label: footer('privacy') },
      ];
  const social = globals.footer ? fromCms(globals.footer.social) : [];
  const email = globals.contact?.email || env.SUPPORT_EMAIL;
  const whatsapp = globals.contact?.whatsapp || env.WHATSAPP_NUMBER || null;
  const phone = globals.contact?.phone || null;
  const tagline = globals.footer?.note || footer('tagline');

  return (
    <footer className="tone-dark grain relative overflow-hidden bg-night">
      <div className="page-grid pt-(--section-y) pb-10">
        <Reveal variant="fade" className="lg:col-span-10 lg:col-start-2">
          <p className={ui.sectionLabel}>{t('footer.kicker')}</p>
        </Reveal>
        <RevealText
          as="h2"
          text={t('footer.title')}
          className="mt-5 font-display text-display-l lg:col-span-10 lg:col-start-2"
        />
        <Reveal
          variant="slide"
          index={2}
          className="mt-10 flex flex-wrap items-center gap-x-8 gap-y-4 lg:col-span-10 lg:col-start-2"
        >
          <Link href="/allies" className={ui.pillGold}>
            {t('footer.cta')}
            <Arrow />
          </Link>
          <Link href="/become-an-ally" className={`${ui.linkDraw} min-h-11`}>
            {t('footer.ctaAlly')}
          </Link>
        </Reveal>

        <Rule className="mt-(--section-y-s)" />

        <div className="mt-10 grid gap-x-(--grid-gap) gap-y-10 sm:grid-cols-2 lg:col-span-11 lg:col-start-2 lg:grid-cols-11">
          <nav aria-labelledby="footer-explore" className="lg:col-span-2">
            <h3 id="footer-explore" className="label font-sans text-brand-400">
              {cmsExplore?.title ?? footer('explore')}
            </h3>
            <ul className="mt-4">
              {explore.map((link) => (
                <li key={`${link.href}-${link.label}`}>
                  <SmartLink href={link.href} className={linkClass}>
                    {link.label}
                  </SmartLink>
                </li>
              ))}
            </ul>
          </nav>
          <nav aria-labelledby="footer-company" className="lg:col-span-3">
            <h3 id="footer-company" className="label font-sans text-brand-400">
              {cmsCompany?.title ?? t('footer.company')}
            </h3>
            <ul className="mt-4">
              {company.map((link) => (
                <li key={`${link.href}-${link.label}`}>
                  <SmartLink href={link.href} className={linkClass}>
                    {link.label}
                  </SmartLink>
                </li>
              ))}
            </ul>
          </nav>
          <div className="lg:col-span-3">
            <h3 className="label font-sans text-brand-400">{footer('contact')}</h3>
            <ul className="mt-4">
              <li>
                <a href={`mailto:${email}`} className={`${linkClass} break-all`}>
                  {email}
                </a>
              </li>
              {whatsapp && (
                <li>
                  <a href={`https://wa.me/${whatsapp}`} rel="noopener" className={linkClass}>
                    WhatsApp
                  </a>
                </li>
              )}
              {phone && (
                <li>
                  <a href={`tel:${phone.replace(/[^\d+]/g, '')}`} className={linkClass}>
                    {phone}
                  </a>
                </li>
              )}
              {legal.map((link) => (
                <li key={`${link.href}-${link.label}`}>
                  <SmartLink href={link.href} className={linkClass}>
                    {link.label}
                  </SmartLink>
                </li>
              ))}
              {social.map((link) => (
                <li key={`${link.href}-${link.label}`}>
                  <SmartLink href={link.href} className={linkClass}>
                    {link.label}
                  </SmartLink>
                </li>
              ))}
            </ul>
          </div>

          <form
            method="get"
            action={`/${locale}/allies`}
            aria-labelledby="footer-plan"
            className="sm:col-span-2 lg:col-span-3"
          >
            <h3 id="footer-plan" className="label font-sans text-brand-400">
              {t('footer.plan.title')}
            </h3>
            <div className="mt-4 grid grid-cols-[1fr_6.5rem] gap-x-5 gap-y-1">
              <div>
                <label htmlFor="footer-zone" className="text-xs text-cream/70">
                  {t('footer.plan.zone')}
                </label>
                <select id="footer-zone" name="zone" defaultValue="" className={ui.fieldLine}>
                  <option value="">{t('footer.plan.anyZone')}</option>
                  {zones.map((zone) => (
                    <option key={zone.id} value={zone.slug}>
                      {zone.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label htmlFor="footer-guests" className="text-xs text-cream/70">
                  {t('footer.plan.guests')}
                </label>
                <input
                  id="footer-guests"
                  name="guests"
                  type="number"
                  min={1}
                  max={200}
                  inputMode="numeric"
                  className={ui.fieldLine}
                />
              </div>
            </div>
            <button type="submit" className={`${ui.linkDraw} mt-5 min-h-11 text-brand-300`}>
              {t('footer.plan.submit')}
              <Arrow />
            </button>
          </form>
        </div>
      </div>

      <p
        aria-hidden="true"
        className="drift text-outline pointer-events-none overflow-hidden px-(--page-margin) font-display text-[clamp(3.5rem,13vw,15rem)] leading-none font-light tracking-[-0.03em] whitespace-nowrap select-none"
      >
        {t('footer.drift')}
      </p>

      <div className="border-t border-cream/10">
        <div className="page-wrap flex flex-wrap items-center justify-between gap-x-8 gap-y-3 py-6 text-xs text-cream/70">
          <div className="flex items-center gap-5">
            <Image
              src="/brand/logo.png"
              alt="ChefConnectMX"
              width={600}
              height={207}
              sizes="104px"
              className="h-8 w-auto"
            />
            <p>{footer('rights', { year: new Date().getFullYear() })}</p>
          </div>
          <p className="max-w-md">{tagline}</p>
          <LanguageSwitcher />
        </div>
      </div>
    </footer>
  );
}
