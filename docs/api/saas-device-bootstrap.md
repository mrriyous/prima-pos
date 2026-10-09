# SaaS device bootstrap

The existing cashier device token remains the trust anchor. A token belongs to exactly one
`Business`, `Location`, and `PosMachine`; the device must not submit or choose those IDs itself.

## Initial assignment

`POST /api/device/assign`

```json
{
    "token": "K7M2QX9P",
    "installation_id": "stable-device-installation-id"
}
```

New tokens are 8 uppercase characters without look-alikes (`0/O`, `1/I/L`) and are accepted in
any case. Legacy `ppd_…` tokens remain valid and case-sensitive. Repeated failed device
authentication from one IP returns HTTP 429 with `code: too_many_attempts`.

The response now includes `business`, `location`, and `pos_machine`. Assignment returns HTTP 402
with `code: subscription_required` when the 14-day trial or paid subscription no longer permits
POS operations.

## Bootstrap and refresh

`GET /api/bootstrap` with the standard device headers:

- `X-POS-Machine`
- `X-Device-Token`
- `X-Device-ID`

The response contains the canonical business, location, machine, subscription, and payment-method
configuration. The device should replace its cached copies with this response. Product data remains
streamed from `GET /api/cashier/products/export` after cashier login so large catalogs do not make
bootstrap responses expensive. Each product line carries only the unit's main barcode; every active
barcode (including old packaging and supplier codes) is streamed separately from
`GET /api/cashier/products/barcodes/export` as `{"barcode", "product_unit_id"}` lines. The device
downloads both files and replaces its product and barcode copies together.

All cashier login, Shift, sale sync, history, refund, catalog, and payment queries are scoped from
the authenticated machine. IDs from another business or location resolve as not found.
