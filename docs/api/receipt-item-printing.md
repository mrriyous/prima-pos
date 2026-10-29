# Receipt item printing

Sale receipts and generated reprints use two rows per item:

```text
{Name} {short unit}
{quantity}x {unit price}  {gross line amount}
```

Item discounts remain directly below these rows. Receipt discounts remain in the totals section. Long names wrap within the selected printer width (32 characters for 58 mm; 48 for 80 mm).

The cashier sale-item response includes additive fields `sku`, nullable `barcode`, and `unit_abbreviation`. Existing `unit` remains unchanged. The web sale detail provides the same additional abbreviation field and already includes SKU and barcode. Clients prefer `unit_abbreviation`, with `unit` as a compatibility fallback. Unit price comes from the sale item snapshot. Barcodes and SKUs are not printed.

The cashier's newly completed sales use the cart product's short unit and the cart item's unit price. Stored receipt text remains an immutable record of the original print and retains its original layout.
