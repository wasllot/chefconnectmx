import { describe, expect, it } from 'vitest';
import { DEFAULT_BUSINESS_RULES } from '../rules/business-rules';
import {
  addDaysToDate,
  allergyDetailsValid,
  checkInPlan,
  dayStatus,
  firstAvailableDate,
  hasAllergies,
  isoWeekdayOf,
  mondayOf,
  normalizeAllergens,
  startTimesFor,
  type AllyAvailability,
  type CheckInTimes,
} from './operations';

const rules = DEFAULT_BUSINESS_RULES.operations;
/** Evento: miércoles 10 de febrero de 2027, 19:00–22:00 hora de México (UTC−6). */
const startsAt = new Date('2027-02-11T01:00:00.000Z');
const endsAt = new Date('2027-02-11T04:00:00.000Z');
const none: CheckInTimes = {
  attendanceConfirmedAt: null,
  onTheWayAt: null,
  startedAt: null,
  finishedAt: null,
};
const at = (iso: string) => new Date(iso);

describe('alergias', () => {
  it('normaliza los códigos: orden canónico, sin repetir y sin desconocidos', () => {
    expect(normalizeAllergens(['other', 'peanut', 'peanut', 'chocolate', 'gluten'])).toEqual([
      'gluten',
      'peanut',
      'other',
    ]);
  });

  it('hay alergias cuando la lista no está vacía', () => {
    expect(hasAllergies({ allergens: [] })).toBe(false);
    expect(hasAllergies({ allergens: ['fish'] })).toBe(true);
  });

  it('valida la gravedad y que «otro» venga descrito (como la API)', () => {
    expect(allergyDetailsValid([], 'none', null)).toBe(true);
    expect(allergyDetailsValid([], 'mild', null)).toBe(false);
    expect(allergyDetailsValid(['peanut'], 'none', null)).toBe(false);
    expect(allergyDetailsValid(['peanut'], 'severe', null)).toBe(true);
    expect(allergyDetailsValid(['other'], 'mild', '  ')).toBe(false);
    expect(allergyDetailsValid(['other'], 'mild', 'Kiwi')).toBe(true);
  });
});

describe('check-in del aliado', () => {
  const plan = (
    now: Date,
    checkIn: CheckInTimes = none,
    status: 'confirmed' | 'completed' | 'accepted' = 'confirmed',
  ) => checkInPlan({ status, startsAt, endsAt, checkIn, now, rules });

  it('antes de la ventana: se puede confirmar asistencia y «Voy en camino» aún no abre', () => {
    const result = plan(at('2027-02-10T18:00:00.000Z')); // 7 h antes
    expect(result.attendance.status).toBe('open');
    expect(result.next).toBe('on_the_way');
    expect(result.steps[0]).toMatchObject({
      status: 'not_yet',
      opensAt: new Date('2027-02-10T21:00:00.000Z'), // 4 h antes del inicio
    });
    expect(result.steps[1]?.status).toBe('locked');
  });

  it('dentro de la ventana, en orden', () => {
    const now = at('2027-02-10T23:00:00.000Z');
    expect(plan(now).steps.map((s) => s.status)).toEqual(['open', 'locked', 'locked']);
    const onTheWay = { ...none, attendanceConfirmedAt: now, onTheWayAt: now };
    const afterFirst = plan(now, onTheWay);
    expect(afterFirst.steps.map((s) => s.status)).toEqual(['done', 'open', 'locked']);
    expect(afterFirst.next).toBe('started');
    // Ya en camino, la confirmación de asistencia no se ofrece aparte.
    expect(afterFirst.attendance.status).toBe('done');
    expect(plan(now, { ...none, onTheWayAt: now }).attendance.status).toBe('closed');
  });

  it('«Terminé» se puede marcar después del fin (aunque el planificador ya la haya concluido)', () => {
    const later = at('2027-02-11T06:00:00.000Z'); // 2 h después del fin
    const checkIn = { ...none, onTheWayAt: startsAt, startedAt: startsAt };
    const result = plan(later, checkIn, 'completed');
    expect(result.steps.map((s) => s.status)).toEqual(['done', 'done', 'open']);
    expect(result.next).toBe('finished');
    expect(result.attendance.status).toBe('closed');
  });

  it('cerrada la ventana o sin pago, nada se puede marcar', () => {
    expect(plan(at('2027-02-11T11:00:00.000Z')).steps.every((s) => s.status === 'closed')).toBe(
      true,
    );
    expect(plan(at('2027-02-11T11:00:00.000Z')).next).toBeNull();
    const unpaid = plan(at('2027-02-10T23:00:00.000Z'), none, 'accepted');
    expect(unpaid.attendance.status).toBe('closed');
    expect(unpaid.steps.every((s) => s.status === 'closed')).toBe(true);
  });

  it('todo marcado: sin siguiente paso', () => {
    const t = at('2027-02-11T00:00:00.000Z');
    const result = plan(at('2027-02-11T05:00:00.000Z'), {
      attendanceConfirmedAt: t,
      onTheWayAt: t,
      startedAt: t,
      finishedAt: t,
    });
    expect(result.next).toBeNull();
    expect(result.steps.every((s) => s.status === 'done' && s.at === t)).toBe(true);
  });
});

describe('disponibilidad del formulario', () => {
  /** Mariana: de miércoles a domingo de 12:00 a 24:00. */
  const availability: AllyAvailability = {
    allyId: 'a1',
    timezone: 'America/Mexico_City',
    from: '2027-01-10',
    to: '2027-03-10',
    earliestStartsAt: new Date('2027-01-12T18:00:00.000Z'), // martes 12 de enero, 12:00
    maxEventsPerWeek: 3,
    windows: [3, 4, 5, 6, 7].map((isoWeekday) => ({ isoWeekday, start: '12:00', end: '24:00' })),
    blockedDates: ['2027-01-15'],
    // Jueves 14 de enero de 19:00 a 23:00.
    busy: [
      {
        startsAt: new Date('2027-01-15T01:00:00.000Z'),
        endsAt: new Date('2027-01-15T05:00:00.000Z'),
      },
    ],
    fullWeeks: ['2027-01-18'],
  };

  it('fechas locales: día de la semana, lunes y suma de días', () => {
    expect(isoWeekdayOf('2027-01-10')).toBe(7);
    expect(isoWeekdayOf('2027-01-13')).toBe(3);
    expect(mondayOf('2027-01-17')).toBe('2027-01-11');
    expect(addDaysToDate('2027-01-31', 1)).toBe('2027-02-01');
  });

  it('horas de inicio: dentro de la ventana, con el servicio completo y sin empalmes', () => {
    const wednesday = startTimesFor(availability, '2027-01-13', 240);
    expect(wednesday[0]).toBe('12:00');
    expect(wednesday.at(-1)).toBe('20:00'); // termina a las 24:00
    expect(wednesday).toHaveLength(17);

    const thursday = startTimesFor(availability, '2027-01-14', 240);
    // Ocupado de 19:00 a 23:00: el último inicio posible antes es 15:00; después ya no cabe.
    expect(thursday.at(-1)).toBe('15:00');
    expect(thursday).not.toContain('16:00');
  });

  it('respeta la anticipación mínima', () => {
    const tight: AllyAvailability = {
      ...availability,
      earliestStartsAt: new Date('2027-01-14T00:00:00.000Z'), // miércoles 13, 18:00
    };
    expect(startTimesFor(tight, '2027-01-13', 120)[0]).toBe('18:00');
  });

  it('estado de cada día para el calendario', () => {
    expect(dayStatus(availability, '2027-01-11', 240)).toBe('unavailable'); // antes de la anticipación
    expect(dayStatus(availability, '2027-01-12', 240)).toBe('off'); // martes no trabaja
    expect(dayStatus(availability, '2027-01-13', 240)).toBe('available');
    expect(dayStatus(availability, '2027-01-15', 240)).toBe('blocked');
    expect(dayStatus(availability, '2027-01-20', 240)).toBe('full'); // semana del 18 llena
    expect(dayStatus(availability, '2027-03-11', 240)).toBe('unavailable'); // fuera del rango
    // Con un servicio de 11 h el jueves ocupado ya no tiene horario.
    expect(dayStatus(availability, '2027-01-14', 11 * 60)).toBe('busy');
  });

  it('primera fecha disponible', () => {
    expect(firstAvailableDate(availability, 240)).toBe('2027-01-13');
  });
});
