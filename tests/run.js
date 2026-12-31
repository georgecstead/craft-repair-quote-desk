'use strict';
// Standalone unit tests: node tests/run.js (parity with tests/run.php).
const rqd = require('../src/assets/dist/repair-quote-desk.js');

let pass = 0;
let fail = 0;
function check(label, cond) {
  if (cond) pass++;
  else { fail++; console.log('FAIL: ' + label); }
}
function eq(label, got, want) {
  check(label + ' (got ' + JSON.stringify(got) + ', want ' + JSON.stringify(want) + ')', got === want);
}
function hasError(result, needle) {
  return result.errors.some(function (e) { return e.includes(needle); });
}
function config(overrides) {
  return Object.assign({
    businessName: 'FixPoint Repair Studio',
    currencySymbol: '$',
    currencyCode: 'USD',
    whatsappNumber: '+1 (555) 010-2030',
    contactEmail: 'fix@example.com',
    leadTimeDays: 1,
    diagnosticFee: 25,
    diagnosticWaivedAbove: 100,
    multiRepairDiscountPercent: 15,
    expressSurchargePercent: 30,
    mailInFee: 12,
    calloutFee: 39,
    freeCalloutAbove: 200,
    depositPercent: 30,
    taxPercent: 0,
    blackoutDates: ['2027-01-01'],
    backupText: 'Back up your data. Never send your passcode.',
    termsText: 'Enquiry only.',
    devices: [
      { id: 'phone', name: 'Phone', models: [
        { id: 'iphone-13', name: 'iPhone 13', multiplier: 1 },
        { id: 'iphone-15-pro', name: 'iPhone 15 Pro', multiplier: 1.35 },
        { id: 'galaxy-s23', name: 'Galaxy S23', multiplier: 0.95 }
      ] },
      { id: 'tablet', name: 'Tablet', models: [
        { id: 'ipad-10', name: 'iPad 10th generation', multiplier: 1.1 }
      ] },
      { id: 'laptop', name: 'Laptop', models: [
        { id: 'macbook-air-m2', name: 'MacBook Air M2', multiplier: 1.6 },
        { id: 'windows-laptop', name: 'Windows laptop', multiplier: 1.2 }
      ] },
      { id: 'console', name: 'Games console', models: [
        { id: 'ps5', name: 'PlayStation 5', multiplier: 1.25 }
      ] }
    ],
    repairs: [
      { id: 'screen', name: 'Screen replacement', basePrice: 129, turnaroundHours: 3, warrantyMonths: 12, deviceIds: ['phone', 'tablet'], priceOverrides: { 'iphone-15-pro': 249, 'galaxy-s23': 179 } },
      { id: 'battery', name: 'Battery replacement', basePrice: 69, turnaroundHours: 2, warrantyMonths: 6, deviceIds: ['phone', 'tablet', 'laptop'] },
      { id: 'charging-port', name: 'Charging port repair', basePrice: 79, turnaroundHours: 4, warrantyMonths: 6, deviceIds: ['phone', 'tablet'] },
      { id: 'camera', name: 'Camera replacement', basePrice: 99, turnaroundHours: 4, warrantyMonths: 12, deviceIds: ['phone'] },
      { id: 'keyboard', name: 'Keyboard replacement', basePrice: 119, turnaroundHours: 24, warrantyMonths: 6, deviceIds: ['laptop'] },
      { id: 'hdmi-port', name: 'HDMI port repair', basePrice: 119, turnaroundHours: 24, warrantyMonths: 6, deviceIds: ['console'] },
      { id: 'fan-clean', name: 'Fan clean and thermal paste', basePrice: 59, turnaroundHours: 24, warrantyMonths: 3, deviceIds: ['laptop', 'console'] },
      { id: 'data-recovery', name: 'Data recovery assessment', basePrice: 149, turnaroundHours: 72, warrantyMonths: 0, deviceIds: [] },
      { id: 'board-level', name: 'Board-level repair', basePrice: 179, turnaroundHours: 72, warrantyMonths: 3, deviceIds: [] }
    ],
    extras: [
      { id: 'screen-protector', name: 'Tempered glass screen protector', price: 15 },
      { id: 'case', name: 'Protective case', price: 25 },
      { id: 'data-backup', name: 'Data backup service', price: 35 },
      { id: 'loan-phone', name: 'Loan phone', price: 20 }
    ]
  }, overrides || {});
}
function input(overrides) {
  return Object.assign({
    deviceId: 'phone',
    modelId: 'iphone-15-pro',
    repairIds: ['screen', 'battery'],
    extras: [{ id: 'screen-protector', qty: 1 }],
    serviceMode: 'dropoff',
    express: true,
    preferredDate: '2027-01-10',
    visitorName: 'Alex',
    notes: 'Dropped on concrete.',
    backupConfirmed: true
  }, overrides || {});
}
const today = '2027-01-05';

// Worked example (README) — must match PHP exactly.
const q = rqd.quote(config(), input(), today);
eq('worked ok', q.ok, true);
eq('worked errors', q.errors.length, 0);
eq('worked screen override price', q.repairLines[0].price, 249);
eq('worked screen basis', q.repairLines[0].basis, 'exact model price');
eq('worked battery multiplier price', q.repairLines[1].price, 93.15);
eq('worked subtotal', q.repairsSubtotal, 342.15);
eq('worked multi discount', q.multiRepairDiscount, 13.97);
eq('worked repairs after', q.repairsAfterDiscount, 328.18);
eq('worked extras', q.extrasTotal, 15);
eq('worked diagnostic waived', q.diagnosticWaived, true);
eq('worked diagnostic fee', q.diagnosticFee, 0);
eq('worked service fee', q.serviceFee, 0);
eq('worked express', q.expressSurcharge, 98.45);
eq('worked tax', q.tax, 0);
eq('worked total', q.total, 441.63);
eq('worked deposit', q.deposit, 132.49);
eq('worked balance', q.balance, 309.14);
eq('worked turnaround express halved ceil', q.turnaroundHours, 2);
eq('worked warranty shortest', q.warrantyMonths, 6);
check('worked reference shape', /^RQ-20270110-[0-9A-F]{4}$/.test(q.reference));
check('worked enquiry has total', q.enquiryText.includes('Estimated total: $441.63 USD'));
check('worked enquiry honest', q.enquiryText.includes('no payment taken and no repair booked'));
check('worked enquiry no passcode', q.enquiryText.includes('no passcode sent'));
check('worked whatsapp digits', q.whatsappUrl.startsWith('https://wa.me/15550102030?text='));
check('worked mailto', q.mailtoUrl.startsWith('mailto:fix@example.com?subject='));

const q2 = rqd.quote(config(), input({ repairIds: ['battery', 'screen'] }), today);
eq('reference repair order independent', q2.reference, q.reference);
eq('total repair order independent', q2.total, q.total);
eq('reference deterministic', rqd.quote(config(), input(), today).reference, q.reference);

// Pricing rules.
const single = rqd.quote(config(), input({
  modelId: 'iphone-13', repairIds: ['battery'], extras: [], express: false
}), today);
eq('single ok', single.ok, true);
eq('single battery base x1', single.repairsSubtotal, 69);
eq('single no multi discount', single.multiRepairDiscount, 0);
eq('single diagnostic charged', single.diagnosticFee, 25);
eq('single diagnostic not waived', single.diagnosticWaived, false);
eq('single total', single.total, 94);
eq('single deposit', single.deposit, 28.2);
eq('single balance', single.balance, 65.8);
eq('single turnaround', single.turnaroundHours, 2);
eq('single warranty', single.warrantyMonths, 6);

const galaxy = rqd.quote(config(), input({
  modelId: 'galaxy-s23', repairIds: ['screen'], extras: [], express: false
}), today);
eq('galaxy screen override', galaxy.repairLines[0].price, 179);
eq('galaxy diagnostic waived', galaxy.diagnosticWaived, true);
eq('galaxy total', galaxy.total, 179);

const mult = rqd.quote(config(), input({
  deviceId: 'laptop', modelId: 'macbook-air-m2', repairIds: ['battery'], extras: [], express: false
}), today);
eq('macbook battery 69x1.6', mult.repairLines[0].price, 110.4);
check('multiplier basis text', mult.repairLines[0].basis.includes('x 1.6 for MacBook Air M2'));

const three = rqd.quote(config(), input({
  modelId: 'iphone-13', repairIds: ['screen', 'battery', 'camera'], extras: [], express: false
}), today);
eq('three subtotal', three.repairsSubtotal, 297);
eq('three multi discount', three.multiRepairDiscount, 25.2);
eq('three total', three.total, 271.8);
eq('three turnaround max', three.turnaroundHours, 4);
eq('three warranty min', three.warrantyMonths, 6);

const dup = rqd.quote(config(), input({
  modelId: 'iphone-13', repairIds: ['battery', 'battery'], extras: [], express: false
}), today);
eq('duplicate repair deduped total', dup.total, 94);
eq('duplicate repair one line', dup.repairLines.length, 1);

const waiveCfg = config({ repairs: [
  { id: 'a', name: 'A', basePrice: 100, turnaroundHours: 1, warrantyMonths: 1, deviceIds: [] },
  { id: 'b', name: 'B', basePrice: 99.99, turnaroundHours: 1, warrantyMonths: 1, deviceIds: [] }
] });
const wExact = rqd.quote(waiveCfg, input({ modelId: 'iphone-13', repairIds: ['a'], extras: [], express: false }), today);
eq('waiver exact threshold waived', wExact.diagnosticWaived, true);
eq('waiver exact total', wExact.total, 100);
const wUnder = rqd.quote(waiveCfg, input({ modelId: 'iphone-13', repairIds: ['b'], extras: [], express: false }), today);
eq('waiver under threshold charged', wUnder.diagnosticFee, 25);
eq('waiver under total', wUnder.total, 124.99);
eq('waiver disabled charges fee',
  rqd.quote(config({ diagnosticWaivedAbove: 0 }), input({ express: false }), today).diagnosticFee, 25);

eq('mailin fee', rqd.quote(config(), input({ serviceMode: 'mailin', express: false }), today).serviceFee, 12);
eq('callout free above 200',
  rqd.quote(config(), input({ serviceMode: 'callout', express: false }), today).serviceFee, 0);
const callPaid = rqd.quote(config(), input({
  modelId: 'iphone-13', repairIds: ['battery'], extras: [], express: false, serviceMode: 'callout'
}), today);
eq('callout paid under threshold', callPaid.serviceFee, 39);
eq('callout paid total', callPaid.total, 133);
eq('callout free disabled',
  rqd.quote(config({ freeCalloutAbove: 0 }), input({ serviceMode: 'callout', express: false }), today).serviceFee, 39);

eq('express 1h min 1',
  rqd.quote(waiveCfg, input({ modelId: 'iphone-13', repairIds: ['a'], extras: [], express: true }), today).turnaroundHours, 1);
const exp72 = rqd.quote(config(), input({ repairIds: ['data-recovery'], extras: [], express: true }), today);
eq('express 72h halved', exp72.turnaroundHours, 36);
eq('data recovery warranty 0', exp72.warrantyMonths, 0);
eq('standard 72h',
  rqd.quote(config(), input({ repairIds: ['data-recovery'], extras: [], express: false }), today).turnaroundHours, 72);

const taxed = rqd.quote(config({ taxPercent: 20 }), input({
  modelId: 'iphone-13', repairIds: ['battery'], extras: [], express: false
}), today);
eq('tax 20% of 94', taxed.tax, 18.8);
eq('taxed total', taxed.total, 112.8);
const dep0 = rqd.quote(config({ depositPercent: 0 }), input(), today);
eq('deposit 0', dep0.deposit, 0);
eq('balance full at deposit 0', dep0.balance, dep0.total);
const dep100 = rqd.quote(config({ depositPercent: 100 }), input(), today);
eq('deposit 100', dep100.deposit, dep100.total);
eq('balance 0 at deposit 100', dep100.balance, 0);

const extras = rqd.quote(config(), input({
  extras: [{ id: 'case', qty: 2 }, { id: 'case', qty: 1 }, { id: 'loan-phone' }], express: false
}), today);
eq('extras merged lines', extras.extraLines.length, 2);
eq('extras merged qty', extras.extraLines[0].qty, 3);
eq('extras total 75+20', extras.extrasTotal, 95);

['dropoff', 'mailin', 'callout'].forEach(function (mode) {
  [true, false].forEach(function (exp) {
    [['screen'], ['battery', 'camera'], ['screen', 'battery', 'charging-port']].forEach(function (rids) {
      const r = rqd.quote(config({ taxPercent: 8.5 }), input({
        serviceMode: mode, express: exp, repairIds: rids
      }), today);
      check('invariant ok ' + mode + '/' + exp + '/' + rids.join('+'), r.ok);
      check('invariant deposit+balance=total', Math.abs(r.deposit + r.balance - r.total) < 0.005);
      check('invariant total>=0', r.total >= 0);
    });
  });
});

// Input validation.
const badInputs = [
  [{ deviceId: 'fridge' }, 'choose your device'],
  [{ deviceId: null }, 'choose your device'],
  [{ deviceId: 42 }, 'choose your device'],
  [{ modelId: 'nope' }, 'exact model'],
  [{ modelId: 'ipad-10' }, 'exact model'],
  [{ repairIds: [] }, 'at least one repair'],
  [{ repairIds: 'screen' }, 'at least one repair'],
  [{ repairIds: ['nope'] }, 'not available'],
  [{ repairIds: [42] }, 'not available'],
  [{ repairIds: ['keyboard'] }, 'not available for this device'],
  [{ repairIds: ['hdmi-port'] }, 'not available for this device'],
  [{ extras: [{ id: 'nope', qty: 1 }] }, 'extras is not available'],
  [{ extras: [{ id: 'case', qty: 0 }] }, 'quantities'],
  [{ extras: [{ id: 'case', qty: 101 }] }, 'quantities'],
  [{ extras: [{ id: 'case', qty: 1.5 }] }, 'quantities'],
  [{ extras: [{ id: 'case', qty: 'two' }] }, 'quantities'],
  [{ extras: [{ id: 'case', qty: 60 }, { id: 'case', qty: 41 }] }, 'quantities'],
  [{ extras: 'case' }, 'Extras must be a list'],
  [{ serviceMode: 'pigeon' }, 'drop-off, mail-in or call-out'],
  [{ express: 'yes' }, 'Express must be true or false'],
  [{ express: 1 }, 'Express must be true or false'],
  [{ preferredDate: '2027-02-30' }, 'valid preferred date'],
  [{ preferredDate: '10/01/2027' }, 'valid preferred date'],
  [{ preferredDate: null }, 'valid preferred date'],
  [{ preferredDate: '2027-01-05' }, 'earliest preferred date is 2027-01-06'],
  [{ preferredDate: '2028-01-06' }, 'within the next 365 days'],
  [{ visitorName: 'a'.repeat(81) }, 'Your name'],
  [{ notes: 'a'.repeat(501) }, 'Notes'],
  [{ backupConfirmed: false }, 'backed up'],
  [{ backupConfirmed: 'true' }, 'backed up'],
  [{ backupConfirmed: 1 }, 'backed up']
];
badInputs.forEach(function (pair, i) {
  const r = rqd.quote(config(), input(pair[0]), today);
  check('bad input ' + i + ' rejected', !r.ok);
  check("bad input " + i + " error mentions '" + pair[1] + "'", hasError(r, pair[1]));
  eq('bad input ' + i + ' total zero', r.total, 0);
  eq('bad input ' + i + ' reference null', r.reference, null);
});
const black = rqd.quote(config(), input({ preferredDate: '2027-01-01' }), '2026-12-20');
check('blackout rejected', !black.ok && hasError(black, 'closed on 2027-01-01'));
eq('lead exact boundary ok', rqd.quote(config(), input({ preferredDate: '2027-01-06' }), today).ok, true);
eq('same day lead 0 ok',
  rqd.quote(config({ leadTimeDays: 0 }), input({ preferredDate: today }), today).ok, true);
const leap = rqd.quote(config(), input({ preferredDate: '2028-02-29' }), '2028-02-01');
eq('leap day ok', leap.ok, true);
check('leap reference', leap.reference.startsWith('RQ-20280229-'));
eq('invalid today rejected', rqd.quote(config(), input(), 'not-a-date').ok, false);
eq('empty input rejected no exception', rqd.quote(config(), {}, today).ok, false);

const bare = rqd.quote(config({ whatsappNumber: '', contactEmail: '' }),
  input({ visitorName: '', notes: '' }), today);
eq('bare ok', bare.ok, true);
eq('bare whatsapp null', bare.whatsappUrl, null);
eq('bare mailto null', bare.mailtoUrl, null);
check('bare no name line', !bare.enquiryText.includes('Name:'));

const xss = rqd.quote(config(), input({
  visitorName: '<script>alert(1)</script>', notes: 'a&b?c=d#e'
}), today);
eq('xss input ok', xss.ok, true);
check('xss raw in enquiry text', xss.enquiryText.includes('<script>alert(1)</script>'));
check('xss encoded in whatsapp url', !xss.whatsappUrl.includes('<script>'));
check('ampersand encoded in whatsapp url', xss.whatsappUrl.includes('a%26b'));

// Config validation.
eq('valid config no errors', rqd.validateConfig(config()).length, 0);
const badConfigs = [
  [{ businessName: '' }, 'Business name'],
  [{ businessName: 'a'.repeat(81) }, 'Business name'],
  [{ currencySymbol: '' }, 'Currency symbol'],
  [{ currencyCode: 'US' }, '3-letter'],
  [{ currencyCode: 'USDD' }, '3-letter'],
  [{ whatsappNumber: 'call-me' }, 'WhatsApp'],
  [{ contactEmail: 'not-an-email' }, 'valid email'],
  [{ leadTimeDays: -1 }, 'Lead time'],
  [{ leadTimeDays: 31 }, 'Lead time'],
  [{ leadTimeDays: 1.5 }, 'Lead time'],
  [{ diagnosticFee: -1 }, 'Diagnostic fee'],
  [{ diagnosticFee: 'free' }, 'Diagnostic fee'],
  [{ multiRepairDiscountPercent: 51 }, 'multiRepairDiscountPercent'],
  [{ expressSurchargePercent: 101 }, 'expressSurchargePercent'],
  [{ depositPercent: -5 }, 'depositPercent'],
  [{ taxPercent: 31 }, 'taxPercent'],
  [{ blackoutDates: ['2027-02-30'] }, 'Blackout'],
  [{ blackoutDates: '2027-01-01' }, 'Blackout'],
  [{ devices: [] }, 'Devices must be'],
  [{ repairs: [] }, 'Repairs must be'],
  [{ extras: Array(31).fill({ id: 'x', name: 'X', price: 1 }) }, 'Extras must be']
];
badConfigs.forEach(function (pair, i) {
  const errs = rqd.validateConfig(config(pair[0]));
  check('bad config ' + i + ' has error', errs.length > 0);
  check("bad config " + i + " mentions '" + pair[1] + "'",
    errs.some(function (e) { return e.includes(pair[1]); }));
  eq('bad config ' + i + ' quote fails', rqd.quote(config(pair[0]), input(), today).ok, false);
});
function mutated(fn) { const c = config(); fn(c); return c; }
check('duplicate device id', rqd.validateConfig(mutated(function (c) {
  c.devices.push(c.devices[0]);
})).some(function (e) { return e.includes('Duplicate device'); }));
check('duplicate model id across devices', rqd.validateConfig(mutated(function (c) {
  c.devices[1].models.push({ id: 'iphone-13', name: 'Copy', multiplier: 1 });
})).some(function (e) { return e.includes('Duplicate model'); }));
check('multiplier 0 rejected', rqd.validateConfig(mutated(function (c) {
  c.devices[0].models[0].multiplier = 0;
})).length > 0);
check('multiplier over 5 rejected', rqd.validateConfig(mutated(function (c) {
  c.devices[0].models[0].multiplier = 5.1;
})).length > 0);
check('device without models rejected', rqd.validateConfig(mutated(function (c) {
  c.devices[0].models = [];
})).length > 0);
check('duplicate repair id', rqd.validateConfig(mutated(function (c) {
  c.repairs.push(c.repairs[0]);
})).some(function (e) { return e.includes('Duplicate repair'); }));
check('repair unknown device', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].deviceIds = ['fridge'];
})).some(function (e) { return e.includes('unknown device'); }));
check('override unknown model', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].priceOverrides = { nope: 10 };
})).some(function (e) { return e.includes('unknown model'); }));
check('override price 0 rejected', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].priceOverrides = { 'iphone-13': 0 };
})).length > 0);
check('turnaround 0 rejected', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].turnaroundHours = 0;
})).length > 0);
check('warranty 61 rejected', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].warrantyMonths = 61;
})).length > 0);
check('bad repair slug rejected', rqd.validateConfig(mutated(function (c) {
  c.repairs[0].id = 'Screen Repair!';
})).length > 0);
check('duplicate extra id', rqd.validateConfig(mutated(function (c) {
  c.extras.push(c.extras[0]);
})).some(function (e) { return e.includes('Duplicate extra'); }));

eq('formatMoney thousands', rqd.formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', rqd.formatMoney('£', 0), '£0.00');
eq('isValidDate feb30', rqd.isValidDate('2027-02-30'), false);
eq('isValidDate leap', rqd.isValidDate('2028-02-29'), true);
eq('addDays month end', rqd.addDays('2027-01-31', 1), '2027-02-01');
eq('addDays year end', rqd.addDays('2026-12-31', 1), '2027-01-01');

console.log('JS tests: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail === 0 ? 0 : 1);
