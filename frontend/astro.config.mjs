// Shop Niliya — Astro config
// site/base برای GitHub Pages (پروژه): https://bahadran-fullstack.github.io/shop-niliya
// روی هاست نت‌افراز: BASE_URL و site از متغیر محیطی خوانده می‌شوند.
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

const SITE = process.env.PUBLIC_SITE_URL || 'https://bahadran-fullstack.github.io';
const BASE = process.env.PUBLIC_BASE_PATH || '/shop-niliya';

export default defineConfig({
  site: SITE,
  base: BASE,
  output: 'static',
  compressHTML: true,
  build: { inlineStylesheets: 'auto' },
  integrations: [
    sitemap({
      // صفحات مدیریت و فرآیندی از نقشه سایت حذف می‌شوند
      filter: (page) => !/\/(admin|cart|checkout|track|payment)\//.test(page) && !/\/(admin|cart|checkout|track|payment)\/?$/.test(page),
    }),
  ],
});
