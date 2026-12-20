/*
 * Orbital Airlines — passenger details & payment interactions.
 *
 *  - payment method panels (card / wallet / loyalty points), card visual + formatting, test cards
 *  - live hold countdown on checkout pages with expire modal
 *  - small enhancements on the passenger form (uppercase document fields, DOB sanity)
 * No raw card data is stored: the server only keeps brand, last 4 digits and a transaction reference.
 */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  function readConfig() {
    var el = $('#checkout-config');
    if (!el) { return null; }
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  /* ------------------------------------------------------------ hold timer (shared) */
  function initTimer() {
    var timerEl = $('[data-hold-timer]');
    var modal = $('#hold-modal');
    if (!timerEl) { return; }
    var cfg = readConfig() || {};
    var offset = (Number(cfg.serverNow) || Math.floor(Date.now() / 1000)) * 1000 - Date.now();
    var expiresAt = (Number(cfg.holdExpiresAt) || 0) * 1000;
    if (!expiresAt) { return; }
    var expired = false;
    function tick() {
      var remaining = Math.max(0, Math.round((expiresAt - (Date.now() + offset)) / 1000));
      var mm = Math.floor(remaining / 60);
      var ss = remaining % 60;
      timerEl.textContent = mm + ':' + (ss < 10 ? '0' : '') + ss;
      timerEl.classList.toggle('is-urgent', remaining <= 120);
      if (remaining <= 0 && !expired) {
        expired = true;
        if (modal) { modal.classList.add('is-open'); }
        $$('form[data-checkout-form] button[type="submit"]').forEach(function (b) { b.disabled = true; });
      }
    }
    tick();
    setInterval(tick, 1000);
  }

  /* ------------------------------------------------------------ passenger enhancements */
  function initPassengers() {
    $$('input[data-upper]').forEach(function (input) {
      input.addEventListener('input', function () {
        var pos = input.selectionStart;
        input.value = input.value.toUpperCase();
        try { input.setSelectionRange(pos, pos); } catch (e) { /* ignore */ }
      });
    });
    $$('input[data-date-max]').forEach(function (input) {
      var rule = input.getAttribute('data-date-max');
      var parts = rule.split('|');
      var travel = parts[0];
      if (travel) {
        if (parts[1] === 'infant') { input.max = travel; }
        else if (parts[1] === 'child') {
          var d = new Date(travel + 'T00:00:00Z');
          d.setUTCFullYear(d.getUTCFullYear() - 12);
          input.max = d.toISOString().slice(0, 10);
        } else {
          var a = new Date(travel + 'T00:00:00Z');
          a.setUTCFullYear(a.getUTCFullYear() - 12);
          input.max = a.toISOString().slice(0, 10);
        }
      }
    });
  }

  /* ------------------------------------------------------------ payment */
  function detectBrand(num) {
    var n = num.replace(/\D/g, '');
    if (/^4/.test(n)) { return 'Visa'; }
    if (/^5[1-5]/.test(n) || /^2[2-7]/.test(n)) { return 'Mastercard'; }
    if (/^3[47]/.test(n)) { return 'Amex'; }
    if (/^6/.test(n)) { return 'Discover'; }
    return 'Card';
  }

  function initPayment() {
    var form = $('#payment-form');
    if (!form) { return; }
    var methods = $$('input[name="method"]', form);
    var panels = $$('[data-pay-panel]', form);
    var stripeMode = form.getAttribute('data-stripe-mode') === '1';
    var stripe = null;
    var elements = null;
    var stripeClientSecret = form.getAttribute('data-stripe-client-secret') || '';
    if (stripeMode && window.Stripe) {
      stripe = window.Stripe(form.getAttribute('data-stripe-key'));
      if (stripeClientSecret) {
        elements = stripe.elements({ clientSecret: stripeClientSecret });
        elements.create('payment').mount('#stripe-payment-element');
      }
    }

    function selectedMethod() {
      var checked = methods.filter(function (r) { return r.checked; })[0];
      return checked ? checked.value : 'card';
    }

    function syncPanels() {
      var method = selectedMethod();
      $$('.pay-method', form).forEach(function (lbl) {
        var r = $('input[name="method"]', lbl);
        lbl.classList.toggle('is-selected', !!r && r.checked);
      });
      panels.forEach(function (panel) {
        var on = panel.getAttribute('data-pay-panel') === method;
        panel.classList.toggle('hidden', !on);
        $$('input, select, textarea', panel).forEach(function (el) {
          if (el.name === '_token' || el.name === 'method') { return; }
          el.disabled = !on;
        });
      });
      var errorBox = $('[data-payment-error]');
      if (errorBox) { errorBox.classList.add('hidden'); }
    }

    methods.forEach(function (r) { r.addEventListener('change', syncPanels); });

    function selectedSavedMethod() {
      var selected = $('input[name="saved_payment_method"]:checked', form);
      return selected ? selected.value : '';
    }

    function syncSavedMethodPanel() {
      var entry = $('#stripe-payment-element');
      var isSaved = !!selectedSavedMethod();
      var saveCard = $('#save-payment-method', form);
      if (entry) { entry.classList.toggle('hidden', isSaved); }
      if (saveCard) {
        if (isSaved) { saveCard.checked = false; }
        saveCard.disabled = isSaved;
      }
    }

    $$('input[name="saved_payment_method"]', form).forEach(function (radio) {
      radio.addEventListener('change', syncSavedMethodPanel);
    });

    // Wallet choices
    $$('input[name="wallet"]', form).forEach(function (r) {
      r.addEventListener('change', function () {
        var label = r.closest('.pay-method');
        $$('.pay-method', label ? label.parentNode : form).forEach(function (other) {
          var oi = $('input[name="wallet"]', other);
          if (oi) { other.classList.toggle('is-selected', oi.checked); }
        });
      });
    });

    // Card number formatting + visual
    var num = $('[data-card-number]', form);
    var nameInp = $('[data-card-name]', form);
    var exp = $('[data-card-expiry]', form);
    var cvv = $('[data-card-cvv]', form);
    var visualNum = $('[data-cv-num]');
    var visualName = $('[data-cv-name]');
    var visualExp = $('[data-cv-exp]');
    var visualBrand = $('[data-cv-brand]');

    function digitsOnly(v) { return (v || '').replace(/\D/g, ''); }

    function passesLuhn(value) {
      var sum = 0;
      var doubleDigit = false;
      for (var i = value.length - 1; i >= 0; i--) {
        var digit = Number(value.charAt(i));
        if (doubleDigit) {
          digit *= 2;
          if (digit > 9) { digit -= 9; }
        }
        sum += digit;
        doubleDigit = !doubleDigit;
      }
      return value.length > 0 && sum % 10 === 0;
    }

    function formatCardNumber(value) {
      var d = digitsOnly(value);
      if (/^3[47]/.test(d)) {
        d = d.substring(0, 15);
        var parts = [d.substring(0, 4), d.substring(4, 10), d.substring(10, 15)].filter(Boolean);
        return parts.join(' ');
      }
      d = d.substring(0, 16);
      return d.replace(/(.{4})/g, '$1 ').trim();
    }

    function formatExpiry(value) {
      var d = digitsOnly(value).substring(0, 4);
      if (d.length >= 3) { return d.substring(0, 2) + '/' + d.substring(2); }
      return d;
    }

    function refreshVisual() {
      if (num && visualNum) {
        var raw = digitsOnly(num.value);
        visualNum.textContent = (/^3[47]/.test(raw) ? raw.padEnd(15, '•') : raw.padEnd(16, '•')).replace(/(.{4})/g, '$1 ').trim();
        if (visualBrand) { visualBrand.textContent = raw ? detectBrand(raw) : 'Orbital Pay'; }
      }
      if (visualName) { visualName.textContent = (nameInp && nameInp.value.trim()) || 'CARDHOLDER NAME'; }
      if (visualExp) { visualExp.textContent = (exp && exp.value.trim()) || 'MM/YY'; }
    }

    if (num) {
      num.addEventListener('input', function () {
        num.value = formatCardNumber(num.value);
        refreshVisual();
      });
    }
    if (exp) {
      exp.addEventListener('input', function () {
        exp.value = formatExpiry(exp.value);
        refreshVisual();
      });
    }
    if (nameInp) { nameInp.addEventListener('input', refreshVisual); }
    if (cvv) {
      cvv.addEventListener('input', function () {
        cvv.value = digitsOnly(cvv.value).substring(0, 4);
      });
    }

    // Test cards
    $$('[data-test-card]', form).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var card = btn.getAttribute('data-test-card');
        var cardName = btn.getAttribute('data-test-name') || 'ORBITAL TEST TRAVELLER';
        if (num) { num.value = formatCardNumber(card); }
        if (nameInp) { nameInp.value = cardName; }
        if (exp) { exp.value = btn.getAttribute('data-test-exp') || '12/29'; }
        if (cvv) { cvv.value = btn.getAttribute('data-test-cvv') || '123'; }
        var cardRadio = methods.filter(function (r) { return r.value === 'card'; })[0];
        if (cardRadio && !cardRadio.checked) { cardRadio.checked = true; syncPanels(); }
        refreshVisual();
        if (window.Orbital) { window.Orbital.toast('Test card filled in.'); }
      });
    });

    // Validate payment details before asking the customer to confirm the charge.
    var terms = $('[data-terms-check]', form);
    var paymentConfirmed = false;
    var paymentConfirmationPending = false;
    form.addEventListener('submit', function (ev) {
      var method = selectedMethod();
      if (terms && !terms.checked) {
        ev.preventDefault();
        ev.stopPropagation();
        showPayError('Please accept the fare rules and conditions of carriage.').then(function () {
          terms.focus();
        });
        return;
      }
      if (method === 'card' && stripeMode) {
        ev.preventDefault();
        ev.stopPropagation();
        if (!stripe || (!stripeClientSecret && !new URLSearchParams(window.location.search).get('payment_intent_client_secret'))) {
          showPayError('Stripe could not start this payment. Refresh the page or choose another payment method.');
          return;
        }
        if (paymentConfirmationPending) { return; }
        paymentConfirmationPending = true;
        var amount = form.getAttribute('data-payment-amount') || 'the displayed total';
        var confirmation = window.Swal && window.Swal.fire
          ? window.Swal.fire({
            icon: 'question',
            title: 'Confirm payment',
            text: 'Your payment of ' + amount + ' will now be processed by Stripe. Continue?',
            showCancelButton: true,
            confirmButtonText: 'Pay now',
            cancelButtonText: 'Review details',
            reverseButtons: true,
            focusCancel: true
          }).then(function (result) { return result.isConfirmed; })
          : Promise.resolve(window.confirm('Your payment of ' + amount + ' will now be processed by Stripe. Continue?'));

        Promise.resolve(confirmation).then(function (confirmed) {
          if (confirmed) { return processStripePayment(); }
        }).catch(function () {
          showPayError('We could not open the payment confirmation. Please try again.');
        }).finally(function () {
          paymentConfirmationPending = false;
        });
        return;
      }
      if (method === 'card') {
        var raw = num ? digitsOnly(num.value) : '';
        var cardholder = nameInp ? nameInp.value.trim() : '';
        var expiry = exp ? exp.value.trim() : '';
        var securityCode = cvv ? digitsOnly(cvv.value) : '';
        var brand = detectBrand(raw);
        var expiryMatch = /^(0[1-9]|1[0-2])\/(\d{2}|\d{4})$/.exec(expiry);
        var expiryValid = false;
        if (expiryMatch) {
          var month = Number(expiryMatch[1]);
          var year = Number(expiryMatch[2]);
          if (year < 100) { year += 2000; }
          var now = new Date();
          expiryValid = year > now.getFullYear() || (year === now.getFullYear() && month >= now.getMonth() + 1);
        }
        var cvvLength = brand === 'Amex' ? 4 : 3;
        var error = '';
        var focusTarget = null;
        if (!/^[A-Za-z][A-Za-z' .\-]{1,59}$/.test(cardholder)) {
          error = 'Enter the cardholder name as printed on the card.';
          focusTarget = nameInp;
        } else if (raw.length < 13 || raw.length > 19 || !passesLuhn(raw)) {
          error = 'Enter a valid card number (13-19 digits).';
          focusTarget = num;
        } else if (!expiryValid) {
          error = 'Enter a valid, unexpired expiry date as MM/YY.';
          focusTarget = exp;
        } else if (securityCode.length !== cvvLength) {
          error = 'Enter the ' + cvvLength + '-digit security code.';
          focusTarget = cvv;
        }
        if (error) {
          ev.preventDefault();
          ev.stopPropagation();
          showPayError(error).then(function () {
            if (focusTarget) { focusTarget.focus(); }
          });
          return;
        }
      }

      var errorBox = $('[data-payment-error]');
      if (errorBox) { errorBox.classList.add('hidden'); }
      if (!paymentConfirmed) {
        ev.preventDefault();
        if (paymentConfirmationPending) { return; }
        paymentConfirmationPending = true;
        var amount = form.getAttribute('data-payment-amount') || 'the displayed total';
        var message = 'Your payment of ' + amount + ' will now be processed. Continue?';
        var submitter = ev.submitter;
        var confirmation = window.Swal && window.Swal.fire
          ? window.Swal.fire({
            icon: 'question',
            title: 'Confirm payment',
            text: message,
            showCancelButton: true,
            confirmButtonText: 'Pay now',
            cancelButtonText: 'Review details',
            reverseButtons: true,
            focusCancel: true
          }).then(function (result) { return result.isConfirmed; })
          : Promise.resolve(window.confirm(message));

        Promise.resolve(confirmation).then(function (confirmed) {
          if (!confirmed) { return; }
          paymentConfirmed = true;
          if (typeof form.requestSubmit === 'function') {
            if (submitter) { form.requestSubmit(submitter); }
            else { form.requestSubmit(); }
          } else {
            form.submit();
          }
        }).catch(function () {
          showPayError('We could not open the payment confirmation. Please try again.');
        }).finally(function () {
          paymentConfirmationPending = false;
        });
        return;
      }
      paymentConfirmed = false;
      var btn = $('button[type="submit"]', form);
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Processing payment…';
      }
    });

    function processStripePayment() {
      var button = $('button[type="submit"]', form);
      var errorBox = $('[data-payment-error]');
      var csrf = $('input[name="_token"]', form);
      var intentId = form.getAttribute('data-stripe-intent-id') || '';
      var saveCard = $('#save-payment-method', form);
      if (!intentId || !csrf || !stripe) {
        return showPayError('Stripe is not ready. Refresh the page and try again.');
      }
      if (button) {
        button.disabled = true;
        button.textContent = 'Preparing secure payment…';
      }
      if (errorBox) { errorBox.classList.add('hidden'); }

      var body = new URLSearchParams();
      body.set('_token', csrf.value);
      body.set('payment_intent_id', intentId);
      body.set('save_payment_method', saveCard && saveCard.checked ? '1' : '0');
      body.set('saved_payment_method', selectedSavedMethod());

      return fetch(form.getAttribute('data-stripe-prepare-url'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (response) {
        return response.json().then(function (payload) {
          if (!response.ok || !payload.ok) {
            throw new Error(payload.message || 'Stripe could not prepare this payment.');
          }
          return payload;
        });
      }).then(function (payload) {
        stripeClientSecret = payload.client_secret;
        var returnUrl = new URL(window.location.href);
        returnUrl.searchParams.set('save_card', saveCard && saveCard.checked ? '1' : '0');
        returnUrl.searchParams.set('terms', '1');
        var savedMethod = selectedSavedMethod();
        if (savedMethod) {
          return stripe.confirmCardPayment(stripeClientSecret, { payment_method: savedMethod });
        }
        if (!elements) {
          throw new Error('Stripe card entry is not ready. Refresh the page and try again.');
        }
        return stripe.confirmPayment({
          elements: elements,
          confirmParams: { return_url: returnUrl.toString() },
          redirect: 'if_required'
        });
      }).then(function (result) {
        if (result && result.error) {
          throw new Error(result.error.message || 'Stripe could not confirm this payment.');
        }
        var paymentIntent = result && result.paymentIntent;
        if (!paymentIntent || paymentIntent.status !== 'succeeded') {
          throw new Error('Stripe has not confirmed the payment. Please try again.');
        }
        var intentInput = $('input[name="stripe_payment_intent_id"]', form);
        if (!intentInput) {
          throw new Error('The payment confirmation could not be attached to this booking.');
        }
        intentInput.value = paymentIntent.id;
        if (button) { button.textContent = 'Completing booking…'; }
        form.submit();
      }).catch(function (error) {
        if (button) {
          button.disabled = false;
          button.textContent = 'Pay ' + (form.getAttribute('data-payment-amount') || 'now') + ' & get e-ticket';
        }
        showPayError(error.message || 'Stripe could not complete this payment. Please try again.');
      });
    }

    function resumeStripeReturn() {
      if (!stripeMode || !stripe) { return; }
      var params = new URLSearchParams(window.location.search);
      var returnedSecret = params.get('payment_intent_client_secret');
      if (!returnedSecret) { return; }
      var saveCard = $('#save-payment-method', form);
      if (saveCard) { saveCard.checked = params.get('save_card') === '1'; }
      if (terms && params.get('terms') === '1') { terms.checked = true; }
      stripe.retrievePaymentIntent(returnedSecret).then(function (result) {
        var paymentIntent = result && result.paymentIntent;
        if (result && result.error) {
          showPayError(result.error.message || 'Stripe could not verify the payment.');
        } else if (paymentIntent && paymentIntent.status === 'succeeded' && terms && terms.checked) {
          var intentInput = $('input[name="stripe_payment_intent_id"]', form);
          if (intentInput) {
            intentInput.value = paymentIntent.id;
            form.submit();
          }
        } else {
          showPayError('Stripe has not confirmed this payment. Please try again.');
        }
      }).catch(function () {
        showPayError('Stripe could not verify the payment. Please try again.');
      });
    }

    function showPayError(message) {
      var box = $('[data-payment-error]');
      if (box) {
        box.textContent = message;
        box.classList.remove('hidden');
      }
      if (window.Swal && window.Swal.fire) {
        return window.Swal.fire({
          icon: 'warning',
          title: 'Payment details need attention',
          text: message,
          confirmButtonText: 'Review payment'
        });
      }
      if (window.Orbital) { window.Orbital.toast(message, true); }
      return Promise.resolve();
    }

    syncPanels();
    syncSavedMethodPanel();
    refreshVisual();
    resumeStripeReturn();
  }

  function onReady(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  }

  onReady(function () {
    initTimer();
    initPassengers();
    initPayment();
  });
})();
