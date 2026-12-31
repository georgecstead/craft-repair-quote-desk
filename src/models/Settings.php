<?php

namespace georgecstead\repairquotedesk\models;

use craft\base\Model;
use georgecstead\repairquotedesk\services\RepairQuoteDesk;

/**
 * Repair Quote Desk settings, edited in Settings → Plugins.
 * Devices/models, repairs, extras and blackout dates are stored as
 * validated JSON so agencies can version them in project config;
 * validation reuses RepairQuoteDesk::validateConfig(), the same rules
 * the widget uses.
 *
 * The plugin builds repair enquiries only: no payment is taken and no
 * repair is booked — the shop confirms the fault and final price after
 * inspection.
 */
class Settings extends Model
{
    public string $businessName = 'FixPoint Repair Studio';
    public string $currencySymbol = '$';
    public string $currencyCode = 'USD';
    public string $whatsappNumber = '';
    public string $contactEmail = '';
    public int $leadTimeDays = 1;
    public float $diagnosticFee = 25.0;
    public float $diagnosticWaivedAbove = 100.0;
    public float $multiRepairDiscountPercent = 15.0;
    public float $expressSurchargePercent = 30.0;
    public float $mailInFee = 12.0;
    public float $calloutFee = 39.0;
    public float $freeCalloutAbove = 200.0;
    public float $depositPercent = 30.0;
    public float $taxPercent = 0.0;

    /** @var string JSON list of YYYY-MM-DD closed dates */
    public string $blackoutDatesJson = '[]';

    /** @var string JSON list of devices, each with models {id,name,multiplier} */
    public string $devicesJson = '[{"id":"phone","name":"Phone","models":[{"id":"iphone-13","name":"iPhone 13","multiplier":1},{"id":"iphone-15-pro","name":"iPhone 15 Pro","multiplier":1.35},{"id":"galaxy-s23","name":"Galaxy S23","multiplier":0.95}]},{"id":"tablet","name":"Tablet","models":[{"id":"ipad-10","name":"iPad 10th generation","multiplier":1.1}]},{"id":"laptop","name":"Laptop","models":[{"id":"macbook-air-m2","name":"MacBook Air M2","multiplier":1.6},{"id":"windows-laptop","name":"Windows laptop","multiplier":1.2}]},{"id":"console","name":"Games console","models":[{"id":"ps5","name":"PlayStation 5","multiplier":1.25}]}]';

    /** @var string JSON list of repairs; deviceIds empty = all devices */
    public string $repairsJson = '[{"id":"screen","name":"Screen replacement","description":"Cracked or unresponsive display","basePrice":129,"turnaroundHours":3,"warrantyMonths":12,"deviceIds":["phone","tablet"],"priceOverrides":{"iphone-15-pro":249,"galaxy-s23":179}},{"id":"battery","name":"Battery replacement","description":"Swollen, draining or shutting down","basePrice":69,"turnaroundHours":2,"warrantyMonths":6,"deviceIds":["phone","tablet","laptop"]},{"id":"charging-port","name":"Charging port repair","description":"Loose cable or not charging","basePrice":79,"turnaroundHours":4,"warrantyMonths":6,"deviceIds":["phone","tablet"]},{"id":"camera","name":"Camera replacement","description":"Blurry, black or cracked lens","basePrice":99,"turnaroundHours":4,"warrantyMonths":12,"deviceIds":["phone"]},{"id":"keyboard","name":"Keyboard replacement","description":"Dead or sticky keys","basePrice":119,"turnaroundHours":24,"warrantyMonths":6,"deviceIds":["laptop"]},{"id":"hdmi-port","name":"HDMI port repair","description":"No picture or damaged port","basePrice":119,"turnaroundHours":24,"warrantyMonths":6,"deviceIds":["console"]},{"id":"fan-clean","name":"Fan clean and thermal paste","description":"Overheating or loud fan","basePrice":59,"turnaroundHours":24,"warrantyMonths":3,"deviceIds":["laptop","console"]},{"id":"data-recovery","name":"Data recovery assessment","description":"Photos and files from a dead device","basePrice":149,"turnaroundHours":72,"warrantyMonths":0,"deviceIds":[]},{"id":"board-level","name":"Board-level repair","description":"No power, liquid damage, microsoldering","basePrice":179,"turnaroundHours":72,"warrantyMonths":3,"deviceIds":[]}]';

    /** @var string JSON list of extras */
    public string $extrasJson = '[{"id":"screen-protector","name":"Tempered glass screen protector","description":"Fitted before collection","price":15},{"id":"case","name":"Protective case","description":"Shockproof case for your model","price":25},{"id":"data-backup","name":"Data backup service","description":"We back up your device before repair","price":35},{"id":"loan-phone","name":"Loan phone while yours is repaired","description":"Basic loan handset, subject to availability","price":20}]';

    public string $backupText = 'Please back up your data before repair. '
        . 'Never send us your passcode — we will ask you to unlock the device '
        . 'at check-in if testing needs it.';

    public string $termsText = 'Enquiries only — the final price is confirmed after '
        . 'inspection, and no payment is taken on this site. The deposit shown is '
        . 'payable to confirm once we reply. Please quote your enquiry reference.';

    public function rules(): array
    {
        return [
            [['businessName', 'currencySymbol', 'currencyCode'], 'required'],
            [['currencyCode'], 'string', 'length' => 3],
            [['leadTimeDays'], 'integer'],
            [[
                'diagnosticFee', 'diagnosticWaivedAbove', 'multiRepairDiscountPercent',
                'expressSurchargePercent', 'mailInFee', 'calloutFee', 'freeCalloutAbove',
                'depositPercent', 'taxPercent',
            ], 'number'],
            [['devicesJson'], 'validateJsonConfig'],
        ];
    }

    public function validateJsonConfig(string $attribute): void
    {
        $jsonFields = [
            'devicesJson' => 'Devices must be a JSON list of device objects.',
            'repairsJson' => 'Repairs must be a JSON list of repair objects.',
            'extrasJson' => 'Extras must be a JSON list of extra objects.',
            'blackoutDatesJson' => 'Blackout dates must be a JSON list of dates, e.g. ["2026-12-25"].',
        ];
        foreach ($jsonFields as $field => $message) {
            if (!is_array(json_decode($this->$field, true))) {
                $this->addError($attribute, $message);
                return;
            }
        }
        foreach (RepairQuoteDesk::validateConfig($this->toConfig()) as $error) {
            $this->addError($attribute, $error);
        }
    }

    /** Config array consumed by RepairQuoteDesk and the frontend widget. */
    public function toConfig(): array
    {
        return [
            'businessName' => $this->businessName,
            'currencySymbol' => $this->currencySymbol,
            'currencyCode' => strtoupper($this->currencyCode),
            'whatsappNumber' => $this->whatsappNumber,
            'contactEmail' => $this->contactEmail,
            'leadTimeDays' => $this->leadTimeDays,
            'diagnosticFee' => $this->diagnosticFee,
            'diagnosticWaivedAbove' => $this->diagnosticWaivedAbove,
            'multiRepairDiscountPercent' => $this->multiRepairDiscountPercent,
            'expressSurchargePercent' => $this->expressSurchargePercent,
            'mailInFee' => $this->mailInFee,
            'calloutFee' => $this->calloutFee,
            'freeCalloutAbove' => $this->freeCalloutAbove,
            'depositPercent' => $this->depositPercent,
            'taxPercent' => $this->taxPercent,
            'blackoutDates' => json_decode($this->blackoutDatesJson, true) ?: [],
            'backupText' => $this->backupText,
            'termsText' => $this->termsText,
            'devices' => json_decode($this->devicesJson, true) ?: [],
            'repairs' => json_decode($this->repairsJson, true) ?: [],
            'extras' => json_decode($this->extrasJson, true) ?: [],
        ];
    }
}
