<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

use Hyva\InventoryOrderReservationMsi\Registration\MagentoInventory;
use Magento\Framework\Component\ComponentRegistrar;

// The package installs on any store. The module exists for Magento only where Magento Inventory is installed.
if (MagentoInventory::fromAutoloaders()->isInstalled()) {
    ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Hyva_InventoryOrderReservationMsi', __DIR__);
}
