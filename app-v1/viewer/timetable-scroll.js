// Store only horizontal offset, per circulation and browser tab.
(() => {
  const detail = document.querySelector('.viewer-detail[data-scroll-key]');
  const scroll = detail?.querySelector('.timetable-scroll');
  if (!scroll) return;
  const key = 'vozaky:scroll:v1:' + detail.dataset.scrollKey;
  const restore = () => {
    try {
      const value = Number(sessionStorage.getItem(key) ?? 0);
      scroll.scrollLeft = Number.isFinite(value) ? Math.max(0, value) : 0;
    } catch { /* Storage may be disabled. Native scrolling remains available. */ }
  };
  const save = () => {
    try { sessionStorage.setItem(key, String(scroll.scrollLeft)); } catch {}
  };
  const mileage = detail.querySelector('.timetable-mileage-toggle');
  if (mileage) {
    const syncMileage = () => scroll.classList.toggle('show-mileage', mileage.checked);
    mileage.checked = false;
    syncMileage();
    mileage.addEventListener('change', syncMileage);
  }
  restore();
  scroll.addEventListener('scroll', save, {passive:true});
  window.addEventListener('pagehide', save);
})();

// VZ-08B.3A: restore catalog disclosure and scroll state on return.
(() => {
  const catalog = document.querySelector('.viewer-catalog');
  const key = 'vozaky:catalog:return:v1';
  const url = location.pathname + location.search;
  const read = () => { try { return JSON.parse(sessionStorage.getItem(key) || 'null'); } catch { return null; } };
  const write = value => { try { sessionStorage.setItem(key, JSON.stringify(value)); } catch {} };
  const state = read();
  if (catalog) {
    const months = [...catalog.querySelectorAll('.catalog-month')];
    const panel = catalog.querySelector('.catalog-filter-panel');
    const monthName = el => el.querySelector('summary')?.textContent || '';
    const save = () => write({url, y:window.scrollY, months:months.map(el => [monthName(el),el.open]), filters:!!panel?.open});
    if (state?.url === url) {
      const previous = new Map(Array.isArray(state.months) ? state.months : []);
      months.forEach(el => { if (previous.has(monthName(el))) el.open = previous.get(monthName(el)) === true; });
      if (panel) panel.open = state.filters === true;
      requestAnimationFrame(() => window.scrollTo(0, Math.max(0, Number(state.y) || 0)));
    }
    catalog.addEventListener('click', event => {
      if (event.target.closest('a')) save();
    });
    window.addEventListener('pagehide', save);
  } else if (document.querySelector('.viewer-detail') && state && typeof state.url === 'string') {
    // Only same-origin catalog paths, never arbitrary stored destinations.
    const target = new URL(state.url, location.origin);
    if (target.origin !== location.origin || !/^\/(?:\d{4}-\d{2}-\d{2})?$/.test(target.pathname)) return;
    document.querySelectorAll('.viewer-detail a[href="/"], .viewer-detail a.catalog-back').forEach(link => {
      link.href = target.pathname + target.search;
    });
  }
})();
