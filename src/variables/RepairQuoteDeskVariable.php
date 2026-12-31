<?php

namespace georgecstead\repairquotedesk\variables;

use Craft;
use georgecstead\repairquotedesk\assets\RepairQuoteDeskAsset;
use georgecstead\repairquotedesk\Plugin;
use georgecstead\repairquotedesk\services\RepairQuoteDesk;
use Twig\Markup;

class RepairQuoteDeskVariable
{
    /** Full plugin config (devices, models, repairs, extras, fees). */
    public function config(): array
    {
        return Plugin::getInstance()->getSettings()->toConfig();
    }

    /**
     * Build a repair enquiry server-side, same logic as the widget.
     * This takes no payment and books no repair — the shop confirms the
     * fault and final price after inspection.
     *
     * {{ craft.repairQuoteDesk.quote({deviceId: 'phone',
     *    modelId: 'iphone-15-pro', repairIds: ['screen', 'battery'],
     *    preferredDate: '2027-01-10', backupConfirmed: true}) }}
     */
    public function quote(array $input = []): array
    {
        return RepairQuoteDesk::quote($this->config(), $input);
    }

    /**
     * Render the repair quote desk widget. Options: heading, intro, idPrefix.
     *
     * {{ craft.repairQuoteDesk.render() }}
     */
    public function render(array $options = []): Markup
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(RepairQuoteDeskAsset::class);
        $config = $this->config();

        $html = $view->renderTemplate('repair-quote-desk/widget', [
            'config' => $config,
            'heading' => $options['heading'] ?? 'Get a repair quote',
            'intro' => $options['intro'] ?? 'Choose your device, exact model and repairs, '
                . 'then send us the enquiry — we confirm the fault and final price after inspection.',
            'idPrefix' => $options['idPrefix'] ?? 'repair-quote-desk',
        ]);

        return new Markup($html, Craft::$app->charset);
    }
}
