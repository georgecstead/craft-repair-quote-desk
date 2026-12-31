# Repair Quote Desk for Craft CMS

A priced repair enquiry desk for phone, laptop, tablet and console repair
shops — **without Craft Commerce** and without a monthly repair-shop SaaS
subscription. Visitors pick their device and exact model, tick the
repairs they need, choose drop-off, mail-in or call-out, confirm their
data is backed up, and send you the enquiry by WhatsApp, email or print;
you confirm the fault and final price after inspection.

**Honest scope, up front:** this plugin takes **no payment**, books
**no repair**, stores **no visitor data** and makes **no external
requests**. It is a repair enquiry builder with correct model-accurate
maths — not a ticketing system, not a parts inventory and not a checkout.
If you need repair tickets, status tracking and a point of sale, you need
dedicated repair-shop software; if you quote repairs by phone, DM and
email today, this gives that process a proper front door at a one-time
price instead of a monthly fee.

Store price: **$39 + $15/yr** renewal on the Craft Plugin Store.

## Features

- **Exact-model pricing:** every model has a price multiplier, and any
  repair can carry exact per-model price overrides — because a screen
  price depends on the exact model, not just the device. The enquiry
  shows how each price was worked out.
- Repairs are **filtered by device** (no keyboard repairs offered for a
  phone), each with its own turnaround hours and warranty months. The
  enquiry shows the **longest turnaround** and **shortest warranty** of
  the selected repairs.
- **Multi-repair discount:** the most expensive repair is full price,
  each additional repair gets your discount percent (default 15%).
- **Diagnostic fee** (default $25) **waived above a threshold**
  (default repairs over $100), shown as its own line either way.
- **Drop-off / mail-in / call-out** with configurable fees; call-out can
  be free above a repairs threshold.
- **Express service:** surcharge percent on repairs (default 30%) with
  the turnaround halved.
- Extras with quantities (screen protector, case, data backup service,
  loan phone…), **deposit/balance split** (default 30% deposit), and
  optional tax percent.
- Lead time (minimum notice) and blackout dates for closed days.
- **Data-backup confirmation:** the visitor must tick that their data is
  backed up before the enquiry can be sent, with your own wording beside
  the checkbox — and the form never asks for a passcode.
- Deterministic enquiry reference (`RQ-20270110-A3C4`) the visitor can
  quote. The reference is **not** a booking.
- One-tap enquiry buttons: WhatsApp (`wa.me`), email (`mailto:`) and
  print — each hidden automatically when not configured.
- Control-panel settings with validated JSON for devices/models, repairs,
  extras and blackout dates, so agencies can version them in project
  config.
- Server-side `craft.repairQuoteDesk.quote()` with exactly the same
  rules as the frontend widget (PHP and JS logic are mirror-tested).
- Dependency-free frontend JS/CSS; all visitor text is rendered with
  `textContent`, never as HTML.

## Requirements

- Craft CMS 5.0+
- PHP 8.2+

## Installation

Install from the Craft Plugin Store, or with Composer:

```bash
composer require georgecstead/craft-repair-quote-desk
php craft plugin/install repair-quote-desk
```

## Setup

In **Settings → Plugins → Repair Quote Desk**, set your business name,
currency, WhatsApp number and/or contact email, lead time, diagnostic fee
and waiver threshold, multi-repair discount, express surcharge, mail-in
and call-out fees, deposit and tax percents, and devices, repairs and
extras as JSON:

```json
[
  {"id": "phone", "name": "Phone", "models": [
    {"id": "iphone-13", "name": "iPhone 13", "multiplier": 1},
    {"id": "iphone-15-pro", "name": "iPhone 15 Pro", "multiplier": 1.35}
  ]}
]
```

```json
[
  {"id": "screen", "name": "Screen replacement", "basePrice": 129,
   "turnaroundHours": 3, "warrantyMonths": 12,
   "deviceIds": ["phone", "tablet"],
   "priceOverrides": {"iphone-15-pro": 249}},
  {"id": "battery", "name": "Battery replacement", "basePrice": 69,
   "turnaroundHours": 2, "warrantyMonths": 6,
   "deviceIds": ["phone", "tablet", "laptop"]}
]
```

`deviceIds` empty means the repair is offered for every device.
`priceOverrides` maps a model id to its exact price and beats the
multiplier. Model ids must be unique across all devices.

Then add the widget to any template:

```twig
{{ craft.repairQuoteDesk.render() }}
```

Options: `heading`, `intro` and `idPrefix` (for multiple widgets on one
page):

```twig
{{ craft.repairQuoteDesk.render({heading: 'Book a repair'}) }}
```

## Server-side quotes

Build the same enquiry in Twig for custom templates, emails or landing
pages:

```twig
{% set quote = craft.repairQuoteDesk.quote({
    deviceId: 'phone',
    modelId: 'iphone-15-pro',
    repairIds: ['screen', 'battery'],
    extras: [{id: 'screen-protector', qty: 1}],
    serviceMode: 'dropoff',
    express: true,
    preferredDate: '2027-01-10',
    visitorName: 'Alex',
    backupConfirmed: true,
}) %}

{% if quote.ok %}
    <p>Total: ${{ quote.total|number_format(2) }}</p>
    <p>Deposit to confirm: ${{ quote.deposit|number_format(2) }}</p>
    <p>Balance: ${{ quote.balance|number_format(2) }}</p>
    <p>{{ quote.turnaroundHours }}h turnaround · Ref {{ quote.reference }}</p>
{% else %}
    <ul>{% for error in quote.errors %}<li>{{ error }}</li>{% endfor %}</ul>
{% endif %}
```

Worked example: with the default settings, that example returns: screen
at the exact iPhone 15 Pro override price **$249.00**; battery at base
$69 × 1.35 model multiplier = **$93.15**; repairs subtotal **$342.15**;
multi-repair discount 15% off the additional repair = **−$13.97**;
repairs after discount **$328.18**; screen protector **$15.00**;
diagnostic fee **waived** (repairs over $100); drop-off no fee; express
30% on repairs = **$98.45**; total **$441.63**; deposit 30% =
**$132.49**; balance **$309.14**; turnaround 2 hours (longest repair 3h,
express halved and rounded up); warranty 6 months (shortest of the two);
reference `RQ-20270110-A3C4`.

`craft.repairQuoteDesk.config()` returns the full settings array if you
need it in a template.

## FAQ

**Does it need Craft Commerce?**
No. It is deliberately Commerce-free: no products, carts or checkout.

**Does it take payment or book the repair?**
No. Visitors send an enquiry by WhatsApp, email or print; you confirm
the fault and final price after inspection, then take the deposit your
usual way.

**How does model pricing work?**
Each repair has a base price. Each model has a multiplier, so a battery
at base $69 costs $69 × 1.35 = $93.15 on an iPhone 15 Pro. Where a
multiplier is not accurate enough — screens especially — set an exact
`priceOverrides` price for that model and it wins over the multiplier.

**How does the multi-repair discount work?**
The most expensive selected repair is full price. Every additional
repair gets your discount percent off, rounded per repair.

**Does it track tickets, parts or repair status?**
No — and it says so on the widget. There is no database of enquiries, no
status page and no parts inventory. It turns website visitors into
priced enquiries in your WhatsApp or inbox; your existing ticket process
takes it from there.

**Is any visitor data stored?**
No. Nothing is saved to the database and the widget makes no external
requests. The enquiry only leaves the browser when the visitor taps
WhatsApp or email. The form never asks for a device passcode.

## AI assistance disclosure

This plugin was built with AI assistance and then deep-tested by the
developer: automated PHP and JS test suites (including model multiplier
and override pricing, multi-repair discount rounding, diagnostic waiver
and free call-out thresholds, express turnaround edges, blackout and
lead-time boundaries, deposit/tax rounding and leap-year dates), a live
install on real Craft CMS 5, settings validation, and front-end widget
rendering. Test evidence ships in `TEST-PROOF.md`.

## License

Proprietary Craft License — see `LICENSE.md`. One licensed copy per
production project.
