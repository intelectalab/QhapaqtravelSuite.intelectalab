import { expect, type Page } from '@playwright/test';
import { R } from './routes';

const NAMES = ['Elena', 'Marco', 'Lucía', 'Bruno'];
const BIRTH = [['Adulto', '15/03/1990'], ['Niño', '20/05/2018'], ['Infante', '10/01/2026']] as const;

const next = (page: Page) => page.getByRole('main').getByRole('button', { name: 'Continuar', exact: true });

const box = (page: Page, name: RegExp) => page.getByRole('main').getByRole('checkbox', { name });

export async function reachPayment(page: Page): Promise<void> {
  const cookies = page.getByRole('button', { name: 'Solo las necesarias' });
  if (await cookies.isVisible()) await cookies.click();
  await page.getByLabel('Nombres y apellidos').fill('Elena Prueba Quispe');
  await page.getByLabel('Correo electrónico').fill('elena.checkout@example.com');
  await page.getByLabel('Celular').fill('+51 966 333 444');
  await page.getByLabel('Número', { exact: true }).fill('47889900');
  await next(page).click();
  await box(page, /comprador también viaja/).uncheck();
  const travelers = page.getByRole('main').getByRole('group', { name: /^(Adulto|Niño|Infante) \d/ });
  for (const [index, traveler] of (await travelers.all()).entries()) {
    const label = (await traveler.locator('legend').textContent()) ?? '';
    const birth = BIRTH.find(([type]) => label.startsWith(type))?.[1] ?? BIRTH[0][1];
    await traveler.getByRole('textbox', { name: 'Nombres' }).fill(NAMES[index % NAMES.length]);
    await traveler.getByRole('textbox', { name: 'Apellidos' }).fill('Prueba Quispe');
    await traveler.getByRole('textbox', { name: 'Número' }).fill(String(47889901 + index));
    const date = traveler.getByRole('combobox', { name: 'Fecha de nacimiento' });
    await date.fill(birth);
    await date.press('Tab');
  }
  await next(page).click();
  const conditions = box(page, /Acepto los términos de la compra/);
  const pickup = page.getByRole('main').getByRole('textbox', { name: /comentarios|recojo/i });
  await expect(pickup.or(conditions).first()).toBeVisible();
  if (!(await conditions.count())) await next(page).click();
  await conditions.check();
  await box(page, /Autorizo a/).check();
  const altitude = box(page, /Declaro que los viajeros conocen la altitud/);
  if (await altitude.count()) await altitude.check();
  await next(page).click();
}

export async function releaseCart(page: Page): Promise<void> {
  await page.goto(R.cart);
  const remove = page.getByRole('main').getByRole('button', { name: 'Quitar', exact: true });
  while (await remove.count()) {
    const before = await remove.count();
    await remove.first().click();
    await expect(remove).toHaveCount(before - 1);
  }
}
