/** لایه پیکربندی — مسیر پایه و API (سازگار با GitHub Pages و هاست واقعی) */

/** مسیر پایه سایت (در Pages = /shop-niliya، روی هاست اختصاصی = /) */
export const BASE = import.meta.env.BASE_URL.replace(/\/$/, '');

/** آدرس API بک‌اند — در محیط Pages خالی است (حالت نمایشی)، روی هاست نت‌افراز تنظیم می‌شود */
export const API_BASE: string = (import.meta.env.PUBLIC_API_BASE as string) || '';

/** حالت نمایشی: بدون بک‌اند فعال */
export const DEMO_MODE = API_BASE === '';

/** ساخت مسیر داخلی با پایه — u('/shop') */
export function u(path: string): string {
  return `${BASE}${path.startsWith('/') ? path : '/' + path}`;
}

/** ساخت مسیر تصویر عمومی */
export function img(path: string): string {
  return path.startsWith('images/') ? `${BASE}/${path}` : `${BASE}${path.startsWith('/') ? path : '/' + path}`;
}

/** خروجی پیش‌فرض: تابع مسیر */
export default u;
