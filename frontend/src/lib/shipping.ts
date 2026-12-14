/** FIX-022 — لایه محاسبه هزینه ارسال (نمایشی سمت کلاینت؛ روی هاست واقعی از API اعتبارسنجی می‌شود) */
import store from '../data/demo/store.json';
import { API_BASE } from './admin';

export interface ShipQuote { cost: number; city: string; zone: string; weight_kg: number; free: boolean; source: 'demo' | 'api'; note?: string }

type Rate = { city: string; zone: string; km: number; base: number; per_km: number; active?: boolean };
type ShipCfg = typeof store.shipping & { rates: Rate[] };

export const shippingConfig: ShipCfg = store.shipping;
export const shipCities = (): string[] => shippingConfig.rates.filter((r) => r.active !== false && r.city !== '__other__').map((r) => r.city);

function findRate(city: string): Rate {
  return shippingConfig.rates.find((r) => r.city === city && r.active !== false)
      || shippingConfig.rates.find((r) => r.city === '__other__')!;
}

function localQuote(city: string, weightKg: number, subtotal: number): ShipQuote {
  const cfg = shippingConfig;
  const rate = findRate(city);
  if (cfg.mode === 'manual') return { cost: 0, city, zone: rate.zone, weight_kg: weightKg, free: false, source: 'demo', note: 'manual' };
  if (subtotal >= cfg.free_above) return { cost: 0, city, zone: rate.zone, weight_kg: weightKg, free: true, source: 'demo' };
  const steps = Math.ceil(Math.max(0, weightKg - cfg.weight_step_kg) / cfg.weight_step_kg);
  let cost = rate.base + rate.km * rate.per_km + steps * cfg.weight_step_cost;
  cost = Math.min(Math.max(cost, cfg.min_cost), cfg.max_cost);
  return { cost, city, zone: rate.zone, weight_kg: weightKg, free: false, source: 'demo' };
}

/** استعلام ارسال — تلاش برای API واقعی، در غیر این صورت محاسبه نمایشی با همان منطق سرور */
export async function quoteShipping(city: string, weightKg: number, subtotal: number): Promise<ShipQuote> {
  if (API_BASE) {
    try {
      const res = await fetch(API_BASE + '/api/v1/shipping/quote', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ city, weight_kg: weightKg, subtotal }),
      });
      const json = await res.json();
      if (json.ok) {
        const d = json.data;
        return { cost: d.cost, city, zone: d.zone || '', weight_kg: weightKg, free: !!d.free, source: 'api' };
      }
    } catch { /* فال‌بک به محاسبه محلی */ }
  }
  return localQuote(city, weightKg, subtotal);
}

export function estimateWeight(qty: number): number {
  return Math.max(0.3, qty * shippingConfig.weight_default_per_item_kg);
}
