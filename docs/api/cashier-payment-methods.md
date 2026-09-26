# Cashier App API: Payment Methods

This document is the contract between the PrimaPOS server and the Flutter cashier app for payment methods. The store admin manages payment methods in the web app under **Pengaturan > Pembayaran**. The cashier app must download that catalog, render it at checkout, capture the fields each method asks for, and send the captured values with every sale.

All paths are relative to the server base URL, for example `https://toko.example.com`. All request and response bodies are JSON. Timestamps are ISO 8601 with an offset.

## Business rules the app must respect

- **Tunai (code `cash`) always exists.** The admin cannot edit, deactivate, or delete it. It is the only method with `affects_cash_drawer: true`. It never has fields.
- **Only drawer methods take cash.** When `affects_cash_drawer` is `true`, show the "Uang diterima" input and the change ("Kembalian"). For every other method, the amount paid equals the sale total. Do not ask for a received amount and do not show change.
- **Fields are defined by the admin.** Each method has zero to eight fields. Each field is either required or optional. The app must not hardcode QRIS or Transfer fields.
- **`code` is the stable identifier.** It never changes after a method is created. `name` and field `label` can be renamed at any time. Always send `code` and field `key` to the server, never the display text.
- **Methods can disappear.** The admin can deactivate or archive any method except Tunai. The catalog only contains active methods.

## Authentication

The payment method catalog only needs device authentication, so the app can download it right after device assignment and before any cashier logs in.

| Header | Value |
| --- | --- |
| `X-POS-Machine` | POS machine code, for example `POS-01` |
| `X-Device-Token` | Device token from device assignment |
| `X-Device-ID` | Installation ID used during device assignment |
| `Accept` | `application/json` |

The sale endpoints (`/api/cashier/...`) also need `Authorization: Bearer <cashier session token>`.

Authentication failures return HTTP 401 with a machine-readable `code`:

```json
{ "code": "device_assignment_invalid", "message": "Akses perangkat tidak valid. Masukkan kembali kode perangkat." }
```

| `code` | Meaning | App action |
| --- | --- | --- |
| `device_assignment_invalid` | Token, machine code, or installation ID does not match | Send the user to the device assignment screen |
| `device_assignment_expired` | Device token expired | Show "Hubungi admin toko" and send the user to device assignment |
| `cashier_session_invalid` | Cashier session expired or revoked (cashier endpoints only) | Send the user to cashier login |

## Endpoint: get the payment method catalog

```
GET /api/payment-methods
```

### Request headers

Device headers from the table above, plus the optional:

| Header | Value |
| --- | --- |
| `If-None-Match` | The `ETag` from the last successful response, sent exactly as received, including the double quotes |

### Response 200

Returned on first download, or when the catalog changed since the version in `If-None-Match`.

Response headers include `ETag: "<version>"`.

```json
{
  "version": "3f1c9a0e0d4b8f7e2a6c5b1d9e8f7a6b5c4d3e2f1a0b9c8d7e6f5a4b3c2d1e0f",
  "generated_at": "2026-09-24T10:15:00+07:00",
  "payment_methods": [
    {
      "id": 1,
      "code": "cash",
      "name": "Tunai",
      "affects_cash_drawer": true,
      "sort_order": 1,
      "fields": []
    },
    {
      "id": 2,
      "code": "qris",
      "name": "QRIS",
      "affects_cash_drawer": false,
      "sort_order": 2,
      "fields": [
        { "key": "referensi", "label": "Referensi", "required": true }
      ]
    },
    {
      "id": 3,
      "code": "transfer",
      "name": "Transfer",
      "affects_cash_drawer": false,
      "sort_order": 3,
      "fields": [
        { "key": "referensi", "label": "Referensi", "required": true },
        { "key": "bank_pengirim", "label": "Bank pengirim", "required": false }
      ]
    },
    {
      "id": 4,
      "code": "edc_bca",
      "name": "EDC BCA",
      "affects_cash_drawer": false,
      "sort_order": 4,
      "fields": [
        { "key": "approval_code", "label": "Approval code", "required": true }
      ]
    }
  ]
}
```

| Property | Type | Notes |
| --- | --- | --- |
| `version` | string | SHA-256 of the catalog. Changes whenever anything the app renders changes. Same value as the `ETag` header without quotes. |
| `generated_at` | string | Server time of this response. Informational only. |
| `payment_methods` | array | Active methods only, already in display order. Render them in array order. |
| `payment_methods[].id` | integer | Server ID. Informational; do not send it in sales. |
| `payment_methods[].code` | string | Stable identifier, `[a-z0-9_]`, at most 40 characters. Send this in `payment.method`. |
| `payment_methods[].name` | string | Display name for buttons and receipts. |
| `payment_methods[].affects_cash_drawer` | boolean | `true` only for Tunai. Controls received-amount input, change, and the Shift cash drawer. |
| `payment_methods[].sort_order` | integer | Informational; the array is already sorted. |
| `payment_methods[].fields` | array | Zero to eight fields in display order. |
| `fields[].key` | string | Stable per method, `[a-z0-9_]`. Use as the key in `payment.fields`. |
| `fields[].label` | string | Display label for the input. |
| `fields[].required` | boolean | When `true`, block checkout until the cashier enters a value. |

### Response 304

Returned when `If-None-Match` matches the current version. The body is empty. Keep using the cached catalog.

### Other responses

HTTP 401 with one of the device `code` values above.

## Sync strategy

Checkout must never wait on the network. The app keeps the last catalog locally and refreshes it in the background.

1. **Persist** the full 200 response body (including `version`) in local storage. Replace it atomically on each new 200 response.
2. **Refresh** with `If-None-Match` at these moments:
   - after device assignment succeeds,
   - on app start,
   - after cashier login,
   - before opening a Shift,
   - when connectivity returns after being offline,
   - every 5 minutes while the app is in the foreground and online.
3. **Do not refresh in the middle of a checkout.** If a new catalog arrives while the payment sheet is open, apply it after the sheet closes.
4. **First-run fallback.** If the app has never downloaded a catalog and is offline, offer only Tunai (`code: cash`, `affects_cash_drawer: true`, no fields). Never invent QRIS or Transfer offline.
5. **Selected method removed.** If the cashier's selected method is missing from a newly applied catalog, reset the selection to Tunai.

## Checkout behavior in the app

For the selected method:

1. If `affects_cash_drawer` is `true`, show "Uang diterima" and "Kembalian". Block payment when the received amount is below the total.
2. Otherwise, hide the received amount. The app sends `amount_received` equal to the sale total.
3. Render one text input per entry in `fields`, in order, labeled with `label`. Mark required inputs visually.
4. Trim each value. Block payment while any required field is empty. Limit each value to 150 characters.
5. Validate against the catalog that was active when the cashier pressed pay, and store that method snapshot with the local sale (see below).

## Recording the sale: `payment` in `POST /api/cashier/sales/sync`

The existing sale sync endpoint carries the payment. Only the `payment` object is described here; the rest of the payload is unchanged.

```
POST /api/cashier/sales/sync
Authorization: Bearer <cashier session token>
```

```json
{
  "client_receipt_id": "UTAMAPOS012609240007",
  "invoice_number": "UTAMAPOS012609240007",
  "shift_id": 12,
  "cashier_id": 5,
  "occurred_at": "2026-09-24T10:21:43+07:00",
  "items": [
    { "product_id": 9, "product_unit_id": 14, "barcode": "8991001001", "quantity": 2, "discount_mode": "amount", "discount_value": 0 }
  ],
  "discount": { "mode": "amount", "value": 0 },
  "payment": {
    "method": "transfer",
    "fields": {
      "referensi": "TRX-889120",
      "bank_pengirim": "BCA"
    },
    "amount_received": 25000
  }
}
```

| Property | Type | Rules |
| --- | --- | --- |
| `payment.method` | string, required | Method `code` from the catalog. At most 40 characters. |
| `payment.fields` | object, optional | Map of field `key` to entered value. Each value is a string of at most 150 characters. Omit keys, or send empty strings, for optional fields the cashier left empty. Send `{}` or omit the object for Tunai. |
| `payment.amount_received` | number, required | Cash handed over for drawer methods. For all other methods, send the sale total; the server records the total as paid anyway. |
| `payment.reference` | string, optional, deprecated | Legacy single reference. Only used when `fields` is empty, in which case it fills the method's first field. New app code should send `fields` and omit `reference`. |

Unknown keys in `payment.fields` are ignored. Values are trimmed by the server.

### Success response

```json
{ "message": "Penjualan tersinkron.", "sale_id": 812, "invoice_number": "UTAMAPOS012609240007" }
```

### Retries and idempotency

The server deduplicates on `client_receipt_id`. If the response was lost, resend exactly the same payload; the server returns the original `sale_id`. This keeps working even if the admin renamed the method or its field labels in between.

Never change `payment` when retrying the same `client_receipt_id`. A different payload with the same `client_receipt_id` is rejected with a 422 error on `idempotency_key`.

### How the server treats offline sales

The money was already collected when the sale happened, so the server does not reject a synced sale because the admin changed payment settings afterward.

| Situation at sync time | Server behavior |
| --- | --- |
| Method is active and unchanged since `occurred_at` | Required fields are enforced. Missing values return 422. |
| Method was edited, deactivated, or archived after `occurred_at` | Accepted. Required fields are not enforced; whatever values were sent are stored. |
| Method code never existed | Rejected with 422 on `payment_method`. |

The app should still enforce required fields at checkout. Server leniency only covers settings that changed while the sale waited in the offline queue.

### Validation errors (HTTP 422)

Standard Laravel format:

```json
{
  "message": "Referensi wajib diisi.",
  "errors": {
    "payment_fields.referensi": ["Referensi wajib diisi."]
  }
}
```

| Error key | Meaning | App action |
| --- | --- | --- |
| `payment_method` | The code never existed on the server (typo or catalog from another store) | Keep the sale in the queue, flag it for supervisor review, refresh the catalog |
| `payment_fields.<key>` | Required field empty, or value longer than 150 characters | Show the message next to that field; for queued sales, flag for review |
| `payment.fields.<key>` | Value was not a string or exceeded 150 characters at request validation | Fix the payload; this indicates an app bug |
| `amount_received` | Cash received is below the total | Only possible for drawer methods |
| `idempotency_key` | Same `client_receipt_id` resent with a different payload | App bug; never mutate a queued sale |

Never silently drop a queued sale on a 422. It represents real money and stock movement.

## Sale history: `GET /api/cashier/sales`

Each sale in the response includes these payment properties, for history and receipt reprint:

```json
{
  "payment_method": "transfer",
  "payment_label": "Transfer",
  "payment_reference": "TRX-889120",
  "payment_fields": [
    { "key": "referensi", "label": "Referensi", "value": "TRX-889120" },
    { "key": "bank_pengirim", "label": "Bank pengirim", "value": "BCA" }
  ]
}
```

| Property | Notes |
| --- | --- |
| `payment_method` | Method code at the time of sale |
| `payment_label` | Method name at the time of sale; stays correct if the method is later renamed or archived |
| `payment_reference` | First captured value, or `null`. Kept for older screens. |
| `payment_fields` | Captured fields with the labels as they were at the time of sale. Empty optional fields are omitted. Empty array for Tunai. |

## Receipt printing

Print the method `name` from the snapshot stored with the local sale. For each captured field with a non-empty value, print one line `label: value` below the payment method line. Tunai prints received amount and change as before. Reprints from history use `payment_label` and `payment_fields` from the server.

## Local data the app should store

Catalog cache:

```
payment_catalog { version, generated_at, methods_json }
```

Per queued sale, store a snapshot so receipts and retries do not depend on the current catalog:

```
payment_method_code
payment_method_name
payment_affects_cash_drawer
payment_fields_json      // [{ key, label, value }] as captured at checkout
amount_received
```

Build the `payment.fields` map from `payment_fields_json` when syncing.

## Acceptance checklist for the app

- [ ] Catalog downloads after device assignment without a cashier session.
- [ ] Subsequent refreshes send `If-None-Match` and handle 304 without rewriting storage.
- [ ] Checkout works offline from the cached catalog; first run offline shows Tunai only.
- [ ] Methods render in server order with admin-defined names; no hardcoded QRIS or Transfer fields.
- [ ] Received amount and change are shown only when `affects_cash_drawer` is `true`.
- [ ] Required fields block payment; optional fields do not.
- [ ] Sales send `payment.method` as the code and `payment.fields` keyed by field `key`.
- [ ] A renamed or deactivated method on the server does not break syncing of already-queued sales.
- [ ] Retries resend the identical payload for the same `client_receipt_id`.
- [ ] A 422 on sync keeps the sale queued and visible for review.
- [ ] Receipts and reprints show captured fields as `label: value` lines.
