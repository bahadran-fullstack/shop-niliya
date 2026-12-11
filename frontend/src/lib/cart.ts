/**
 * موتور سبد خرید — localStorage + رویدادها (سبد زنده بدون بک‌اند)
 * قیمت‌ها در سبد نمایشی از دیتای نمایشی است؛ در حالت متصل، قیمت نهایی با API اعتبارسنجی می‌شود.
 */
import type { CartLine, Product } from './types';
import { API_BASE } from './config';

const KEY = 'niliya_cart_v1';

type Listener = (lines: CartLine[]) => void;
const listeners = new Set<Listener>();

export function cart(): CartLine[] {
  try {
    const raw = localStorage.getItem(KEY);
    const data = raw ? JSON.parse(raw) : [];
    return Array.isArray(data) ? data : [];
  } catch {
    return [];
  }
}

function persist(lines: CartLine[]): void {
  localStorage.setItem(KEY, JSON.stringify(lines));
  listeners.forEach((fn) => fn(lines));
}

export function onCartChange(fn: Listener): () => void {
  listeners.add(fn);
  return () => listeners.delete(fn);
}

export function addToCart(p: Product, qty = 1, variantId?: number | null, variantName?: string | null): void {
  if (p.stock_status === 'out_of_stock') return;
  const lines = cart();
  const price = p.sale_price && p.sale_price > 0 ? p.sale_price : p.price;
  const existing = lines.find((l) => l.product_id === p.id && (l.variant_id ?? null) === (variantId ?? null));
  if (existing) {
    existing.qty = Math.min(20, existing.qty + qty);
  } else {
    lines.push({
      product_id: p.id, slug: p.slug, name: p.name, thumb: p.thumb,
      variant_id: variantId ?? null, variant_name: variantName ?? null,
      unit_price: price, qty: Math.min(20, qty),
    });
  }
  persist(lines);
}

export function setQty(productId: number, variantId: number | null, qty: number): void {
  const lines = cart().map((l) =>
    l.product_id === productId && (l.variant_id ?? null) === (variantId ?? null)
      ? { ...l, qty: Math.max(1, Math.min(20, qty)) }
      : l
  );
  persist(lines);
}

export function removeLine(productId: number, variantId: number | null): void {
  persist(cart().filter((l) => !(l.product_id === productId && (l.variant_id ?? null) === (variantId ?? null))));
}

export function clearCart(): void {
  persist([]);
}

export function cartCount(): number {
  return cart().reduce((s, l) => s + l.qty, 0);
}

export function cartSubtotal(): number {
  return cart().reduce((s, l) => s + l.unit_price * l.qty, 0);
}

/** اعتبارسنجی سبد با بک‌اند (در حالت متصل) — قیمت نهایی از سرور */
export async function validateCartServer(): Promise<{ ok: boolean; data?: any; error?: string }> {
  if (!API_BASE) return { ok: false, error: 'demo' };
  try {
    const res = await fetch(`${API_BASE}/api/v1/cart/validate`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ items: cart().map((l) => ({ product_id: l.product_id, variant_id: l.variant_id, qty: l.qty })) }),
    });
    const json = await res.json();
    if (!res.ok || !json.ok) return { ok: false, error: json.error || 'خطا در اعتبارسنجی سبد' };
    return { ok: true, data: json.data };
  } catch {
    return { ok: false, error: 'ارتباط با سرور برقرار نشد' };
  }
}
