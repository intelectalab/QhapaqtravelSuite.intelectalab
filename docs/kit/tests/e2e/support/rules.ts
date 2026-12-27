import { expect } from '@playwright/test';
import { Api } from './api';
import { API } from './routes';

/**
 * Enciende/apaga una regla del centro de reglas (esp. 17 §6: PATCH /admin/booking-rules/{code} con If-Match)
 * y devuelve una función para restaurar el estado original. Usar siempre en try/finally o afterEach.
 */
export async function setRule(code: string, enabled: boolean): Promise<() => Promise<void>> {
  const admin = await Api.as('tenantAdmin');
  const list = await (await admin.get('/admin/booking-rules')).json();
  const rules = (Array.isArray(list.data) ? list.data : list.data?.rules ?? []) as any[];
  const rule = rules.find((r) => r.code === code);
  expect(rule, `regla ${code}`).toBeTruthy();
  const original = rule.enabled as boolean;
  if (original === enabled) return () => admin.dispose();
  const r = await admin.patch(API.bookingRule(code), { enabled }, { 'If-Match': String(rule.lock_version) });
  expect(r.status(), await r.text()).toBeLessThan(300);
  return async () => {
    const back = await admin.patch(API.bookingRule(code), { enabled: original }, { 'If-Match': String(Number(rule.lock_version) + 1) });
    expect(back.status(), await back.text()).toBeLessThan(300);
    await admin.dispose();
  };
}

export async function setBalanceDays(product: string, days: number): Promise<() => Promise<void>> {
  const admin = await Api.as('tenantAdmin');
  const path = `/catalog/products/${product}/payment-policy`;
  const version = async (): Promise<string> => String((await (await admin.get(`/catalog/products/${product}`)).json()).data.lock_version);
  const original = (await (await admin.get(path)).json()).data.values;
  expect(original, `política de pago de ${product}`).toBeTruthy();
  const save = async (balance: number | null) => {
    const r = await admin.put(path, { modes: original.modes, deposit_pct: original.deposit_pct, balance_due_days: balance, note: original.note }, { 'If-Match': await version() });
    expect(r.status(), await r.text()).toBeLessThan(300);
  };
  await save(days);
  return async () => {
    await save(original.balance_due_days);
    await admin.dispose();
  };
}
