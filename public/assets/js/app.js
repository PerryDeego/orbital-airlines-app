/*
 * Orbital Airlines — shared UI helpers (passenger site + admin console).
 * No dependencies. Progressive enhancement only: every page works without it.
 */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  /* ------------------------------------------------------------------ Toast */
  var toastTimer = null;
  function toast(message, isError) {
    var el = $('[data-toast]');
    if (!el) { return; }
    el.textContent = message;
    el.classList.toggle('is-error', !!isError);
    el.classList.add('is-visible');
    if (toastTimer) { clearTimeout(toastTimer); }
    toastTimer = setTimeout(function () { el.classList.remove('is-visible'); }, 3600);
  }

  /* ------------------------------------------------------------------ Mobile nav */
  function initNav() {
    var toggle = $('[data-nav-toggle]');
    var nav = $('#main-nav');
    if (!toggle || !nav) { return; }
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  /* ------------------------------------------------------------------ Flash dismiss */
  function initAlerts() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest ? ev.target.closest('[data-dismiss-alert]') : null;
      if (!btn) { return; }
      var alert = btn.closest('.alert');
      if (alert) {
        alert.style.transition = 'opacity .2s';
        alert.style.opacity = '0';
        setTimeout(function () { alert.remove(); }, 200);
      }
    });
  }

  /* ------------------------------------------------------------------ Currency switcher */
  function initCurrency() {
    $$('[data-currency-select]').forEach(function (select) {
      select.addEventListener('change', function () {
        var form = select.closest('form');
        if (form) {
          // A manual pick wins over timezone auto-detection from now on.
          try { window.localStorage.setItem('orbital_currency_manual', '1'); } catch (e) {}
          form.submit();
        }
      });
    });
  }

  /**
   * Pick a display currency from the browser's timezone on a first visit (FR-1.5).
   * The session stores the choice server-side; a reload renders prices in that currency.
   */
  function autoDetectCurrency() {
    var meta = $('meta[name="currency"]');
    var tokenMeta = $('meta[name="csrf-token"]');
    if (!meta || !tokenMeta || !window.fetch || !window.Intl) { return; }
    try {
      if (window.localStorage.getItem('orbital_currency_manual')) { return; }
      if (window.sessionStorage.getItem('orbital_tz_checked')) { return; }
      window.sessionStorage.setItem('orbital_tz_checked', '1');
    } catch (e) { return; }

    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { return; }
    var map = {
      'Europe/London': 'GBP', 'Europe/Dublin': 'EUR', 'Europe/Paris': 'EUR', 'Europe/Berlin': 'EUR',
      'Europe/Madrid': 'EUR', 'Europe/Rome': 'EUR', 'Europe/Amsterdam': 'EUR', 'Europe/Brussels': 'EUR',
      'Europe/Lisbon': 'EUR', 'Europe/Vienna': 'EUR', 'Europe/Zurich': 'EUR', 'Europe/Stockholm': 'EUR',
      'Europe/Oslo': 'EUR', 'Europe/Copenhagen': 'EUR', 'Europe/Helsinki': 'EUR', 'Europe/Athens': 'EUR',
      'Africa/Lagos': 'NGN', 'Africa/Accra': 'NGN', 'Africa/Nairobi': 'NGN', 'Africa/Johannesburg': 'NGN',
      'America/Jamaica': 'JMD', 'America/Cayman': 'JMD',
      'America/Toronto': 'CAD', 'America/Vancouver': 'CAD', 'America/Edmonton': 'CAD', 'America/Winnipeg': 'CAD',
      'America/Halifax': 'CAD', 'America/New_York': 'USD', 'America/Chicago': 'USD', 'America/Denver': 'USD',
      'America/Los_Angeles': 'USD', 'America/Phoenix': 'USD', 'America/Anchorage': 'USD', 'Pacific/Honolulu': 'USD',
      'Asia/Dubai': 'AED', 'Asia/Muscat': 'AED', 'Asia/Qatar': 'AED', 'Asia/Riyadh': 'AED', 'Asia/Kuwait': 'AED',
      'Asia/Tokyo': 'JPY', 'Asia/Seoul': 'JPY'
    };
    var guess = map[tz] || '';
    if (!guess || guess === meta.getAttribute('content')) { return; }

    var base = (document.querySelector('meta[name="app-base"]') || {}).content || '';
    if (base === '') {
      // Derive the app base from the current path, e.g. /orbital-airline-app/public/flights/search → /orbital-airline-app/public
      var path = window.location.pathname.replace(/\/index\.php.*$/, '');
      var marker = path.indexOf('/assets/');
      if (marker > 0) { path = path.substring(0, marker); }
      base = path.replace(/\/$/, '');
    }
    var body = 'currency=' + encodeURIComponent(guess) + '&source=auto&_token=' + encodeURIComponent(tokenMeta.getAttribute('content'));
    fetch(base + '/currency', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-CSRF-TOKEN': tokenMeta.getAttribute('content') },
      body: body,
      credentials: 'same-origin'
    }).then(function (res) { return res.ok ? res.json() : null; }).then(function (data) {
      if (data && data.ok && data.currency && data.currency !== meta.getAttribute('content')) {
        // Convert server-rendered .js-money spans in place before reloading is unnecessary — reload for consistency.
        window.location.reload();
      }
    }).catch(function () { /* silent: manual switcher still works */ });
  }

  /* ------------------------------------------------------------------ Confirmation prompts */
  function initConfirms() {
    document.addEventListener('submit', function (ev) {
      var form = ev.target;
      if (!form || !form.matches || !form.matches('form')) { return; }

      if (form.matches('[data-validate]') && !form.checkValidity()) {
        ev.preventDefault();
        ev.stopPropagation();
        var invalid = form.querySelector(':invalid');
        var message = invalid && invalid.validationMessage ? invalid.validationMessage : 'Please complete the required fields.';
        if (window.Swal && window.Swal.fire) {
          window.Swal.fire({ icon: 'warning', title: 'Check the form', text: message, confirmButtonText: 'Review fields' });
        } else {
          toast(message, true);
        }
        if (invalid) { invalid.focus(); }
        return;
      }

      if (!form.matches('[data-confirm]')) { return; }
      if (form.dataset.confirmApproved === '1') {
        delete form.dataset.confirmApproved;
        return;
      }

      ev.preventDefault();
      ev.stopPropagation();
      if (form.dataset.confirmPending === '1') { return; }
      form.dataset.confirmPending = '1';
      var message = form.getAttribute('data-confirm') || 'Are you sure you want to continue?';
      var confirmation = window.Swal && window.Swal.fire
        ? window.Swal.fire({
          icon: 'warning',
          title: 'Please confirm',
          text: message,
          showCancelButton: true,
          confirmButtonText: 'Continue',
          cancelButtonText: 'Go back',
          reverseButtons: true,
          focusCancel: true
        }).then(function (result) { return result.isConfirmed; })
        : Promise.resolve(window.confirm(message));

      confirmation.then(function (confirmed) {
        if (!confirmed) { return; }
        form.dataset.confirmApproved = '1';
        if (typeof form.requestSubmit === 'function') {
          if (ev.submitter) { form.requestSubmit(ev.submitter); }
          else { form.requestSubmit(); }
        } else {
          form.submit();
        }
      }).finally(function () {
        delete form.dataset.confirmPending;
      });
    });
    document.addEventListener('click', function (ev) {
      var el = ev.target.closest ? ev.target.closest('a[data-confirm], button[data-confirm]') : null;
      if (!el) { return; }
      if (el.tagName !== 'A') { return; }
      ev.preventDefault();
      var message = el.getAttribute('data-confirm') || 'Are you sure you want to continue?';
      var confirmation = window.Swal && window.Swal.fire
        ? window.Swal.fire({
          icon: 'warning',
          title: 'Please confirm',
          text: message,
          showCancelButton: true,
          confirmButtonText: 'Continue',
          cancelButtonText: 'Go back',
          reverseButtons: true,
          focusCancel: true
        }).then(function (result) { return result.isConfirmed; })
        : Promise.resolve(window.confirm(message));
      confirmation.then(function (confirmed) {
        if (confirmed) { window.location.assign(el.href); }
      });
    });
  }

  /* ------------------------------------------------------------------ Copy & print */
  function initUtilities() {
    document.addEventListener('click', function (ev) {
      var copy = ev.target.closest ? ev.target.closest('[data-copy]') : null;
      if (copy) {
        var text = copy.getAttribute('data-copy') || copy.textContent.trim();
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(function () { toast('Copied to clipboard'); }, function () { toast('Unable to copy', true); });
        } else {
          toast(text);
        }
      }
      var printer = ev.target.closest ? ev.target.closest('[data-print]') : null;
      if (printer) { window.print(); }
    });
  }

  /* ------------------------------------------------------------------ Destination carousel */
  function initDestinationCarousels() {
    $$('[data-destination-carousel]').forEach(function (carousel) {
      var viewport = $('.dest-carousel-viewport', carousel);
      var track = $('.dest-carousel-track', carousel);
      var previous = $('[data-destination-prev]', carousel);
      var next = $('[data-destination-next]', carousel);
      if (!viewport || !track || !previous || !next) { return; }

      function updateControls() {
        var maxScroll = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
        var hasOverflow = maxScroll > 1;
        previous.hidden = !hasOverflow;
        next.hidden = !hasOverflow;
        previous.disabled = !hasOverflow || viewport.scrollLeft <= 1;
        next.disabled = !hasOverflow || viewport.scrollLeft >= maxScroll - 1;
      }

      function move(direction) {
        var slide = $('.dest-slide', track);
        if (!slide) { return; }
        var gap = parseFloat(window.getComputedStyle(track).columnGap) || 0;
        var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        viewport.scrollBy({
          left: direction * (slide.getBoundingClientRect().width + gap),
          behavior: reducedMotion ? 'auto' : 'smooth'
        });
      }

      previous.addEventListener('click', function () { move(-1); });
      next.addEventListener('click', function () { move(1); });
      viewport.addEventListener('scroll', updateControls, { passive: true });
      window.addEventListener('resize', updateControls);
      updateControls();
    });
  }

  function onReady(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  }

  onReady(function () {
    initNav();
    initAlerts();
    initCurrency();
    initConfirms();
    initUtilities();
    initDestinationCarousels();
    autoDetectCurrency();
  });

  window.Orbital = { toast: toast, $: $, $$: $$ };
})();
