# CLAUDE.md

Guidance for Claude Code in this repository. The binding project rules live in
`AGENTS.md` (German) and are imported here; they override any default behaviour.

@AGENTS.md

## What this is

Wenzel WeConnect: a production-used, multi-tenant (Mandanten) PHP back-office for
Wenzel Logistics — offers/calculation (Angebote, Jahres-/Tagespreisofferte, PDF),
tenders (Ausschreibungen), leads, customers/contacts, mail via Microsoft 365/Graph,
SMS, transport orders, revenue, customer portal. UI, docs and most comments are
German; keep new user-facing text German.

- PHP `>=8.5 <8.6`, PSR-4 `App\` → `app/` (Composer; `app/bootstrap.php` has a fallback autoloader).
- Libraries: mPDF, endroid/qr-code, otphp. Frontend: UIkit + own assets, no build step.
- DB: MySQL/MariaDB 10.11 in production. Many unit tests use SQLite via PDO.
- Live site: `weconnect.wenzel-logistics.com` (Plesk). Deployed by **manual SFTP
  upload by the user** — not git push, no CI. `uploadOnSave=false`, but any file in
  this folder can be uploaded, so the project folder is the deployment boundary.

## Request flow and architecture

1. `public/index.php` (front controller, ≤160 lines enforced by
   `tests/monolith_growth_guard_test.php`): error monitor, `app/bootstrap.php`,
   `.env` via `App\Core\Env`, security headers, session, `verify_csrf()`,
   `AdminFilterMiddleware`, request audit start, then the router. No business logic here.
2. `app/Http/routes.php` — the only place HTTP paths are registered:
   `$router->get|post(path, [Controller::class, 'method'], access, tenantReady)`.
   `access` is mandatory: `Router::PUBLIC`, `Router::LOGIN`, `Router::SUPERADMIN`,
   a permission key (e.g. `'users.manage'`), or an array of them. Trailing `/*` = prefix match.
   `tenantReady` feeds `TenantOfferRouteBoundary` / `TenantTenderRouteBoundary`.
3. `app/Http/Controller/*Controller.php` coordinate request/response only.
4. `app/Services/` (~830 files) hold business/integration logic.
   `app/Services/RouteHandlers/` is the legacy transition area — currently empty and must not grow.
5. `app/Views/` — renderer classes at top level plus PHP templates in feature subfolders
   (`offers/`, `settings/`, `tenders/`, `leads/`, …). Layout: `App\Admin\Layout`,
   helpers `view_header()` and `page_back_action()` in `app/Helpers/admin.php`.

Other key areas:

| Path | Purpose |
| --- | --- |
| `app/Core/` | `Database::pdo()` (`AuditedPDO`), `DatabaseSchema` (only allowed schema checks), `Audit`, `Env`, `SecurityHeaders`, `ServerErrorMonitor` |
| `app/Auth/` | `Auth`, `SysadminAccess` (live global sysadmin check), TOTP, WebAuthn, login throttling |
| `app/Tenancy/` | Tenant access, ownership, read filters, offer/tender action permissions (`Tenant*`, `Offer*Permission*`) |
| `app/Admin/` | Layout, navigation, `SettingsNavigationCatalog` (shared by settings overview and menus) |
| `public/assets/` | `admin/` (JS/CSS incl. `company-picker`, `country-select`, `accordion-sort`), `design-system/wc-design-system.css` |
| `_database/migrations/` | Numbered SQL migrations (`NNN_name.sql`, currently up to 476) |
| `tools/` | CLI scripts: `migrate.php`, rollout/backfill/check scripts, notification workers, `local-test/` |
| `storage/`, `import/` | Runtime files, uploads, PDF archives, import inboxes (not served) |
| `_manual/` | Operations handbook (German). Update it + `_manual/CHANGELOG.md` for ops-relevant changes |
| `_docs/` | Design rules (`grafik-und-designregeln.md`), tenancy project docs, migration runner, external sources |

Root `.htaccess` routes `/system` and `/admin` (legacy alias) to `public/index.php`
and blocks `app/`, `tools/`, `storage/`, `_database/`, `_docs/`, dotfiles.

## Commands

```bash
composer check                       # class-import check + PHP runtime policy test
php tools/migrate.php status --check # migration status (read-only)
php tools/migrate.php migrate --dry-run
php -l path/to/file.php              # syntax check

php tests/<name>_test.php            # single PHP test (plain script, exits non-zero on failure)
node tests/<name>_browser_test.js    # Playwright browser test (some are .cjs)
python3 tests/<name>_test.py         # HTTP/geometry tests (some need a local PHP server)
```

There is no test runner or suite command: each test is a standalone script. Run the
tests relevant to the change plus `tests/monolith_growth_guard_test.php`,
`tests/router_declarative_permissions_test.php`, `tests/tenant_route_policy_test.php`
where routes/permissions are touched. Changes to `DatabaseSchema`/`AuditedPDO` require
`tests/database_schema_request_cache_test.php`. Several tests are known to be red in the
unchanged baseline — compare against the baseline before attributing failures; see
`_manual/05-deployment-und-updates.md`.

### Isolated local MariaDB (`*_mariadb_test.php`)

`tools/local-test/mariadb.sh start|status|client|stop` runs a socket-only MariaDB under
`/private/tmp/weconnect-mariadb-<UID>/` (no TCP). MariaDB tests create and drop their own
random databases and never load `.env`. `tools/local-test/web.sh` / `prepare-*.php` build an
isolated web copy with synthetic data. Details: `_manual/29-lokaler-testserver.md`.
Never point workers or tests at the project `.env` (production credentials).

## Working conventions (summary; AGENTS.md is authoritative)

- **Production safety:** no online writes without explicit user approval on a concrete
  question, and then the identical change locally too. No test writes/sends on real offers.
- **Handover:** after local verification, place the finished files at their relative
  paths in this folder and write an upload manifest `_manual/<topic>-upload.json`
  (`status`, `upload_files` with sha256, `migration`, `order`, …) plus a `_manual/<topic>.md`
  note. Evidence (screenshots, logs) goes to `_manual/nachweise/<topic>-<YYYYMMDD>/`.
  The user uploads; report clearly what is locally tested vs. provided vs. uploaded vs. accepted.
- **No new logic in `public/index.php` or `RouteHandlers/`**; new paths only in `routes.php`.
- **Schema checks** only via `App\Core\DatabaseSchema`. **Every DB change** (schema and one-off
  data changes/backfills/cleanups) only as a numbered migration in `_database/migrations/`;
  no new runtime DDL, no ad-hoc SQL. The user uploads and runs `tools/migrate.php`.
- **Sysadmin:** use `App\Auth\SysadminAccess`; re-check account state inside write transactions.
- **Design is frozen:** no layout/label/flow changes without explicit approval; read
  `_docs/grafik-und-designregeln.md` before any UI change; back links via `page_back_action()`.
- **Assets:** CSS/JS versions come from file mtime/content (`Layout::staticAssetVersion`) — no manual `?v=` bumps for files loaded through Layout.
- **Shared components:** company/contact pickers → `company-picker.js`; countries →
  `country-select.js`; accordions → `wc-accordion`; tenant sender choice → `TenantSenderPreference`;
  country names → `CountryDisplayService::name()`.
- **Wording:** “Kundenbetreuer” (not “Außendienst”), “Teilladung/Komplettladung” (not LTL/FTL)
  in visible text only; technical keys unchanged.
- **Facts only:** verify against the actual code/data; state unverified points as open.
- Never print or commit secrets (`.env`, `.backup.env`, `.vscode/sftp.json`).
