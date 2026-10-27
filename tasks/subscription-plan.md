# Subscription manual payment

- [x] Inspect current subscription, checkout, and verification paths; plan approved.
- [x] Replace checkout with private BCA transfer proof submission and status tracking.
- [x] Add operator review with atomic, idempotent activation and rejection reasons.
- [x] Refine subscription overview and payment page using existing design tokens.
- [x] Verify tenant isolation, validation, activation, proration, and frontend build.

Verified: 4 feature tests / 100 assertions, vue-tsc, production build; desktop visual inspection on local authenticated subscription and purchase pages. Migration applied locally. Operator verification is server CLI; no separate operator web panel exists.
