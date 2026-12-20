/*
 * Orbital Airlines — flight search widget (home page + results page "modify search").
 *
 *  - one-way / round-trip / multi-city toggling with dynamic multi-city legs
 *  - passenger count steppers with business rules (infants ≤ adults, max 9 travellers)
 *  - airport autocomplete backed by /api/airports (IATA, city, country, name)
 *  - origin/destination swap and sensible date constraints
 */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var CABIN_LABELS = { economy: 'Economy', premium: 'Premium Economy', business: 'Business', first: 'First' };

  function setDisabled(section, flag) {
    if (!section) { return; }
    $$('[name]', section).forEach(function (el) { el.disabled = !!flag; });
  }

  function initForm(form) {
    if (form.dataset.searchReady === '1') { return; }
    form.dataset.searchReady = '1';

    var maxPax = parseInt(form.getAttribute('data-max-pax') || '9', 10) || 9;
    var airportUrl = form.getAttribute('data-airport-url') || '';
    var today = form.getAttribute('data-today') || '';
    var single = $('[data-trip-section="single"]', form);
    var multi = $('[data-trip-section="multi"]', form);
    var returnField = $('[data-return-field]', form);
    var typeRadios = $$('input[name="trip_type"]', form);
    var widgets = $$('[data-pax-widget]', form);
    var legsWrap = $('[data-mcity-legs]', form);
    var addLegBtn = $('[data-add-leg]', form);
    var legTemplate = $('#mcity-leg-template');
    var state = { adults: 1, children: 0, infants: 0, cabin: 'economy' };
    var uid = 'f' + Math.random().toString(36).slice(2, 7);

    /* ---------------------------------------------------------------- passengers */
    function readState() {
      var w = widgets[0];
      if (!w) { return; }
      state.adults = parseInt(($('[data-pax-input="adults"]', w) || {}).value || '1', 10) || 1;
      state.children = parseInt(($('[data-pax-input="children"]', w) || {}).value || '0', 10) || 0;
      state.infants = parseInt(($('[data-pax-input="infants"]', w) || {}).value || '0', 10) || 0;
      var cab = $('[data-cabin]', w);
      state.cabin = cab ? cab.value : 'economy';
    }

    function bounds(key) {
      var total = state.adults + state.children + state.infants;
      if (key === 'adults') {
        return { min: 1, max: Math.max(1, maxPax - state.children - state.infants) };
      }
      if (key === 'children') {
        return { min: 0, max: Math.max(0, maxPax - state.adults - state.infants) };
      }
      return { min: 0, max: Math.max(0, Math.min(state.adults, maxPax - state.adults - state.children)) };
    }

    function renderPax() {
      widgets.forEach(function (w) {
        ['adults', 'children', 'infants'].forEach(function (key) {
          var input = $('[data-pax-input="' + key + '"]', w);
          var out = $('[data-pax-out="' + key + '"]', w);
          if (input) { input.value = String(state[key]); }
          if (out) { out.textContent = String(state[key]); }
          $$('[data-pax-step="' + key + '"]', w).forEach(function (btn) {
            var delta = parseInt(btn.getAttribute('data-delta'), 10) || 0;
            var next = state[key] + delta;
            var b = bounds(key);
            btn.disabled = next < b.min || next > b.max;
          });
        });
        var cab = $('[data-cabin]', w);
        if (cab) { cab.value = state.cabin; }
        var summary = $('[data-pax-summary]', w);
        if (summary) {
          var parts = [];
          parts.push(state.adults + (state.adults === 1 ? ' adult' : ' adults'));
          if (state.children > 0) { parts.push(state.children + (state.children === 1 ? ' child' : ' children')); }
          if (state.infants > 0) { parts.push(state.infants + (state.infants === 1 ? ' infant' : ' infants')); }
          summary.textContent = parts.join(', ') + ' · ' + (CABIN_LABELS[state.cabin] || state.cabin);
        }
        var totalEl = $('[data-pax-total]', w);
        if (totalEl) {
          var total = state.adults + state.children + state.infants;
          totalEl.textContent = total + ' of ' + maxPax + ' travellers';
        }
      });
    }

    function stepPax(key, delta) {
      var b = bounds(key);
      var next = state[key] + delta;
      if (next < b.min) {
        if (delta < 0) { window.Orbital && window.Orbital.toast(key === 'adults' ? 'At least one adult is required.' : 'Cannot go below zero.'); }
        return;
      }
      if (next > b.max) {
        var msg = 'A booking can include at most ' + maxPax + ' travellers.';
        if (key === 'infants') { msg = 'Each infant must travel with an adult (one lap infant per adult).'; }
        if (window.Orbital) { window.Orbital.toast(msg); }
        return;
      }
      state[key] = next;
      renderPax();
    }

    form.addEventListener('click', function (ev) {
      var step = ev.target.closest ? ev.target.closest('[data-pax-step]') : null;
      if (step) {
        stepPax(step.getAttribute('data-pax-step'), parseInt(step.getAttribute('data-delta'), 10) || 0);
        return;
      }
      var toggle = ev.target.closest ? ev.target.closest('[data-pax-toggle]') : null;
      if (toggle) {
        var widget = toggle.closest('[data-pax-widget]');
        var panel = $('[data-pax-panel]', widget);
        if (panel) {
          var open = panel.classList.toggle('hidden') === false;
          toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
      }
    });

    form.addEventListener('change', function (ev) {
      if (ev.target.matches && ev.target.matches('[data-cabin]')) {
        state.cabin = ev.target.value;
        renderPax();
      }
    });

    document.addEventListener('click', function (ev) {
      if (!ev.target.closest || !form.contains(ev.target)) {
        $$('[data-pax-panel]', form).forEach(function (panel) { panel.classList.add('hidden'); });
        $$('[data-pax-toggle]', form).forEach(function (btn) { btn.setAttribute('aria-expanded', 'false'); });
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') {
        $$('[data-pax-panel]', form).forEach(function (panel) { panel.classList.add('hidden'); });
        $$('[data-pax-toggle]', form).forEach(function (btn) { btn.setAttribute('aria-expanded', 'false'); });
        $$('.autocomplete-list', form).forEach(function (list) { list.classList.add('hidden'); });
      }
    });

    /* ---------------------------------------------------------------- trip type */
    function currentType() {
      var checked = typeRadios.filter(function (r) { return r.checked; })[0];
      return checked ? checked.value : 'roundtrip';
    }

    function setTripType(type) {
      if (single) { single.classList.toggle('hidden', type === 'multicity'); }
      if (multi) { multi.classList.toggle('hidden', type !== 'multicity'); }
      if (returnField) {
        returnField.classList.toggle('hidden', type === 'oneway');
        var ret = $('input', returnField);
        if (ret) { ret.disabled = type !== 'roundtrip'; }
      }
      setDisabled(single, type === 'multicity');
      setDisabled(multi, type !== 'multicity');
      if (type === 'roundtrip' && returnField) {
        var dep = $('[data-depart-date]', form);
        var ret2 = $('input', returnField);
        if (dep && ret2) { syncReturnMin(dep, ret2); }
      }
    }

    typeRadios.forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (radio.checked) { setTripType(radio.value); }
      });
    });

    /* ---------------------------------------------------------------- dates */
    function syncReturnMin(dep, ret) {
      if (!dep.value) { return; }
      ret.min = dep.value;
      if (ret.value && ret.value < dep.value) { ret.value = dep.value; }
    }
    var depInput = $('[data-depart-date]', form);
    var retInput = returnField ? $('input', returnField) : null;
    if (depInput && retInput) {
      depInput.addEventListener('change', function () { syncReturnMin(depInput, retInput); });
      syncReturnMin(depInput, retInput);
    }

    /* ---------------------------------------------------------------- swap */
    $$('[data-swap]', form).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var pair = btn.closest('.airport-pair');
        if (!pair) { return; }
        var inputs = $$('.js-airport', pair);
        if (inputs.length < 2) { return; }
        var tmp = inputs[0].value;
        inputs[0].value = inputs[1].value;
        inputs[1].value = tmp;
        inputs[0].focus();
      });
    });

    /* ---------------------------------------------------------------- multi-city legs */
    function rowCount() { return legsWrap ? $$('.mcity-leg', legsWrap).length : 0; }

    function reindexLegs() {
      if (!legsWrap) { return; }
      var rows = $$('.mcity-leg', legsWrap);
      rows.forEach(function (row, i) {
        var title = $('.mcity-leg-title', row);
        if (title) { title.textContent = 'Flight ' + (i + 1); }
        $$('[data-leg-field]', row).forEach(function (inp) {
          var field = inp.getAttribute('data-leg-field');
          inp.name = 'leg_' + field + '[' + i + ']';
          inp.id = 'mcity-' + field + '-' + i + '-' + uid;
          inp.setAttribute('aria-label', 'Flight ' + (i + 1) + ' ' + field);
          if (field === 'date' && today) { inp.min = today; }
        });
        var remove = $('[data-remove-leg]', row);
        if (remove) {
          remove.disabled = rows.length <= 2;
          remove.setAttribute('aria-label', 'Remove flight ' + (i + 1));
        }
      });
      if (addLegBtn) { addLegBtn.disabled = rows.length >= 5; }
    }

    function addLeg() {
      if (!legsWrap || !legTemplate || rowCount() >= 5) { return; }
      var frag = legTemplate.content.cloneNode(true);
      var row = $('.mcity-leg', frag);
      if (!row) { return; }
      var dateInput = $('[data-leg-field="date"]', row);
      if (dateInput) {
        var lastDate = $$('[data-leg-field="date"]', legsWrap).pop();
        dateInput.value = (lastDate && lastDate.value) || today || '';
        if (lastDate && lastDate.value) {
          var d = new Date(lastDate.value + 'T00:00:00Z');
          d.setUTCDate(d.getUTCDate() + 2);
          dateInput.value = d.toISOString().slice(0, 10);
        }
        if (today) { dateInput.min = today; }
      }
      legsWrap.appendChild(frag);
      reindexLegs();
      var first = $('.js-airport', row);
      if (first) { first.focus(); }
    }

    if (addLegBtn) { addLegBtn.addEventListener('click', addLeg); }
    if (legsWrap) {
      legsWrap.addEventListener('click', function (ev) {
        var rm = ev.target.closest ? ev.target.closest('[data-remove-leg]') : null;
        if (!rm) { return; }
        var row = rm.closest('.mcity-leg');
        if (row && rowCount() > 2) {
          row.remove();
          reindexLegs();
        }
      });
      reindexLegs();
    }

    /* ---------------------------------------------------------------- airport autocomplete */
    var acTimer = null;
    function closeLists(except) {
      $$('.autocomplete-list', form).forEach(function (list) {
        if (list !== except) { list.classList.add('hidden'); }
      });
      $$('.js-airport', form).forEach(function (inp) {
        if (!except || inp.nextElementSibling !== except) { inp.setAttribute('aria-expanded', 'false'); }
      });
    }

    function renderList(input, items) {
      var list = input.nextElementSibling;
      if (!list || !list.classList.contains('autocomplete-list')) { return; }
      list.innerHTML = '';
      if (!items.length) {
        list.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
        return;
      }
      items.forEach(function (item) {
        var li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.setAttribute('data-value', item.iata);
        var strong = document.createElement('strong');
        strong.textContent = item.iata;
        var span = document.createElement('span');
        span.textContent = item.city + ', ' + item.country + ' — ' + item.airport;
        li.appendChild(strong);
        li.appendChild(span);
        li.addEventListener('mousedown', function (ev) {
          ev.preventDefault();
          input.value = item.iata;
          list.classList.add('hidden');
          input.setAttribute('aria-expanded', 'false');
        });
        list.appendChild(li);
      });
      list.classList.remove('hidden');
      input.setAttribute('aria-expanded', 'true');
    }

    function searchAirports(input) {
      var q = input.value.trim();
      var list = input.nextElementSibling;
      if (!airportUrl || q.length < 1) {
        if (list) { list.classList.add('hidden'); }
        return;
      }
      fetch(airportUrl + (airportUrl.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q), {
        headers: { 'Accept': 'application/json' }, credentials: 'same-origin'
      }).then(function (res) { return res.ok ? res.json() : null; }).then(function (data) {
        if (data && data.ok) { renderList(input, data.results || []); }
      }).catch(function () { /* keep manual entry working */ });
    }

    form.addEventListener('input', function (ev) {
      if (ev.target.classList && ev.target.classList.contains('js-airport')) {
        var input = ev.target;
        clearTimeout(acTimer);
        acTimer = setTimeout(function () { searchAirports(input); }, 170);
      }
    });

    form.addEventListener('focusin', function (ev) {
      if (ev.target.classList && ev.target.classList.contains('js-airport') && ev.target.value.trim() !== '') {
        var list = ev.target.nextElementSibling;
        closeLists(list);
        searchAirports(ev.target);
      }
    });

    form.addEventListener('keydown', function (ev) {
      var input = ev.target;
      if (!input.classList || !input.classList.contains('js-airport')) { return; }
      var list = input.nextElementSibling;
      if (!list || list.classList.contains('hidden')) { return; }
      var options = $$('li', list);
      var idx = options.findIndex(function (li) { return li.classList.contains('is-active'); });
      if (ev.key === 'ArrowDown') {
        ev.preventDefault();
        if (idx >= 0) { options[idx].classList.remove('is-active'); }
        options[(idx + 1) % options.length].classList.add('is-active');
      } else if (ev.key === 'ArrowUp') {
        ev.preventDefault();
        if (idx >= 0) { options[idx].classList.remove('is-active'); }
        options[(idx - 1 + options.length) % options.length].classList.add('is-active');
      } else if (ev.key === 'Enter' && idx >= 0) {
        ev.preventDefault();
        input.value = options[idx].getAttribute('data-value');
        list.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
      }
    });

    form.addEventListener('focusout', function (ev) {
      if (ev.target.classList && ev.target.classList.contains('js-airport')) {
        var list = ev.target.nextElementSibling;
        setTimeout(function () { closeLists(); if (list) { list.classList.add('hidden'); } }, 120);
      }
    });

    /* ---------------------------------------------------------------- initialise */
    readState();
    renderPax();
    setTripType(currentType());
  }

  function onReady(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  }

  onReady(function () {
    $$('[data-search-form]').forEach(initForm);
  });
})();
