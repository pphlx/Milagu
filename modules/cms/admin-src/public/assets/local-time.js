(() => {
  'use strict';
  document.querySelectorAll('time[data-utc]').forEach((el) => {
    const raw = el.getAttribute('data-utc') || '';
    if (!raw) return;
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return;
    try {
      el.textContent = new Intl.DateTimeFormat(undefined, {
        year: 'numeric',
        month: 'short',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
      }).format(d);
    } catch (_) {
      // Keep server-rendered UTC text on formatting failure.
    }
  });
})();
