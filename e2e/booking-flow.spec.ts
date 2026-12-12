import { apiGet, apiPost, apiToken, pickSlot, type Availability } from './support/api';
import { ACCOUNTS, authFile, MARIANA } from './support/env';
import { expect, test, watchConsole } from './support/fixtures';

/**
 * Recorrido completo con dos personas en paralelo (cada una en su propio contexto del navegador):
 *
 *   comensal nuevo se registra → pide a Mariana un paquete con alergia grave → Mariana intenta aceptar sin confirmar las
 *   alergias (el navegador y la API lo impiden) → confirma y acepta → pago simulado por la API → el comensal ve la reserva
 *   confirmada → Mariana confirma su asistencia y el check-in del día del evento aún no está disponible.
 *
 * La reserva más cercana posible es en 48 h (anticipación mínima) y «Voy en camino» se abre 4 h antes del inicio, así que
 * el check-in completo no cabe en una prueba: se comprueba que el botón no se ofrece fuera de la ventana y que la API
 * también lo rechaza.
 */

const PACKAGE = { name: 'Cena Degustación de la Bahía' } as const;
const ALLERGEN_LABEL = 'Cacahuate';

interface Profile {
  readonly id: string;
  readonly packages: readonly { id: string; name: { es: string }; durationMinutes: number }[];
}

test('registro → solicitud con alergia grave → aceptación → pago → confirmada → check-in', async ({
  page: dinerPage,
  consoleErrors: dinerErrors,
  browser,
  request,
}, testInfo) => {
  test.setTimeout(180_000);
  const run = `${testInfo.project.name}-${Date.now().toString(36)}`;
  const diner = {
    name: `Comensal E2E ${run}`,
    email: `e2e-${run}@chefconnect.test`,
    password: `E2e-${run}-Clave!`,
  };

  // Fecha válida según la disponibilidad pública de Mariana. Cada proyecto (escritorio/móvil) usa otra semana para que
  // sus reservas no se empalmen.
  const profile = await apiGet<Profile>(request, `/catalog/allies/${MARIANA.type}/${MARIANA.slug}`);
  const pkg = profile.packages.find((p) => p.name.es === PACKAGE.name);
  expect(pkg, `paquete «${PACKAGE.name}»`).toBeDefined();
  const availability = await apiGet<Availability>(request, `/allies/${profile.id}/availability`);
  const projectIndex = testInfo.config.projects.findIndex((p) => p.name === testInfo.project.name);
  const slot = pickSlot(availability, pkg!.durationMinutes, 7 * projectIndex + 14 * testInfo.retry);

  // El comensal usa la página de la prueba; la aliada, otro contexto con el mismo dispositivo y su sesión guardada.
  const device = testInfo.project.use;
  const allyContext = await browser.newContext({
    baseURL: device.baseURL,
    viewport: device.viewport,
    userAgent: device.userAgent,
    deviceScaleFactor: device.deviceScaleFactor,
    isMobile: device.isMobile,
    hasTouch: device.hasTouch,
    locale: device.locale,
    timezoneId: device.timezoneId,
    storageState: authFile('ally'),
  });
  const allyPage = await allyContext.newPage();
  const allyErrors = watchConsole(allyPage);
  let folio = '';

  await test.step('1. el comensal se registra con un correo nuevo', async () => {
    await dinerPage.goto('/es/register');
    await dinerPage.getByLabel('Nombre completo').fill(diner.name);
    await dinerPage.getByLabel('Correo electrónico').fill(diner.email);
    await dinerPage.getByLabel('Celular').fill('+52 322 555 0199');
    await dinerPage.getByLabel('Contraseña').fill(diner.password);
    await dinerPage.getByRole('checkbox', { name: /Acepto/ }).check();
    await dinerPage.getByRole('button', { name: 'Crear cuenta' }).click();
    await expect(dinerPage).toHaveURL(/\/es\/bookings$/);
  });

  await test.step('2. pide a Mariana un paquete con alergia grave', async () => {
    await dinerPage.goto(`/es/${MARIANA.type}/${MARIANA.slug}`);
    await dinerPage
      .getByRole('article', { name: PACKAGE.name })
      .getByRole('link', { name: 'Reservar este paquete' })
      .click();
    await expect(dinerPage).toHaveURL(/\/book\?package=/);
    await expect(dinerPage.getByRole('group', { name: PACKAGE.name })).toBeVisible();

    await dinerPage.getByLabel('Fecha', { exact: true }).fill(slot.date);
    const time = dinerPage.getByLabel('Hora', { exact: true });
    await expect(time).toBeEnabled();
    await time.selectOption(slot.time);
    await dinerPage.getByLabel('Dirección del evento').fill('Calle del Pelícano 12, San Pancho');
    // Un platillo por tiempo (los tiempos «elige 1» son grupos de radios).
    for (const course of await dinerPage
      .locator('input[type="radio"][name^="course:"]')
      .evaluateAll((inputs) => [
        ...new Set(inputs.map((input) => (input as HTMLInputElement).name)),
      ])) {
      await dinerPage.locator(`input[type="radio"][name="${course}"]`).first().check();
    }
    await dinerPage.getByRole('checkbox', { name: ALLERGEN_LABEL, exact: true }).check();
    await dinerPage.getByRole('radio', { name: 'Alergia grave' }).check();
    await dinerPage.getByRole('checkbox', { name: /datos de salud/i }).check();
    await dinerPage.getByRole('checkbox', { name: /Acepto/ }).check();
    await dinerPage.getByRole('button', { name: 'Enviar solicitud' }).click();

    await expect(dinerPage).toHaveURL(/\/es\/bookings\/CCMX-[A-Z0-9-]+\?created=1/);
    folio = /\/bookings\/(CCMX-[A-Z0-9-]+)/.exec(dinerPage.url())![1]!;
    await expect(dinerPage.getByText('Solicitud enviada', { exact: true })).toBeVisible();
  });

  const card = allyPage.getByRole('article').filter({ hasText: diner.name });
  const accept = card.getByRole('button', { name: 'Aceptar' });
  const confirmAllergies = card.getByRole('checkbox', { name: /Confirmo que puedo atender/ });

  await test.step('3a. Mariana ve la alergia y no puede aceptar sin confirmarla', async () => {
    await allyPage.goto('/es/ally/requests');
    await expect(card).toBeVisible();
    await expect(card.getByText('Alergia grave').first()).toBeVisible();
    await expect(card.getByText(ALLERGEN_LABEL)).toBeVisible();

    // El navegador detiene el envío: la casilla es obligatoria.
    await accept.click();
    expect(
      await confirmAllergies.evaluate((box) => (box as HTMLInputElement).validity.valueMissing),
    ).toBe(true);
    await expect(allyPage).toHaveURL(/\/es\/ally\/requests$/);

    // Y si el formulario llega sin la confirmación (validación del navegador desactivada), la API lo rechaza.
    await confirmAllergies.evaluate((box) => {
      (box as HTMLInputElement).form!.noValidate = true;
    });
    await accept.click();
    await expect(
      allyPage.getByText(
        'Esta solicitud tiene alergias: confirma que puedes atenderlas antes de aceptar.',
      ),
    ).toBeVisible();
    await expect(card).toBeVisible();
  });

  await test.step('3b. confirma las alergias y acepta', async () => {
    await confirmAllergies.check();
    await accept.click();
    await expect(
      allyPage.getByText('Solicitud aceptada. El comensal recibió el enlace de pago.'),
    ).toBeVisible();
    await expect(card).toHaveCount(0);
  });

  await test.step('4. pago simulado por la API de E2E', async () => {
    const { status, body } = await apiPost(request, `/dev/checkout/${folio}/pay`, {
      outcome: 'approved',
    });
    expect(status, JSON.stringify(body)).toBe(200);
    expect(body.data).toMatchObject({ outcome: 'confirmed' });
  });

  await test.step('5. el comensal ve su reserva confirmada', async () => {
    await dinerPage.goto(`/es/bookings/${folio}`);
    await expect(dinerPage.getByText('Confirmada', { exact: true })).toBeVisible();
    await expect(
      dinerPage.getByText('Tu pago fue recibido y la reserva está confirmada.'),
    ).toBeVisible();
  });

  await test.step('6. check-in: asistencia sí; «Voy en camino» aún no', async () => {
    await allyPage.goto('/es/ally/requests?view=upcoming');
    const upcoming = allyPage
      .getByRole('article')
      .filter({ has: allyPage.getByRole('link', { name: new RegExp(folio) }) });
    const checkIn = upcoming.getByRole('group', { name: 'Check-in del evento' });
    await expect(checkIn).toBeVisible();

    await expect(checkIn.getByRole('button', { name: 'Voy en camino' })).toHaveCount(0);
    await expect(checkIn.getByText(/Voy en camino · Disponible desde el/)).toBeVisible();

    await checkIn.getByRole('button', { name: 'Confirmar asistencia' }).click();
    await expect(checkIn.getByText(/Asistencia confirmada ·/)).toBeVisible();

    // La API tampoco deja marcar «Voy en camino» fuera de la ventana.
    const token = await apiToken(request, ACCOUNTS.ally);
    const { status, body } = await apiPost(
      request,
      `/bookings/${folio}/check-in`,
      { step: 'on_the_way' },
      token,
    );
    expect(status).toBe(422);
    expect(body.error?.code).toBe('check_in_window_closed');
  });

  expect(dinerErrors, 'errores de consola del comensal').toEqual([]);
  expect(allyErrors, 'errores de consola de la aliada').toEqual([]);
  await allyContext.close();
});
