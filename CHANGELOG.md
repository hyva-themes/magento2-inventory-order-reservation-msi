# Changelog

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/).

---

## 0.1.2 (2026-12-12)

### Fixed
* A component of a bundle is read where Magento books each of its quantities. A bundle with a dynamic price is a dummy line for the money: each invoice and each credit memo enters the bundle line at its whole quantity, and a cancellation writes nothing on it, so the components are invoiced, canceled and refunded on their own lines. A fixed-price bundle is the reverse: the bundle line is invoiced, canceled and refunded, and its components follow it. The remaining inconsistency took the canceled, invoiced and refunded quantities from the bundle line or the component by how the bundle ships, as Magento's `inventory:reservation:list-inconsistencies` does, and read these orders wrong:
    * Two dynamic-price bundles of one A each, not shipped, a credit memo for one A: read as owing no A where one is still owed. The registration refused the sku as reserved past what the order owes, and the compensation `inventory:reservation:create-compensations` proposes for it was accepted, which left salable stock too high.
    * Two dynamic-price bundles of one virtual V each, shipped together, one V invoiced: read as owing no V where one is still owed, with the same outcome.
    * Two dynamic-price bundles shipped together, one A invoiced and the rest canceled: read as owing two A where the order owes one, so the registration placed one A too many.
    * Two fixed-price bundles shipped separately, one invoiced and the rest canceled: read as owing two A where the order owes one, with the same outcome.

  A component of a dynamic-price bundle now keeps its own canceled, invoiced and refunded quantities; a component of a fixed-price bundle and a configurable's child take the parent's, in proportion to the quantities ordered, however the bundle ships. Shipped quantities still follow the shipment type: the bundle line for a bundle that ships together, each component for one that ships separately. A plain line is read as before. For these orders the package differs from Magento's listing on purpose: the listing still shows the inconsistency, and the coordinated compensation refuses the compensation it proposes as already balanced.

## Unreleased

### Fixed
* A reservation row naming an order entity id counts for that order only. Rows were matched on the entity id or the increment id, and Magento keeps increment ids unique per store only, so an order of another store with the same increment id had this order's reservation counted as its own and ended balanced with none written. A row naming no entity id is matched by its increment id only while a single order carries it; when several do, the sku is refused, for the registration and for a compensation, instead of being registered as if the row were not there, which could reserve the quantity twice.
* A row whose product the catalog renamed after the order was recorded was read as owing nothing and marked balanced with no reservation written. It is now read under the catalog's sku once Magento Inventory moved the order's reservations there (Synchronize with Catalog on, its `inventory.reservations.update` consumer run, no reservation of the order left under the recorded sku): placed under the new sku, and a coordinated compensation found and judged under it. While a reservation of the order is still under the recorded sku, or with the setting off, the row and its compensations are refused with a reason that names the next step (start the consumer and run the order again, or turn the setting on; `inventory:order-reservation:settle` when the reservations never move). The remaining inconsistency of a row is read on the lines of the product the row was recorded for, whatever the catalog calls it now.
* The lookup of the stocks that hold rows for an order and sku names the stocks that hold reservations (read off the same index), so it reads the reservation table through its index (`stock_id`, `sku`, `quantity`) instead of scanning it, inside the order's lock.
* What an order owes is read per product, as Magento's placement resolves a line (`GetSkuFromOrderItem`) and as the core recorded the row: the catalog's sku and type for the line's product id. A grouped product's child (line type `grouped`, which Inventory does not manage) and a product with custom options (a line sku such as `SHIRT-engr`) were read as owing nothing, so their registration ended balanced with no reservation written, and a compensation for them was refused as already balanced.

### Changed
* The reads a registration and a compensation repeated per row and per stock inside the order's lock (whether the order number is unique, the stocks holding reservations, the catalog's sku and type per product) are read once per registration and once per judgement, and again after a compensation writes.
* `composer.json` aliases `dev-main` as `0.1.x-dev`, the series the package requires the core at.

## 0.1.0 (2026-10-28)

### Added
* The package: the Magento Inventory half of `hyva-themes/magento2-inventory-order-reservation`, as its own module sequenced on the Inventory modules, so every constructor names the Inventory interface it needs and a store without Inventory never installs it. It holds the inventory handler (the `order_placed` reservation for what each sku still owes), the coordinated compensation and the three plugins on Magento's repair tools: the compensation writer, the inconsistency listing and the compensation command.
* The handler answers for each owed sku (placed, balanced, or refused with the reason and what remains per stock), so the core completes rows one by one; a surplus refuses its row while the order's other rows are placed in the same run. The coordinated compensation reads the named sku's row first: a refused or done row is judged without registering the order's other rows, an owed row has the registration run first and is refused as pending when it is still owed then. The inconsistency listing leaves out the skus the core still owes and keeps an order's other skus.
* The placement is written on the stock the order was recorded on: the handler builds the rows Magento's placement service would build (the reservation builder, the stock id the obligation carries, Magento's metadata and product-type filter) and appends them through Inventory's writer in one call, instead of asking the service, which resolves the stock from the website's mapping of the day.
* Completion is decided per row over every stock that matters to it (the recorded stock, the stock the website sells from now, every stock holding a row for the order and sku), with the order's expectation counted on the current stock only, as Magento's listing counts it: nothing remains, balanced; a lack on the recorded stock alone, placed there; anything elsewhere or a surplus, refused naming each stock and its remainder for a compensation there. The coordinated compensation is judged on the stock it names, a stock the order has nothing to do with being balanced there, and settles a refused row when nothing remains on any stock.
* The package conflicts with `yireo/magento2-replace-inventory`: a store that removed Inventory through it satisfies the package's Inventory requirements on paper and would install it, then fail to compile; Composer refuses the install there instead.
