<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\InventoryOrderReservationMsi\Test\Unit;

use Hyva\InventoryOrderReservationMsi\Model\PackageVersion;
use PHPUnit\Framework\TestCase;

/**
 * The version the package's code names is the release at the top of its changelog, so the two cannot drift.
 */
class PackageVersionTest extends TestCase
{
    public function testSourceVersionIsTheChangelogsLatestRelease(): void
    {
        $changelog = file_get_contents(__DIR__ . '/../../CHANGELOG.md');
        $this->assertIsString($changelog);
        $this->assertSame(1, preg_match('/^## (\d+\.\d+\.\d+)\b/m', $changelog, $heading));
        $this->assertSame($heading[1], PackageVersion::SOURCE_VERSION);
    }
}
