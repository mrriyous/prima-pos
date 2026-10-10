# PrimaPOS Engineering Guide

## Technical architecture

- Follow Aturya's architecture where applicable: validated Form Requests, thin controllers, transactional business logic in services, model accessors for derived values, API Resources for response shapes, and frontend API clients for mutations.
- Services live in domain folders under `app/Services/`: `Auth`, `Business`, `Catalog`, `Inventory`, `Pos`, `Sales`, `Shifts`, `Staff`, `Subscription`, plus `Mayar` for the payment gateway. Only cross-cutting helpers such as `TimezoneService` stay at the root. Do not add new services loose in `app/Services/`.
- Use `AppActivityLog` and `SoftDeletes` for persistent operational models unless there is a documented reason not to.
- Do not add database foreign-key constraints. Do not add `unique()` indexes. Soft-deleted rows must remain in the table, so uniqueness is enforced in application code among records without `deleted_at`.
- Keep user-facing interface copy primarily in Indonesian. Keep common retail terms such as POS and Shift untranslated when a forced Indonesian spelling would sound unnatural. Never use the spelling "sif". The inventory features are named Stock Receiving, Stock Adjustment, and Stock Opname in titles, navigation, breadcrumbs, and toasts (matching the cashier app); action verbs around them stay Indonesian, such as "Buat Penerimaan" or "Simpan Penyesuaian".
- Removing a record is always called "Hapus" in the interface (buttons, confirmations, toasts, activity log descriptions), even though it is a soft delete. Never show "Arsipkan", "arsip", or "diarsipkan" to users; `deleted_at` is an implementation detail they do not need to know.
- Routes, route names, file names, database columns, and code identifiers stay in English. Indonesian is only for text a person sees: labels, buttons, headings, validation messages, and toasts.
- Do not leave shared Vue files loose in `resources/js/components/`. Form controls go in `components/form/`, authentication widgets in `components/auth/`, app chrome in `components/layout/`, and dialogs in `components/modal/{Domain}/`. UI primitives stay in `components/ui/`.

## Design system

- `resources/css/app.css` is the single source of truth for color, radius, page spacing, cards, and form rhythm. Extend its tokens and generic `app-*` classes instead of repeating arbitrary values across pages.
- Do not invent feature-prefixed CSS classes such as `cashier-action-button` or `cashier-pay-method`. Compose Tailwind utilities, existing `app-*` layout classes, and UI primitives in feature pages. If a visual pattern is reused across pages, promote it to a generic `app-*` class in `app.css`.
- Emerald is the product's primary color. Use semantic utilities such as `bg-primary`, `text-primary`, `border-primary`, and `ring-primary`; do not introduce blue brand accents.
- Use the global layout classes `app-page`, `app-page-header`, `app-page-title`, `app-card`, `app-card-header`, `app-card-body`, `app-form-stack`, and `app-form-field`.
- Reuse the primitives under `resources/js/components/ui`. Do not style native inputs, selects, or buttons directly when a project primitive exists.
- Required fields use `<Label required>`. The red `*` comes from the Label primitive. Do not paste asterisk markup or `RequiredMark` on feature pages. Validation errors use `InputError`; spacing is `.app-input-error` / `.app-form-field`, not per-page `mt-*`.
- Use the shared `CurrencyInput` primitive for all editable monetary amounts. It displays Indonesian thousands separators while keeping the bound value numeric; do not rebuild money masking inside feature pages.
- Use the shared date-picker primitives for all date, range, month, and week controls. Keep the Indonesian locale and API-safe `yyyy-MM-dd` values; do not introduce native date inputs or feature-specific calendars.
- Form controls use an 11-unit height, rounded-lg corners, four-unit horizontal padding, subtle hover shadow, and emerald focus treatment. Buttons follow the shared size variants. Use Button `size="field"` (`h-11`) next to filter inputs so Cari/Reset align with search fields.
- Authenticated pages use the dark emerald Aturya-style sidebar. Active navigation has a subtle border and emerald icon tile; inactive navigation remains quiet.
- Default page spacing is `p-4 sm:p-6 lg:p-8` with `gap-6`. Cards and tiles use rounded corners and a border without shadows, including on hover. Reserve shadows for transient floating layers such as dropdowns, popovers, dialogs, and sticky overlays.
- The product is light theme only: never add `dark` on `html`, ignore system preference and appearance cookies, and do not expose a theme picker.
- Preserve visible keyboard focus, mobile behavior, and reduced-motion accessibility.
- Status pill and status labels must not use decorative colored dots. Communicate status through the label plus semantic text, border, and background colors; reserve dots for distinct structural uses such as timelines or unlabeled error indicators.
