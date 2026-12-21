/* ==========================================================================
   riagh — storefront interactions (vanilla JS, no dependencies)
   ========================================================================== */
(() => {
  'use strict';

  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
  const CFG = window.RIAGH || { base: '', csrf: '', freeThreshold: 500, delivery: {} };
  const base = CFG.base || '';
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const url = (path) => base + '/' + String(path).replace(/^\/+/, '');
  const esc = (str) => String(str ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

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

  const openPanel = (panel, focusSel) => {
    if (!panel) return;
    const alreadyOpen = document.body.classList.contains('overlay-open');
    if (!alreadyOpen) lastFocus = document.activeElement;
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
    $$('.nav-drawer.is-open, .cart-drawer.is-open, .search-panel.is-open').forEach((p) => {
      p.classList.remove('is-open');
      p.setAttribute('aria-hidden', 'true');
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
    if (wasOpen && lastFocus && document.contains(lastFocus) && typeof lastFocus.focus === 'function') {
      lastFocus.focus({ preventScroll: true });
    }
  };

  document.addEventListener('click', (event) => {
    const t = event.target instanceof Element ? event.target : null;
    if (!t) return;

    if (t.closest('[data-nav-open]')) { openPanel($('#navDrawer'), '[data-nav-close]'); return; }
    if (t.closest('[data-cart-open]')) { openPanel($('#cartDrawer'), '[data-cart-close]'); return; }
    if (t.closest('[data-search-open]')) { openSearch(); return; }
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
        '<div class="search-empty">No rituals matched “<strong>' + esc(query.trim()) + '</strong>”.<br>Try “moringa”, “skin”, “feminine” or <a class="text-link" href="' + esc(url('shop.php')) + '" style="margin-left:6px">browse everything</a></div>';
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

  function openSearch() {
    if (!searchPanel) return;
    openPanel(searchPanel, '#searchInput');
    if (searchInput) {
      searchInput.value = '';
      renderSearch('');
    }
  }
  if (searchInput) {
    searchInput.addEventListener('input', () => renderSearch(searchInput.value));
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
      // Swap in the freshly rendered server-side drawer.
      if (typeof data.drawer === 'string') {
        const oldDrawer = $('#cartDrawer');
        const holder = document.createElement('div');
        holder.innerHTML = data.drawer.trim();
        const fresh = holder.firstElementChild;
        if (oldDrawer && fresh) oldDrawer.replaceWith(fresh);
      }
      if (data.cart) updateCartBadges(Number(data.cart.count) || 0);
      const drawer = $('#cartDrawer');
      openPanel(drawer, '[data-cart-close]');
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
  /*  Product gallery                                                    */
  /* ------------------------------------------------------------------ */
  $$('[data-gallery]').forEach((root) => {
    const main = $('[data-gallery-main]', root);
    const thumbs = $$('[data-gallery-thumb]', root);
    if (!main || !thumbs.length) return;
    thumbs.forEach((thumb) => {
      thumb.addEventListener('click', () => {
        const src = thumb.getAttribute('data-src');
        const alt = thumb.getAttribute('data-alt') || '';
        if (!src) return;
        thumbs.forEach((t) => { t.classList.toggle('is-active', t === thumb); t.setAttribute('aria-current', t === thumb ? 'true' : 'false'); });
        const swap = () => {
          const img = $('img', main);
          if (img) {
            img.src = src;
            img.alt = alt;
          }
          main.classList.remove('is-swapping');
        };
        if (reduceMotion) { swap(); return; }
        main.classList.add('is-swapping');
        window.setTimeout(swap, 170);
      });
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
    $$('select, input[type="checkbox"]', form).forEach((field) => {
      field.addEventListener('change', () => form.requestSubmit ? form.requestSubmit() : form.submit());
    });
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
      showToast('You are on the list — welcome to riagh.', 'success');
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
    const aside = $('[data-checkout-summary]');
    const money = (n) => 'GH₵' + Number(n).toLocaleString('en-US', { minimumFractionDigits: Math.abs(n - Math.round(n)) > 0.001 ? 2 : 0, maximumFractionDigits: 2 });
    const refresh = () => {
      const checked = radios.find((r) => r.checked);
      const method = checked ? checked.value : 'accra';
      radios.forEach((r) => r.closest('.radio-card')?.classList.toggle('is-checked', r.checked));
      const isPickup = method === 'pickup';
      if (addressFieldset) {
        addressFieldset.hidden = isPickup;
        $$('input, select, textarea', addressFieldset).forEach((field) => {
          if (field.name !== 'order_notes') field.disabled = isPickup;
        });
      }
      if (pickupNote) pickupNote.hidden = !isPickup;
      if (aside) {
        const subtotal = parseFloat(aside.getAttribute('data-subtotal') || '0');
        const discount = parseFloat(aside.getAttribute('data-discount') || '0');
        const threshold = parseFloat(aside.getAttribute('data-threshold') || String(CFG.freeThreshold || 500));
        const afterDiscount = Math.max(0, subtotal - discount);
        const info = (CFG.delivery && CFG.delivery[method]) || { fee: 0, label: '' };
        let fee = Number(info.fee) || 0;
        const free = !isPickup && afterDiscount >= threshold;
        if (free) fee = 0;
        const delEl = $('[data-summary-delivery]', aside);
        const delLabel = $('[data-summary-delivery-label]', aside);
        const totalEl = $('[data-summary-total]', aside);
        if (delEl) delEl.textContent = isPickup || free ? 'Free' : money(fee);
        if (delLabel) delLabel.textContent = info.label || '';
        if (totalEl) totalEl.textContent = money(afterDiscount + fee);
      }
    };
    radios.forEach((r) => r.addEventListener('change', refresh));
    refresh();
  }

  /* ------------------------------------------------------------------ */
  /*  First-time visitor welcome popup                                   */
  /* ------------------------------------------------------------------ */
  const welcomePopup = $('#welcomePopup');
  if (welcomePopup) {
    const popupId    = welcomePopup.getAttribute('data-popup-id') || 'welcome-1';
    const delaySec   = Math.max(0, parseInt(welcomePopup.getAttribute('data-popup-delay') || '3', 10) || 0);
    const coolDays   = Math.max(1, parseInt(welcomePopup.getAttribute('data-popup-days') || '30', 10) || 30);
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

    const closePopup = () => {
      if (!welcomePopup.classList.contains('is-open')) return;
      welcomePopup.classList.remove('is-open');
      welcomePopup.setAttribute('aria-hidden', 'true');
      markSeen();
      window.setTimeout(() => {
        welcomePopup.hidden = true;
      }, reduceMotion ? 0 : 280);
    };

    const openPopup = () => {
      if (isSeen() || document.body.classList.contains('overlay-open')) return;
      welcomePopup.hidden = false;
      // Force reflow so transition runs smoothly.
      void welcomePopup.offsetWidth;
      welcomePopup.classList.add('is-open');
      welcomePopup.setAttribute('aria-hidden', 'false');
    };

    if (!isSeen()) {
      window.setTimeout(openPopup, delaySec * 1000);
    }

    welcomePopup.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (!target) return;
      if (target.closest('[data-popup-close]')) {
        closePopup();
        return;
      }
      if (target.closest('[data-popup-dismiss]')) {
        markSeen();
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

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && welcomePopup.classList.contains('is-open')) {
        closePopup();
      }
    });
  }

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
