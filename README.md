# Magento Inventory support for the order reservation module

This package is the Magento Inventory (MSI) half of [`hyva-themes/magento2-inventory-order-reservation`](https://github.com/hyva-themes/magento2-inventory-order-reservation). It installs on any store, and it is active only where Magento Inventory is installed.

The two packages share the work:

- **The core module** keeps a small table of what each order created through the API still owes in stock, and makes sure that stock is taken exactly once.
- **This package** does the actual writing on an MSI store. It places the `order_placed` reservation, and it teaches Magento's own repair commands about the orders the core is still working on.

Without this package, the core module only knows how to deduct the legacy stock item.

## Installation

### Everything in one step

[`hyva-themes/magento2-api-gaps`](https://github.com/hyva-themes/magento2-api-gaps) installs this package, the core module and the packages for bundles, configurables and custom options. It works on any store, with or without MSI:

```sh
composer require hyva-themes/magento2-api-gaps
bin/magento setup:upgrade
```

### This package alone

```sh
composer require hyva-themes/magento2-inventory-order-reservation hyva-themes/magento2-inventory-order-reservation-msi
bin/magento setup:upgrade
```

The package requires the core module at `^0.1`. It works on Magento 2.4.7 and higher. It doesn't need Hyvä POS: any project that creates orders through Magento's API can use it.

### A store without MSI

The package installs on a store without MSI too, so one set of packages fits every store. There it does nothing: the module is only registered with Magento when the MSI modules it uses are installed. Those are `Magento_InventorySales`, `Magento_InventoryReservations`, `Magento_InventoryCatalog`, `Magento_InventoryConfiguration` and `Magento_InventoryReservationCli`.

This also holds when MSI was removed through a Composer `replace`, for example with `yireo/magento2-replace-inventory`. The package looks for the modules' code, not for what Composer lists.

To see whether the module is active:

```sh
bin/magento module:status Hyva_InventoryOrderReservationMsi
```

On a store without MSI, Magento answers `Module does not exist`. Once you add MSI later, run `bin/magento setup:upgrade` and the module is there.

If the MSI code is installed but its modules are disabled, this module is registered and stays idle. The core module then works without MSI.

Before you disable the MSI modules on a store, note what Magento does next: at the next `setup:upgrade` it drops the tables of disabled modules. Their stock data is then gone when you enable them again.

## What it does

### It places the reservation

When the core handles an order, this package writes the `order_placed` reservation for it: one row per sku, with Magento's own metadata, as the checkout would write it.

There is one difference. The rows go to **the stock the order was recorded on**, not to the stock the website is mapped to today. Magento's own placement service always takes the stock from the current website mapping. So the package builds the rows itself and hands them to Inventory's writer, `AppendReservationsInterface`. Inventory's own plugin on that writer still applies, so products with "manage stock" off are skipped as usual.

The quantity is what the order still owes by Magento's own rule, not what was ordered. If the order was shipped, canceled or partly compensated by hand before this ran, those rows are already there and are not placed again.

### It decides per sku what still needs doing

Before it writes, the package looks at every stock that matters for a sku:

- the stock the order was recorded on,
- the stock the website sells from now,
- any stock that already holds a row for this order and sku.

Then one of these applies:

| What it finds | What it does |
|---|---|
| Nothing is missing anywhere | The sku is done. Nothing is written. |
| The only thing missing is on the recorded stock | It places it there. |
| Something is missing on another stock, or the recorded stock holds more than the order owes | It refuses the sku and says which stock is off by how much. |
| The product was renamed since the order was recorded | See [A renamed product](#a-renamed-product). |
| A reservation names only the order number, and several stores have an order with that number | See [An order number that isn't unique](#an-order-number-that-isnt-unique). |

For a refused sku, `inventory:order-reservation:list` shows the reason. A manual compensation on the stock it names fixes it.

### Why it refuses and doesn't guess

The package only writes to the recorded stock, and only downward. Say the website was moved to another stock between the order and its handling, or a shipment was split over two stocks. Completing the order on today's mapping would hide that difference. Refusing keeps it visible until someone compensates it.

The other skus of the same order are still placed in the same run.

### A renamed product

A product's sku can change in the catalog after the order was recorded. What happens depends on **Synchronize with Catalog** (Stores > Configuration > Catalog > Inventory > Stock Options).

With the setting on, Magento Inventory moves every reservation of the old sku to the new one, through its `inventory.reservations.update` queue consumer.

- **Once no reservation of the order is left under the old sku**, the package treats the sku as the new one. It reads what remains and places it under the new sku. A manual compensation for it is made under the new sku too.
- **While a reservation of the order is still under the old sku** (the consumer hasn't run), or **with the setting off**, the package refuses that sku and its compensations. The reason names the next step: start the consumer and run the order again, or turn the setting on.
- **If the reservations never move** (the product was renamed while the setting was off), `inventory:order-reservation:settle` closes the row.

### An order number that isn't unique

A reservation can name only an order's number, without the order's id. When orders of several stores carry that number, the reservation can't be assigned to one of them. Counting it for none could reserve the quantity twice.

The package refuses that sku, and a compensation for it. `inventory:order-reservation:settle` closes the row.

Magento's own writers always name the order's id, so this only happens with reservations from third-party code.

## Magento's repair commands

Magento ships `inventory:reservation:list-inconsistencies` and `inventory:reservation:create-compensations`. This package hooks into both.

### The listing

The listing leaves out skus the core still has to handle. They are not inconsistencies for a merchant to fix; they are work the module hasn't done yet. Other skus of the same order stay listed as normal.

### A manual compensation

A manual compensation for an order the core knows about is checked first. That holds whether it comes from the command or from your own code calling `AppendReservationsInterface`. Under the order's lock:

1. **The sku's row is looked at.** A refused or done row is judged right away. For an owed row, the core's own handling runs first. If the row is still owed after that, the compensation is refused as pending. That happens, for example, when this package was not installed when the order came in and still isn't.
2. **The request is checked against what the order still owes** on the stock it names:

   | The request | Result |
   |---|---|
   | The order is already balanced | Nothing is written and the command gets an error. |
   | The right amount, or part of it | Written. |
   | The wrong direction, too much, or a sku the order doesn't have | Refused, with the current numbers. |

3. **A refused row becomes done** once nothing is missing on any stock that matters for it.

### What you see

- Refusals and failures reach the caller as `CouldNotSaveException`. The command prints them and exits non-zero.
- If anything fails inside the lock, the transaction is rolled back and nothing is written.
- For rows that were written, the package prints a few notes under Magento's output: how much is still owed after a partial compensation, and whether the core's handling ran first.
- It warns when "Decrease Stock When Order is Placed" is off. Magento then drops every row after printing it as compensated.

### Known gap

A compensation for a product with "manage stock" off is dropped by Magento's own plugin before this package sees it, and Magento says nothing about it. That can't be improved from the outside.

### Magento's reservation cleanup

Magento's cleanup deletes balanced reservation rows. The package never reads those rows to decide whether an order was handled. The core's own table decides that.

## Working on the module

Every class in this package names the MSI interfaces it needs in its constructor. The module is sequenced after the MSI modules. `registration.php` registers it only where they are installed, through `Registration\MagentoInventory`.

### Unit tests

They run against a Magento vendor directory that has MSI installed. The core module comes from that vendor directory, or from a checkout next to this package (`../magento2-inventory-order-reservation`).

```sh
MAGENTO_VENDOR_PATH=/path/to/magento/vendor/autoload.php php phpunit-10.phar
```

Magento's factories and extension classes are generated on the fly, the way Magento's own unit test framework does it.

### Integration tests

They run inside a development store that has both packages installed. They reuse the core's store fixture, `StoreCase`, place real orders for one sku and put its stock back afterwards. Run them from the package directory inside the store:

```sh
MAGENTO_ROOT=/var/www/html php phpunit-10.phar -c phpunit.integration.xml.dist
```

## License

This package is dual-licensed under the Open Software License (OSL 3.0) and the Academic Free License (AFL 3.0). You may choose either license.

- Copyright © 2026-present Hyvä Themes. All rights reserved.
- OSL 3.0 text: `LICENSE.txt` or http://opensource.org/licenses/osl-3.0.php.
- AFL 3.0 text: `LICENSE_AFL.txt` or http://opensource.org/licenses/afl-3.0.php.
