/* FIX-067 — اعمال وضعیت «نمایش/عدم نمایش» پنل روی فروشگاه (نسخه نمایشی: localStorage)
 * برند:  niliya_brand_overrides     → { slug: { is_active, show_in_shop, name } }
 * دسته:  niliya_category_overrides  → { slug: { is_active, name } }
 * محصول: niliya_product_overrides   → { id:  { status, name, is_active } }
 * روی هاست واقعی این وضعیت‌ها سمت سرور اعمال می‌شود و این اسکریپت فقط نمایشی است.
 */
(function () {
  var get = function (k) { try { return JSON.parse(localStorage.getItem(k) || '{}'); } catch (e) { return {}; } };
  var po = get('niliya_product_overrides');
  var co = get('niliya_category_overrides');
  var bo = get('niliya_brand_overrides');
  var hide = function (el) { if (el) el.style.setProperty('display', 'none', 'important'); };

  function wrap(el) {
    return el.closest('.product-card') || el.closest('a') || el.closest('li') || el;
  }

  document.querySelectorAll('[data-product-id]').forEach(function (el) {
    var o = po[String(el.dataset.productId)];
    if (o && ((o.status && o.status !== 'published') || o.is_active === false)) { hide(wrap(el)); return; }
    if (o && o.name) {
      var nm = el.querySelector('[data-product-name]');
      if (nm) nm.textContent = o.name;
    }
    if (o && o.price) {
      var pf = el.querySelector('.price-final');
      if (pf) pf.textContent = String(o.price).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
      var old = el.querySelector('.price-old');
      if (old && o.sale_price) old.textContent = String(o.price).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
  });

  document.querySelectorAll('[data-cat-slug]').forEach(function (el) {
    var o = co[el.dataset.catSlug];
    if (o && (o.is_active === false || o.hidden === true)) hide(el.closest('a, .chip, .cat-card, li') || el);
    else if (o && o.name) {
      var nm = el.querySelector('[data-cat-name]');
      if (nm) nm.textContent = o.name;
    }
  });

  document.querySelectorAll('[data-brand], [data-brand-slug]').forEach(function (el) {
    var slug = el.dataset.brandSlug || el.dataset.brand;
    var o = bo[slug];
    if (o && (o.is_active === false || o.show_in_shop === false && el.hasAttribute('data-brand-filter'))) hide(el.closest('a, .brand-chip, .brand-card, label, li') || el);
    else if (o && o.name) {
      var img = el.querySelector('img');
      if (img && o.logo) img.src = img.getAttribute('src').replace(/[^/]+$/, o.logo.split('/').pop());
      var t = el.querySelector('[data-brand-name], .bc-name');
      if (t && !img) t.textContent = o.name;
    }
  });
})();
