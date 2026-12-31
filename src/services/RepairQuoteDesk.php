<?php

namespace georgecstead\repairquotedesk\services;

/**
 * Repair Quote Desk core logic — pure PHP, no Craft dependency, mirrored
 * exactly by the frontend JS (src/assets/dist/repair-quote-desk.js) and
 * parity-tested in tests/run.php + tests/run.js.
 *
 * Builds a priced repair *enquiry* only: no payment is taken, no repair
 * is booked and no visitor data is stored. The shop confirms the fault
 * and the final price after inspection.
 */
class RepairQuoteDesk
{
    public const SERVICE_MODES = ['dropoff', 'mailin', 'callout'];
    public const MAX_NAME_LENGTH = 80;
    public const MAX_NOTES_LENGTH = 500;
    public const MAX_REPAIR_LINES = 20;
    public const MAX_EXTRA_LINES = 50;
    public const MAX_EXTRA_QTY = 100;

    /** @return string[] config errors (empty = valid) */
    public static function validateConfig(array $config): array
    {
        $errors = [];

        $businessName = self::cleanText($config['businessName'] ?? null);
        if ($businessName === null || $businessName === '' || self::len($businessName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Business name is required (max ' . self::MAX_NAME_LENGTH . ' characters).';
        }
        $symbol = self::cleanText($config['currencySymbol'] ?? null);
        if ($symbol === null || $symbol === '' || self::len($symbol) > 5) {
            $errors[] = 'Currency symbol is required (max 5 characters).';
        }
        $code = self::cleanText($config['currencyCode'] ?? null);
        if ($code === null || !preg_match('/^[A-Za-z]{3}$/', $code)) {
            $errors[] = 'Currency code must be a 3-letter ISO code.';
        }
        $whatsapp = self::cleanText($config['whatsappNumber'] ?? '');
        if ($whatsapp === null || ($whatsapp !== '' && !preg_match('/^\+?[0-9\s\-()]{7,20}$/', $whatsapp))) {
            $errors[] = 'WhatsApp number must be 7-20 characters of digits, spaces, +, - or parentheses.';
        }
        $email = self::cleanText($config['contactEmail'] ?? '');
        if ($email === null || ($email !== '' && !self::isEmail($email))) {
            $errors[] = 'Contact email must be a valid email address.';
        }

        if (!self::isIntIn($config['leadTimeDays'] ?? null, 0, 30)) {
            $errors[] = 'Lead time must be a whole number of days between 0 and 30.';
        }
        foreach ([
            'diagnosticFee' => 'Diagnostic fee',
            'diagnosticWaivedAbove' => 'Diagnostic waiver threshold',
            'mailInFee' => 'Mail-in fee',
            'calloutFee' => 'Call-out fee',
            'freeCalloutAbove' => 'Free call-out threshold',
        ] as $key => $label) {
            if (!self::isMoney($config[$key] ?? null) || (float)$config[$key] < 0) {
                $errors[] = $label . ' must be a number between 0 and 100000.';
            }
        }
        foreach ([
            'multiRepairDiscountPercent' => 50,
            'expressSurchargePercent' => 100,
            'depositPercent' => 100,
            'taxPercent' => 30,
        ] as $key => $max) {
            if (!self::isPercent($config[$key] ?? null, $max)) {
                $errors[] = $key . ' must be between 0 and ' . $max . '.';
            }
        }

        $blackouts = $config['blackoutDates'] ?? [];
        if (!is_array($blackouts)) {
            $errors[] = 'Blackout dates must be a list of YYYY-MM-DD dates.';
            $blackouts = [];
        }
        foreach ($blackouts as $date) {
            if (!is_string($date) || !self::isValidDate($date)) {
                $errors[] = 'Blackout dates must be valid YYYY-MM-DD dates.';
                break;
            }
        }

        // Devices + models (model ids unique across all devices).
        $devices = $config['devices'] ?? null;
        $deviceIds = [];
        $modelIds = [];
        if (!is_array($devices) || count($devices) < 1 || count($devices) > 20) {
            $errors[] = 'Devices must be a list of 1 to 20 devices.';
            $devices = is_array($devices) ? $devices : [];
        }
        foreach ($devices as $device) {
            if (!is_array($device)) {
                $errors[] = 'Each device must be an object.';
                continue;
            }
            $id = $device['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $id)) {
                $errors[] = 'Each device needs a lowercase slug id.';
                continue;
            }
            if (isset($deviceIds[$id])) {
                $errors[] = 'Duplicate device id: ' . $id . '.';
            }
            $deviceIds[$id] = true;
            $name = self::cleanText($device['name'] ?? null);
            if ($name === null || $name === '' || self::len($name) > self::MAX_NAME_LENGTH) {
                $errors[] = 'Device ' . $id . ' needs a name (max ' . self::MAX_NAME_LENGTH . ' characters).';
            }
            $models = $device['models'] ?? null;
            if (!is_array($models) || count($models) < 1 || count($models) > 50) {
                $errors[] = 'Device ' . $id . ' must list 1 to 50 models.';
                continue;
            }
            foreach ($models as $model) {
                if (!is_array($model)) {
                    $errors[] = 'Each model of ' . $id . ' must be an object.';
                    continue;
                }
                $mid = $model['id'] ?? null;
                if (!is_string($mid) || !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $mid)) {
                    $errors[] = 'Each model of ' . $id . ' needs a lowercase slug id.';
                    continue;
                }
                if (isset($modelIds[$mid])) {
                    $errors[] = 'Duplicate model id: ' . $mid . '.';
                }
                $modelIds[$mid] = true;
                $mname = self::cleanText($model['name'] ?? null);
                if ($mname === null || $mname === '' || self::len($mname) > self::MAX_NAME_LENGTH) {
                    $errors[] = 'Model ' . $mid . ' needs a name.';
                }
                $mult = $model['multiplier'] ?? null;
                if (is_bool($mult) || !is_numeric($mult) || !is_finite((float)$mult)
                    || (float)$mult < 0.1 || (float)$mult > 5) {
                    $errors[] = 'Model ' . $mid . ' multiplier must be between 0.1 and 5.';
                }
            }
        }

        // Repairs.
        $repairs = $config['repairs'] ?? null;
        $repairIds = [];
        if (!is_array($repairs) || count($repairs) < 1 || count($repairs) > 50) {
            $errors[] = 'Repairs must be a list of 1 to 50 repairs.';
            $repairs = is_array($repairs) ? $repairs : [];
        }
        foreach ($repairs as $repair) {
            if (!is_array($repair)) {
                $errors[] = 'Each repair must be an object.';
                continue;
            }
            $id = $repair['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $id)) {
                $errors[] = 'Each repair needs a lowercase slug id.';
                continue;
            }
            if (isset($repairIds[$id])) {
                $errors[] = 'Duplicate repair id: ' . $id . '.';
            }
            $repairIds[$id] = true;
            $name = self::cleanText($repair['name'] ?? null);
            if ($name === null || $name === '' || self::len($name) > self::MAX_NAME_LENGTH) {
                $errors[] = 'Repair ' . $id . ' needs a name.';
            }
            if (!self::isMoney($repair['basePrice'] ?? null) || (float)$repair['basePrice'] <= 0) {
                $errors[] = 'Repair ' . $id . ' base price must be above 0.';
            }
            if (!self::isIntIn($repair['turnaroundHours'] ?? null, 1, 720)) {
                $errors[] = 'Repair ' . $id . ' turnaround must be 1 to 720 whole hours.';
            }
            if (!self::isIntIn($repair['warrantyMonths'] ?? null, 0, 60)) {
                $errors[] = 'Repair ' . $id . ' warranty must be 0 to 60 whole months.';
            }
            $deviceList = $repair['deviceIds'] ?? [];
            if (!is_array($deviceList)) {
                $errors[] = 'Repair ' . $id . ' deviceIds must be a list (empty = all devices).';
            } else {
                foreach ($deviceList as $did) {
                    if (!is_string($did) || !isset($deviceIds[$did])) {
                        $errors[] = 'Repair ' . $id . ' references an unknown device.';
                        break;
                    }
                }
            }
            $overrides = $repair['priceOverrides'] ?? [];
            if (!is_array($overrides)) {
                $errors[] = 'Repair ' . $id . ' priceOverrides must be an object of model id to price.';
            } else {
                foreach ($overrides as $mid => $price) {
                    if (!isset($modelIds[$mid])) {
                        $errors[] = 'Repair ' . $id . ' has a price override for an unknown model.';
                        break;
                    }
                    if (!self::isMoney($price) || (float)$price <= 0) {
                        $errors[] = 'Repair ' . $id . ' price overrides must be above 0.';
                        break;
                    }
                }
            }
        }

        // Extras.
        $extras = $config['extras'] ?? [];
        $extraIds = [];
        if (!is_array($extras) || count($extras) > 30) {
            $errors[] = 'Extras must be a list of at most 30 extras.';
            $extras = is_array($extras) ? $extras : [];
        }
        foreach ($extras as $extra) {
            if (!is_array($extra)) {
                $errors[] = 'Each extra must be an object.';
                continue;
            }
            $id = $extra['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $id)) {
                $errors[] = 'Each extra needs a lowercase slug id.';
                continue;
            }
            if (isset($extraIds[$id])) {
                $errors[] = 'Duplicate extra id: ' . $id . '.';
            }
            $extraIds[$id] = true;
            $name = self::cleanText($extra['name'] ?? null);
            if ($name === null || $name === '' || self::len($name) > self::MAX_NAME_LENGTH) {
                $errors[] = 'Extra ' . $id . ' needs a name.';
            }
            if (!self::isMoney($extra['price'] ?? null) || (float)$extra['price'] <= 0) {
                $errors[] = 'Extra ' . $id . ' price must be above 0.';
            }
        }

        foreach (['backupText', 'termsText'] as $key) {
            $text = self::cleanText($config[$key] ?? '');
            if ($text === null || self::len($text) > 1000) {
                $errors[] = $key . ' must be text of at most 1000 characters.';
            }
        }

        return $errors;
    }

    /**
     * Build a repair enquiry. $today is injectable for tests (YYYY-MM-DD).
     * Money is rounded half-up to 2dp at each line, identically in JS.
     */
    public static function quote(array $config, array $input, ?string $today = null): array
    {
        $fail = static fn(array $errors): array => [
            'ok' => false, 'errors' => $errors, 'reference' => null,
            'device' => null, 'model' => null, 'repairLines' => [], 'extraLines' => [],
            'repairsSubtotal' => 0.0, 'multiRepairDiscount' => 0.0, 'repairsAfterDiscount' => 0.0,
            'extrasTotal' => 0.0, 'diagnosticFee' => 0.0, 'diagnosticWaived' => false,
            'serviceFee' => 0.0, 'expressSurcharge' => 0.0, 'tax' => 0.0,
            'total' => 0.0, 'deposit' => 0.0, 'balance' => 0.0,
            'turnaroundHours' => 0, 'warrantyMonths' => 0,
            'enquiryText' => '', 'whatsappUrl' => null, 'mailtoUrl' => null,
        ];

        $configErrors = self::validateConfig($config);
        if ($configErrors !== []) {
            return $fail($configErrors);
        }
        $today = $today ?? date('Y-m-d');
        if (!self::isValidDate($today)) {
            return $fail(['Invalid reference date.']);
        }

        $errors = [];

        $device = null;
        $deviceId = $input['deviceId'] ?? null;
        foreach ($config['devices'] as $candidate) {
            if (is_string($deviceId) && $candidate['id'] === $deviceId) {
                $device = $candidate;
                break;
            }
        }
        if ($device === null) {
            $errors[] = 'Please choose your device.';
        }

        $model = null;
        $modelId = $input['modelId'] ?? null;
        if ($device !== null) {
            foreach ($device['models'] as $candidate) {
                if (is_string($modelId) && $candidate['id'] === $modelId) {
                    $model = $candidate;
                    break;
                }
            }
            if ($model === null) {
                $errors[] = 'Please choose your exact model.';
            }
        }

        $repairById = [];
        foreach ($config['repairs'] as $repair) {
            $repairById[$repair['id']] = $repair;
        }
        $repairIdsInput = $input['repairIds'] ?? null;
        $selectedRepairs = [];
        if (!is_array($repairIdsInput) || $repairIdsInput === []) {
            $errors[] = 'Please choose at least one repair.';
        } elseif (count($repairIdsInput) > self::MAX_REPAIR_LINES) {
            $errors[] = 'Too many repairs selected.';
        } else {
            $seen = [];
            foreach ($repairIdsInput as $rid) {
                if (!is_string($rid) || !isset($repairById[$rid])) {
                    $errors[] = 'One of the selected repairs is not available.';
                    continue;
                }
                if (isset($seen[$rid])) {
                    continue;
                }
                $seen[$rid] = true;
                $repair = $repairById[$rid];
                $allowed = $repair['deviceIds'] ?? [];
                if ($device !== null && $allowed !== [] && !in_array($device['id'], $allowed, true)) {
                    $errors[] = $repair['name'] . ' is not available for this device.';
                    continue;
                }
                $selectedRepairs[] = $repair;
            }
        }

        $extraById = [];
        foreach (($config['extras'] ?? []) as $extra) {
            $extraById[$extra['id']] = $extra;
        }
        $extrasInput = $input['extras'] ?? [];
        $selectedExtras = [];
        if (!is_array($extrasInput)) {
            $errors[] = 'Extras must be a list.';
        } elseif (count($extrasInput) > self::MAX_EXTRA_LINES) {
            $errors[] = 'Too many extras selected.';
        } else {
            $merged = [];
            foreach ($extrasInput as $line) {
                if (!is_array($line) || !is_string($line['id'] ?? null) || !isset($extraById[$line['id']])) {
                    $errors[] = 'One of the selected extras is not available.';
                    continue;
                }
                $qty = self::parseWhole($line['qty'] ?? 1);
                if ($qty === null || $qty < 1 || $qty > self::MAX_EXTRA_QTY) {
                    $errors[] = 'Extra quantities must be whole numbers between 1 and ' . self::MAX_EXTRA_QTY . '.';
                    continue;
                }
                $merged[$line['id']] = ($merged[$line['id']] ?? 0) + $qty;
                if ($merged[$line['id']] > self::MAX_EXTRA_QTY) {
                    $errors[] = 'Extra quantities must be whole numbers between 1 and ' . self::MAX_EXTRA_QTY . '.';
                }
            }
            foreach ($merged as $id => $qty) {
                if ($qty <= self::MAX_EXTRA_QTY) {
                    $selectedExtras[] = ['extra' => $extraById[$id], 'qty' => $qty];
                }
            }
        }

        $serviceMode = $input['serviceMode'] ?? 'dropoff';
        if (!is_string($serviceMode) || !in_array($serviceMode, self::SERVICE_MODES, true)) {
            $errors[] = 'Please choose drop-off, mail-in or call-out.';
            $serviceMode = 'dropoff';
        }
        $express = $input['express'] ?? false;
        if (!is_bool($express)) {
            $errors[] = 'Express must be true or false.';
            $express = false;
        }

        $preferredDate = $input['preferredDate'] ?? null;
        if (!is_string($preferredDate) || !self::isValidDate($preferredDate)) {
            $errors[] = 'Please choose a valid preferred date.';
            $preferredDate = null;
        } else {
            $earliest = self::addDays($today, (int)$config['leadTimeDays']);
            if ($preferredDate < $earliest) {
                $errors[] = 'The earliest preferred date is ' . $earliest . '.';
            }
            if ($preferredDate > self::addDays($today, 365)) {
                $errors[] = 'Preferred date must be within the next 365 days.';
            }
            if (in_array($preferredDate, $config['blackoutDates'] ?? [], true)) {
                $errors[] = 'We are closed on ' . $preferredDate . ' — please choose another date.';
            }
        }

        $visitorName = self::cleanText($input['visitorName'] ?? '');
        if ($visitorName === null || self::len($visitorName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Your name must be at most ' . self::MAX_NAME_LENGTH . ' characters.';
            $visitorName = '';
        }
        $notes = self::cleanText($input['notes'] ?? '');
        if ($notes === null || self::len($notes) > self::MAX_NOTES_LENGTH) {
            $errors[] = 'Notes must be at most ' . self::MAX_NOTES_LENGTH . ' characters.';
            $notes = '';
        }
        if (($input['backupConfirmed'] ?? null) !== true) {
            $errors[] = 'Please confirm your data is backed up (never send us your passcode).';
        }

        if ($errors !== []) {
            return $fail(array_values(array_unique($errors)));
        }

        // Pricing.
        $repairLines = [];
        foreach ($selectedRepairs as $repair) {
            $overrides = $repair['priceOverrides'] ?? [];
            if (isset($overrides[$model['id']])) {
                $price = self::money((float)$overrides[$model['id']]);
                $basis = 'exact model price';
            } else {
                $price = self::money((float)$repair['basePrice'] * (float)$model['multiplier']);
                $basis = 'base ' . self::formatMoney($config['currencySymbol'], (float)$repair['basePrice'])
                    . ' x ' . self::numberLabel((float)$model['multiplier']) . ' for ' . $model['name'];
            }
            $repairLines[] = [
                'id' => $repair['id'], 'name' => $repair['name'], 'price' => $price,
                'basis' => $basis,
                'turnaroundHours' => (int)$repair['turnaroundHours'],
                'warrantyMonths' => (int)$repair['warrantyMonths'],
            ];
        }
        $repairsSubtotal = self::money(array_sum(array_column($repairLines, 'price')));

        // Multi-repair discount: most expensive repair full price, each
        // additional repair discounted.
        $pricesDesc = array_column($repairLines, 'price');
        rsort($pricesDesc);
        $multiDiscount = 0.0;
        foreach (array_slice($pricesDesc, 1) as $price) {
            $multiDiscount += self::money($price * (float)$config['multiRepairDiscountPercent'] / 100);
        }
        $multiDiscount = self::money($multiDiscount);
        $repairsAfter = self::money($repairsSubtotal - $multiDiscount);

        $extraLines = [];
        foreach ($selectedExtras as $line) {
            $extraLines[] = [
                'id' => $line['extra']['id'], 'name' => $line['extra']['name'],
                'qty' => $line['qty'], 'unitPrice' => self::money((float)$line['extra']['price']),
                'lineTotal' => self::money((float)$line['extra']['price'] * $line['qty']),
            ];
        }
        $extrasTotal = self::money(array_sum(array_column($extraLines, 'lineTotal')));

        $diagnosticWaived = (float)$config['diagnosticWaivedAbove'] > 0
            && $repairsAfter >= (float)$config['diagnosticWaivedAbove'];
        $diagnosticFee = $diagnosticWaived ? 0.0 : self::money((float)$config['diagnosticFee']);

        $serviceFee = 0.0;
        if ($serviceMode === 'mailin') {
            $serviceFee = self::money((float)$config['mailInFee']);
        } elseif ($serviceMode === 'callout') {
            $free = (float)$config['freeCalloutAbove'] > 0
                && $repairsAfter >= (float)$config['freeCalloutAbove'];
            $serviceFee = $free ? 0.0 : self::money((float)$config['calloutFee']);
        }

        $expressSurcharge = $express
            ? self::money($repairsAfter * (float)$config['expressSurchargePercent'] / 100)
            : 0.0;

        $taxable = self::money($repairsAfter + $extrasTotal + $diagnosticFee + $serviceFee + $expressSurcharge);
        $tax = self::money($taxable * (float)$config['taxPercent'] / 100);
        $total = self::money($taxable + $tax);
        $deposit = self::money($total * (float)$config['depositPercent'] / 100);
        $balance = self::money($total - $deposit);

        $turnaround = max(array_column($repairLines, 'turnaroundHours'));
        if ($express) {
            $turnaround = max(1, (int)ceil($turnaround / 2));
        }
        $warranty = min(array_column($repairLines, 'warrantyMonths'));

        $sortedRepairIds = array_column($repairLines, 'id');
        sort($sortedRepairIds);
        $sortedExtraParts = [];
        foreach ($extraLines as $line) {
            $sortedExtraParts[] = $line['id'] . 'x' . $line['qty'];
        }
        sort($sortedExtraParts);
        $reference = self::reference([
            $device['id'], $model['id'], implode(',', $sortedRepairIds),
            implode(',', $sortedExtraParts), $serviceMode, $express ? 'express' : 'standard',
            number_format($total, 2, '.', ''),
        ], $preferredDate);

        $symbol = $config['currencySymbol'];
        $modeLabel = ['dropoff' => 'Drop-off', 'mailin' => 'Mail-in', 'callout' => 'Call-out'][$serviceMode];
        $lines = [];
        $lines[] = 'Repair enquiry for ' . $config['businessName'] . ' (ref ' . $reference . ')';
        if ($visitorName !== '') {
            $lines[] = 'Name: ' . $visitorName;
        }
        $lines[] = 'Device: ' . $device['name'] . ' — ' . $model['name'];
        foreach ($repairLines as $line) {
            $lines[] = '- ' . $line['name'] . ': ' . self::formatMoney($symbol, $line['price'])
                . ' (' . $line['basis'] . ')';
        }
        $lines[] = 'Repairs subtotal: ' . self::formatMoney($symbol, $repairsSubtotal);
        if ($multiDiscount > 0) {
            $lines[] = 'Multi-repair discount (' . self::percentLabel((float)$config['multiRepairDiscountPercent'])
                . '% off each additional repair): -' . self::formatMoney($symbol, $multiDiscount);
        }
        foreach ($extraLines as $line) {
            $lines[] = '- ' . $line['name'] . ' x ' . $line['qty'] . ': '
                . self::formatMoney($symbol, $line['lineTotal']);
        }
        $lines[] = 'Diagnostic fee: ' . ($diagnosticWaived
            ? 'waived (repairs over ' . self::formatMoney($symbol, (float)$config['diagnosticWaivedAbove']) . ')'
            : self::formatMoney($symbol, $diagnosticFee));
        $lines[] = 'Service: ' . $modeLabel . ($serviceFee > 0
            ? ' (' . self::formatMoney($symbol, $serviceFee) . ')'
            : ' (no fee)');
        if ($express) {
            $lines[] = 'Express (' . self::percentLabel((float)$config['expressSurchargePercent'])
                . '% on repairs): ' . self::formatMoney($symbol, $expressSurcharge);
        }
        if ($tax > 0) {
            $lines[] = 'Tax (' . self::percentLabel((float)$config['taxPercent']) . '%): '
                . self::formatMoney($symbol, $tax);
        }
        $lines[] = 'Estimated total: ' . self::formatMoney($symbol, $total) . ' ' . strtoupper($config['currencyCode']);
        $lines[] = 'Deposit to confirm (' . self::percentLabel((float)$config['depositPercent']) . '%): '
            . self::formatMoney($symbol, $deposit);
        $lines[] = 'Balance on collection: ' . self::formatMoney($symbol, $balance);
        $lines[] = 'Preferred date: ' . $preferredDate;
        $lines[] = 'Estimated turnaround: ' . $turnaround . ' hour' . ($turnaround === 1 ? '' : 's')
            . ' from check-in';
        $lines[] = 'Warranty: ' . $warranty . ' month' . ($warranty === 1 ? '' : 's')
            . ' (shortest of the selected repairs)';
        $lines[] = 'Data backed up: yes (no passcode sent)';
        if ($notes !== '') {
            $lines[] = 'Notes: ' . $notes;
        }
        $lines[] = 'Enquiry only — no payment taken and no repair booked yet. '
            . 'Final price is confirmed after inspection. Please quote ref ' . $reference . '.';
        $enquiryText = implode("\n", $lines);

        $whatsappUrl = null;
        $digits = preg_replace('/\D+/', '', (string)($config['whatsappNumber'] ?? ''));
        if ($digits !== '') {
            $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode($enquiryText);
        }
        $mailtoUrl = null;
        if (!empty($config['contactEmail'])) {
            $mailtoUrl = 'mailto:' . $config['contactEmail']
                . '?subject=' . rawurlencode('Repair enquiry ' . $reference)
                . '&body=' . rawurlencode($enquiryText);
        }

        return [
            'ok' => true, 'errors' => [], 'reference' => $reference,
            'device' => ['id' => $device['id'], 'name' => $device['name']],
            'model' => ['id' => $model['id'], 'name' => $model['name'],
                'multiplier' => (float)$model['multiplier']],
            'repairLines' => $repairLines, 'extraLines' => $extraLines,
            'repairsSubtotal' => $repairsSubtotal,
            'multiRepairDiscount' => $multiDiscount,
            'repairsAfterDiscount' => $repairsAfter,
            'extrasTotal' => $extrasTotal,
            'diagnosticFee' => $diagnosticFee, 'diagnosticWaived' => $diagnosticWaived,
            'serviceFee' => $serviceFee, 'expressSurcharge' => $expressSurcharge,
            'tax' => $tax, 'total' => $total, 'deposit' => $deposit, 'balance' => $balance,
            'turnaroundHours' => $turnaround, 'warrantyMonths' => $warranty,
            'serviceMode' => $serviceMode, 'express' => $express,
            'preferredDate' => $preferredDate,
            'enquiryText' => $enquiryText,
            'whatsappUrl' => $whatsappUrl, 'mailtoUrl' => $mailtoUrl,
        ];
    }

    /** Deterministic enquiry reference, e.g. RQ-20270110-9F3A. Not a booking. */
    public static function reference(array $parts, string $date): string
    {
        $canonical = implode('|', array_map(
            static fn($part): string => is_float($part) ? number_format($part, 2, '.', '') : (string)$part,
            $parts
        ));
        // FNV-1a 32-bit, mirrored in JS so both sides agree.
        $hash = 2166136261;
        $length = strlen($canonical);
        for ($i = 0; $i < $length; $i++) {
            $hash ^= ord($canonical[$i]);
            $hash = ($hash * 16777619) & 0xFFFFFFFF;
        }
        return 'RQ-' . str_replace('-', '', $date) . '-'
            . strtoupper(substr(str_pad(dechex($hash), 8, '0', STR_PAD_LEFT), 0, 4));
    }

    public static function formatMoney(string $symbol, float $amount): string
    {
        $rounded = round($amount, 2);
        $sign = $rounded < 0 ? '-' : '';
        return $sign . $symbol . number_format(abs($rounded), 2, '.', ',');
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    public static function addDays(string $date, int $days): string
    {
        $dt = new \DateTimeImmutable($date . 'T00:00:00+00:00');
        return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function money(float $amount): float
    {
        return round($amount, 2, PHP_ROUND_HALF_UP);
    }

    private static function percentLabel(float $percent): string
    {
        $label = number_format($percent, 2, '.', '');
        return rtrim(rtrim($label, '0'), '.');
    }

    private static function numberLabel(float $number): string
    {
        return self::percentLabel($number);
    }

    private static function parseWhole(mixed $value): ?int
    {
        if (is_bool($value) || $value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $float = (float)$value;
        if (!is_finite($float) || $float !== floor($float) || abs($float) > 1000000) {
            return null;
        }
        return (int)$float;
    }

    private static function isMoney(mixed $value): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && abs((float)$value) <= 100000;
    }

    private static function isPercent(mixed $value, float $max): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && (float)$value >= 0 && (float)$value <= $max;
    }

    private static function isIntIn(mixed $value, int $min, int $max): bool
    {
        if (is_bool($value) || !is_numeric($value) || (float)$value !== floor((float)$value)) {
            return false;
        }
        return (int)$value >= $min && (int)$value <= $max;
    }

    private static function isEmail(string $email): bool
    {
        return strlen($email) <= 254
            && (bool)preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email);
    }

    private static function cleanText(mixed $value): ?string
    {
        if (is_bool($value) || (!is_string($value) && !is_numeric($value))) {
            return null;
        }
        return trim((string)$value);
    }

    private static function len(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
