// Store horizontal offset independently for each timetable block.
(() => {
  const detail = document.querySelector('.viewer-detail[data-scroll-key]');
  if (!detail) return;
  const scrolls = [...detail.querySelectorAll('.timetable-scroll')];
  if (!scrolls.length) return;
  const mileage = detail.querySelector('.timetable-mileage-toggle');
  if (mileage) {
    const syncMileage = () => scrolls.forEach(scroll => scroll.classList.toggle('show-mileage', mileage.checked));
    mileage.checked = false;
    mileage.setAttribute('aria-controls', scrolls.map(scroll => scroll.id).filter(Boolean).join(' '));
    syncMileage();
    mileage.addEventListener('change', syncMileage);
  }
  scrolls.forEach((scroll, index) => {
    const key = 'vozaky:scroll:v1:' + detail.dataset.scrollKey + (index ? ':block:' + index : '');
    const save = () => {
      try { sessionStorage.setItem(key, String(scroll.scrollLeft)); } catch {}
    };
    try {
      const value = Number(sessionStorage.getItem(key) ?? 0);
      scroll.scrollLeft = Number.isFinite(value) ? Math.max(0, value) : 0;
    } catch {}
    scroll.addEventListener('scroll', save, {passive:true});
    window.addEventListener('pagehide', save);
  });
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
    let destination = null;
    const save = () => write({url, destination, y:window.scrollY, months:months.map(el => [monthName(el),el.open]), filters:!!panel?.open});
    if (state?.url === url) {
      const previous = new Map(Array.isArray(state.months) ? state.months : []);
      months.forEach(el => { if (previous.has(monthName(el))) el.open = previous.get(monthName(el)) === true; });
      if (panel) panel.open = state.filters === true;
      requestAnimationFrame(() => window.scrollTo(0, Math.max(0, Number(state.y) || 0)));
    }
    catalog.addEventListener('click', event => {
      const link = event.target.closest('.catalog-day a');
      if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.defaultPrevented) return;
      destination = new URL(link.href, location.origin).pathname;
      save();
    });
    window.addEventListener('pagehide', save);
  } else if (document.querySelector('.viewer-detail') && state && typeof state.url === 'string') {
    // Only same-origin catalog paths, never arbitrary stored destinations.
    if (state.destination !== location.pathname) return;
    let target;
    try { target = new URL(state.url, location.origin); } catch { return; }
    if (target.origin !== location.origin || !/^\/(?:\d{4}-\d{2}-\d{2})?$/.test(target.pathname)) return;
    document.querySelectorAll('.viewer-detail a.detail-back').forEach(link => {
      link.href = target.pathname + target.search;
      link.textContent = target.pathname === '/' ? '← Zpět na katalog' : '← Zpět na den';
    });
  }
})();

// VZ-08F.4B: collapse only explicitly marked operation interiors.
(() => {
  document.querySelectorAll('.viewer-detail .timetable-scroll').forEach(region => {
    const groups = new Map();
    region.querySelectorAll('tr[data-operation-row]').forEach(row => {
      const key = row.dataset.operationRow;
      if (!groups.has(key)) groups.set(key, []);
      groups.get(key).push(row);
    });
    region.querySelectorAll('.timetable-operation-toggle').forEach(button => {
      const rows = groups.get(button.dataset.operationRange);
      const control = button.closest('tr');
      if (!rows?.length || !control) return;
      rows.forEach((row, index) => {
        row.id = button.dataset.operationRange + '-row-' + index;
      });
      button.setAttribute('aria-controls', rows.map(row => row.id).join(' '));
      const setExpanded = expanded => {
        rows.forEach(row => { row.hidden = !expanded; });
        button.setAttribute('aria-expanded', String(expanded));
      };
      button.addEventListener('click', () => setExpanded(button.getAttribute('aria-expanded') !== 'true'));
      control.hidden = false;
      setExpanded(false);
    });
  });
})();
