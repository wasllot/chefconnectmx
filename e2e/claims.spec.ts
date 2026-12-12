import { apiGet, apiToken } from './support/api';
import { ACCOUNTS } from './support/env';
import { expect, test } from './support/fixtures';
import { login } from './support/session';

/**
 * Reclamación con evidencia (M-03): el comensal abre una reclamación con una foto desde el detalle de su reserva.
 *
 * Solo se puede reclamar una reserva pagada cuyo servicio ya empezó, hasta 1 h (incumplimiento) o 24 h (salud, daños)
 * después de terminar. Una reserva creada en la prueba empieza al menos 48 h después y el tiempo de la API no se puede
 * adelantar desde aquí, así que la prueba busca una reserva así en los datos de demostración y, si no hay, se salta con
 * la razón. La cubren las pruebas de integración de la API (`backend/tests/Integration`).
 */

type Status = 'confirmed' | 'completed' | 'settled' | string;
interface BookingRow {
  readonly booking: { folio: string; status: Status; startsAt: string; endsAt: string };
  readonly diner: { email?: string | null };
}

/** Imagen PNG de 1×1 (evidencia mínima válida por su firma). */
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64',
);

test('el comensal abre una reclamación con evidencia', async ({ page, request }) => {
  const { rules } = await apiGet<{ rules: { claimWindowHours: Record<string, number> } }>(
    request,
    '/meta',
  );
  const windowMs = Math.max(...Object.values(rules.claimWindowHours)) * 3_600_000;
  const admin = await apiToken(request, ACCOUNTS.admin);
  const rows = await apiGet<BookingRow[]>(request, '/admin/bookings?limit=200', admin);
  const now = Date.now();
  const eligible = rows.find(
    ({ booking }) =>
      (booking.status === 'confirmed' || booking.status === 'completed') &&
      Date.parse(booking.startsAt) <= now &&
      now <= Date.parse(booking.endsAt) + windowMs,
  );
  test.skip(
    !eligible?.diner.email,
    'Los datos de demostración no tienen una reserva pagada cuyo servicio ya empezó y siga dentro de la ventana de ' +
      'reclamación (DemoDataSeeder solo trae reservas liquidadas de hace 45 días o más, y una reserva nueva empieza ' +
      'como mínimo en 48 h). Las reclamaciones con evidencia las cubren las pruebas de integración de la API.',
  );

  const { folio } = eligible!.booking;
  await login(page, eligible!.diner.email!);
  await page.goto(`/es/bookings/${folio}`);
  await page.getByText('Reportar un problema').click();
  await page
    .getByLabel('Cuéntanos qué pasó')
    .fill('El servicio llegó tarde y faltó el postre del menú.');
  await page.getByLabel('Fotos o PDF (opcional)').setInputFiles({
    name: 'evidencia.png',
    mimeType: 'image/png',
    buffer: PNG,
  });
  await page.getByRole('button', { name: 'Enviar reclamación' }).click();
  await expect(
    page.getByText('Recibimos tu reclamación. Nuestro equipo la revisará.'),
  ).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Tus reclamaciones' })).toBeVisible();
  await expect(page.getByText('evidencia.png')).toBeVisible();
});
