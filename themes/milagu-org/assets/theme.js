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

  // YouTube-style hover-to-play muted preview + unmute speaker toggle on /watch (strict CSP safe)
  if (streamFeed) {
    let activeCard = null;
    let activeVideo = null;
    let activeTimer = 0;

    const stopPreview = (card) => {
      if (activeTimer) {
        clearTimeout(activeTimer);
        activeTimer = 0;
      }
      if (!card) return;
      const thumb = card.querySelector('.ms-thumb[data-ms-preview-url]');
      const muteBtn = card.querySelector('[data-ms-mute]');
      const prog = card.querySelector('[data-ms-prog]');
      const progBar = card.querySelector('[data-ms-prog-bar]');
      const video = card.querySelector('.ms-preview-video');
      if (thumb) thumb.classList.remove('is-playing');
      if (muteBtn) {
        muteBtn.hidden = true;
        muteBtn.classList.remove('is-unmuted');
        muteBtn.setAttribute('aria-pressed', 'false');
        muteBtn.setAttribute('aria-label', 'Unmute preview');
      }
      if (prog) prog.hidden = true;
      if (progBar) progBar.style.width = '0%';
      if (video) {
        try { video.pause(); } catch (_) {}
        video.removeAttribute('src');
        try { video.load(); } catch (_) {}
        video.remove();
      }
      if (activeCard === card) {
        activeCard = null;
        activeVideo = null;
      }
    };

    const startPreview = (card) => {
      const thumb = card.querySelector('.ms-thumb[data-ms-preview-url]');
      if (!thumb) return;
      const src = thumb.getAttribute('data-ms-preview-url') || '';
      if (!src) return;
      if (activeCard && activeCard !== card) stopPreview(activeCard);

      const muteBtn = thumb.querySelector('[data-ms-mute]');
      const prog = thumb.querySelector('[data-ms-prog]');
      const progBar = thumb.querySelector('[data-ms-prog-bar]');

      let video = thumb.querySelector('.ms-preview-video');
      if (!video) {
        video = document.createElement('video');
        video.className = 'ms-preview-video';
        video.playsInline = true;
        video.loop = true;
        video.muted = true;
        video.defaultMuted = true;
        video.preload = 'metadata';
        video.setAttribute('playsinline', '');
        video.setAttribute('muted', '');
        thumb.appendChild(video);
      }

      video.addEventListener('playing', () => {
        if (activeCard !== card) return;
        thumb.classList.add('is-playing');
        if (muteBtn) muteBtn.hidden = false;
        if (prog) prog.hidden = false;
      });

      video.addEventListener('timeupdate', () => {
        if (activeCard !== card || !progBar || !video.duration) return;
        const pct = Math.min(100, Math.max(0, (video.currentTime / video.duration) * 100));
        progBar.style.width = `${pct.toFixed(1)}%`;
      });

      activeCard = card;
      activeVideo = video;
      video.src = src;
      const playPromise = video.play();
      if (playPromise && typeof playPromise.catch === 'function') {
        playPromise.catch(() => { stopPreview(card); });
      }
    };

    streamFeed.addEventListener('pointerover', (e) => {
      if (e.pointerType && e.pointerType !== 'mouse' && e.pointerType !== 'pen') return;
      const card = e.target.closest('[data-ms-card]');
      if (!card || !streamFeed.contains(card)) return;
      if (e.relatedTarget && card.contains(e.relatedTarget)) return;
      if (!card.querySelector('.ms-thumb[data-ms-preview-url]')) return;
      if (activeTimer) clearTimeout(activeTimer);
      activeTimer = window.setTimeout(() => { startPreview(card); }, 180);
    });

    streamFeed.addEventListener('pointerout', (e) => {
      const card = e.target.closest('[data-ms-card]');
      if (!card) return;
      if (e.relatedTarget && card.contains(e.relatedTarget)) return;
      if (activeTimer) {
        clearTimeout(activeTimer);
        activeTimer = 0;
      }
      if (activeCard === card) stopPreview(card);
    });

    streamFeed.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-ms-mute]');
      if (!btn || !streamFeed.contains(btn)) return;
      e.preventDefault();
      e.stopPropagation();
      const card = btn.closest('[data-ms-card]');
      if (!card || card !== activeCard || !activeVideo) return;
      const nextMuted = !activeVideo.muted;
      activeVideo.muted = nextMuted;
      btn.classList.toggle('is-unmuted', !nextMuted);
      btn.setAttribute('aria-pressed', nextMuted ? 'false' : 'true');
      btn.setAttribute('aria-label', nextMuted ? 'Unmute preview' : 'Mute preview');
      const p = activeVideo.play();
      if (p && typeof p.catch === 'function') p.catch(() => {});
    });

    document.addEventListener('visibilitychange', () => {
      if (document.hidden && activeCard) stopPreview(activeCard);
    });
  }
})();
