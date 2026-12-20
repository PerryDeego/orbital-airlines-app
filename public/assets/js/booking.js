/*
 * Orbital Airlines — checkout step 2 (fare family, seat map, extras, promo, hold countdown).
 *
 * The server-rendered totals are always correct without JavaScript; this script keeps them
 * in sync live while the customer explores options (NFR-1.1, FR-2.1 – FR-2.4).
 */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  function readConfig() {
    var el = $('#booking-config');
    if (!el) { return null; }
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  function init() {
    var form = $('#hold-form');
    var cfg = readConfig();
    var QE = window.QuoteEngine;
    if (!form) { return; }
    if (!cfg || !QE) {
      var errorBox = $('[data-booking-init-error]', form);
      if (errorBox) {
        errorBox.textContent = 'Booking controls could not be initialized. Please reload this page and try again.';
        errorBox.classList.remove('hidden');
      }
      return;
    }

    var draft = cfg.draft || {};
    var state = {
      familyId: Number(draft.fareFamilyId) || 0,
      seats: (draft.seats || []).map(function (list) { return (list || []).map(function (s) { return { seat: s.seat, type: s.type }; }); }),
      selected: (draft.seats || []).map(function (list) { return (list || []).map(function (s) { return s.seat; }); }),
      ancillaries: {},
      promo: draft.promo || null,
      promoCode: draft.promoCode || null,
      activeLeg: 0
    };
    var seatNeeded = Number(draft.seatsNeeded) || 0;
    var legs = draft.legs || [];
    for (var li = 0; li < legs.length; li++) {
      if (!state.seats[li]) { state.seats[li] = []; }
      if (!state.selected[li]) { state.selected[li] = []; }
    }
    var ancIn = draft.ancillaries || {};
    Object.keys(ancIn).forEach(function (k) { state.ancillaries[Number(k)] = Number(ancIn[k]) || 0; });

    var currency = cfg.currency || 'USD';
    var fmt = function (cents) { return QE.formatCents(cents, cfg, currency); };

    /* ------------------------------------------------------------ quote & totals */
    function computeQuote() {
      return QE.quote(cfg, {
        legs: legs.map(function (l) { return { baseCents: l.baseCents, isInternational: l.isInternational }; }),
        fareFamilyId: state.familyId,
        pax: draft.pax,
        seats: state.seats,
        ancillaries: state.ancillaries,
        promo: state.promo
      });
    }

    function setText(sel, text) {
      $$(sel).forEach(function (el) { el.textContent = text; });
    }

    function renderTotals() {
      var q = computeQuote();
      setText('[data-sum="fare"]', fmt(q.fare_total_cents));
      setText('[data-sum="taxes"]', fmt(q.taxes_total_cents));
      setText('[data-sum="seats"]', fmt(q.seats_total_cents));
      setText('[data-sum="ancillaries"]', fmt(q.ancillaries_total_cents));
      setText('[data-sum="discount"]', '−' + fmt(q.discount_total_cents));
      setText('[data-sum="total"]', fmt(q.grand_total_cents));
      $$('[data-sum-row="discount"]').forEach(function (row) { row.style.display = q.discount_total_cents > 0 ? '' : 'none'; });

      // Per leg seat chips / totals in the seat picker.
      legs.forEach(function (leg, i) {
        var picked = state.selected[i] || [];
        var box = $('[data-picked-seats="' + i + '"]');
        if (box) {
          if (!picked.length) {
            box.innerHTML = '<span class="small muted">No seat selected yet</span>';
          } else {
            box.innerHTML = '';
            picked.forEach(function (seatNo) {
              var chip = document.createElement('span');
              chip.className = 'chip';
              chip.textContent = seatNo;
              box.appendChild(chip);
            });
          }
        }
        setText('[data-seat-count="' + i + '"]', picked.length + '/' + seatNeeded);
        var pane = $('.leg-tabs [data-leg-tab="' + i + '"] .cnt');
        if (pane) { pane.textContent = '(' + picked.length + '/' + seatNeeded + ')'; }
      });
    }

    /* ------------------------------------------------------------ fare family */
    function renderFamily() {
      $$('.fare-card').forEach(function (card) {
        var input = $('input[name="fare_family_id"]', card);
        var on = input && Number(input.value) === state.familyId;
        card.classList.toggle('is-selected', !!on);
        if (input) { input.checked = !!on; }
        var pick = $('.fare-pick', card);
        if (pick) { pick.textContent = on ? 'Selected ✓' : 'Select'; }
      });
      // Update seat legend prices for the selected family (standard seat price depends on inclusion).
      var fam = QE.findFamily(cfg, state.familyId);
      $$('[data-seat-price]').forEach(function (el) {
        var type = el.getAttribute('data-seat-price');
        var cents = QE.seatPriceCents(type, fam, cfg.settings || {});
        el.textContent = cents > 0 ? '+' + fmt(cents) : 'Included';
      });
      $$('.seat').forEach(function (btn) {
        var type = btn.getAttribute('data-type') || 'standard';
        var cents = QE.seatPriceCents(type, fam, cfg.settings || {});
        var label = btn.getAttribute('data-seat-label') || btn.getAttribute('data-seat');
        btn.setAttribute('aria-label', label + ', ' + type.replace('_', ' ') + (cents > 0 ? ', ' + fmt(cents) : ', included'));
      });
    }

    $$('input[name="fare_family_id"]').forEach(function (input) {
      input.addEventListener('change', function () {
        if (!input.checked) { return; }
        state.familyId = Number(input.value);
        renderFamily();
        renderTotals();
      });
    });

    /* ------------------------------------------------------------ seat map */
    function syncHiddenSeatInputs() {
      $$('input[data-seat-input]', form).forEach(function (inp) { inp.remove(); });
      legs.forEach(function (leg, i) {
        (state.seats[i] || []).forEach(function (s) {
          var h = document.createElement('input');
          h.type = 'hidden';
          h.name = 'seats[' + i + '][]';
          h.value = s.seat;
          h.setAttribute('data-seat-input', '1');
          form.appendChild(h);
        });
      });
    }

    function maxForLeg() { return seatNeeded; }

    function updateSeatUi(legIndex) {
      var pane = $('.seatmap-pane[data-leg-pane="' + legIndex + '"]');
      if (!pane) { return; }
      $$('.seat', pane).forEach(function (btn) {
        var seatNo = btn.getAttribute('data-seat');
        var on = (state.selected[legIndex] || []).indexOf(seatNo) !== -1;
        btn.classList.toggle('is-selected', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }

    function showLeg(index) {
      state.activeLeg = index;
      $$('[data-leg-tab]').forEach(function (tab) {
        var on = Number(tab.getAttribute('data-leg-tab')) === index;
        tab.classList.toggle('is-active', on);
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      $$('.seatmap-pane').forEach(function (pane) {
        pane.classList.toggle('is-active', Number(pane.getAttribute('data-leg-pane')) === index);
      });
    }

    $$('[data-leg-tab]').forEach(function (tab) {
      tab.addEventListener('click', function () { showLeg(Number(tab.getAttribute('data-leg-tab'))); });
    });

    $$('.seat:not(:disabled)').forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.classList.contains('is-selected') ? 'true' : 'false');
      btn.addEventListener('click', function () {
        if (btn.disabled) { return; }
        var legIndex = Number(btn.getAttribute('data-leg'));
        var seatNo = btn.getAttribute('data-seat');
        var type = btn.getAttribute('data-type') || 'standard';
        var list = state.selected[legIndex] || (state.selected[legIndex] = []);
        var idx = list.indexOf(seatNo);
        if (idx !== -1) {
          list.splice(idx, 1);
          state.seats[legIndex] = state.seats[legIndex].filter(function (s) { return s.seat !== seatNo; });
        } else {
          var max = maxForLeg();
          if (list.length >= max) {
            // Replace the oldest pick for this leg so the customer never has to hunt for it.
            var removed = list.shift();
            state.seats[legIndex] = state.seats[legIndex].filter(function (s) { return s.seat !== removed; });
            var oldBtn = $('.seat[data-leg="' + legIndex + '"][data-seat="' + removed + '"]');
            if (oldBtn) { oldBtn.classList.remove('is-selected'); oldBtn.setAttribute('aria-pressed', 'false'); }
            if (window.Orbital) { window.Orbital.toast('Seat ' + removed + ' replaced with ' + seatNo + '.'); }
          }
          list.push(seatNo);
          state.seats[legIndex].push({ seat: seatNo, type: type });
        }
        btn.classList.toggle('is-selected', idx === -1);
        btn.setAttribute('aria-pressed', idx === -1 ? 'true' : 'false');
        updateSeatUi(legIndex);
        syncHiddenSeatInputs();
        renderTotals();
        updateContinue();
      });
    });

    function clearLeg(legIndex) {
      state.selected[legIndex] = [];
      state.seats[legIndex] = [];
      updateSeatUi(legIndex);
      syncHiddenSeatInputs();
      renderTotals();
      updateContinue();
    }

    $$('[data-clear-leg]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        clearLeg(Number(btn.getAttribute('data-clear-leg')));
        showLeg(Number(btn.getAttribute('data-clear-leg')));
      });
    });

    /* ------------------------------------------------------------ ancillaries */
    function renderAnc() {
      $$('[data-anc-id]').forEach(function (card) {
        var id = Number(card.getAttribute('data-anc-id'));
        var qty = state.ancillaries[id] || 0;
        var out = $('output', card);
        if (out) { out.textContent = String(qty); }
        card.classList.toggle('is-active', qty > 0);
        var minus = $('[data-anc-dec]', card);
        var plus = $('[data-anc-inc]', card);
        if (minus) { minus.disabled = qty <= 0; }
        if (plus) { plus.disabled = qty >= Number(card.getAttribute('data-anc-max') || 0); }
        var inp = $('input[name="ancillaries[' + id + ']"]', form);
        if (!inp) {
          inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'ancillaries[' + id + ']';
          form.appendChild(inp);
        }
        inp.value = String(qty);
      });
    }

    $$('[data-anc-id]').forEach(function (card) {
      var id = Number(card.getAttribute('data-anc-id'));
      var max = Number(card.getAttribute('data-anc-max') || 1);
      var change = function (delta) {
        var next = (state.ancillaries[id] || 0) + delta;
        if (next < 0) { next = 0; }
        if (next > max) { next = max; }
        if (next > 0) { state.ancillaries[id] = next; } else { delete state.ancillaries[id]; }
        renderAnc();
        renderTotals();
      };
      var inc = $('[data-anc-inc]', card);
      var dec = $('[data-anc-dec]', card);
      if (inc) { inc.addEventListener('click', function () { change(1); }); }
      if (dec) { dec.addEventListener('click', function () { change(-1); }); }
    });

    /* ------------------------------------------------------------ promo code */
    var promoMsg = $('[data-promo-msg]');
    var promoInput = $('input[name="promo_code"]');
    var promoApply = $('[data-promo-apply]');
    var promoApplied = $('[data-promo-applied]');
    var promoCodeText = $('[data-promo-code-text]');
    var promoRemove = $('[data-promo-remove]');
    var csrfMeta = $('meta[name="csrf-token"]');
    var promoUrl = (cfg.routes || {}).promo || '';

    function setPromoMsg(text, kind) {
      if (!promoMsg) { return; }
      promoMsg.textContent = text || '';
      promoMsg.classList.remove('is-ok', 'is-error');
      if (kind) { promoMsg.classList.add(kind); }
    }

    function renderPromo() {
      if (!promoApplied) { return; }
      if (state.promo) {
        promoApplied.classList.remove('hidden');
        if (promoCodeText) {
          promoCodeText.textContent = state.promo.code + (cfg.promoDescription ? ' — ' + cfg.promoDescription : '');
        }
        if (promoInput) { promoInput.value = state.promo.code; }
      } else {
        promoApplied.classList.add('hidden');
        if (promoInput) { promoInput.value = ''; }
      }
    }

    if (promoApply) {
      promoApply.addEventListener('click', function () {
        var code = (promoInput && promoInput.value || '').trim().toUpperCase();
        if (code === '') { setPromoMsg('Enter a promotion code first.', 'is-error'); return; }
        if (!promoUrl || !window.fetch) { promoMsg && setPromoMsg('Promotion codes need a modern browser.', 'is-error'); return; }
        promoApply.disabled = true;
        fetch(promoUrl, {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-CSRF-TOKEN': csrfMeta ? csrfMeta.getAttribute('content') : ''
          },
          credentials: 'same-origin',
          body: 'code=' + encodeURIComponent(code) + '&_token=' + encodeURIComponent(csrfMeta ? csrfMeta.getAttribute('content') : '')
        }).then(function (res) { return res.json(); }).then(function (data) {
          promoApply.disabled = false;
          if (data && data.ok) {
            state.promo = data.promo;
            state.promoCode = data.code;
            cfg.promoDescription = data.description || '';
            setPromoMsg(data.message || 'Promotion code applied.', 'is-ok');
            renderPromo();
            renderTotals();
          } else {
            setPromoMsg((data && data.message) || 'That promotion code could not be applied.', 'is-error');
          }
        }).catch(function () {
          promoApply.disabled = false;
          setPromoMsg('We could not check that code right now. Please try again.', 'is-error');
        });
      });
    }

    if (promoRemove) {
      promoRemove.addEventListener('click', function () {
        state.promo = null;
        state.promoCode = null;
        setPromoMsg('Promotion code removed.', null);
        renderPromo();
        renderTotals();
      });
    }

    /* ------------------------------------------------------------ continue button */
    var continueBtn = $('[data-continue]');
    var progressText = $('[data-seat-progress]');

    function seatsComplete() {
      if (seatNeeded <= 0) { return true; }
      for (var i = 0; i < legs.length; i++) {
        if ((state.selected[i] || []).length < seatNeeded) { return false; }
      }
      return true;
    }

    function updateContinue() {
      var ok = seatsComplete();
      var missing = [];
      for (var i = 0; i < legs.length; i++) {
        var have = (state.selected[i] || []).length;
        if (have < seatNeeded) {
          missing.push('Flight ' + (i + 1) + ': ' + (seatNeeded - have) + ' more seat' + (seatNeeded - have === 1 ? '' : 's'));
        }
      }
      if (continueBtn) {
        continueBtn.disabled = !ok;
        continueBtn.setAttribute('aria-disabled', ok ? 'false' : 'true');
      }
      if (progressText) {
        progressText.textContent = ok
          ? 'All ' + (seatNeeded * legs.length) + ' seat' + (seatNeeded * legs.length === 1 ? '' : 's') + ' selected — you are ready to continue.'
          : 'Choose ' + seatNeeded + ' seat' + (seatNeeded === 1 ? '' : 's') + ' on each flight. ' + missing.join(' · ');
      }
    }

    /* ------------------------------------------------------------ hold countdown */
    var timerEl = $('[data-hold-timer]');
    var modal = $('#hold-modal');
    var expired = false;
    var offset = (Number(cfg.serverNow) || Math.floor(Date.now() / 1000)) * 1000 - Date.now();
    var expiresAt = (Number(cfg.holdExpiresAt) || 0) * 1000;

    function tick() {
      if (!timerEl) { return; }
      var remaining = Math.max(0, Math.round((expiresAt - (Date.now() + offset)) / 1000));
      var mm = Math.floor(remaining / 60);
      var ss = remaining % 60;
      timerEl.textContent = mm + ':' + (ss < 10 ? '0' : '') + ss;
      timerEl.classList.toggle('is-urgent', remaining <= 120);
      if (remaining <= 0 && !expired) {
        expired = true;
        if (modal) { modal.classList.add('is-open'); }
        if (continueBtn) { continueBtn.disabled = true; }
        var holdForm = $('#hold-form');
        if (holdForm) {
          $$('button[type="submit"]', holdForm).forEach(function (b) { b.disabled = true; });
        }
      }
    }
    if (timerEl) {
      tick();
      setInterval(tick, 1000);
    }

    /* ------------------------------------------------------------ boot */
    syncHiddenSeatInputs();
    renderAnc();
    renderFamily();
    renderPromo();
    if (draft.promo) {
      setPromoMsg('Promotion code applied.', 'is-ok');
    }
    if (legs.length) { showLeg(0); }
    renderTotals();
    updateContinue();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
