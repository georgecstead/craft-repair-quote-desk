'use strict';
/*
 * Repair Quote Desk — dependency-free frontend logic + widget.
 * quote() mirrors src/services/RepairQuoteDesk.php exactly (parity-tested
 * in tests/run.js / tests/run.php). Enquiry only: no payment, no booking,
 * no visitor data stored, no external requests. Visitor text is rendered
 * with textContent only, never as HTML.
 */
(function (global) {
  var SERVICE_MODES = ['dropoff', 'mailin', 'callout'];
  var MAX_NAME_LENGTH = 80;
  var MAX_NOTES_LENGTH = 500;
  var MAX_REPAIR_LINES = 20;
  var MAX_EXTRA_LINES = 50;
  var MAX_EXTRA_QTY = 100;

  function isNum(v) {
    return typeof v !== 'boolean' && v !== null && v !== '' &&
      (typeof v === 'number' || typeof v === 'string') &&
      isFinite(Number(v)) && String(v).trim() !== '' && !isNaN(Number(v));
  }
  function cleanText(v) {
    if (typeof v === 'boolean' || v === null || v === undefined) return null;
    if (typeof v !== 'string' && typeof v !== 'number') return null;
    return String(v).trim();
  }
  function isMoney(v) { return isNum(v) && Math.abs(Number(v)) <= 100000; }
  function isPercent(v, max) { return isNum(v) && Number(v) >= 0 && Number(v) <= max; }
  function isIntIn(v, min, max) {
    return isNum(v) && Number(v) === Math.floor(Number(v)) && Number(v) >= min && Number(v) <= max;
  }
  function parseWhole(v) {
    if (!isNum(v)) return null;
    var f = Number(v);
    if (f !== Math.floor(f) || Math.abs(f) > 1000000) return null;
    return f;
  }
  function isEmail(email) {
    return email.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  }
  function money(amount) {
    // Half-up to 2dp, matching PHP round(..., PHP_ROUND_HALF_UP) for the
    // non-negative amounts this plugin produces.
    return Math.round((amount + 1e-9) * 100) / 100;
  }
  function formatMoney(symbol, amount) {
    var rounded = money(amount);
    var sign = rounded < 0 ? '-' : '';
    var parts = Math.abs(rounded).toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return sign + symbol + parts.join('.');
  }
  function percentLabel(percent) {
    var label = Number(percent).toFixed(2);
    return label.replace(/0+$/, '').replace(/\.$/, '');
  }
  function isValidDate(date) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
    if (!m) return false;
    var y = +m[1], mo = +m[2], d = +m[3];
    if (mo < 1 || mo > 12 || d < 1) return false;
    var dim = [31, (y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0)) ? 29 : 28,
      31, 30, 31, 30, 31, 31, 30, 31, 30, 31][mo - 1];
    return d <= dim;
  }
  function addDays(date, days) {
    var p = date.split('-');
    var dt = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]));
    dt.setUTCDate(dt.getUTCDate() + days);
    function pad(n) { return String(n).padStart(2, '0'); }
    return dt.getUTCFullYear() + '-' + pad(dt.getUTCMonth() + 1) + '-' + pad(dt.getUTCDate());
  }
  function todayLocal() {
    var now = new Date();
    function pad(n) { return String(n).padStart(2, '0'); }
    return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
  }
  function reference(parts, date) {
    var canonical = parts.map(function (part) {
      return typeof part === 'number' ? part.toFixed(2) : String(part);
    }).join('|');
    var bytes = new TextEncoder().encode(canonical);
    var hash = 2166136261;
    for (var i = 0; i < bytes.length; i++) {
      hash ^= bytes[i];
      hash = Math.imul(hash, 16777619);
    }
    var hex = (hash >>> 0).toString(16).padStart(8, '0');
    return 'RQ-' + date.replace(/-/g, '') + '-' + hex.slice(0, 4).toUpperCase();
  }
  function slugOk(id) { return typeof id === 'string' && /^[a-z0-9][a-z0-9\-]*$/.test(id); }
  function nameOk(v) {
    var name = cleanText(v);
    return name !== null && name !== '' && name.length <= MAX_NAME_LENGTH;
  }

  function validateConfig(config) {
    var errors = [];
    config = config || {};
    if (!nameOk(config.businessName)) {
      errors.push('Business name is required (max ' + MAX_NAME_LENGTH + ' characters).');
    }
    var symbol = cleanText(config.currencySymbol);
    if (symbol === null || symbol === '' || symbol.length > 5) {
      errors.push('Currency symbol is required (max 5 characters).');
    }
    var code = cleanText(config.currencyCode);
    if (code === null || !/^[A-Za-z]{3}$/.test(code)) {
      errors.push('Currency code must be a 3-letter ISO code.');
    }
    var whatsapp = cleanText(config.whatsappNumber === undefined ? '' : config.whatsappNumber);
    if (whatsapp === null || (whatsapp !== '' && !/^\+?[0-9\s\-()]{7,20}$/.test(whatsapp))) {
      errors.push('WhatsApp number must be 7-20 characters of digits, spaces, +, - or parentheses.');
    }
    var email = cleanText(config.contactEmail === undefined ? '' : config.contactEmail);
    if (email === null || (email !== '' && !isEmail(email))) {
      errors.push('Contact email must be a valid email address.');
    }
    if (!isIntIn(config.leadTimeDays, 0, 30)) {
      errors.push('Lead time must be a whole number of days between 0 and 30.');
    }
    [['diagnosticFee', 'Diagnostic fee'], ['diagnosticWaivedAbove', 'Diagnostic waiver threshold'],
     ['mailInFee', 'Mail-in fee'], ['calloutFee', 'Call-out fee'],
     ['freeCalloutAbove', 'Free call-out threshold']].forEach(function (pair) {
      if (!isMoney(config[pair[0]]) || Number(config[pair[0]]) < 0) {
        errors.push(pair[1] + ' must be a number between 0 and 100000.');
      }
    });
    [['multiRepairDiscountPercent', 50], ['expressSurchargePercent', 100],
     ['depositPercent', 100], ['taxPercent', 30]].forEach(function (pair) {
      if (!isPercent(config[pair[0]], pair[1])) {
        errors.push(pair[0] + ' must be between 0 and ' + pair[1] + '.');
      }
    });

    var blackouts = config.blackoutDates === undefined ? [] : config.blackoutDates;
    if (!Array.isArray(blackouts)) {
      errors.push('Blackout dates must be a list of YYYY-MM-DD dates.');
      blackouts = [];
    }
    for (var bi = 0; bi < blackouts.length; bi++) {
      if (typeof blackouts[bi] !== 'string' || !isValidDate(blackouts[bi])) {
        errors.push('Blackout dates must be valid YYYY-MM-DD dates.');
        break;
      }
    }

    var devices = config.devices;
    var deviceIds = {};
    var modelIds = {};
    if (!Array.isArray(devices) || devices.length < 1 || devices.length > 20) {
      errors.push('Devices must be a list of 1 to 20 devices.');
      devices = Array.isArray(devices) ? devices : [];
    }
    devices.forEach(function (device) {
      if (!device || typeof device !== 'object' || Array.isArray(device)) {
        errors.push('Each device must be an object.');
        return;
      }
      if (!slugOk(device.id)) {
        errors.push('Each device needs a lowercase slug id.');
        return;
      }
      if (deviceIds[device.id]) errors.push('Duplicate device id: ' + device.id + '.');
      deviceIds[device.id] = true;
      if (!nameOk(device.name)) {
        errors.push('Device ' + device.id + ' needs a name (max ' + MAX_NAME_LENGTH + ' characters).');
      }
      var models = device.models;
      if (!Array.isArray(models) || models.length < 1 || models.length > 50) {
        errors.push('Device ' + device.id + ' must list 1 to 50 models.');
        return;
      }
      models.forEach(function (model) {
        if (!model || typeof model !== 'object' || Array.isArray(model)) {
          errors.push('Each model of ' + device.id + ' must be an object.');
          return;
        }
        if (!slugOk(model.id)) {
          errors.push('Each model of ' + device.id + ' needs a lowercase slug id.');
          return;
        }
        if (modelIds[model.id]) errors.push('Duplicate model id: ' + model.id + '.');
        modelIds[model.id] = true;
        if (!nameOk(model.name)) errors.push('Model ' + model.id + ' needs a name.');
        if (!isNum(model.multiplier) || Number(model.multiplier) < 0.1 || Number(model.multiplier) > 5) {
          errors.push('Model ' + model.id + ' multiplier must be between 0.1 and 5.');
        }
      });
    });

    var repairs = config.repairs;
    var repairIds = {};
    if (!Array.isArray(repairs) || repairs.length < 1 || repairs.length > 50) {
      errors.push('Repairs must be a list of 1 to 50 repairs.');
      repairs = Array.isArray(repairs) ? repairs : [];
    }
    repairs.forEach(function (repair) {
      if (!repair || typeof repair !== 'object' || Array.isArray(repair)) {
        errors.push('Each repair must be an object.');
        return;
      }
      if (!slugOk(repair.id)) {
        errors.push('Each repair needs a lowercase slug id.');
        return;
      }
      if (repairIds[repair.id]) errors.push('Duplicate repair id: ' + repair.id + '.');
      repairIds[repair.id] = true;
      if (!nameOk(repair.name)) errors.push('Repair ' + repair.id + ' needs a name.');
      if (!isMoney(repair.basePrice) || Number(repair.basePrice) <= 0) {
        errors.push('Repair ' + repair.id + ' base price must be above 0.');
      }
      if (!isIntIn(repair.turnaroundHours, 1, 720)) {
        errors.push('Repair ' + repair.id + ' turnaround must be 1 to 720 whole hours.');
      }
      if (!isIntIn(repair.warrantyMonths, 0, 60)) {
        errors.push('Repair ' + repair.id + ' warranty must be 0 to 60 whole months.');
      }
      var deviceList = repair.deviceIds === undefined ? [] : repair.deviceIds;
      if (!Array.isArray(deviceList)) {
        errors.push('Repair ' + repair.id + ' deviceIds must be a list (empty = all devices).');
      } else {
        for (var di = 0; di < deviceList.length; di++) {
          if (typeof deviceList[di] !== 'string' || !deviceIds[deviceList[di]]) {
            errors.push('Repair ' + repair.id + ' references an unknown device.');
            break;
          }
        }
      }
      var overrides = repair.priceOverrides === undefined ? {} : repair.priceOverrides;
      if (!overrides || typeof overrides !== 'object' || Array.isArray(overrides)) {
        errors.push('Repair ' + repair.id + ' priceOverrides must be an object of model id to price.');
      } else {
        var keys = Object.keys(overrides);
        for (var oi = 0; oi < keys.length; oi++) {
          if (!modelIds[keys[oi]]) {
            errors.push('Repair ' + repair.id + ' has a price override for an unknown model.');
            break;
          }
          if (!isMoney(overrides[keys[oi]]) || Number(overrides[keys[oi]]) <= 0) {
            errors.push('Repair ' + repair.id + ' price overrides must be above 0.');
            break;
          }
        }
      }
    });

    var extras = config.extras === undefined ? [] : config.extras;
    var extraIds = {};
    if (!Array.isArray(extras) || extras.length > 30) {
      errors.push('Extras must be a list of at most 30 extras.');
      extras = Array.isArray(extras) ? extras : [];
    }
    extras.forEach(function (extra) {
      if (!extra || typeof extra !== 'object' || Array.isArray(extra)) {
        errors.push('Each extra must be an object.');
        return;
      }
      if (!slugOk(extra.id)) {
        errors.push('Each extra needs a lowercase slug id.');
        return;
      }
      if (extraIds[extra.id]) errors.push('Duplicate extra id: ' + extra.id + '.');
      extraIds[extra.id] = true;
      if (!nameOk(extra.name)) errors.push('Extra ' + extra.id + ' needs a name.');
      if (!isMoney(extra.price) || Number(extra.price) <= 0) {
        errors.push('Extra ' + extra.id + ' price must be above 0.');
      }
    });

    ['backupText', 'termsText'].forEach(function (key) {
      var text = cleanText(config[key] === undefined ? '' : config[key]);
      if (text === null || text.length > 1000) {
        errors.push(key + ' must be text of at most 1000 characters.');
      }
    });

    return errors;
  }

  function quote(config, input, today) {
    function fail(errors) {
      return {
        ok: false, errors: errors, reference: null, device: null, model: null,
        repairLines: [], extraLines: [], repairsSubtotal: 0, multiRepairDiscount: 0,
        repairsAfterDiscount: 0, extrasTotal: 0, diagnosticFee: 0, diagnosticWaived: false,
        serviceFee: 0, expressSurcharge: 0, tax: 0, total: 0, deposit: 0, balance: 0,
        turnaroundHours: 0, warrantyMonths: 0, enquiryText: '', whatsappUrl: null, mailtoUrl: null
      };
    }
    input = input || {};
    var configErrors = validateConfig(config);
    if (configErrors.length) return fail(configErrors);
    today = today || todayLocal();
    if (!isValidDate(today)) return fail(['Invalid reference date.']);

    var errors = [];
    var device = null;
    config.devices.forEach(function (candidate) {
      if (typeof input.deviceId === 'string' && candidate.id === input.deviceId) device = candidate;
    });
    if (!device) errors.push('Please choose your device.');

    var model = null;
    if (device) {
      device.models.forEach(function (candidate) {
        if (typeof input.modelId === 'string' && candidate.id === input.modelId) model = candidate;
      });
      if (!model) errors.push('Please choose your exact model.');
    }

    var repairById = {};
    config.repairs.forEach(function (repair) { repairById[repair.id] = repair; });
    var selectedRepairs = [];
    if (!Array.isArray(input.repairIds) || input.repairIds.length === 0) {
      errors.push('Please choose at least one repair.');
    } else if (input.repairIds.length > MAX_REPAIR_LINES) {
      errors.push('Too many repairs selected.');
    } else {
      var seen = {};
      input.repairIds.forEach(function (rid) {
        if (typeof rid !== 'string' || !repairById[rid]) {
          errors.push('One of the selected repairs is not available.');
          return;
        }
        if (seen[rid]) return;
        seen[rid] = true;
        var repair = repairById[rid];
        var allowed = repair.deviceIds || [];
        if (device && allowed.length && allowed.indexOf(device.id) === -1) {
          errors.push(repair.name + ' is not available for this device.');
          return;
        }
        selectedRepairs.push(repair);
      });
    }

    var extraById = {};
    (config.extras || []).forEach(function (extra) { extraById[extra.id] = extra; });
    var selectedExtras = [];
    var extrasInput = input.extras === undefined ? [] : input.extras;
    if (!Array.isArray(extrasInput)) {
      errors.push('Extras must be a list.');
    } else if (extrasInput.length > MAX_EXTRA_LINES) {
      errors.push('Too many extras selected.');
    } else {
      var merged = {};
      var order = [];
      extrasInput.forEach(function (line) {
        if (!line || typeof line !== 'object' || typeof line.id !== 'string' || !extraById[line.id]) {
          errors.push('One of the selected extras is not available.');
          return;
        }
        var qty = parseWhole(line.qty === undefined ? 1 : line.qty);
        if (qty === null || qty < 1 || qty > MAX_EXTRA_QTY) {
          errors.push('Extra quantities must be whole numbers between 1 and ' + MAX_EXTRA_QTY + '.');
          return;
        }
        if (!merged[line.id]) order.push(line.id);
        merged[line.id] = (merged[line.id] || 0) + qty;
        if (merged[line.id] > MAX_EXTRA_QTY) {
          errors.push('Extra quantities must be whole numbers between 1 and ' + MAX_EXTRA_QTY + '.');
        }
      });
      order.forEach(function (id) {
        if (merged[id] <= MAX_EXTRA_QTY) selectedExtras.push({ extra: extraById[id], qty: merged[id] });
      });
    }

    var serviceMode = input.serviceMode === undefined ? 'dropoff' : input.serviceMode;
    if (typeof serviceMode !== 'string' || SERVICE_MODES.indexOf(serviceMode) === -1) {
      errors.push('Please choose drop-off, mail-in or call-out.');
      serviceMode = 'dropoff';
    }
    var express = input.express === undefined ? false : input.express;
    if (typeof express !== 'boolean') {
      errors.push('Express must be true or false.');
      express = false;
    }

    var preferredDate = input.preferredDate;
    if (typeof preferredDate !== 'string' || !isValidDate(preferredDate)) {
      errors.push('Please choose a valid preferred date.');
      preferredDate = null;
    } else {
      var earliest = addDays(today, Number(config.leadTimeDays));
      if (preferredDate < earliest) errors.push('The earliest preferred date is ' + earliest + '.');
      if (preferredDate > addDays(today, 365)) {
        errors.push('Preferred date must be within the next 365 days.');
      }
      if ((config.blackoutDates || []).indexOf(preferredDate) !== -1) {
        errors.push('We are closed on ' + preferredDate + ' — please choose another date.');
      }
    }

    var visitorName = cleanText(input.visitorName === undefined ? '' : input.visitorName);
    if (visitorName === null || visitorName.length > MAX_NAME_LENGTH) {
      errors.push('Your name must be at most ' + MAX_NAME_LENGTH + ' characters.');
      visitorName = '';
    }
    var notes = cleanText(input.notes === undefined ? '' : input.notes);
    if (notes === null || notes.length > MAX_NOTES_LENGTH) {
      errors.push('Notes must be at most ' + MAX_NOTES_LENGTH + ' characters.');
      notes = '';
    }
    if (input.backupConfirmed !== true) {
      errors.push('Please confirm your data is backed up (never send us your passcode).');
    }

    if (errors.length) {
      return fail(errors.filter(function (e, i) { return errors.indexOf(e) === i; }));
    }

    var repairLines = selectedRepairs.map(function (repair) {
      var overrides = repair.priceOverrides || {};
      var price, basis;
      if (Object.prototype.hasOwnProperty.call(overrides, model.id)) {
        price = money(Number(overrides[model.id]));
        basis = 'exact model price';
      } else {
        price = money(Number(repair.basePrice) * Number(model.multiplier));
        basis = 'base ' + formatMoney(config.currencySymbol, Number(repair.basePrice)) +
          ' x ' + percentLabel(Number(model.multiplier)) + ' for ' + model.name;
      }
      return {
        id: repair.id, name: repair.name, price: price, basis: basis,
        turnaroundHours: Number(repair.turnaroundHours),
        warrantyMonths: Number(repair.warrantyMonths)
      };
    });
    var repairsSubtotal = money(repairLines.reduce(function (sum, l) { return sum + l.price; }, 0));

    var pricesDesc = repairLines.map(function (l) { return l.price; })
      .sort(function (a, b) { return b - a; });
    var multiDiscount = 0;
    pricesDesc.slice(1).forEach(function (price) {
      multiDiscount += money(price * Number(config.multiRepairDiscountPercent) / 100);
    });
    multiDiscount = money(multiDiscount);
    var repairsAfter = money(repairsSubtotal - multiDiscount);

    var extraLines = selectedExtras.map(function (line) {
      return {
        id: line.extra.id, name: line.extra.name, qty: line.qty,
        unitPrice: money(Number(line.extra.price)),
        lineTotal: money(Number(line.extra.price) * line.qty)
      };
    });
    var extrasTotal = money(extraLines.reduce(function (sum, l) { return sum + l.lineTotal; }, 0));

    var diagnosticWaived = Number(config.diagnosticWaivedAbove) > 0 &&
      repairsAfter >= Number(config.diagnosticWaivedAbove);
    var diagnosticFee = diagnosticWaived ? 0 : money(Number(config.diagnosticFee));

    var serviceFee = 0;
    if (serviceMode === 'mailin') {
      serviceFee = money(Number(config.mailInFee));
    } else if (serviceMode === 'callout') {
      var free = Number(config.freeCalloutAbove) > 0 && repairsAfter >= Number(config.freeCalloutAbove);
      serviceFee = free ? 0 : money(Number(config.calloutFee));
    }

    var expressSurcharge = express
      ? money(repairsAfter * Number(config.expressSurchargePercent) / 100) : 0;

    var taxable = money(repairsAfter + extrasTotal + diagnosticFee + serviceFee + expressSurcharge);
    var tax = money(taxable * Number(config.taxPercent) / 100);
    var total = money(taxable + tax);
    var deposit = money(total * Number(config.depositPercent) / 100);
    var balance = money(total - deposit);

    var turnaround = Math.max.apply(null, repairLines.map(function (l) { return l.turnaroundHours; }));
    if (express) turnaround = Math.max(1, Math.ceil(turnaround / 2));
    var warranty = Math.min.apply(null, repairLines.map(function (l) { return l.warrantyMonths; }));

    var sortedRepairIds = repairLines.map(function (l) { return l.id; }).sort();
    var sortedExtraParts = extraLines.map(function (l) { return l.id + 'x' + l.qty; }).sort();
    var ref = reference([
      device.id, model.id, sortedRepairIds.join(','), sortedExtraParts.join(','),
      serviceMode, express ? 'express' : 'standard', total.toFixed(2)
    ], preferredDate);

    var symbol = config.currencySymbol;
    var modeLabel = { dropoff: 'Drop-off', mailin: 'Mail-in', callout: 'Call-out' }[serviceMode];
    var lines = [];
    lines.push('Repair enquiry for ' + config.businessName + ' (ref ' + ref + ')');
    if (visitorName !== '') lines.push('Name: ' + visitorName);
    lines.push('Device: ' + device.name + ' — ' + model.name);
    repairLines.forEach(function (line) {
      lines.push('- ' + line.name + ': ' + formatMoney(symbol, line.price) + ' (' + line.basis + ')');
    });
    lines.push('Repairs subtotal: ' + formatMoney(symbol, repairsSubtotal));
    if (multiDiscount > 0) {
      lines.push('Multi-repair discount (' + percentLabel(Number(config.multiRepairDiscountPercent)) +
        '% off each additional repair): -' + formatMoney(symbol, multiDiscount));
    }
    extraLines.forEach(function (line) {
      lines.push('- ' + line.name + ' x ' + line.qty + ': ' + formatMoney(symbol, line.lineTotal));
    });
    lines.push('Diagnostic fee: ' + (diagnosticWaived
      ? 'waived (repairs over ' + formatMoney(symbol, Number(config.diagnosticWaivedAbove)) + ')'
      : formatMoney(symbol, diagnosticFee)));
    lines.push('Service: ' + modeLabel + (serviceFee > 0
      ? ' (' + formatMoney(symbol, serviceFee) + ')' : ' (no fee)'));
    if (express) {
      lines.push('Express (' + percentLabel(Number(config.expressSurchargePercent)) +
        '% on repairs): ' + formatMoney(symbol, expressSurcharge));
    }
    if (tax > 0) {
      lines.push('Tax (' + percentLabel(Number(config.taxPercent)) + '%): ' + formatMoney(symbol, tax));
    }
    lines.push('Estimated total: ' + formatMoney(symbol, total) + ' ' +
      String(config.currencyCode).toUpperCase());
    lines.push('Deposit to confirm (' + percentLabel(Number(config.depositPercent)) + '%): ' +
      formatMoney(symbol, deposit));
    lines.push('Balance on collection: ' + formatMoney(symbol, balance));
    lines.push('Preferred date: ' + preferredDate);
    lines.push('Estimated turnaround: ' + turnaround + ' hour' + (turnaround === 1 ? '' : 's') +
      ' from check-in');
    lines.push('Warranty: ' + warranty + ' month' + (warranty === 1 ? '' : 's') +
      ' (shortest of the selected repairs)');
    lines.push('Data backed up: yes (no passcode sent)');
    if (notes !== '') lines.push('Notes: ' + notes);
    lines.push('Enquiry only — no payment taken and no repair booked yet. ' +
      'Final price is confirmed after inspection. Please quote ref ' + ref + '.');
    var enquiryText = lines.join('\n');

    var whatsappUrl = null;
    var digits = String(config.whatsappNumber || '').replace(/\D+/g, '');
    if (digits !== '') {
      whatsappUrl = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(enquiryText);
    }
    var mailtoUrl = null;
    if (config.contactEmail) {
      mailtoUrl = 'mailto:' + config.contactEmail +
        '?subject=' + encodeURIComponent('Repair enquiry ' + ref) +
        '&body=' + encodeURIComponent(enquiryText);
    }

    return {
      ok: true, errors: [], reference: ref,
      device: { id: device.id, name: device.name },
      model: { id: model.id, name: model.name, multiplier: Number(model.multiplier) },
      repairLines: repairLines, extraLines: extraLines,
      repairsSubtotal: repairsSubtotal, multiRepairDiscount: multiDiscount,
      repairsAfterDiscount: repairsAfter, extrasTotal: extrasTotal,
      diagnosticFee: diagnosticFee, diagnosticWaived: diagnosticWaived,
      serviceFee: serviceFee, expressSurcharge: expressSurcharge,
      tax: tax, total: total, deposit: deposit, balance: balance,
      turnaroundHours: turnaround, warrantyMonths: warranty,
      serviceMode: serviceMode, express: express, preferredDate: preferredDate,
      enquiryText: enquiryText, whatsappUrl: whatsappUrl, mailtoUrl: mailtoUrl
    };
  }

  var api = {
    validateConfig: validateConfig,
    quote: quote,
    reference: reference,
    formatMoney: formatMoney,
    isValidDate: isValidDate,
    addDays: addDays
  };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  global.RepairQuoteDesk = api;

  // ---- Browser widget (skipped under Node) ----
  if (typeof document === 'undefined') return;

  function initWidget(root) {
    var config;
    try {
      config = JSON.parse(root.getAttribute('data-rqd-config'));
    } catch (e) {
      return;
    }
    var form = root.querySelector('[data-rqd-form]');
    if (!form) return;
    var deviceSelect = form.querySelector('[name="deviceId"]');
    var modelSelect = form.querySelector('[name="modelId"]');
    var errorsEl = root.querySelector('[data-rqd-errors]');
    var summaryEl = root.querySelector('[data-rqd-summary]');
    var whatsappBtn = root.querySelector('[data-rqd-whatsapp]');
    var emailBtn = root.querySelector('[data-rqd-email]');
    var printBtn = root.querySelector('[data-rqd-print]');

    function syncModels() {
      var device = null;
      config.devices.forEach(function (d) { if (d.id === deviceSelect.value) device = d; });
      modelSelect.textContent = '';
      if (!device) return;
      device.models.forEach(function (model) {
        var option = document.createElement('option');
        option.value = model.id;
        option.textContent = model.name;
        modelSelect.appendChild(option);
      });
      // Hide repairs that do not apply to this device and uncheck them.
      form.querySelectorAll('[data-rqd-repair-wrap]').forEach(function (wrap) {
        var repairId = wrap.getAttribute('data-rqd-repair-wrap');
        var repair = null;
        config.repairs.forEach(function (r) { if (r.id === repairId) repair = r; });
        var allowed = !repair || !repair.deviceIds || repair.deviceIds.length === 0 ||
          repair.deviceIds.indexOf(device.id) !== -1;
        wrap.style.display = allowed ? '' : 'none';
        if (!allowed) {
          var box = wrap.querySelector('[data-rqd-repair]');
          if (box) box.checked = false;
        }
      });
    }

    function gather() {
      var repairIds = [];
      form.querySelectorAll('[data-rqd-repair]').forEach(function (box) {
        if (box.checked) repairIds.push(box.getAttribute('data-rqd-repair'));
      });
      var extras = [];
      form.querySelectorAll('[data-rqd-extra]').forEach(function (box) {
        if (!box.checked) return;
        var id = box.getAttribute('data-rqd-extra');
        var qtyInput = form.querySelector('[data-rqd-extra-qty="' + id + '"]');
        extras.push({ id: id, qty: qtyInput ? qtyInput.value : 1 });
      });
      var mode = form.querySelector('[name="serviceMode"]:checked');
      return {
        deviceId: deviceSelect.value,
        modelId: modelSelect.value,
        repairIds: repairIds,
        extras: extras,
        serviceMode: mode ? mode.value : 'dropoff',
        express: form.querySelector('[name="express"]').checked,
        preferredDate: form.querySelector('[name="preferredDate"]').value,
        visitorName: form.querySelector('[name="visitorName"]').value,
        notes: form.querySelector('[name="notes"]').value,
        backupConfirmed: form.querySelector('[name="backupConfirmed"]').checked
      };
    }

    function update() {
      var result = quote(config, gather());
      if (!result.ok) {
        errorsEl.textContent = result.errors.join(' ');
        summaryEl.textContent = '';
        if (whatsappBtn) whatsappBtn.removeAttribute('href');
        if (emailBtn) emailBtn.removeAttribute('href');
        return;
      }
      errorsEl.textContent = '';
      summaryEl.textContent = result.enquiryText;
      if (whatsappBtn && result.whatsappUrl) whatsappBtn.href = result.whatsappUrl;
      if (emailBtn && result.mailtoUrl) emailBtn.href = result.mailtoUrl;
    }

    deviceSelect.addEventListener('change', function () { syncModels(); update(); });
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', function (event) { event.preventDefault(); });
    if (printBtn) {
      printBtn.addEventListener('click', function () { global.print(); });
    }
    syncModels();
    update();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-rqd-root]').forEach(initWidget);
  });
})(typeof window !== 'undefined' ? window : globalThis);
