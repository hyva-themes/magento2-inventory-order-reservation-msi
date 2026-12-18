<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\InventoryOrderReservationMsi\Registration;

use Composer\Autoload\ClassLoader;
use Magento\InventoryCatalog\Model\ResourceModel\GetProductTypesBySkus;
use Magento\InventoryConfiguration\Model\GetStockItemConfiguration;
use Magento\InventoryReservationCli\Model\GetSalableQuantityInconsistencies;
use Magento\InventoryReservations\Model\AppendReservations;
use Magento\InventorySales\Model\SalesEventToArrayConverter;

/**
 * Whether the Magento Inventory modules this module builds on are installed, read where
 * registration.php runs: on every request and command, before Magento boots.
 *
 * A module counts as installed when the autoloader can find the file of one of its classes.
 * The class is looked up, not loaded. A package removed through a Composer `replace`, or
 * not there at all, has no files, so it reads as missing; a module in app/code is found
 * through the store's own autoload rules.
 */
class MagentoInventory
{
    /**
     * One class of each Magento Inventory module the package builds on, by module. A ::class name is
     * resolved when the file is compiled; it does not load the class.
     */
    public const MODULE_CLASSES = [
        'Magento_InventorySales' => SalesEventToArrayConverter::class,
        'Magento_InventoryReservations' => AppendReservations::class,
        'Magento_InventoryCatalog' => GetProductTypesBySkus::class,
        'Magento_InventoryConfiguration' => GetStockItemConfiguration::class,
        'Magento_InventoryReservationCli' => GetSalableQuantityInconsistencies::class,
    ];

    /**
     * @param \Closure(string): bool $classFileExists whether the autoloader finds the file of a class
     */
    public function __construct(
        private readonly \Closure $classFileExists
    ) {
    }

    /**
     * Looks classes up through the Composer class loaders among the autoloaders, without loading them.
     *
     * @param callable[]|null $autoloaders the registered autoloaders when null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- registration.php has no object manager to ask
    public static function fromAutoloaders(?array $autoloaders = null): self
    {
        $autoloaders ??= spl_autoload_functions();
        return new self(static function (string $class) use ($autoloaders): bool {
            $composerLoaders = 0;
            foreach ($autoloaders as $autoloader) {
                if (is_array($autoloader) && $autoloader[0] instanceof ClassLoader) {
                    $composerLoaders++;
                    $file = $autoloader[0]->findFile($class);
                    // a class map entry is not checked by Composer; a removed package leaves no file.
                    // phpcs:ignore Magento2.Functions.DiscouragedFunction -- runs before Magento boots
                    if ($file !== false && is_file($file)) {
                        return true;
                    }
                }
            }
            // no Composer loader to ask: let the autoloaders there are answer
            return $composerLoaders === 0 && class_exists($class);
        });
    }

    /**
     * True when every module in MODULE_CLASSES is installed.
     */
    public function isInstalled(): bool
    {
        return $this->missingModules() === [];
    }

    /**
     * The modules of MODULE_CLASSES that are not installed.
     *
     * @return string[]
     */
    public function missingModules(): array
    {
        $missing = [];
        foreach (self::MODULE_CLASSES as $module => $class) {
            if (!($this->classFileExists)($class)) {
                $missing[] = $module;
            }
        }
        return $missing;
    }
}
