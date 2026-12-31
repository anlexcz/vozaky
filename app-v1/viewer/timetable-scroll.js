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
