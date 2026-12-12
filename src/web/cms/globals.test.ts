import { describe, expect, it } from 'vitest';
import { announcementVisible, parseGlobal } from './globals';

describe('globales del sitio', () => {
  const header = {
    logo: { mediaId: null, alt: 'ChefConnectMX' },
    menu: [{ label: 'Chefs', href: '/allies?type=chef', children: [] }],
    cta: { label: 'Reservar', href: '/allies' },
  };

  it('acepta la forma de partida del seeder y rechaza enlaces peligrosos (respaldo al código)', () => {
    expect(parseGlobal('header', header)).toEqual(header);
    expect(
      parseGlobal('header', {
        ...header,
        menu: [{ label: 'x', href: 'javascript:alert(1)', children: [] }],
      }),
    ).toBeNull();
    expect(parseGlobal('footer', null)).toBeNull();
    expect(parseGlobal('contact', { email: 'no-es-correo' })).toBeNull();
    expect(
      parseGlobal('contact', {
        email: '',
        whatsapp: '523221234567',
        phone: '',
        hours: '',
        address: '',
      }),
    ).not.toBeNull();
  });

  it('el aviso se muestra encendido, con texto y dentro de su vigencia', () => {
    const now = new Date('2027-01-10T12:00:00.000Z');
    const base = {
      enabled: true,
      text: 'Reserva tu cena de Navidad',
      linkLabel: '',
      href: '',
      startsAt: null,
      endsAt: null,
    };
    expect(announcementVisible(base, now)).toBe(true);
    expect(announcementVisible({ ...base, enabled: false }, now)).toBe(false);
    expect(announcementVisible({ ...base, text: ' ' }, now)).toBe(false);
    expect(announcementVisible({ ...base, startsAt: '2027-01-11T00:00:00.000Z' }, now)).toBe(false);
    expect(announcementVisible({ ...base, endsAt: '2027-01-10T12:00:00.000Z' }, now)).toBe(false);
    expect(
      announcementVisible(
        { ...base, startsAt: '2027-01-01T00:00:00.000Z', endsAt: '2027-02-01T00:00:00.000Z' },
        now,
      ),
    ).toBe(true);
  });
});
