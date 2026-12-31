# Deep testing proof — Repair Quote Desk 1.0.0 (2026-12-31)

- Unit tests: PHP `tests/run.php` **349/349 pass** and JS
  `tests/run.js` **349/349 pass** (identical assertion sets; config
  validation edges incl. duplicate device/model/repair/extra ids, bad
  slugs, multiplier 0 and >5, unknown device/model references in
  repairs and price overrides; model multiplier vs exact override
  pricing; multi-repair discount on each additional repair with
  per-repair rounding; diagnostic waiver exact-threshold/under/disabled;
  mail-in/call-out/free-call-out thresholds; express surcharge and
  turnaround halving incl. 1h minimum and 72h→36h; tax, deposit 0/30/100;
  extras merging and quantity caps; duplicate repairs deduped; device
  filtering of repairs; lead-time boundary, blackout date, 365-day cap,
  Feb 30 and leap-year dates; backup confirmation false/string/1
  rejected; wrong-type/huge inputs with no exceptions; XSS-ish strings
  raw in plain-text enquiry, URL-encoded in WhatsApp/mailto; reference
  determinism and repair-order independence; PHP/JS parity incl.
  reference `RQ-20270110-A3C4` on the worked-example fixture).
- `php -l` clean on all PHP files; `node --check` clean on the JS.
- Worked example (both suites + live Craft): iPhone 15 Pro screen at
  exact override $249.00 + battery base $69 × 1.35 = $93.15, subtotal
  $342.15, multi-repair discount −$13.97, repairs after discount
  $328.18, screen protector $15.00, diagnostic fee waived (repairs over
  $100), drop-off no fee, express 30% = $98.45, total $441.63, deposit
  30% = $132.49, balance $309.14, turnaround 2h, warranty 6 months.
- Live install: real Craft CMS 5 + MariaDB harness
  (~/workspace/live-test/craft-site). MariaDB was stopped and its data
  directory fresh after a VM restart, so the harness database/user were
  recreated from the site .env and Craft reinstalled (project config
  reinstalled the existing 6 plugins), composer path repo added,
  `php craft plugin/install repair-quote-desk` success; plugin/list:
  Repair Quote Desk 1.0.0 Installed/Enabled Yes alongside the other six.
- Settings: validate=yes; savePluginSettings=ok (business name,
  WhatsApp, email saved); invalid devicesJson (bad slug, no models) and
  invalid repairsJson (price 0, unknown device, unknown override model)
  both rejected; CP settings template rendered 16,805 bytes with
  devicesJson + repairsJson fields.
- Server-side quote inside Craft (variable): worked example ok=1,
  subtotal=342.15, discount=13.97, express=98.45, total=441.63,
  deposit=132.49, balance=309.14, turnaround=2, warranty=6,
  ref=RQ-20270110-A3C4, WhatsApp URL digits-only
  (wa.me/447700900123) with full enquiry text. Invalid quote (keyboard
  repair for a phone) rejected with a clear error, no exception.
- Front end (php built-in server, temporary template section inserted
  before </body>, restored byte-exact afterwards — sha256 verified
  aa63b813…): HTTP 200, 44,199 bytes; widget rendered with device/model
  selects (iPhone 15 Pro present), honest no-payment/no-booking note,
  CSS+JS assets enqueued (cpresources repair-quote-desk.css/.js),
  config JSON attribute-escaped; Twig quote() matched the worked example
  exactly (total=441.63, deposit=132.49, ref=RQ-20270110-A3C4).
  Existing Servings Quote calc on the same page ok=1 total=1050.
- Security/privacy: no external requests, no visitor data stored, no
  payment taken, no repair booked, no passcode ever requested (stated in
  README, widget, settings and every enquiry), JS renders visitor text
  with textContent only, enquiry links URL-encoded.
- Not tested: real browser click-through of the JS widget (logic
  covered by Node parity tests + server render), Craft 4 (declared
  ^5.0.0 only), screenshots (none claimed), actual WhatsApp/email
  delivery (links only, by design).
