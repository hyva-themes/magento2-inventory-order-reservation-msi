<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\InventoryOrderReservationMsi\Model;

/**
 * The package's released version.
 *
 * Hyvä POS reads it to tell what the installed code can do: it is part of the code, so it holds for a
 * branch or path install too, which Composer records as dev-main. It is raised with every release, in
 * the same change as the release's heading in CHANGELOG.md.
 */
class PackageVersion
{
    public const SOURCE_VERSION = '0.1.2';
}
