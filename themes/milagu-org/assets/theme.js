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

  // Auto-generated sticky Table of Contents + scroll-spy (pure DOM APIs, strict CSP safe)
  const articleBody = document.querySelector('[data-mg-article-body]');
  const tocNav = document.querySelector('[data-mg-toc]');
  const tocWrap = document.querySelector('[data-mg-toc-wrap]');
  if (articleBody && tocNav && tocWrap) {
    const headings = Array.from(articleBody.querySelectorAll('h2, h3'));
    if (headings.length >= 2) {
      const used = new Map();
      const linkMap = new Map();

      headings.forEach((h) => {
        const text = (h.textContent || '').trim();
        if (!text) return;
        let id = h.id || text.toLowerCase().replace(/[^a-z0-9\s-]/g, '').trim().replace(/\s+/g, '-').slice(0, 64);
        if (!id) id = 'section';
        const count = used.get(id) || 0;
        used.set(id, count + 1);
        if (count > 0) id = `${id}-${count + 1}`;
        h.id = id;

        const a = document.createElement('a');
        a.href = `#${id}`;
        a.textContent = text;
        a.className = h.tagName === 'H3' ? 'mg-toc-link mg-toc-h3' : 'mg-toc-link';
        tocNav.appendChild(a);
        linkMap.set(id, a);
      });

      if (linkMap.size >= 2) {
        tocWrap.hidden = false;
        const firstLink = linkMap.values().next().value;
        if (firstLink) firstLink.classList.add('is-active');

        if ('IntersectionObserver' in window) {
          const observer = new IntersectionObserver((entries) => {
            const visible = entries.filter((e) => e.isIntersecting);
            if (!visible.length) return;
            const id = visible[0].target.id;
            linkMap.forEach((el, key) => {
              el.classList.toggle('is-active', key === id);
            });
          }, { rootMargin: '-88px 0px -65% 0px', threshold: 0.1 });
          headings.forEach((h) => { if (h.id) observer.observe(h); });
        }
      }
    }
  }

  // Infinite scroll lazy-loading for Milagu Stream (/watch) — zero inline JS, strict CSP safe
  const streamFeed = document.querySelector('[data-ms-feed]');
  const loadMoreBtn = document.querySelector('[data-ms-loadmore]');
  if (streamFeed && loadMoreBtn) {
    let busy = false;
    const loadNext = () => {
      const nextUrl = loadMoreBtn.getAttribute('data-ms-next') || '';
      if (!nextUrl || busy) return;
      busy = true;
      loadMoreBtn.textContent = 'Loading more videos...';
      fetch(nextUrl, { headers: { 'X-Requested-With': 'fetch' } })
        .then((r) => (r.ok ? r.text() : ''))
        .then((html) => {
          if (!html.trim()) {
            loadMoreBtn.remove();
            return;
          }
          const tpl = document.createElement('template');
          tpl.innerHTML = html;
          const nextMeta = tpl.content.querySelector('[data-ms-next-url]');
          const nextHref = nextMeta ? nextMeta.getAttribute('data-ms-next-url') : '';
          if (nextMeta) nextMeta.remove();
          streamFeed.appendChild(tpl.content);
          if (nextHref) {
            loadMoreBtn.setAttribute('data-ms-next', nextHref);
            loadMoreBtn.textContent = 'Load more videos';
          } else {
            loadMoreBtn.remove();
          }
        })
        .catch(() => { loadMoreBtn.textContent = 'Load more videos'; })
        .finally(() => { busy = false; });
    };

    loadMoreBtn.addEventListener('click', (e) => {
      e.preventDefault();
      loadNext();
    });

    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        if (entries.some((e) => e.isIntersecting)) loadNext();
      }, { rootMargin: '320px 0px' });
      io.observe(loadMoreBtn);
    }
  }
})();
