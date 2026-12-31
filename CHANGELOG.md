# Release Notes for Repair Quote Desk

## 1.0.0 - 2026-12-31

### Added
- Repair enquiry widget (`craft.repairQuoteDesk.render()`) for phone,
  laptop, tablet and console repair shops: device and exact-model
  select, repair checkboxes filtered by device, extras with quantities,
  drop-off / mail-in / call-out, express toggle, preferred date, notes
  and a data-backup confirmation — without Craft Commerce or any
  repair-shop SaaS subscription.
- Model-accurate pricing: each model carries a price multiplier and any
  repair can carry exact per-model price overrides (a screen price
  depends on the exact model). Multiple repairs get a multi-repair
  discount on each additional repair, the diagnostic fee is waived above
  a threshold, call-out can be free above a threshold, express adds a
  surcharge and halves the turnaround, and the enquiry shows the longest
  turnaround and shortest warranty of the selected repairs, plus a
  deposit/balance split and optional tax. Lead time and blackout dates
  are enforced.
- Live summary with a deterministic enquiry reference and WhatsApp /
  email / print enquiry buttons. The plugin takes no payment and books
  no repair — the shop confirms the fault and final price after
  inspection, and never asks for a passcode. No visitor data stored, no
  external requests; dependency-free JS mirrors the tested PHP logic.
- Control-panel settings with validated JSON for devices/models,
  repairs, extras and blackout dates.
- Server-side `craft.repairQuoteDesk.quote()` and `config()` for custom
  templates, with identical validation to the widget.
