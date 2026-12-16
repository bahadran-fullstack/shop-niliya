/** FIX-067 — تنظیمات پنل (نسخه نمایشی: localStorage با fallback به داده پایه) */
import store from '../data/demo/store.json';

type StoreSettings = Record<string, string>;

/** تنظیمات پایه داخل داده نمایشی (پیش‌فرض‌های فروشگاه) */
const BASE = (store as unknown as { settings?: StoreSettings }).settings ?? {};

export function panelSetting(key: string, fallback = ''): string {
  try {
    const o = JSON.parse(localStorage.getItem('niliya_settings') || 'null');
    if (o && typeof o === 'object' && key in o) return String(o[key]);
  } catch { /* بی‌اثر */ }
  return String(BASE[key] ?? fallback);
}

export function panelSettingsSnapshot(): Record<string, string> {
  try {
    const o = JSON.parse(localStorage.getItem('niliya_settings') || 'null');
    if (o && typeof o === 'object') return { ...BASE, ...o };
  } catch { /* بی‌اثر */ }
  return { ...BASE };
}

export function savePanelSettings(patch: Record<string, string>): void {
  const cur = (() => {
    try { return JSON.parse(localStorage.getItem('niliya_settings') || '{}'); } catch { return {}; }
  })();
  localStorage.setItem('niliya_settings', JSON.stringify({ ...cur, ...patch }));
}

/** روش پرداخت در محل — عنوان و توضیح یکسان در کل سایت (خواست کارفرما) */
export const COD_TITLE = 'پرداخت در محل (هنگام تحویل سفارش)';
export const COD_DESC = 'هزینه سفارش را پس از دریافت بسته، هنگام تحویل پرداخت کنید.';
export const COD_STATUS_LABEL = 'در انتظار پرداخت هنگام تحویل';

export const codEnabled = (): boolean => panelSetting('payment_cod_enabled', '1') === '1';
