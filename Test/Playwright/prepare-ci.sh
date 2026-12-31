#!/usr/bin/env bash
set -euo pipefail

php <<'PHP'
<?php
require 'app/bootstrap.php';

$objectManager = \Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$storeManager = $objectManager->get(\Magento\Store\Model\StoreManagerInterface::class);
if (count($storeManager->getStores()) > 1) {
    exit;
}

$defaultStore = $storeManager->getDefaultStoreView();
$store = $objectManager->get(\Magento\Store\Model\StoreFactory::class)->create();
$store->setData([
    'code' => 'second',
    'name' => 'Second Store View',
    'website_id' => $defaultStore->getWebsiteId(),
    'group_id' => $defaultStore->getStoreGroupId(),
    'is_active' => 1,
]);
$objectManager->get(\Magento\Store\Model\ResourceModel\Store::class)->save($store);
PHP

bin/magento cache:flush
