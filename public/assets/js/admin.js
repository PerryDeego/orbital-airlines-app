/*
 * Orbital Airlines — staff console helpers.
 *  - responsive sidebar
 *  - aircraft cabin editor (add / remove cabin sections, re-index field names)
 *  - flight form arrival-time hint based on the selected route
 *  - filter selects that submit on change
 */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  function initSidebar() {
    var toggle = $('[data-admin-menu]');
    var side = $('#admin-side');
    if (!toggle || !side) { return; }
    toggle.addEventListener('click', function () {
      var open = side.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (ev) {
      if (!side.classList.contains('is-open')) { return; }
      if (side.contains(ev.target) || toggle.contains(ev.target)) { return; }
      side.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    });
  }

  /* ------------------------------------------------------------ aircraft cabins */
  function initCabins() {
    var form = $('[data-aircraft-form]');
    if (!form) { return; }
    var wrap = $('[data-cabins]', form);
    var addBtn = $('[data-add-cabin]', form);
    var tpl = $('#cabin-row-template');
    if (!wrap || !addBtn || !tpl) { return; }

    function reindex() {
      var rows = $$('.cabin-row', wrap);
      rows.forEach(function (row, i) {
        $$('[data-cabin-field]', row).forEach(function (inp) {
          inp.name = 'cabins[' + i + '][' + inp.getAttribute('data-cabin-field') + ']';
        });
        var label = $('[data-cabin-index]', row);
        if (label) { label.textContent = 'Cabin ' + (i + 1); }
        var rm = $('[data-remove-cabin]', row);
        if (rm) { rm.disabled = rows.length <= 1; }
      });
    }

    addBtn.addEventListener('click', function () {
      var html = tpl.innerHTML.replace(/__i__/g, String($$('.cabin-row', wrap).length));
      var holder = document.createElement('div');
      holder.innerHTML = html.trim();
      var row = holder.firstElementChild;
      if (row) {
        wrap.appendChild(row);
        reindex();
        var first = $('select, input', row);
        if (first) { first.focus(); }
      }
    });

    wrap.addEventListener('click', function (ev) {
      var rm = ev.target.closest ? ev.target.closest('[data-remove-cabin]') : null;
      if (!rm) { return; }
      if ($$('.cabin-row', wrap).length <= 1) { return; }
      var row = rm.closest('.cabin-row');
      if (row) {
        row.remove();
        reindex();
      }
    });

    reindex();
  }

  /* ------------------------------------------------------------ flight route hint */
  function initFlightForm() {
    var form = $('[data-flight-form]');
    if (!form) { return; }
    var route = $('select[name="route_id"]', form);
    var dep = $('input[name="departure_at"]', form);
    var hint = $('[data-arrival-hint]', form);
    if (!route) { return; }

    function updateHint() {
      if (!hint) { return; }
      var opt = route.options[route.selectedIndex];
      var mins = opt ? parseInt(opt.getAttribute('data-duration') || '0', 10) : 0;
      if (!mins || !dep || !dep.value) {
        hint.textContent = opt && opt.getAttribute('data-route-label')
          ? 'Route: ' + opt.getAttribute('data-route-label') + '. Arrival is calculated automatically from the route duration.'
          : 'Select a route to see its flight duration.';
        return;
      }
      var d = new Date(dep.value + ':00Z');
      if (isNaN(d.getTime())) { hint.textContent = ''; return; }
      var arr = new Date(d.getTime() + mins * 60000);
      var pad = function (n) { return (n < 10 ? '0' : '') + n; };
      var text = arr.getUTCFullYear() + '-' + pad(arr.getUTCMonth() + 1) + '-' + pad(arr.getUTCDate()) + ' ' + pad(arr.getUTCHours()) + ':' + pad(arr.getUTCMinutes()) + ' UTC';
      hint.textContent = 'Estimated arrival: ' + text + ' (' + Math.floor(mins / 60) + 'h ' + pad(mins % 60) + 'm flight time, all times UTC).';
    }
    route.addEventListener('change', updateHint);
    if (dep) { dep.addEventListener('input', updateHint); }
    updateHint();
  }

  /* ------------------------------------------------------------ filters */
  function initFilters() {
    $$('select[data-auto-submit]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var form = sel.closest('form');
        if (form) { form.submit(); }
      });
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
    initSidebar();
    initCabins();
    initFlightForm();
    initFilters();
  });
})();
