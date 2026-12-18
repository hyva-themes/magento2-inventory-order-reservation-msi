<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\InventoryOrderReservationMsi\Test\Unit\Registration;

use Composer\Autoload\ClassLoader;
use Hyva\InventoryOrderReservationMsi\Registration\MagentoInventory;
use PHPUnit\Framework\TestCase;

/**
 * The module registers only where the Magento Inventory modules it builds on are installed.
 */
class MagentoInventoryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hyva-msi-registration-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public function test_every_module_present_is_installed(): void
    {
        $inventory = new MagentoInventory(static fn (string $class): bool => true);

        self::assertTrue($inventory->isInstalled());
        self::assertSame([], $inventory->missingModules());
    }

    public function test_no_module_present_is_not_installed(): void
    {
        $inventory = new MagentoInventory(static fn (string $class): bool => false);

        self::assertFalse($inventory->isInstalled());
        self::assertSame(array_keys(MagentoInventory::MODULE_CLASSES), $inventory->missingModules());
    }

    public function test_one_module_missing_is_not_installed(): void
    {
        $cli = MagentoInventory::MODULE_CLASSES['Magento_InventoryReservationCli'];
        $inventory = new MagentoInventory(static fn (string $class): bool => $class !== $cli);

        self::assertFalse($inventory->isInstalled());
        self::assertSame(['Magento_InventoryReservationCli'], $inventory->missingModules());
    }

    public function test_modules_in_vendor_are_found_through_their_psr4_prefixes(): void
    {
        $loader = new ClassLoader();
        foreach (MagentoInventory::MODULE_CLASSES as $class) {
            $prefix = implode('\\', array_slice(explode('\\', $class), 0, 2)) . '\\';
            $dir = $this->root . '/vendor/' . strtolower(str_replace('\\', '-', trim($prefix, '\\')));
            $loader->addPsr4($prefix, $dir);
            $this->writeClassFile($dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php');
        }

        self::assertTrue(MagentoInventory::fromAutoloaders([[$loader, 'loadClass']])->isInstalled());
    }

    public function test_modules_in_app_code_are_found_through_the_stores_psr0_fallback(): void
    {
        // Magento's root composer.json maps "" to app/code/ (psr-0)
        $loader = new ClassLoader();
        $loader->add('', $this->root . '/app/code');
        foreach (MagentoInventory::MODULE_CLASSES as $class) {
            $this->writeClassFile($this->root . '/app/code/' . str_replace('\\', '/', $class) . '.php');
        }

        self::assertTrue(MagentoInventory::fromAutoloaders([[$loader, 'loadClass']])->isInstalled());
    }

    public function test_the_lookup_loads_no_class(): void
    {
        $loader = new ClassLoader();
        $loader->add('', $this->root . '/app/code');
        foreach (MagentoInventory::MODULE_CLASSES as $class) {
            // a file that would fail if it were included
            $file = $this->root . '/app/code/' . str_replace('\\', '/', $class) . '.php';
            mkdir(dirname($file), 0777, true);
            file_put_contents($file, "<?php\nthrow new \\LogicException('loaded');\n");
        }

        self::assertTrue(MagentoInventory::fromAutoloaders([[$loader, 'loadClass']])->isInstalled());
    }

    public function test_packages_replaced_or_absent_leave_no_file_to_find(): void
    {
        // a replaced package is in Composer's installed data but has no autoload rule and no files
        $loader = new ClassLoader();
        $loader->addPsr4('Magento\\Framework\\', $this->root . '/vendor/magento/framework');

        $inventory = MagentoInventory::fromAutoloaders([[$loader, 'loadClass']]);

        self::assertFalse($inventory->isInstalled());
        self::assertSame(array_keys(MagentoInventory::MODULE_CLASSES), $inventory->missingModules());
    }

    public function test_a_stale_class_map_entry_without_its_file_is_not_installed(): void
    {
        $loader = new ClassLoader();
        $map = [];
        foreach (MagentoInventory::MODULE_CLASSES as $class) {
            $map[$class] = $this->root . '/vendor/removed/' . hash('sha256', $class) . '.php';
        }
        $loader->addClassMap($map);

        self::assertFalse(MagentoInventory::fromAutoloaders([[$loader, 'loadClass']])->isInstalled());
    }

    public function test_a_second_composer_loader_that_finds_the_modules_counts(): void
    {
        $empty = new ClassLoader();
        $appCode = new ClassLoader();
        $appCode->add('', $this->root . '/app/code');
        foreach (MagentoInventory::MODULE_CLASSES as $class) {
            $this->writeClassFile($this->root . '/app/code/' . str_replace('\\', '/', $class) . '.php');
        }

        $autoloaders = [static fn (string $class) => null, [$empty, 'loadClass'], [$appCode, 'loadClass']];

        self::assertTrue(MagentoInventory::fromAutoloaders($autoloaders)->isInstalled());
    }

    public function test_without_a_composer_loader_the_autoloaders_answer(): void
    {
        // the test vendor has Magento Inventory, and its classes are autoloadable
        self::assertTrue(MagentoInventory::fromAutoloaders([])->isInstalled());
    }

    private function writeClassFile(string $file): void
    {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, "<?php\n");
    }
}
