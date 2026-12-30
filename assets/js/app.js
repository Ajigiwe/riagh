/* ==========================================================================
   riahgh — storefront interactions (vanilla JS, no dependencies)
   ========================================================================== */
(() => {
  'use strict';

  /* Animated logo page loader (minimum 1 second) */
  (() => {
    const loader = document.getElementById('pageLoader');
    if (!loader) return;
    const minMs = 1000;
    const startedAt = Date.now();
    const hide = () => loader.classList.add('is-done');
    const scheduleHide = () => {
      const wait = Math.max(0, minMs - (Date.now() - startedAt));
      window.setTimeout(hide, wait);
    };
    if (document.readyState === 'interactive' || document.readyState === 'complete') {
      scheduleHide();
    } else {
      document.addEventListener('DOMContentLoaded', scheduleHide, { once: true });
    }
    window.addEventListener('pageshow', (e) => {
      if (e.persisted) hide();
    });
    window.setTimeout(hide, 2000);
  })();

  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
  const CFG = window.RIAGH || { base: '', csrf: '', dispatchFee: 15, delivery: {}, accraRegions: ['Greater Accra'] };
  const base = String(CFG.base || '').replace(/\/+$/, '');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const url = (path) => base + '/' + String(path).replace(/^\/+/, '');
  const esc = (str) => String(str ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* ------------------------------------------------------------------ */
  /*  Show / hide password toggles                                       */
  /* ------------------------------------------------------------------ */
  $$('[data-password-toggle]').forEach((btn) => {
    const input = $(btn.getAttribute('data-password-toggle'));
    if (!input) return;
    btn.addEventListener('click', () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Toasts                                                             */
  /* ------------------------------------------------------------------ */
  const toastStack = $('#toastStack');
  function showToast(message, type = 'success') {
    if (!toastStack) return;
    const el = document.createElement('div');
    el.className = 'toast' + (type === 'error' ? ' toast--error' : '');
    el.setAttribute('role', 'status');
    el.innerHTML =
      '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      (type === 'error' ? '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>' : '<path d="m4 12.5 5 5L20 6.5"/>') +
      '</svg><span>' + esc(message) + '</span>';
    toastStack.appendChild(el);
    window.setTimeout(() => {
      el.classList.add('is-leaving');
      window.setTimeout(() => el.remove(), 320);
    }, 3600);
  }

  /* ------------------------------------------------------------------ */
  /*  Overlays (nav drawer, cart drawer, search)                         */
  /* ------------------------------------------------------------------ */
  const scrim = $('[data-scrim]');
  let lastFocus = null;

  const openPanel = (panel, focusSel, opener = null) => {
    if (!panel) return;
    const alreadyOpen = document.body.classList.contains('overlay-open');
    if (!alreadyOpen) lastFocus = opener instanceof HTMLElement ? opener : document.activeElement;
    $$('.nav-drawer.is-open, .cart-drawer.is-open, .search-panel.is-open').forEach((p) => {
      if (p !== panel) {
        p.classList.remove('is-open');
        p.setAttribute('aria-hidden', 'true');
      }
    });
    panel.classList.add('is-open');
    panel.setAttribute('aria-hidden', 'false');
    document.body.classList.add('overlay-open');
    if (scrim) scrim.classList.add('is-open');
    const header = $('#siteHeader');
    if (header) header.classList.remove('is-hidden');
    if (focusSel) {
      const target = typeof focusSel === 'string' ? $(focusSel, panel) : focusSel;
      if (target) window.setTimeout(() => target.focus({ preventScroll: true }), 140);
    }
  };

  const closeOverlays = () => {
    let wasOpen = false;
    let openedId = '';
    $$('.nav-drawer.is-open, .cart-drawer.is-open, .search-panel.is-open').forEach((p) => {
      p.classList.remove('is-open');
      p.setAttribute('aria-hidden', 'true');
      openedId = p.id || '';
      wasOpen = true;
    });
    document.body.classList.remove('overlay-open');
    if (scrim) scrim.classList.remove('is-open');
    const mega = $('.mega.is-open');
    if (mega) {
      mega.classList.remove('is-open');
      mega.setAttribute('aria-hidden', 'true');
      const toggle = $('[data-mega-toggle]');
      if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }
    if (wasOpen) {
      let target = (lastFocus && document.contains(lastFocus) && typeof lastFocus.focus === 'function' && !lastFocus.closest('[inert]')) ? lastFocus : null;
      if (!target || target === document.body) {
        target = openedId === 'searchPanel' ? $('[data-search-open]') : $('[data-nav-open]');
      }
      if (target) target.focus({ preventScroll: true });
    }
  };

  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    if (!t) return;

    if (t.closest('[data-nav-open]')) { openPanel($('#navDrawer'), '[data-nav-close]', t.closest('[data-nav-open]')); return; }
    if (t.closest('[data-cart-open]')) { window.location.href = url('cart.php'); return; }
    if (t.closest('[data-search-open]')) { openSearch(t.closest('[data-search-open]')); return; }
    if (t.closest('[data-nav-close], [data-cart-close], [data-search-close], [data-scrim]')) { closeOverlays(); return; }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      const anyOpen = $('.nav-drawer.is-open, .cart-drawer.is-open, .search-panel.is-open, .mega.is-open');
      if (anyOpen) closeOverlays();
      return;
    }
    const t = event.target;
    const typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
    if ((event.key === '/' && !typing) || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k')) {
      const overlayOpen = $('.nav-drawer.is-open, .cart-drawer.is-open');
      if (!overlayOpen) {
        event.preventDefault();
        openSearch();
      }
    }
  });

  /* ------------------------------------------------------------------ */
  /*  Announcement ticker toggle                                         */
  /* ------------------------------------------------------------------ */
  const ticker = $('#announcement');
  const tickerToggle = $('[data-ticker-toggle]');
  if (ticker && tickerToggle) {
    tickerToggle.addEventListener('click', () => {
      const paused = ticker.classList.toggle('is-paused');
      tickerToggle.setAttribute('aria-pressed', paused ? 'true' : 'false');
      tickerToggle.setAttribute('aria-label', paused ? 'Play announcements' : 'Pause announcements');
    });
  }

  /* ------------------------------------------------------------------ */
  /*  Header scroll state, scroll progress, back-to-top                  */
  /* ------------------------------------------------------------------ */
  const header = $('#siteHeader');
  const progress = $('#scrollProgress');
  const toTop = $('[data-to-top]');
  let lastY = window.scrollY;

  const onScroll = () => {
    const y = window.scrollY;
    const max = document.documentElement.scrollHeight - window.innerHeight;
    if (progress) progress.style.width = (max > 0 ? Math.min(100, (y / max) * 100) : 0) + '%';
    if (header) {
      header.classList.toggle('is-scrolled', y > 24);
      const overlayOpen = document.body.classList.contains('overlay-open');
      if (!overlayOpen && !$('.mega.is-open')) {
        if (y > lastY + 6 && y > 460) header.classList.add('is-hidden');
        else if (y < lastY - 6 || y < 120) header.classList.remove('is-hidden');
      }
    }
    if (toTop) toTop.classList.toggle('is-visible', y > 700);
    lastY = y;
  };
  let ticking = false;
  window.addEventListener('scroll', () => {
    if (ticking) return;
    ticking = true;
    window.requestAnimationFrame(() => { ticking = false; onScroll(); });
  }, { passive: true });
  onScroll();

  if (toTop) {
    toTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' }));
  }

  /* ------------------------------------------------------------------ */
  /*  Mega menu (desktop)                                                */
  /* ------------------------------------------------------------------ */
  const megaWrap = $('[data-mega]');
  const megaToggle = $('[data-mega-toggle]');
  const megaPanel = $('#megaShop');
  const setMega = (open) => {
    if (!megaWrap || !megaToggle || !megaPanel) return;
    megaPanel.classList.toggle('is-open', open);
    megaPanel.setAttribute('aria-hidden', open ? 'false' : 'true');
    megaToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  if (megaWrap && megaToggle && megaPanel) {
    let hoverTimer = null;
    const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    megaToggle.addEventListener('click', (event) => {
      event.stopPropagation();
      setMega(!megaPanel.classList.contains('is-open'));
    });
    if (canHover) {
      megaWrap.addEventListener('mouseenter', () => {
        window.clearTimeout(hoverTimer);
        setMega(true);
      });
      megaWrap.addEventListener('mouseleave', () => {
        hoverTimer = window.setTimeout(() => setMega(false), 180);
      });
      megaPanel.addEventListener('mouseenter', () => window.clearTimeout(hoverTimer));
      megaPanel.addEventListener('mouseleave', () => { hoverTimer = window.setTimeout(() => setMega(false), 180); });
    }
    document.addEventListener('click', (event) => {
      const t = event.target instanceof Element ? event.target : null;
      if (!t) return;
      if (!t.closest('[data-mega]') && !t.closest('#megaShop')) setMega(false);
    });
    megaPanel.addEventListener('click', (event) => {
      const t = event.target instanceof Element ? event.target : null;
      if (t && t.closest('a')) setMega(false);
    });
  }

  /* ------------------------------------------------------------------ */
  /*  Search overlay                                                     */
  /* ------------------------------------------------------------------ */
  const searchPanel = $('#searchPanel');
  const searchInput = $('#searchInput');
  const searchResults = $('#searchResults');
  let searchIndex = [];
  try { searchIndex = JSON.parse($('#searchIndex')?.textContent || '[]'); } catch (e) { searchIndex = []; }
  const searchDefaultHTML = searchResults ? searchResults.innerHTML : '';

  function renderSearch(query) {
    if (!searchResults) return;
    const q = query.trim().toLowerCase();
    if (!q) {
      searchResults.innerHTML = searchDefaultHTML;
      return;
    }
    const terms = q.split(/\s+/).filter(Boolean);
    const hits = searchIndex.filter((item) => {
      const hay = (item.tags + ' ' + item.name + ' ' + item.sub).toLowerCase();
      return terms.every((term) => hay.includes(term));
    });
    if (!hits.length) {
      searchResults.innerHTML =
        '<div class="search-empty">No supplements matched “<strong>' + esc(query.trim()) + '</strong>”.<br>Try “moringa”, “skin”, “feminine” or <a class="text-link" href="' + esc(url('shop.php')) + '" style="margin-left:6px">browse everything</a></div>';
      return;
    }
    searchResults.innerHTML = hits.slice(0, 6).map((item) =>
      '<a class="search-result" href="' + esc(url('product.php?slug=' + encodeURIComponent(item.slug))) + '">' +
        '<span class="search-result__img"><img src="' + esc(item.image) + '" alt="" width="62" height="78" loading="lazy"></span>' +
        '<span><span class="search-result__name">' + esc(item.name) + '</span><span class="search-result__sub">' + esc(item.sub) + '</span></span>' +
        '<span class="search-result__price">' + esc(item.price) + '</span>' +
      '</a>'
    ).join('') +
      '<div class="search-all"><a class="btn btn--outline btn--sm" href="' + esc(url('shop.php?q=' + encodeURIComponent(query.trim()))) + '">See all results ' +
      '<svg class="icon icon-xs" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16M13 5l7 7-7 7"/></svg></a></div>';
  }

  function openSearch(opener = null) {
    if (!searchPanel) return;
    openPanel(searchPanel, '#searchInput', opener);
    if (searchInput) {
      searchInput.value = '';
      renderSearch('');
    }
  }
  if (searchInput) {
    searchInput.addEventListener('input', () => renderSearch(searchInput.value));
    searchInput.addEventListener('search', () => renderSearch(searchInput.value));
  }
  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    if (!t) return;
    const suggest = t.closest('[data-search-suggest]');
    if (suggest && searchInput) {
      searchInput.value = suggest.getAttribute('data-search-suggest') || '';
      renderSearch(searchInput.value);
      searchInput.focus();
    }
  });

  /* ------------------------------------------------------------------ */
  /*  Cart: AJAX add-to-bag, drawer refresh, header badge                */
  /* ------------------------------------------------------------------ */
  function updateCartBadges(count) {
    $$('[data-cart-count]').forEach((el) => {
      const isLabel = el.hasAttribute('data-cart-count-label');
      if (isLabel) {
        el.textContent = String(count);
        return;
      }
      el.textContent = String(count);
      el.classList.toggle('is-filled', count > 0);
      el.classList.remove('is-bump');
      if (count > 0) {
        void el.offsetWidth;
        el.classList.add('is-bump');
      }
    });
  }

  document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target.closest('form[data-add-form]') : null;
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button) { button.classList.add('is-loading'); button.disabled = true; }
    try {
      const fd = new FormData(form);
      fd.set('ajax', '1');
      const res = await fetch(form.getAttribute('action') || url('cart.php'), {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
      });
      const data = await res.json();
      if (!data || !data.ok) {
        showToast((data && data.message) || 'Sorry, we could not add that right now.', 'error');
        return;
      }
      if (data.cart) updateCartBadges(Number(data.cart.count) || 0);
      showToast(data.message || 'Added to your bag');
    } catch (err) {
      showToast('Something went wrong. Please check your connection and try again.', 'error');
    } finally {
      if (button) { button.classList.remove('is-loading'); button.disabled = false; }
    }
  });

  /* ------------------------------------------------------------------ */
  /*  Quantity steppers                                                  */
  /* ------------------------------------------------------------------ */
  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    if (!t) return;
    const btn = t.closest('[data-qty-btn]');
    if (!btn) return;
    const wrap = btn.closest('[data-qty]');
    const input = wrap ? wrap.querySelector('input') : null;
    if (!input) return;
    const min = parseInt(wrap.getAttribute('data-min') || '1', 10);
    const max = parseInt(input.getAttribute('max') || wrap.getAttribute('data-max') || '20', 10);
    const current = parseInt(input.value || String(min), 10) || min;
    const next = Math.min(max, Math.max(min, current + parseInt(btn.getAttribute('data-qty-btn') || '1', 10)));
    input.value = String(next);
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  // On the cart page, changing a quantity updates the bag straight away (with JS).
  document.addEventListener('change', (event) => {
    const t = event.target;
    if (!(t instanceof HTMLInputElement) || !t.matches('form[data-cart-update] input[name="qty"]')) return;
    const form = t.form;
    if (!form) return;
    let value = parseInt(t.value || '1', 10);
    if (Number.isNaN(value) || value < 1) value = 1;
    if (value > 20) value = 20;
    t.value = String(value);
    if (form.requestSubmit) form.requestSubmit();
    else form.submit();
  });

  // Wholesale: tier buttons preselect the matching option in the enquiry form.
  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    const tierLink = t ? t.closest('[data-tier]') : null;
    if (!tierLink) return;
    const select = $('[data-tier-select]');
    if (select) select.value = tierLink.getAttribute('data-tier') || '';
  });

  /* ------------------------------------------------------------------ */
  /*  Accordions                                                         */
  /* ------------------------------------------------------------------ */
  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    const btn = t ? t.closest('[data-accordion-btn]') : null;
    if (!btn) return;
    const item = btn.closest('.accordion__item');
    if (!item) return;
    const open = item.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  /* ------------------------------------------------------------------ */
  /*  Tabs                                                               */
  /* ------------------------------------------------------------------ */
  $$('[data-tabs]').forEach((root) => {
    const buttons = $$('[data-tab]', root);
    const panels = $$('[data-panel]', root);
    if (!buttons.length || !panels.length) return;
    const activate = (id, focus) => {
      buttons.forEach((btn) => {
        const on = btn.getAttribute('data-tab') === id;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
        btn.tabIndex = on ? 0 : -1;
        if (on && focus) btn.focus();
      });
      panels.forEach((panel) => {
        const on = panel.getAttribute('data-panel') === id;
        panel.classList.toggle('is-active', on);
        panel.hidden = !on;
      });
    };
    buttons.forEach((btn) => {
      btn.addEventListener('click', () => activate(btn.getAttribute('data-tab')));
      btn.addEventListener('keydown', (e) => {
        const idx = buttons.indexOf(btn);
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
          e.preventDefault();
          const dir = e.key === 'ArrowRight' ? 1 : -1;
          const next = buttons[(idx + dir + buttons.length) % buttons.length];
          activate(next.getAttribute('data-tab'), true);
        }
      });
    });
    const initial = buttons.find((b) => b.classList.contains('is-active')) || buttons[0];
    activate(initial.getAttribute('data-tab'));
  });

  /* ------------------------------------------------------------------ */
  /*  Product gallery (thumbs, slider buttons, swipe & zoom lightbox)    */
  /* ------------------------------------------------------------------ */
  $$('[data-gallery]').forEach((root) => {
    const main = $('[data-gallery-main]', root);
    const mainImg = $('[data-gallery-img]', root);
    const thumbs = $$('[data-gallery-thumb]', root);
    const prevBtn = $('[data-gallery-prev]', root);
    const nextBtn = $('[data-gallery-next]', root);
    const zoomBtn = $('[data-gallery-zoom]', root);
    if (!main || !mainImg) return;

    const slides = thumbs.length
      ? thumbs.map((t) => ({ src: t.getAttribute('data-src') || '', alt: t.getAttribute('data-alt') || '' }))
      : [{ src: mainImg.getAttribute('src') || '', alt: mainImg.getAttribute('alt') || '' }];
    let activeIdx = Math.max(0, thumbs.findIndex((t) => t.classList.contains('is-active')));

    const showSlide = (idx) => {
      if (!slides.length) return;
      activeIdx = (idx + slides.length) % slides.length;
      const target = slides[activeIdx];
      if (!target || !target.src) return;
      thumbs.forEach((t, i) => {
        const isCurrent = i === activeIdx;
        t.classList.toggle('is-active', isCurrent);
        t.setAttribute('aria-current', isCurrent ? 'true' : 'false');
      });
      const swap = () => {
        mainImg.src = target.src;
        mainImg.alt = target.alt;
        main.classList.remove('is-swapping');
      };
      if (reduceMotion) { swap(); return; }
      main.classList.add('is-swapping');
      window.setTimeout(swap, 150);
    };

    thumbs.forEach((thumb, i) => thumb.addEventListener('click', () => showSlide(i)));
    if (prevBtn) prevBtn.addEventListener('click', (e) => { e.stopPropagation(); showSlide(activeIdx - 1); });
    if (nextBtn) nextBtn.addEventListener('click', (e) => { e.stopPropagation(); showSlide(activeIdx + 1); });

    // Touch swipe on main gallery image
    let touchX = 0;
    main.addEventListener('touchstart', (e) => { touchX = e.touches[0]?.clientX || 0; }, { passive: true });
    main.addEventListener('touchend', (e) => {
      if (slides.length < 2 || !touchX) return;
      const dx = (e.changedTouches[0]?.clientX || 0) - touchX;
      if (Math.abs(dx) > 42) showSlide(dx < 0 ? activeIdx + 1 : activeIdx - 1);
      touchX = 0;
    }, { passive: true });

    // Lightbox zoom modal
    const lb = $('[data-lightbox]');
    if (!lb) return;
    const lbStage = $('[data-lightbox-stage]', lb);
    const lbImg = $('[data-lightbox-img]', lb);
    const lbClose = $('[data-lightbox-close]', lb);
    const lbPrev = $('[data-lightbox-prev]', lb);
    const lbNext = $('[data-lightbox-next]', lb);
    const lbCounter = $('[data-lightbox-counter]', lb);
    const lbZoomBtn = $('[data-lightbox-zoom]', lb);
    let lbIdx = activeIdx;

    const setZoom = (zoomed) => {
      if (!lbStage) return;
      lbStage.classList.toggle('is-zoomed', zoomed);
      if (lbZoomBtn) lbZoomBtn.textContent = zoomed ? 'Reset zoom' : 'Zoom in';
    };

    const renderLb = (idx) => {
      lbIdx = (idx + slides.length) % slides.length;
      const item = slides[lbIdx];
      if (lbImg && item) {
        lbImg.src = item.src;
        lbImg.alt = item.alt;
      }
      if (lbCounter) lbCounter.textContent = `${lbIdx + 1} / ${slides.length}`;
      setZoom(false);
    };

    const openLb = () => {
      renderLb(activeIdx);
      lb.hidden = false;
      document.body.style.overflow = 'hidden';
    };

    const closeLb = () => {
      lb.hidden = true;
      setZoom(false);
      document.body.style.overflow = '';
    };

    mainImg.addEventListener('click', openLb);
    if (zoomBtn) zoomBtn.addEventListener('click', (e) => { e.stopPropagation(); openLb(); });
    if (lbClose) lbClose.addEventListener('click', closeLb);
    if (lbPrev) lbPrev.addEventListener('click', () => { renderLb(lbIdx - 1); showSlide(lbIdx); });
    if (lbNext) lbNext.addEventListener('click', () => { renderLb(lbIdx + 1); showSlide(lbIdx); });
    if (lbImg) lbImg.addEventListener('click', () => setZoom(!lbStage?.classList.contains('is-zoomed')));
    if (lbZoomBtn) lbZoomBtn.addEventListener('click', () => setZoom(!lbStage?.classList.contains('is-zoomed')));
    lb.addEventListener('click', (e) => { if (e.target === lb || e.target === lbStage) closeLb(); });
    document.addEventListener('keydown', (e) => {
      if (lb.hidden) return;
      if (e.key === 'Escape') closeLb();
      else if (e.key === 'ArrowLeft' && slides.length > 1) { renderLb(lbIdx - 1); showSlide(lbIdx); }
      else if (e.key === 'ArrowRight' && slides.length > 1) { renderLb(lbIdx + 1); showSlide(lbIdx); }
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Review sliders                                                     */
  /* ------------------------------------------------------------------ */
  $$('[data-slider]').forEach((root) => {
    const track = $('[data-slider-track]', root);
    const prev = $('[data-slider-prev]', root);
    const next = $('[data-slider-next]', root);
    if (!track) return;
    const step = () => {
      const first = track.firstElementChild;
      if (!first) return track.clientWidth * 0.8;
      const styles = window.getComputedStyle(track);
      const gap = parseFloat(styles.columnGap || styles.gap || '18') || 18;
      return first.getBoundingClientRect().width + gap;
    };
    if (prev) prev.addEventListener('click', () => {
      if (track.scrollLeft <= 4) track.scrollTo({ left: track.scrollWidth, behavior: reduceMotion ? 'auto' : 'smooth' });
      else track.scrollBy({ left: -step(), behavior: reduceMotion ? 'auto' : 'smooth' });
    });
    if (next) next.addEventListener('click', () => {
      const atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
      if (atEnd) track.scrollTo({ left: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
      else track.scrollBy({ left: step(), behavior: reduceMotion ? 'auto' : 'smooth' });
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Reveal on scroll                                                   */
  /* ------------------------------------------------------------------ */
  const revealEls = $$('[data-reveal]');
  if (revealEls.length) {
    if ('IntersectionObserver' in window && !reduceMotion) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            io.unobserve(entry.target);
          }
        });
      }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
      revealEls.forEach((el) => io.observe(el));
    } else {
      revealEls.forEach((el) => el.classList.add('is-visible'));
    }
  }

  /* ------------------------------------------------------------------ */
  /*  Animated counters                                                  */
  /* ------------------------------------------------------------------ */
  const counters = $$('[data-count]');
  const runCounter = (el) => {
    const target = parseFloat(el.getAttribute('data-count') || '0');
    const decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
    const prefix = el.getAttribute('data-prefix') || '';
    const suffix = el.getAttribute('data-suffix') || '';
    const format = (val) => prefix + (decimals > 0 ? val.toFixed(decimals) : Math.round(val).toLocaleString('en-US')) + suffix;
    if (reduceMotion) { el.textContent = format(target); return; }
    const duration = 1500;
    const start = performance.now();
    const tick = (now) => {
      const p = Math.min(1, (now - start) / duration);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = format(target * eased);
      if (p < 1) window.requestAnimationFrame(tick);
      else el.textContent = format(target);
    };
    window.requestAnimationFrame(tick);
  };
  if (counters.length) {
    if ('IntersectionObserver' in window) {
      const cio = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            runCounter(entry.target);
            cio.unobserve(entry.target);
          }
        });
      }, { threshold: 0.4 });
      counters.forEach((el) => cio.observe(el));
    } else {
      counters.forEach(runCounter);
    }
  }

  /* ------------------------------------------------------------------ */
  /*  Shop: auto-submit filter & sort forms                              */
  /* ------------------------------------------------------------------ */
  $$('[data-filter-form]').forEach((form) => {
    const submitForm = () => (form.requestSubmit ? form.requestSubmit() : form.submit());
    $$('select, input[type="checkbox"]', form).forEach((field) => {
      field.addEventListener('change', submitForm);
    });
    const qInput = $('input[type="search"]', form);
    if (qInput) {
      let qTimer = null;
      qInput.addEventListener('input', () => {
        window.clearTimeout(qTimer);
        qTimer = window.setTimeout(submitForm, 450);
      });
      qInput.addEventListener('search', submitForm);
    }
  });

  /* ------------------------------------------------------------------ */
  /*  Where to buy: region filter                                        */
  /* ------------------------------------------------------------------ */
  $$('[data-region-filter]').forEach((group) => {
    const buttons = $$('[data-region-btn]', group);
    const blocks = $$('[data-region]');
    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const region = btn.getAttribute('data-region-btn');
        buttons.forEach((b) => {
          const on = b === btn;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        blocks.forEach((block) => {
          block.hidden = !(region === 'all' || block.getAttribute('data-region') === region);
        });
      });
    });
  });

  /* ------------------------------------------------------------------ */
  /*  FAQ search                                                         */
  /* ------------------------------------------------------------------ */
  const faqSearch = $('[data-faq-search]');
  if (faqSearch) {
    const items = $$('[data-faq-item]');
    const groups = $$('[data-faq-group]');
    const empty = $('[data-faq-empty]');
    const filterFaq = () => {
      const terms = faqSearch.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      let visible = 0;
      items.forEach((item) => {
        const hay = (item.textContent || '').toLowerCase();
        const match = terms.every((term) => hay.includes(term));
        item.hidden = !match;
        if (match) {
          visible++;
          if (terms.length) item.classList.add('is-open');
        }
      });
      groups.forEach((group) => {
        group.hidden = !$$('[data-faq-item]', group).some((item) => !item.hidden);
      });
      if (empty) empty.classList.toggle('is-visible', visible === 0);
    };
    faqSearch.addEventListener('input', filterFaq);
    const faqForm = faqSearch.closest('form');
    if (faqForm) faqForm.addEventListener('submit', (e) => { e.preventDefault(); filterFaq(); });
  }

  /* ------------------------------------------------------------------ */
  /*  Newsletter                                                         */
  /* ------------------------------------------------------------------ */
  $$('[data-newsletter]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const email = form.querySelector('input[type="email"]');
      if (email && (!email.value || !email.checkValidity())) {
        if (email) email.focus();
        showToast('Please enter a valid email address.', 'error');
        return;
      }
      form.classList.add('is-done');
      showToast('You are on the list — welcome to riahgh.', 'success');
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Checkout: delivery selection + live summary                        */
  /* ------------------------------------------------------------------ */
  const checkoutForm = $('[data-checkout-form]');
  if (checkoutForm) {
    const radios = $$('input[name="delivery_method"]', checkoutForm);
    const addressFieldset = $('[data-address-fieldset]', checkoutForm);
    const pickupNote = $('[data-pickup-note]', checkoutForm);
    const regionSelect = $('[data-checkout-region]', checkoutForm) || $('select[name="region"]', checkoutForm);
    const areaSelect = $('[data-checkout-area]', checkoutForm);
    const feePaymentRadios = $$('input[name="fee_payment"]', checkoutForm);
    const accraOnly = $$('[data-accra-only]', checkoutForm);
    const deliveryHelp = $('[data-delivery-help]', checkoutForm);
    const aside = $('[data-checkout-summary]');
    const stickyTotal = $('[data-checkout-sticky-total]');
    const stickyLabel = $('[data-checkout-sticky-label]', checkoutForm);
    const stickyDefaultLabel = stickyLabel ? (stickyLabel.getAttribute('data-default-label') || stickyLabel.textContent) : '';
    const accraRegions = (CFG.accraRegions || ['Greater Accra']).map((r) => String(r).trim().toLowerCase());
    const isAccraRegion = (value) => accraRegions.includes(String(value || '').trim().toLowerCase());
    const money = (n) => 'GH₵ ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: Math.abs(n - Math.round(n)) > 0.001 ? 2 : 0, maximumFractionDigits: 2 });
    const refresh = () => {
      const checked = radios.find((r) => r.checked);
      const method = checked ? checked.value : 'dispatch';
      const isPickup = method === 'pickup';
      radios.forEach((r) => r.closest('.radio-card')?.classList.toggle('is-checked', r.checked));
      const isAccra = isAccraRegion(regionSelect ? regionSelect.value : '');
      const dispatchInfo = (CFG.delivery && CFG.delivery.dispatch) || {};
      const accraAreas = dispatchInfo.accra_areas || {};
      const areaKey = areaSelect ? areaSelect.value : 'accra';
      const areaInfo = accraAreas[areaKey] || { label: 'Other Greater Accra areas', fee: 40 };
      const localFee = Number(areaInfo.fee || 40);
      const localAreaLabel = areaInfo.label || 'Greater Accra';
      const baseDispatchFee = Number(dispatchInfo.fee || CFG.dispatchFee || 0);
      const checkedPayment = feePaymentRadios.find((r) => r.checked);
      const feePayment = checkedPayment ? checkedPayment.value : 'checkout';
      if (addressFieldset) {
        addressFieldset.hidden = isPickup;
        $$('input, select, textarea', addressFieldset).forEach((field) => {
          if (field.name !== 'order_notes') field.disabled = isPickup;
        });
      }
      if (pickupNote) pickupNote.hidden = !isPickup;
      accraOnly.forEach((el) => { el.hidden = !isAccra || isPickup; });
      feePaymentRadios.forEach((r) => r.closest('.radio-card')?.classList.toggle('is-checked', r.checked));

      const onArrival = !isPickup && method === 'dispatch' && isAccra && feePayment === 'on_arrival';
      const includedFee = isPickup
        ? 0
        : (method === 'dispatch' ? (isAccra ? (onArrival ? 0 : localFee) : baseDispatchFee) : 0);
      const arrivalFee = onArrival ? localFee : 0;

      $$('[data-delivery-price]', checkoutForm).forEach((el) => {
        const key = el.getAttribute('data-delivery-price');
        if (key === 'dispatch') {
          if (isAccra) {
            el.textContent = money(localFee) + (onArrival ? ' · on arrival' : ' · at checkout');
          } else {
            el.textContent = baseDispatchFee > 0 ? money(baseDispatchFee) + ' · at checkout' : 'Free';
          }
        } else if (key === 'pickup') {
          el.textContent = 'Free';
        }
      });
      $$('[data-delivery-note]', checkoutForm).forEach((el) => {
        if (el.getAttribute('data-delivery-note') !== 'dispatch') return;
        const eta = el.getAttribute('data-delivery-eta') || '';
        let note;
        if (isAccra) {
          note = onArrival
            ? 'Local delivery to ' + localAreaLabel + '. Pay the fee to the rider on arrival.'
            : 'Local delivery to ' + localAreaLabel + '. Fee included at checkout.';
        } else if (baseDispatchFee > 0) {
          note = money(baseDispatchFee) + ' only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';
        } else {
          note = dispatchInfo.note || 'Delivery across Ghana.';
        }
        el.textContent = eta ? eta + ' · ' + note : note;
      });

      let payable = null;
      if (aside) {
        const subtotal = parseFloat(aside.getAttribute('data-subtotal') || '0');
        const discount = parseFloat(aside.getAttribute('data-discount') || '0');
        const afterDiscount = Math.max(0, subtotal - discount);
        const info = (CFG.delivery && CFG.delivery[method]) || { fee: 0, label: '', summary_label: '' };
        payable = afterDiscount + includedFee;
        const delRow = $('[data-summary-delivery-row]', aside);
        const delEl = $('[data-summary-delivery]', aside);
        const delLabel = $('[data-summary-delivery-label]', aside);
        const arrivalRow = $('[data-summary-payarrival-row]', aside);
        const arrivalEl = $('[data-summary-payarrival]', aside);
        const totalEl = $('[data-summary-total]', aside);
        const totalLabel = $('[data-summary-total-label]', aside);
        if (delRow) delRow.hidden = arrivalFee > 0;
        if (delEl) delEl.textContent = includedFee > 0 ? money(includedFee) : 'Free';
        if (delLabel) {
          delLabel.textContent = method === 'dispatch'
            ? (isAccra ? 'Local delivery fee' : 'Delivery rider fee (to transport station)')
            : (info.summary_label || info.label || '');
        }
        if (arrivalRow) arrivalRow.hidden = arrivalFee <= 0;
        if (arrivalEl) arrivalEl.textContent = arrivalFee > 0 ? money(arrivalFee) : '';
        if (totalEl) totalEl.textContent = money(payable);
        if (totalLabel) totalLabel.textContent = arrivalFee > 0 ? 'Total due now' : 'Total due';
      }
      if (deliveryHelp) {
        if (isAccra) {
          const otherFee = Number((accraAreas.accra && accraAreas.accra.fee) || 40);
          const outerFee = Number((accraAreas.tema && accraAreas.tema.fee) || 50);
          deliveryHelp.textContent = 'Greater Accra: local delivery is ' + money(otherFee) + ', or ' + money(outerFee) + ' for Kasoa, Tema and Afienya. Pay the fee at checkout or to the rider on arrival.';
        } else {
          deliveryHelp.textContent = 'Outside Greater Accra: ' + money(baseDispatchFee) + ' only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';
        }
      }
      if (stickyTotal && payable !== null) stickyTotal.textContent = money(payable);
      if (stickyLabel) stickyLabel.textContent = arrivalFee > 0 ? 'Total due now' : stickyDefaultLabel;
    };
    radios.forEach((r) => r.addEventListener('change', refresh));
    if (regionSelect) regionSelect.addEventListener('change', refresh);
    if (areaSelect) areaSelect.addEventListener('change', refresh);
    feePaymentRadios.forEach((r) => r.addEventListener('change', refresh));
    refresh();
  }

  /* ------------------------------------------------------------------ */
  /*  Hero slider                                                        */
  /* ------------------------------------------------------------------ */
  const heroSlider = $('[data-hero-slider]');
  if (heroSlider) {
    const slides   = $$('[data-hero-slide]', heroSlider);
    const dots     = $$('[data-hero-dot]', heroSlider);
    const prevBtn  = $('[data-hero-prev]', heroSlider);
    const nextBtn  = $('[data-hero-next]', heroSlider);
    const autoplay = heroSlider.getAttribute('data-autoplay') !== '0';
    const interval = Math.max(2, parseInt(heroSlider.getAttribute('data-interval') || '5', 10) || 5) * 1000;
    let current = 0;
    let timer   = null;

    const go = (idx) => {
      if (slides.length < 2) return;
      current = (idx + slides.length) % slides.length;
      slides.forEach((s, i) => {
        const active = i === current;
        s.classList.toggle('is-active', active);
        s.setAttribute('aria-hidden', active ? 'false' : 'true');
        s.inert = !active;
      });
      dots.forEach((d, i) => {
        const active = i === current;
        d.classList.toggle('is-active', active);
        d.setAttribute('aria-current', active ? 'true' : 'false');
      });
    };

    const stop  = () => { if (timer) { window.clearInterval(timer); timer = null; } };
    const start = () => {
      stop();
      if (autoplay && slides.length > 1) {
        timer = window.setInterval(() => go(current + 1), interval);
      }
    };

    prevBtn?.addEventListener('click', () => { go(current - 1); start(); });
    nextBtn?.addEventListener('click', () => { go(current + 1); start(); });
    dots.forEach((d, i) => d.addEventListener('click', () => { go(i); start(); }));

    // Pause only on real desktop mouse hover — never get stuck paused on touch devices
    heroSlider.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') stop(); });
    heroSlider.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') start(); });
    heroSlider.addEventListener('focusin', stop);
    heroSlider.addEventListener('focusout', (e) => { if (!heroSlider.contains(e.relatedTarget)) start(); });

    // Pause cleanly when tab is hidden, resume when visible
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) stop();
      else start();
    });

    // Touch swipe support on phones (always restarts timer)
    let touchX = 0;
    heroSlider.addEventListener('touchstart', (e) => { touchX = e.changedTouches[0]?.clientX || 0; }, { passive: true });
    heroSlider.addEventListener('touchend', (e) => {
      const dx = (e.changedTouches[0]?.clientX || 0) - touchX;
      if (Math.abs(dx) > 48) {
        go(dx < 0 ? current + 1 : current - 1);
      }
      start();
    }, { passive: true });

    start();
  }

  /* ------------------------------------------------------------------ */
  /*  Visitor / promo popups                                             */
  /* ------------------------------------------------------------------ */
  const popups = $$('.welcome-popup');
  if (popups.length) {
    const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const activePopup = () => popups.find((p) => p.classList.contains('is-open')) || null;
    const getFocusable = (popup) => $$(focusableSelector, popup).filter((el) => !el.hidden && el.getAttribute('aria-hidden') !== 'true' && el.offsetParent !== null);
    const popupClosers = new Map();

    popups.forEach((popup) => {
      const popupId    = popup.getAttribute('data-popup-id') || 'welcome-1';
      const delaySec   = Math.max(0, parseInt(popup.getAttribute('data-popup-delay') || '6', 10) || 0);
      const coolDays   = Math.max(1, parseInt(popup.getAttribute('data-popup-days') || '30', 10) || 30);
      const storageKey = 'riagh_popup_' + popupId;

      const isSeen = () => {
        try {
          const raw = window.localStorage.getItem(storageKey);
          if (!raw) return false;
          const expiry = parseInt(raw, 10);
          return !Number.isNaN(expiry) && Date.now() < expiry;
        } catch (e) {
          return false;
        }
      };

      const markSeen = () => {
        try {
          window.localStorage.setItem(storageKey, String(Date.now() + coolDays * 86400000));
        } catch (e) { /* noop */ }
      };

      let returnFocus = null;

      const closePopup = () => {
        if (!popup.classList.contains('is-open')) return;
        popup.classList.remove('is-open');
        popup.setAttribute('aria-hidden', 'true');
        popup.inert = true;
        if (!activePopup()) document.body.classList.remove('popup-open');
        markSeen();
        const prev = returnFocus;
        returnFocus = null;
        window.setTimeout(() => {
          popup.hidden = true;
          const usable = prev && document.contains(prev) && prev !== document.body && typeof prev.focus === 'function' && !prev.closest('[inert]');
          if (usable) {
            prev.focus({ preventScroll: true });
          } else {
            const main = $('#main');
            if (main) main.focus({ preventScroll: true });
          }
        }, reduceMotion ? 0 : 280);
      };
      popupClosers.set(popup, closePopup);

      const openPopup = () => {
        if (isSeen() || popup.classList.contains('is-open')) return;
        if (document.body.classList.contains('overlay-open') || document.body.classList.contains('popup-open')) {
          window.setTimeout(openPopup, 3000);
          return;
        }
        returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        popup.inert = false;
        popup.hidden = false;
        // Force reflow so transition runs smoothly.
        void popup.offsetWidth;
        popup.classList.add('is-open');
        popup.setAttribute('aria-hidden', 'false');
        document.body.classList.add('popup-open');
        window.setTimeout(() => {
          if (!popup.classList.contains('is-open')) return;
          const first = $('.welcome-popup__close', popup) || getFocusable(popup)[0];
          if (first) first.focus({ preventScroll: true });
        }, reduceMotion ? 0 : 160);
      };

      if (!isSeen()) {
        window.setTimeout(openPopup, delaySec * 1000);
      }

      popup.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;
        if (target.closest('[data-popup-close]')) {
          closePopup();
          return;
        }
        if (target.closest('[data-popup-dismiss]')) {
          closePopup();
          return;
        }
        const copyBtn = target.closest('[data-copy-code]');
        if (copyBtn) {
          const code  = copyBtn.getAttribute('data-copy-code') || '';
          const label = $('[data-copy-label]', copyBtn);
          if (code && navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(() => {
              if (label) label.textContent = 'Copied!';
              showToast('Code ' + code + ' copied!');
              window.setTimeout(() => { if (label) label.textContent = 'Tap to copy'; }, 2200);
            }).catch(() => {});
          } else if (code) {
            showToast('Use code ' + code + ' at checkout');
          }
        }
      });
    });

    document.addEventListener('keydown', (event) => {
      const popup = activePopup();
      if (!popup) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        const closer = popupClosers.get(popup);
        if (closer) closer();
        return;
      }
      if (event.key !== 'Tab') return;
      const items = getFocusable(popup);
      if (!items.length) { event.preventDefault(); return; }
      const first = items[0];
      const last = items[items.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && (active === first || !popup.contains(active))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (active === last || !popup.contains(active))) {
        event.preventDefault();
        first.focus();
      }
    });
  }

  /* ------------------------------------------------------------------ */
  /*  Ambient spring bloom falling leaves & petals                       */
  /* ------------------------------------------------------------------ */
  if (!reduceMotion && !document.querySelector('.spring-bloom')) {
    const layer = document.createElement('div');
    layer.className = 'spring-bloom';
    layer.setAttribute('aria-hidden', 'true');

    const leafSvg = (fill) =>
      '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">' +
      '<path d="M4 20C4 11 10 4 20 4C20 14 13 20 4 20Z" fill="' + fill + '" fill-opacity="0.72"/>' +
      '<path d="M5 19L16 8" stroke="#3A4520" stroke-opacity="0.25" stroke-width="1" stroke-linecap="round"/>' +
      '</svg>';

    const petalSvg = (fill) =>
      '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">' +
      '<path d="M12 2C17 6 19 13 12 22C5 13 7 6 12 2Z" fill="' + fill + '" fill-opacity="0.78"/>' +
      '</svg>';

    const palette = [
      { type: 'leaf', color: '#A8B889' },
      { type: 'leaf', color: '#8FA46A' },
      { type: 'petal', color: '#F0D9C8' },
      { type: 'petal', color: '#E8C5B0' },
      { type: 'petal', color: '#F4EAE0' },
    ];

    const count = window.innerWidth <= 640 ? 4 : 6;
    for (let i = 0; i < count; i++) {
      const piece = document.createElement('span');
      piece.className = 'spring-bloom__piece';
      const item = palette[i % palette.length];
      piece.innerHTML = item.type === 'leaf' ? leafSvg(item.color) : petalSvg(item.color);

      const x     = (Math.random() * 96 + 2).toFixed(1) + '%';
      const size  = (item.type === 'leaf' ? (15 + Math.random() * 11) : (12 + Math.random() * 9)).toFixed(0) + 'px';
      const dur   = (13 + Math.random() * 11).toFixed(1) + 's';
      const delay = (-Math.random() * 20).toFixed(1) + 's';
      const sway  = (3.4 + Math.random() * 2.8).toFixed(1) + 's';
      const drift = (Math.random() * 110 - 55).toFixed(0) + 'px';
      const rot   = (Math.random() > 0.5 ? '' : '-') + (160 + Math.random() * 200).toFixed(0) + 'deg';
      const op    = (0.34 + Math.random() * 0.28).toFixed(2);

      piece.style.setProperty('--x', x);
      piece.style.setProperty('--size', size);
      piece.style.setProperty('--dur', dur);
      piece.style.setProperty('--delay', delay);
      piece.style.setProperty('--sway-dur', sway);
      piece.style.setProperty('--drift', drift);
      piece.style.setProperty('--rot', rot);
      piece.style.setProperty('--op', op);
      layer.appendChild(piece);
    }
    document.body.prepend(layer);
  }

  /* ------------------------------------------------------------------ */
  /*  Generic Read more / Read less toggle                               */
  /* ------------------------------------------------------------------ */
  $$('[data-readmore-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-readmore-toggle');
      const target = targetId ? document.getElementById(targetId) : null;
      if (!target) return;
      const expanded = btn.getAttribute('aria-expanded') === 'true';
      target.hidden = expanded;
      btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      btn.textContent = expanded ? 'Read more' : 'Read less';
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Review photo preview                                               */
  /* ------------------------------------------------------------------ */
  $$('[data-review-image-input]').forEach((input) => {
    const field = input.closest('.field');
    const preview = field ? $('[data-review-image-preview]', field) : null;
    const img = preview ? $('img', preview) : null;
    if (!preview || !img) return;
    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (!file || !String(file.type || '').startsWith('image/')) {
        preview.hidden = true;
        img.removeAttribute('src');
        return;
      }
      const reader = new FileReader();
      reader.onload = () => {
        img.src = String(reader.result || '');
        preview.hidden = false;
      };
      reader.readAsDataURL(file);
    });
  });

  /* ------------------------------------------------------------------ */
  /*  Flash messages → toasts                                            */
  /* ------------------------------------------------------------------ */
  try {
    const flashes = JSON.parse($('#flashData')?.textContent || '[]');
    flashes.forEach((flash, i) => {
      window.setTimeout(() => showToast(flash.message || '', flash.type === 'error' ? 'error' : 'success'), 250 + i * 250);
    });
  } catch (e) { /* noop */ }
})();
