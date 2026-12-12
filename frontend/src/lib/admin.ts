/** لایه API پنل مدیریت — توکن + حالت نمایشی */

export const API_BASE: string = (import.meta.env.PUBLIC_API_BASE as string) || '';
export const DEMO_MODE = API_BASE === '';
const TOKEN_KEY = 'niliya_admin_token';
const ADMIN_KEY = 'niliya_admin_user';

export function getToken(): string | null { return sessionStorage.getItem(TOKEN_KEY); }
export function setToken(t: string): void { sessionStorage.setItem(TOKEN_KEY, t); }
export function clearToken(): void { sessionStorage.removeItem(TOKEN_KEY); sessionStorage.removeItem(ADMIN_KEY); }
export function getAdmin(): any | null {
  try { return JSON.parse(sessionStorage.getItem(ADMIN_KEY) || 'null'); } catch { return null; }
}
export function setAdmin(a: any): void { sessionStorage.setItem(ADMIN_KEY, JSON.stringify(a)); }

export async function api(path: string, options: { method?: string; body?: any; formData?: FormData } = {}): Promise<any> {
  if (DEMO_MODE) return { ok: false, demo: true, error: 'demo-mode' };
  const headers: Record<string, string> = {};
  const token = getToken();
  if (token) headers['Authorization'] = 'Bearer ' + token;
  let body: any = undefined;
  if (options.formData) {
    body = options.formData;
  } else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }
  const res = await fetch(API_BASE + '/api/v1' + path, { method: options.method || 'GET', headers, body });
  let json: any = {};
  try { json = await res.json(); } catch { /* پاسخ غیر JSON */ }
  if (res.status === 401) {
    clearToken();
    throw new Error('unauthorized');
  }
  if (!json.ok) throw new Error(json.error || ('خطا در سرور (' + res.status + ')'));
  return json;
}

/** ابزار UI */
export function money(v: number): string {
  return Number(v || 0).toLocaleString('en-US').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
}
export function faNum(v: number | string): string {
  return String(v).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
}
export function toast(msg: string, kind: 'ok' | 'err' = 'ok'): void {
  const colors = { ok: 'var(--ok)', err: 'var(--danger)' };
  const t = document.createElement('div');
  t.textContent = msg;
  t.style.cssText = `position:fixed;bottom:24px;right:24px;z-index:999;background:${colors[kind]};color:#fff;padding:12px 22px;border-radius:14px;font-family:Vazirmatn,sans-serif;font-size:14px;box-shadow:0 10px 30px rgba(0,0,0,.25);animation:fadeUp .3s ease both`;
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 3200);
}
export function escapeHtml(s: string): string {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string));
}
