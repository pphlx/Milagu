(() => {
  'use strict';

  // Category showcase tabs
  const tabs = Array.from(document.querySelectorAll('[data-mg-tab]'));
  const panels = Array.from(document.querySelectorAll('[data-mg-panel]'));
  if (tabs.length && panels.length) {
    const activate = (id) => {
      tabs.forEach((btn) => {
        const active = btn.getAttribute('data-mg-tab') === id;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      panels.forEach((panel) => {
        const active = panel.getAttribute('data-mg-panel') === id;
        panel.classList.toggle('is-active', active);
      });
    };
    tabs.forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-mg-tab');
        if (id) activate(id);
      });
    });
  }

  // Mobile menu toggle
  const toggle = document.querySelector('[data-mg-menu-toggle]');
  const nav = document.querySelector('[data-mg-nav]');
  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // Copy command buttons
  document.querySelectorAll('[data-mg-copy]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const text = btn.getAttribute('data-mg-copy') || '';
      if (!text || !navigator.clipboard) return;
      const orig = btn.textContent;
      navigator.clipboard.writeText(text).then(() => {
        btn.textContent = 'Copied';
        setTimeout(() => { btn.textContent = orig; }, 1400);
      }).catch(() => {});
    });
  });
})();
