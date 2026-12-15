/** لایه پیکربندی — مسیر پایه و API (سازگار با GitHub Pages و هاست واقعی) */

/** مسیر پایه سایت (در Pages = /shop-niliya، روی هاست اختصاصی = /) */
export const BASE = import.meta.env.BASE_URL.replace(/\/$/, '');

/** آدرس API بک‌اند — در محیط Pages خالی است (حالت نمایشی)، روی هاست نت‌افراز تنظیم می‌شود */
export const API_BASE: string = (import.meta.env.PUBLIC_API_BASE as string) || '';

/** حالت نمایشی: بدون بک‌اند فعال */
export const DEMO_MODE = API_BASE === '';

/** ساخت مسیر داخلی با پایه — u('/shop')
 *  FIX-060: idempotent — اگر مسیر از قبل با BASE شروع شده باشد، دوباره پیشوند نمی‌گیرد
 *  (باگ قدیمی: لینک‌هایی که یک‌بار u() شده بودند مثل «shop-niliya/shop-niliya/shop» می‌ساختند) */
export function u(path: string): string {
  const p = path.startsWith('/') ? path : '/' + path;
  if (BASE && (p === BASE || p.startsWith(BASE + '/'))) return p;
  return `${BASE}${p}`;
}

/** ساخت مسیر تصویر عمومی */
export function img(path: string): string {
  return path.startsWith('images/') ? `${BASE}/${path}` : `${BASE}${path.startsWith('/') ? path : '/' + path}`;
}

/** خروجی پیش‌فرض: تابع مسیر */
export default u;
