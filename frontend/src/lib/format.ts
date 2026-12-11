/** ابزارهای نمایش فارسی: قیمت، اعداد، تاریخ */
import { BASE } from './config';

const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

/** تبدیل ارقام لاتین به فارسی */
export function faNum(v: number | string): string {
  return String(v).replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
}

/** قیمت با جداکننده هزارگان + ارقام فارسی */
export function price(v: number): string {
  return faNum(new Intl.NumberFormat('en-US').format(Math.round(v)));
}

/** محاسبه درصد تخفیف */
export function discountPercent(p: number, sale?: number | null): number {
  if (!sale || sale >= p) return 0;
  return Math.round(100 - (sale / p) * 100);
}

/** برچسب وضعیت موجودی */
export function stockLabel(s: string): string {
  switch (s) {
    case 'in_stock': return 'موجود';
    case 'out_of_stock': return 'ناموجود';
    case 'preorder': return 'پیش‌خرید';
    default: return s;
  }
}

/** نام برند از slug — رفع وابستگی در کامپوننت‌ها */
export function brandName(brands: { slug: string; name: string }[], slug: string): string {
  return brands.find((b) => b.slug === slug)?.name ?? slug;
}
export function categoryName(cats: { slug: string; name: string }[], slug: string): string {
  return cats.find((c) => c.slug === slug)?.name ?? slug;
}
