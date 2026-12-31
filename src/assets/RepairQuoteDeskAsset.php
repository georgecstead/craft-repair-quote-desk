<?php

namespace georgecstead\repairquotedesk\assets;

use craft\web\AssetBundle;

class RepairQuoteDeskAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->css = ['repair-quote-desk.css'];
        $this->js = ['repair-quote-desk.js'];
        parent::init();
    }
}
