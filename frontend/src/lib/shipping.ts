/** FIX-067 — لایه ارسال استان/شهر-محور: تعرفه از پنل (نسخه نمایشی: localStorage) یا API واقعی */
import store from '../data/demo/store.json';
import { API_BASE } from './admin';
import { PROVINCES } from '../data/geo';

export interface ShipQuote { cost: number; city: string; province: string; zone: string; weight_kg: number; free: boolean; manual?: boolean; source: 'demo' | 'api' }

type Rate = { city: string; zone?: string; km?: number; base: number; per_km?: number; active?: boolean };
type ProvRate = { province: string; zone?: string; km?: number; base: number; per_km?: number; active?: boolean };
type ShipCfg = typeof store.shipping & { rates: Rate[]; province_rates?: ProvRate[] };

/** پیکربندی جاری: اگر مدیر از پنل تغییر داده باشد (نسخه نمایشی)، همان اعمال می‌شود */
export function shippingConfig(): ShipCfg {
  try {
    const o = JSON.parse(localStorage.getItem('niliya_shipping_config') || 'null');
    if (o && Array.isArray(o.rates)) return { ...store.shipping, ...o };
  } catch { /* بی‌اثر */ }
  return store.shipping;
}

export const shipProvinces = (): string[] => PROVINCES.map((p) => p.name);
export const geoCitiesOf = (province: string): string[] =>
  PROVINCES.find((p) => p.name === province)?.cities ?? [];

/** شهرهای دارای تعرفه اختصاصی (فعال) */
export const tariffeCities = (): string[] =>
  shippingConfig().rates.filter((r) => r.active !== false && r.city !== '__other__').map((r) => r.city);

function findRate(province: string, city: string): Rate | ProvRate {
  const c = shippingConfig();
  if (city && city !== '__other__') {
    const cityRate = c.rates.find((r) => r.city === city && r.active !== false);
    if (cityRate) return cityRate;
  }
  if (province) {
    const prov = (c.province_rates ?? []).find((r) => r.province === province && r.active !== false);
    if (prov) return prov;
  }
  return c.rates.find((r) => r.city === '__other__') ?? { city: '__other__', base: c.base_cost, per_km: c.per_km_cost, km: 0 };
}

function localQuote(province: string, city: string, weightKg: number, subtotal: number): ShipQuote {
  const cfg = shippingConfig();
  const rate = findRate(province, city);
  const zone = rate.zone ?? 'استانی';
  if (cfg.mode === 'manual') return { cost: 0, city, province, zone, weight_kg: weightKg, free: false, manual: true, source: 'demo' };
  if (subtotal >= cfg.free_above) return { cost: 0, city, province, zone, weight_kg: weightKg, free: true, source: 'demo' };
  const km = Math.max(0, Number(rate.km ?? 0));
  let cost = Number(rate.base ?? 0) + km * Number(rate.per_km ?? cfg.per_km_cost ?? 0);
  const steps = Math.ceil(Math.max(0, weightKg - cfg.weight_step_kg) / cfg.weight_step_kg);
  cost += steps * cfg.weight_step_cost;
  cost = Math.min(Math.max(cost, cfg.min_cost), Math.max(cfg.max_cost, cost));
  return { cost, city, province, zone, weight_kg: weightKg, free: false, source: 'demo' };
}

/** استعلام ارسال — API واقعی اول، فال‌بک به منطق نمایشی با همان قواعد */
export async function quoteShipping(province: string, city: string, weightKg: number, subtotal: number): Promise<ShipQuote> {
  if (API_BASE) {
    try {
      const res = await fetch(API_BASE + '/api/v1/shipping/quote', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ province, city, weight_kg: weightKg, subtotal }),
      });
      const json = await res.json();
      if (json.ok) {
        const d = json.data;
        return {
          cost: d.cost, city, province, zone: d.zone || 'استانی',
          weight_kg: weightKg, free: !!d.free, manual: d.mode === 'manual', source: 'api',
        };
      }
    } catch { /* فال‌بک به محاسبه محلی */ }
  }
  return localQuote(province, city, weightKg, subtotal);
}

export function estimateWeight(lines: { qty: number }[]): number {
  const cfg = shippingConfig();
  return lines.reduce((s, l) => s + Math.max(0.3, l.qty * cfg.weight_default_per_item_kg), 0);
}
