# Warehouse app — notes for coding agents

- The spec is the owner's "Warehouse Receipt & Stock App — Master Prompt" (built in phases 0–6). Never add features,
  change scope or invent business rules; ask the owner instead. Stop after each phase for approval.
- Phase 0 decisions that change the spec: no email anywhere (username login only); item names English only
  (no `name_ku`); units `pcs` (whole numbers) and `m` (decimals); team "Ali" added; reference number given
  at first Submit; drafts must pass the same checks as Submit; no low-stock section; no Correction type;
  "remember me" overrides the 8-hour session; "stock on a date" uses transaction_date.
- Owner decision 2026-11-26 (entering old handwritten receipts): switches in config/warehouse.php, set in .env as
  STOCK_LIMITS=false (no stock limits, warehouse stock screens hidden) and COUNT_PENDING=true (pending counts
  right after Submit). Defaults keep the spec; phpunit.xml pins the defaults. Use App\Support\Counting.
- Use PHP via `bin\php.cmd` and Composer via `bin\composer.cmd` (PHP 8.3 at C:\PHP + `.php\php.ini`).
  XAMPP's own PHP is 8.0 and must not be used or changed. Run the dev server with `bin\serve.cmd`.
- Tests: `bin\php.cmd artisan test` (MariaDB database `warehouse_app_test`).
- All UI text goes through `lang/translations.py` (generates lang/en + lang/ckb). Kurdish is RTL; use logical
  Tailwind classes (ms-/me-/ps-/pe-/start/end) and `rtl:` variants, never left/right.
- Every permission must be enforced on the server (routes use `can:` with names from `App\Enums\Permission`).
- `User::roleEnum()` returns the user's single role. Do not name a method `role()` on User: it would
  shadow spatie's `User::role('manager')` query scope.
- Livewire/Alpine are bundled in resources/js/app.js (`inject_assets` is false); register Alpine helpers there.
  The transaction form keeps quantities, search and +/- in Alpine and only calls the server on type/team
  change and on Save/Review/Confirm. TransactionWorkflow is the single place for transaction rules.
- Laravel 13's base Controller has no AuthorizesRequests by default; ours adds it.
- The owner uses the dev database `warehouse_app` for real work. Never wipe or seed it. For manual checks, copy it
  (`mysqldump warehouse_app | mysql warehouse_app_qa`), run `DB_DATABASE=warehouse_app_qa bin\serve.cmd 8001`,
  and never stop the owner's own server on port 8000.
- Reports: app/Reports (ReportService builds a Report; ReportWorkbook = Excel, PdfRenderer = mPDF).
  Numeric-string array keys (team ids) become integers in PHP; compare holder keys as strings.
