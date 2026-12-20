/*
 * Orbital Airlines — browser pricing engine.
 *
 * 1:1 mirror of app/Services/PricingService.php + app/Services/TaxEngine.php.
 * Every amount is an integer number of USD cents. The server is always
 * authoritative (the quote is recomputed inside the payment transaction);
 * this engine exists so the browser can recalculate tickets, seats and extras
 * instantly while the customer is choosing (NFR-1.1, FR-2.1, FR-2.4).
 *
 * UMD wrapper: usable from the browser (window.QuoteEngine) and Node tests.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.QuoteEngine = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var SEAT_TYPES = ['standard', 'extra_legroom', 'exit_row', 'restricted'];

  function round(n) {
    return Math.round(n);
  }

  function toInt(v) {
    var n = Number(v);
    return isFinite(n) ? Math.trunc(n) : 0;
  }

  function findFamily(cfg, id) {
    var families = cfg.fareFamilies || [];
    for (var i = 0; i < families.length; i++) {
      if (Number(families[i].id) === Number(id)) {
        return families[i];
      }
    }
    if (families.length) {
      return families[0];
    }
    return { id: 0, code: 'STD', name: 'Standard', multiplier: 1, seatSelectionIncluded: false };
  }

  /** Matches PricingService::seatPriceCents(). */
  function seatPriceCents(seatType, family, settings) {
    switch (seatType) {
      case 'extra_legroom':
        return round(settings.extraLegroomPrice);
      case 'exit_row':
        return round(settings.exitRowPrice);
      case 'restricted':
        return round(settings.restrictedSeatPrice);
      default:
        return family.seatSelectionIncluded ? 0 : round(settings.standardSeatPrice);
    }
  }

  function applicableTaxes(cfg, international) {
    var scope = international ? 'international' : 'domestic';
    return (cfg.taxes || []).filter(function (t) {
      return t.appliesTo === 'all' || t.appliesTo === scope;
    });
  }

  /** Matches TaxEngine::parameters(). */
  function taxParams(cfg, international) {
    var percentRate = 0;
    var fixedCents = 0;
    applicableTaxes(cfg, international).forEach(function (t) {
      if (t.type === 'percent') {
        percentRate += Number(t.rate) || 0;
      } else {
        fixedCents += round(Number(t.amountCents) || 0);
      }
    });
    return {
      percentRate: percentRate,
      fixedCents: fixedCents,
      fuelCents: round(Number(cfg.settings.fuelSurchargePerSegment) || 0)
    };
  }

  /** Matches TaxEngine::segmentTax(). */
  function segmentTax(cfg, segFareCents, international, paxCount, adults, children) {
    var p = taxParams(cfg, international);
    var percentCents = round(segFareCents * p.percentRate / 100);
    var fixedCents = p.fixedCents * paxCount;
    var fuelCents = p.fuelCents * (adults + children);
    return {
      percent_cents: percentCents,
      fixed_cents: fixedCents,
      fuel_cents: fuelCents,
      total_cents: percentCents + fixedCents + fuelCents
    };
  }

  /** Matches PricingService::promoDiscountCents(). */
  function promoDiscountCents(promo, fareCents) {
    if (!promo) {
      return 0;
    }
    var type = promo.type || promo.discount_type || 'percent';
    var value = Number(promo.value !== undefined ? promo.value : promo.discount_value) || 0;
    var max = promo.max_discount !== undefined ? promo.max_discount : promo.maxDiscount;
    var discount;
    if (type === 'percent') {
      discount = round(fareCents * value / 100);
      if (max !== null && max !== undefined && max !== '') {
        discount = Math.min(discount, round(Number(max) * 100));
      }
    } else {
      discount = round(value * 100);
    }
    return Math.max(0, Math.min(discount, fareCents));
  }

  /**
   * Compute a full quote.
   *
   * @param {object} cfg   configForJs() payload (settings, taxes, fareFamilies, ancillaries)
   * @param {object} input {legs:[{baseCents,isInternational}], fareFamilyId, pax:{adults,children,infants},
   *                        seats:[[{type,seat}|string]], ancillaries:{id:qty}, promo:{type,value,max_discount}|null}
   */
  function quote(cfg, input) {
    var s = cfg.settings || {};
    input = input || {};
    var pax = input.pax || {};
    var adults = Math.max(0, toInt(pax.adults));
    var children = Math.max(0, toInt(pax.children));
    var infants = Math.max(0, toInt(pax.infants));
    var paxCount = adults + children + infants;
    var family = findFamily(cfg, input.fareFamilyId);
    var multiplier = Number(family.multiplier) || 1;
    var legs = input.legs || [];
    var seatsByLeg = input.seats || [];
    var ancInput = input.ancillaries || {};

    var ancCatalog = {};
    (cfg.ancillaries || []).forEach(function (a) {
      ancCatalog[Number(a.id)] = a;
    });

    var fareTotal = 0;
    var taxTotal = 0;
    var seatTotal = 0;
    var ancTotal = 0;
    var perSegment = [];
    var seatLines = [];

    legs.forEach(function (leg, i) {
      var baseCents = round(Number(leg.baseCents) || 0);
      var fareAdult = round(baseCents * multiplier);
      var fareChild = round(fareAdult * (Number(s.childFareFactor) || 0));
      var fareInfant = round(fareAdult * (Number(s.infantFareFactor) || 0));
      var segFare = fareAdult * adults + fareChild * children + fareInfant * infants;
      var tax = segmentTax(cfg, segFare, !!leg.isInternational, paxCount, adults, children);

      fareTotal += segFare;
      taxTotal += tax.total_cents;
      perSegment.push({
        leg_index: i,
        base_fare_cents: baseCents,
        fare_adult_cents: fareAdult,
        fare_child_cents: fareChild,
        fare_infant_cents: fareInfant,
        fare_subtotal_cents: segFare,
        taxes_cents: tax.total_cents,
        tax_percent_cents: tax.percent_cents,
        tax_fixed_cents: tax.fixed_cents,
        tax_fuel_cents: tax.fuel_cents
      });

      var list = Array.isArray(seatsByLeg[i]) ? seatsByLeg[i] : [];
      list.forEach(function (seat) {
        var type = (seat && typeof seat === 'object') ? seat.type : seat;
        var seatNo = (seat && typeof seat === 'object') ? (seat.seat || '') : '';
        if (SEAT_TYPES.indexOf(type) === -1) {
          type = 'standard';
        }
        var price = seatPriceCents(type, family, s);
        seatTotal += price;
        seatLines.push({ leg_index: i, seat: seatNo, type: type, price_cents: price });
      });
    });

    var ancLines = [];
    Object.keys(ancInput).forEach(function (key) {
      var id = Number(key);
      var qtyRaw = toInt(ancInput[key]);
      var item = ancCatalog[id];
      if (!item || qtyRaw <= 0) {
        return;
      }
      var qty = Math.min(qtyRaw, toInt(item.maxQty));
      if (qty <= 0) {
        return;
      }
      var unitCents = round(Number(item.priceCents) || 0);
      var total = unitCents * qty;
      ancTotal += total;
      ancLines.push({
        ancillary_id: id,
        code: item.code,
        name: item.name,
        quantity: qty,
        unit_cents: unitCents,
        total_cents: total
      });
    });

    var discount = promoDiscountCents(input.promo, fareTotal);
    var promoOut = null;
    if (input.promo) {
      var pv = input.promo.value !== undefined ? input.promo.value : input.promo.discount_value;
      var pmax = input.promo.max_discount !== undefined ? input.promo.max_discount : input.promo.maxDiscount;
      promoOut = {
        id: Number(input.promo.id) || 0,
        code: input.promo.code || '',
        type: input.promo.type || input.promo.discount_type || 'percent',
        value: Number(pv) || 0,
        max_discount: (pmax === null || pmax === undefined || pmax === '') ? null : Number(pmax),
        min_spend: Number(input.promo.min_spend !== undefined ? input.promo.min_spend : (input.promo.minSpend || 0)) || 0
      };
    }

    return {
      currency: 'USD',
      pax: { adults: adults, children: children, infants: infants },
      pax_count: paxCount,
      seat_count: adults + children,
      fare_total_cents: fareTotal,
      taxes_total_cents: taxTotal,
      seats_total_cents: seatTotal,
      ancillaries_total_cents: ancTotal,
      fees_total_cents: 0,
      discount_total_cents: discount,
      grand_total_cents: fareTotal + taxTotal + seatTotal + ancTotal - discount,
      per_segment: perSegment,
      seat_lines: seatLines,
      ancillary_lines: ancLines,
      promo: promoOut
    };
  }

  /** Format integer USD cents in a display currency using the config rates. */
  function formatCents(cents, cfg, currency) {
    var cur = currency || cfg.currency || 'USD';
    var rate = Number((cfg.rates || {})[cur]);
    if (!isFinite(rate) || rate <= 0) {
      rate = 1;
    }
    var symbols = cfg.symbols || {};
    var symbol = symbols[cur] !== undefined ? symbols[cur] : (cur + ' ');
    var amount = (Number(cents) || 0) / 100 * rate;
    var decimals = cur === 'JPY' ? 0 : 2;
    var formatted = amount.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    return symbol + formatted;
  }

  return {
    SEAT_TYPES: SEAT_TYPES,
    quote: quote,
    taxParams: taxParams,
    segmentTax: segmentTax,
    seatPriceCents: seatPriceCents,
    promoDiscountCents: promoDiscountCents,
    findFamily: findFamily,
    formatCents: formatCents
  };
});
