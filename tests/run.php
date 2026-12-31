<?php
// Standalone unit tests: php tests/run.php (no Craft needed).
require __DIR__ . '/../src/services/RepairQuoteDesk.php';

use georgecstead\repairquotedesk\services\RepairQuoteDesk;

$pass = 0;
$fail = 0;
function check(string $label, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $label\n";
    }
}
function eq(string $label, mixed $got, mixed $want): void
{
    check($label . ' (got ' . var_export($got, true) . ', want ' . var_export($want, true) . ')', $got === $want);
}
function hasError(array $result, string $needle): bool
{
    foreach ($result['errors'] as $error) {
        if (str_contains($error, $needle)) {
            return true;
        }
    }
    return false;
}

function config(array $overrides = []): array
{
    return array_merge([
        'businessName' => 'FixPoint Repair Studio',
        'currencySymbol' => '$',
        'currencyCode' => 'USD',
        'whatsappNumber' => '+1 (555) 010-2030',
        'contactEmail' => 'fix@example.com',
        'leadTimeDays' => 1,
        'diagnosticFee' => 25,
        'diagnosticWaivedAbove' => 100,
        'multiRepairDiscountPercent' => 15,
        'expressSurchargePercent' => 30,
        'mailInFee' => 12,
        'calloutFee' => 39,
        'freeCalloutAbove' => 200,
        'depositPercent' => 30,
        'taxPercent' => 0,
        'blackoutDates' => ['2027-01-01'],
        'backupText' => 'Back up your data. Never send your passcode.',
        'termsText' => 'Enquiry only.',
        'devices' => [
            ['id' => 'phone', 'name' => 'Phone', 'models' => [
                ['id' => 'iphone-13', 'name' => 'iPhone 13', 'multiplier' => 1],
                ['id' => 'iphone-15-pro', 'name' => 'iPhone 15 Pro', 'multiplier' => 1.35],
                ['id' => 'galaxy-s23', 'name' => 'Galaxy S23', 'multiplier' => 0.95],
            ]],
            ['id' => 'tablet', 'name' => 'Tablet', 'models' => [
                ['id' => 'ipad-10', 'name' => 'iPad 10th generation', 'multiplier' => 1.1],
            ]],
            ['id' => 'laptop', 'name' => 'Laptop', 'models' => [
                ['id' => 'macbook-air-m2', 'name' => 'MacBook Air M2', 'multiplier' => 1.6],
                ['id' => 'windows-laptop', 'name' => 'Windows laptop', 'multiplier' => 1.2],
            ]],
            ['id' => 'console', 'name' => 'Games console', 'models' => [
                ['id' => 'ps5', 'name' => 'PlayStation 5', 'multiplier' => 1.25],
            ]],
        ],
        'repairs' => [
            ['id' => 'screen', 'name' => 'Screen replacement', 'basePrice' => 129,
                'turnaroundHours' => 3, 'warrantyMonths' => 12, 'deviceIds' => ['phone', 'tablet'],
                'priceOverrides' => ['iphone-15-pro' => 249, 'galaxy-s23' => 179]],
            ['id' => 'battery', 'name' => 'Battery replacement', 'basePrice' => 69,
                'turnaroundHours' => 2, 'warrantyMonths' => 6, 'deviceIds' => ['phone', 'tablet', 'laptop']],
            ['id' => 'charging-port', 'name' => 'Charging port repair', 'basePrice' => 79,
                'turnaroundHours' => 4, 'warrantyMonths' => 6, 'deviceIds' => ['phone', 'tablet']],
            ['id' => 'camera', 'name' => 'Camera replacement', 'basePrice' => 99,
                'turnaroundHours' => 4, 'warrantyMonths' => 12, 'deviceIds' => ['phone']],
            ['id' => 'keyboard', 'name' => 'Keyboard replacement', 'basePrice' => 119,
                'turnaroundHours' => 24, 'warrantyMonths' => 6, 'deviceIds' => ['laptop']],
            ['id' => 'hdmi-port', 'name' => 'HDMI port repair', 'basePrice' => 119,
                'turnaroundHours' => 24, 'warrantyMonths' => 6, 'deviceIds' => ['console']],
            ['id' => 'fan-clean', 'name' => 'Fan clean and thermal paste', 'basePrice' => 59,
                'turnaroundHours' => 24, 'warrantyMonths' => 3, 'deviceIds' => ['laptop', 'console']],
            ['id' => 'data-recovery', 'name' => 'Data recovery assessment', 'basePrice' => 149,
                'turnaroundHours' => 72, 'warrantyMonths' => 0, 'deviceIds' => []],
            ['id' => 'board-level', 'name' => 'Board-level repair', 'basePrice' => 179,
                'turnaroundHours' => 72, 'warrantyMonths' => 3, 'deviceIds' => []],
        ],
        'extras' => [
            ['id' => 'screen-protector', 'name' => 'Tempered glass screen protector', 'price' => 15],
            ['id' => 'case', 'name' => 'Protective case', 'price' => 25],
            ['id' => 'data-backup', 'name' => 'Data backup service', 'price' => 35],
            ['id' => 'loan-phone', 'name' => 'Loan phone', 'price' => 20],
        ],
    ], $overrides);
}

function input(array $overrides = []): array
{
    return array_merge([
        'deviceId' => 'phone',
        'modelId' => 'iphone-15-pro',
        'repairIds' => ['screen', 'battery'],
        'extras' => [['id' => 'screen-protector', 'qty' => 1]],
        'serviceMode' => 'dropoff',
        'express' => true,
        'preferredDate' => '2027-01-10',
        'visitorName' => 'Alex',
        'notes' => 'Dropped on concrete.',
        'backupConfirmed' => true,
    ], $overrides);
}
$today = '2027-01-05';

// ---- Worked example (README) ----
$q = RepairQuoteDesk::quote(config(), input(), $today);
eq('worked ok', $q['ok'], true);
eq('worked errors', $q['errors'], []);
eq('worked screen override price', $q['repairLines'][0]['price'], 249.0);
eq('worked screen basis', $q['repairLines'][0]['basis'], 'exact model price');
eq('worked battery multiplier price', $q['repairLines'][1]['price'], 93.15);
eq('worked subtotal', $q['repairsSubtotal'], 342.15);
eq('worked multi discount', $q['multiRepairDiscount'], 13.97);
eq('worked repairs after', $q['repairsAfterDiscount'], 328.18);
eq('worked extras', $q['extrasTotal'], 15.0);
eq('worked diagnostic waived', $q['diagnosticWaived'], true);
eq('worked diagnostic fee', $q['diagnosticFee'], 0.0);
eq('worked service fee', $q['serviceFee'], 0.0);
eq('worked express', $q['expressSurcharge'], 98.45);
eq('worked tax', $q['tax'], 0.0);
eq('worked total', $q['total'], 441.63);
eq('worked deposit', $q['deposit'], 132.49);
eq('worked balance', $q['balance'], 309.14);
eq('worked turnaround express halved ceil', $q['turnaroundHours'], 2);
eq('worked warranty shortest', $q['warrantyMonths'], 6);
check('worked reference shape', (bool)preg_match('/^RQ-20270110-[0-9A-F]{4}$/', $q['reference']));
check('worked enquiry has total', str_contains($q['enquiryText'], 'Estimated total: $441.63 USD'));
check('worked enquiry honest', str_contains($q['enquiryText'], 'no payment taken and no repair booked'));
check('worked enquiry no passcode', str_contains($q['enquiryText'], 'no passcode sent'));
check('worked whatsapp digits', str_starts_with($q['whatsappUrl'], 'https://wa.me/15550102030?text='));
check('worked mailto', str_starts_with($q['mailtoUrl'], 'mailto:fix@example.com?subject='));

// Reference determinism + order independence.
$q2 = RepairQuoteDesk::quote(config(), input(['repairIds' => ['battery', 'screen']]), $today);
eq('reference repair order independent', $q2['reference'], $q['reference']);
eq('total repair order independent', $q2['total'], $q['total']);
$q3 = RepairQuoteDesk::quote(config(), input(), $today);
eq('reference deterministic', $q3['reference'], $q['reference']);

// ---- Pricing rules ----
$single = RepairQuoteDesk::quote(config(), input([
    'modelId' => 'iphone-13', 'repairIds' => ['battery'], 'extras' => [], 'express' => false,
]), $today);
eq('single ok', $single['ok'], true);
eq('single battery base x1', $single['repairsSubtotal'], 69.0);
eq('single no multi discount', $single['multiRepairDiscount'], 0.0);
eq('single diagnostic charged under waiver', $single['diagnosticFee'], 25.0);
eq('single diagnostic not waived', $single['diagnosticWaived'], false);
eq('single total', $single['total'], 94.0);
eq('single deposit', $single['deposit'], 28.2);
eq('single balance', $single['balance'], 65.8);
eq('single turnaround', $single['turnaroundHours'], 2);
eq('single warranty', $single['warrantyMonths'], 6);

$galaxy = RepairQuoteDesk::quote(config(), input([
    'modelId' => 'galaxy-s23', 'repairIds' => ['screen'], 'extras' => [], 'express' => false,
]), $today);
eq('galaxy screen override', $galaxy['repairLines'][0]['price'], 179.0);
eq('galaxy diagnostic waived', $galaxy['diagnosticWaived'], true);
eq('galaxy total', $galaxy['total'], 179.0);

$mult = RepairQuoteDesk::quote(config(), input([
    'deviceId' => 'laptop', 'modelId' => 'macbook-air-m2', 'repairIds' => ['battery'],
    'extras' => [], 'express' => false,
]), $today);
eq('macbook battery 69x1.6', $mult['repairLines'][0]['price'], 110.4);
check('multiplier basis text', str_contains($mult['repairLines'][0]['basis'], 'x 1.6 for MacBook Air M2'));

$three = RepairQuoteDesk::quote(config(), input([
    'modelId' => 'iphone-13', 'repairIds' => ['screen', 'battery', 'camera'],
    'extras' => [], 'express' => false,
]), $today);
// 129 + 69 + 99 = 297; discount 15% of 99 + 15% of 69 = 14.85 + 10.35 = 25.20
eq('three subtotal', $three['repairsSubtotal'], 297.0);
eq('three multi discount', $three['multiRepairDiscount'], 25.2);
eq('three total', $three['total'], 271.8);
eq('three turnaround max', $three['turnaroundHours'], 4);
eq('three warranty min', $three['warrantyMonths'], 6);

$dup = RepairQuoteDesk::quote(config(), input([
    'modelId' => 'iphone-13', 'repairIds' => ['battery', 'battery'], 'extras' => [], 'express' => false,
]), $today);
eq('duplicate repair deduped total', $dup['total'], 94.0);
eq('duplicate repair one line', count($dup['repairLines']), 1);

// Diagnostic waiver boundary: repairsAfter exactly 100 waived, 99.99 charged.
$waiveCfg = config(['repairs' => [
    ['id' => 'a', 'name' => 'A', 'basePrice' => 100, 'turnaroundHours' => 1, 'warrantyMonths' => 1, 'deviceIds' => []],
    ['id' => 'b', 'name' => 'B', 'basePrice' => 99.99, 'turnaroundHours' => 1, 'warrantyMonths' => 1, 'deviceIds' => []],
]]);
$wExact = RepairQuoteDesk::quote($waiveCfg, input(['modelId' => 'iphone-13', 'repairIds' => ['a'], 'extras' => [], 'express' => false]), $today);
eq('waiver exact threshold waived', $wExact['diagnosticWaived'], true);
eq('waiver exact total', $wExact['total'], 100.0);
$wUnder = RepairQuoteDesk::quote($waiveCfg, input(['modelId' => 'iphone-13', 'repairIds' => ['b'], 'extras' => [], 'express' => false]), $today);
eq('waiver under threshold charged', $wUnder['diagnosticFee'], 25.0);
eq('waiver under total', $wUnder['total'], 124.99);
$wNever = RepairQuoteDesk::quote(config(['diagnosticWaivedAbove' => 0]), input(['express' => false]), $today);
eq('waiver disabled charges fee', $wNever['diagnosticFee'], 25.0);

// Service modes.
$mail = RepairQuoteDesk::quote(config(), input(['serviceMode' => 'mailin', 'express' => false]), $today);
eq('mailin fee', $mail['serviceFee'], 12.0);
$callFree = RepairQuoteDesk::quote(config(), input(['serviceMode' => 'callout', 'express' => false]), $today);
eq('callout free above 200', $callFree['serviceFee'], 0.0);
$callPaid = RepairQuoteDesk::quote(config(), input([
    'modelId' => 'iphone-13', 'repairIds' => ['battery'], 'extras' => [],
    'express' => false, 'serviceMode' => 'callout',
]), $today);
eq('callout paid under threshold', $callPaid['serviceFee'], 39.0);
eq('callout paid total', $callPaid['total'], 133.0);
$callNever = RepairQuoteDesk::quote(config(['freeCalloutAbove' => 0]),
    input(['serviceMode' => 'callout', 'express' => false]), $today);
eq('callout free disabled', $callNever['serviceFee'], 39.0);

// Express turnaround edges: 1h stays 1, 72h -> 36.
$exp1 = RepairQuoteDesk::quote($waiveCfg, input(['modelId' => 'iphone-13', 'repairIds' => ['a'], 'extras' => [], 'express' => true]), $today);
eq('express 1h min 1', $exp1['turnaroundHours'], 1);
$exp72 = RepairQuoteDesk::quote(config(), input([
    'repairIds' => ['data-recovery'], 'extras' => [], 'express' => true,
]), $today);
eq('express 72h halved', $exp72['turnaroundHours'], 36);
eq('data recovery warranty 0', $exp72['warrantyMonths'], 0);
$std72 = RepairQuoteDesk::quote(config(), input([
    'repairIds' => ['data-recovery'], 'extras' => [], 'express' => false,
]), $today);
eq('standard 72h', $std72['turnaroundHours'], 72);

// Tax + deposit edges.
$taxed = RepairQuoteDesk::quote(config(['taxPercent' => 20]), input([
    'modelId' => 'iphone-13', 'repairIds' => ['battery'], 'extras' => [], 'express' => false,
]), $today);
eq('tax 20% of 94', $taxed['tax'], 18.8);
eq('taxed total', $taxed['total'], 112.8);
$dep0 = RepairQuoteDesk::quote(config(['depositPercent' => 0]), input(), $today);
eq('deposit 0', $dep0['deposit'], 0.0);
eq('balance full at deposit 0', $dep0['balance'], $dep0['total']);
$dep100 = RepairQuoteDesk::quote(config(['depositPercent' => 100]), input(), $today);
eq('deposit 100', $dep100['deposit'], $dep100['total']);
eq('balance 0 at deposit 100', $dep100['balance'], 0.0);

// Extras merging + qty.
$extras = RepairQuoteDesk::quote(config(), input([
    'extras' => [['id' => 'case', 'qty' => 2], ['id' => 'case', 'qty' => 1], ['id' => 'loan-phone']],
    'express' => false,
]), $today);
eq('extras merged lines', count($extras['extraLines']), 2);
eq('extras merged qty', $extras['extraLines'][0]['qty'], 3);
eq('extras total 75+20', $extras['extrasTotal'], 95.0);

// Invariants across combos.
foreach (['dropoff', 'mailin', 'callout'] as $mode) {
    foreach ([true, false] as $exp) {
        foreach ([['screen'], ['battery', 'camera'], ['screen', 'battery', 'charging-port']] as $rids) {
            $r = RepairQuoteDesk::quote(config(['taxPercent' => 8.5]), input([
                'serviceMode' => $mode, 'express' => $exp, 'repairIds' => $rids,
            ]), $today);
            check("invariant ok $mode/" . ($exp ? 'exp' : 'std') . '/' . implode('+', $rids), $r['ok']);
            check('invariant deposit+balance=total', abs($r['deposit'] + $r['balance'] - $r['total']) < 0.005);
            check('invariant total>=0', $r['total'] >= 0);
        }
    }
}

// ---- Input validation ----
$badInputs = [
    [['deviceId' => 'fridge'], 'choose your device'],
    [['deviceId' => null], 'choose your device'],
    [['deviceId' => 42], 'choose your device'],
    [['modelId' => 'nope'], 'exact model'],
    [['modelId' => 'ipad-10'], 'exact model'], // model of another device
    [['repairIds' => []], 'at least one repair'],
    [['repairIds' => 'screen'], 'at least one repair'],
    [['repairIds' => ['nope']], 'not available'],
    [['repairIds' => [42]], 'not available'],
    [['repairIds' => ['keyboard']], 'not available for this device'],
    [['repairIds' => ['hdmi-port']], 'not available for this device'],
    [['extras' => [['id' => 'nope', 'qty' => 1]]], 'extras is not available'],
    [['extras' => [['id' => 'case', 'qty' => 0]]], 'quantities'],
    [['extras' => [['id' => 'case', 'qty' => 101]]], 'quantities'],
    [['extras' => [['id' => 'case', 'qty' => 1.5]]], 'quantities'],
    [['extras' => [['id' => 'case', 'qty' => 'two']]], 'quantities'],
    [['extras' => [['id' => 'case', 'qty' => 60], ['id' => 'case', 'qty' => 41]]], 'quantities'],
    [['extras' => 'case'], 'Extras must be a list'],
    [['serviceMode' => 'pigeon'], 'drop-off, mail-in or call-out'],
    [['express' => 'yes'], 'Express must be true or false'],
    [['express' => 1], 'Express must be true or false'],
    [['preferredDate' => '2027-02-30'], 'valid preferred date'],
    [['preferredDate' => '10/01/2027'], 'valid preferred date'],
    [['preferredDate' => null], 'valid preferred date'],
    [['preferredDate' => '2027-01-05'], 'earliest preferred date is 2027-01-06'],
    [['preferredDate' => '2028-01-06'], 'within the next 365 days'],
    [['visitorName' => str_repeat('a', 81)], 'Your name'],
    [['notes' => str_repeat('a', 501)], 'Notes'],
    [['backupConfirmed' => false], 'backed up'],
    [['backupConfirmed' => 'true'], 'backed up'],
    [['backupConfirmed' => 1], 'backed up'],
];
foreach ($badInputs as $i => [$over, $needle]) {
    $r = RepairQuoteDesk::quote(config(), input($over), $today);
    check("bad input $i rejected", !$r['ok']);
    check("bad input $i error mentions '$needle'", hasError($r, $needle));
    eq("bad input $i total zero", $r['total'], 0.0);
    eq("bad input $i reference null", $r['reference'], null);
}
// Blackout + lead boundary + leap date.
$black = RepairQuoteDesk::quote(config(), input(['preferredDate' => '2027-01-01']), '2026-12-20');
check('blackout rejected', !$black['ok'] && hasError($black, 'closed on 2027-01-01'));
$leadExact = RepairQuoteDesk::quote(config(), input(['preferredDate' => '2027-01-06']), $today);
eq('lead exact boundary ok', $leadExact['ok'], true);
$lead0 = RepairQuoteDesk::quote(config(['leadTimeDays' => 0]), input(['preferredDate' => $today]), $today);
eq('same day lead 0 ok', $lead0['ok'], true);
$leap = RepairQuoteDesk::quote(config(), input(['preferredDate' => '2028-02-29']), '2028-02-01');
eq('leap day ok', $leap['ok'], true);
check('leap reference', str_starts_with($leap['reference'], 'RQ-20280229-'));
eq('invalid today rejected', RepairQuoteDesk::quote(config(), input(), 'not-a-date')['ok'], false);
eq('empty input rejected no exception', RepairQuoteDesk::quote(config(), [], $today)['ok'], false);

// Optional fields.
$bare = RepairQuoteDesk::quote(config(['whatsappNumber' => '', 'contactEmail' => '']),
    input(['visitorName' => '', 'notes' => '']), $today);
eq('bare ok', $bare['ok'], true);
eq('bare whatsapp null', $bare['whatsappUrl'], null);
eq('bare mailto null', $bare['mailtoUrl'], null);
check('bare no name line', !str_contains($bare['enquiryText'], 'Name:'));

// XSS-ish strings stay raw in plain text, encoded in URLs.
$xss = RepairQuoteDesk::quote(config(), input([
    'visitorName' => '<script>alert(1)</script>', 'notes' => 'a&b?c=d#e',
]), $today);
eq('xss input ok', $xss['ok'], true);
check('xss raw in enquiry text', str_contains($xss['enquiryText'], '<script>alert(1)</script>'));
check('xss encoded in whatsapp url', !str_contains($xss['whatsappUrl'], '<script>'));
check('ampersand encoded in whatsapp url', str_contains($xss['whatsappUrl'], 'a%26b'));

// ---- Config validation ----
eq('valid config no errors', RepairQuoteDesk::validateConfig(config()), []);
$badConfigs = [
    [['businessName' => ''], 'Business name'],
    [['businessName' => str_repeat('a', 81)], 'Business name'],
    [['currencySymbol' => ''], 'Currency symbol'],
    [['currencyCode' => 'US'], '3-letter'],
    [['currencyCode' => 'USDD'], '3-letter'],
    [['whatsappNumber' => 'call-me'], 'WhatsApp'],
    [['contactEmail' => 'not-an-email'], 'valid email'],
    [['leadTimeDays' => -1], 'Lead time'],
    [['leadTimeDays' => 31], 'Lead time'],
    [['leadTimeDays' => 1.5], 'Lead time'],
    [['diagnosticFee' => -1], 'Diagnostic fee'],
    [['diagnosticFee' => 'free'], 'Diagnostic fee'],
    [['multiRepairDiscountPercent' => 51], 'multiRepairDiscountPercent'],
    [['expressSurchargePercent' => 101], 'expressSurchargePercent'],
    [['depositPercent' => -5], 'depositPercent'],
    [['taxPercent' => 31], 'taxPercent'],
    [['blackoutDates' => ['2027-02-30']], 'Blackout'],
    [['blackoutDates' => '2027-01-01'], 'Blackout'],
    [['devices' => []], 'Devices must be'],
    [['repairs' => []], 'Repairs must be'],
    [['extras' => array_fill(0, 31, ['id' => 'x', 'name' => 'X', 'price' => 1])], 'Extras must be'],
];
foreach ($badConfigs as $i => [$over, $needle]) {
    $errs = RepairQuoteDesk::validateConfig(config($over));
    check("bad config $i has error", $errs !== []);
    check("bad config $i mentions '$needle'",
        array_filter($errs, static fn($e) => str_contains($e, $needle)) !== []);
    eq("bad config $i quote fails", RepairQuoteDesk::quote(config($over), input(), $today)['ok'], false);
}
// Structural config errors.
$dupDevice = config();
$dupDevice['devices'][] = $dupDevice['devices'][0];
check('duplicate device id', array_filter(RepairQuoteDesk::validateConfig($dupDevice),
    static fn($e) => str_contains($e, 'Duplicate device')) !== []);
$dupModel = config();
$dupModel['devices'][1]['models'][] = ['id' => 'iphone-13', 'name' => 'Copy', 'multiplier' => 1];
check('duplicate model id across devices', array_filter(RepairQuoteDesk::validateConfig($dupModel),
    static fn($e) => str_contains($e, 'Duplicate model')) !== []);
$badMult = config();
$badMult['devices'][0]['models'][0]['multiplier'] = 0;
check('multiplier 0 rejected', RepairQuoteDesk::validateConfig($badMult) !== []);
$badMult2 = config();
$badMult2['devices'][0]['models'][0]['multiplier'] = 5.1;
check('multiplier over 5 rejected', RepairQuoteDesk::validateConfig($badMult2) !== []);
$noModels = config();
$noModels['devices'][0]['models'] = [];
check('device without models rejected', RepairQuoteDesk::validateConfig($noModels) !== []);
$dupRepair = config();
$dupRepair['repairs'][] = $dupRepair['repairs'][0];
check('duplicate repair id', array_filter(RepairQuoteDesk::validateConfig($dupRepair),
    static fn($e) => str_contains($e, 'Duplicate repair')) !== []);
$badRepairDevice = config();
$badRepairDevice['repairs'][0]['deviceIds'] = ['fridge'];
check('repair unknown device', array_filter(RepairQuoteDesk::validateConfig($badRepairDevice),
    static fn($e) => str_contains($e, 'unknown device')) !== []);
$badOverride = config();
$badOverride['repairs'][0]['priceOverrides'] = ['nope' => 10];
check('override unknown model', array_filter(RepairQuoteDesk::validateConfig($badOverride),
    static fn($e) => str_contains($e, 'unknown model')) !== []);
$badOverridePrice = config();
$badOverridePrice['repairs'][0]['priceOverrides'] = ['iphone-13' => 0];
check('override price 0 rejected', RepairQuoteDesk::validateConfig($badOverridePrice) !== []);
$badTurn = config();
$badTurn['repairs'][0]['turnaroundHours'] = 0;
check('turnaround 0 rejected', RepairQuoteDesk::validateConfig($badTurn) !== []);
$badWarranty = config();
$badWarranty['repairs'][0]['warrantyMonths'] = 61;
check('warranty 61 rejected', RepairQuoteDesk::validateConfig($badWarranty) !== []);
$badSlug = config();
$badSlug['repairs'][0]['id'] = 'Screen Repair!';
check('bad repair slug rejected', RepairQuoteDesk::validateConfig($badSlug) !== []);
$dupExtra = config();
$dupExtra['extras'][] = $dupExtra['extras'][0];
check('duplicate extra id', array_filter(RepairQuoteDesk::validateConfig($dupExtra),
    static fn($e) => str_contains($e, 'Duplicate extra')) !== []);

// Helpers.
eq('formatMoney thousands', RepairQuoteDesk::formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', RepairQuoteDesk::formatMoney('£', 0), '£0.00');
eq('isValidDate feb30', RepairQuoteDesk::isValidDate('2027-02-30'), false);
eq('isValidDate leap', RepairQuoteDesk::isValidDate('2028-02-29'), true);
eq('addDays month end', RepairQuoteDesk::addDays('2027-01-31', 1), '2027-02-01');
eq('addDays year end', RepairQuoteDesk::addDays('2026-12-31', 1), '2027-01-01');

echo "PHP tests: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
