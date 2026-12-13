# Cobalt 2 — Plan & Progress

Rewrite of cobalt into a phpMyAdmin-like admin tool. This file is the single source of
truth for *what is left* and *where we are*. Keep it to one page; delete it if it goes stale.

Legend: `[ ]` todo · `[~]` in progress · `[x]` done · `[-]` dropped
Last updated: 2026-12-13

## Where we are

**Now:** complete — M0–M10 implemented and verified, plus post-v1 editor/ERD/query/tree/server work.
**Remaining backlog (phpMyAdmin parity):**
- Partition management.
- Multi-table bulk export (empty/drop/copy/move are implemented).
- Process termination in the Server screen.
**Deferred by decision, not unfinished:**
- PostgreSQL comparison works on one schema (the selected one) at a time; per-schema pairing across
  two databases is not built yet.
- Account mode has no self-service signup, password reset or roles (created via CLI).
- The application key sits beside the data: it protects backups and stolen files, not a
  compromised host.
**Next:** future work only — PostgreSQL schemas beyond `public`, richer privilege/capability UI.
**v1:** complete — MySQL/MariaDB and PostgreSQL (public schema), parity checklist green.
**Review gate:** report at each milestone and keep going; stop only when a decision is genuinely
yours (schema shape, destructive behaviour, scope).
**Tripwire:** if browse + row CRUD (M4) aren't working ~3 weeks of evenings in, the model is
wrong — stop and reconsider rather than push on.

## Auth

v1 is **direct mode only**: the login form collects host / user / password, the credentials
live in the session, and nothing is persisted. This is what cobalt does today, and it is what
phpMyAdmin's cookie auth does.

- **The database engines own authentication and authorization.** MySQL and Postgres already
  decide who may connect and what they may touch. Cobalt implements no users, roles, or
  passwords of its own.
- No saved connections in v1, so no encrypted credential store and no `APP_KEY`. The session
  holds the credential array only; a PDO connection is opened per request and never stored.
- Consequence to accept knowingly: a new browser session means typing the password again.
- Deferred, not forgotten: cobalt accounts with several saved connections (several credentials
  per account) — see *After v1*. That is also when credential-at-rest encryption appears.
- CSRF still applies in v1. The session holds live credentials, so a cross-site POST is a
  real attack even without an app account.

## Deployment & file access

`.htaccess` is a fallback, not a guarantee — nginx, Caddy and hardened Apache ignore it.

- The docroot is `public/`. `config/`, `src/`, `tests/`, `vendor/` sit outside it.
- Every non-public PHP file starts with `defined('COBALT') || exit;`.
- README documents nginx and Apache snippets for installs where the repo root must be the
  docroot. That setup stays safe in v1 because `config/config.php` holds no secrets.
- Exports and temp files go to `storage/`, outside the docroot.

## Features

| Feature | Status | Milestone |
|---|---|---|
| Log in with DB credentials | done | M1 |
| List databases (name, table count, size) | done | M1 |
| List tables inside a database | done | M3 |
| View table structure (columns, indexes, FKs) | done | M3 |
| Browse rows (page, sort, filter) | done | M3 |
| Insert / edit / delete row | done | M4 |
| Create / alter / drop table, column, index | done | M5 |
| Run arbitrary SQL | done | M6 |
| Compare two schemas (ported) | done | M2.5 |
| Generate migration SQL from a diff | done | M2.5 |
| Apply a migration to a target with preview | done | M7 |
| Postgres support | done (public schema) | M8 |
| Cobalt accounts, several saved connections | done | M9 |
| SQL / CSV / SQLite export | done | M10 + post-v1 |
| SQL / CSV / SQLite import | done | M10 + post-v1 |
| Nine interface languages | done | M10 |
| Database tree grouping/search, sortable table list | done | post-v1 |
| Visual query builder / schema designer | done | post-v1 |
| Server status, variables, process list | done | post-v1 |
| Views / routines / triggers / events inventory + editor | done | post-v1 |

## M0 — Bootstrap
Front controller, routing, rendering, deployment shape. Nothing database-specific. ~1–2 sessions.

- [x] `composer.json`: Twig + PHPUnit only, PSR-4 `Cobalt\`
- [x] `public/index.php` front controller + bootstrap
- [x] Router + minimal Request/Response, named params, 404/405
- [x] Base path support: works at the domain root and under `/cobalt`, URLs follow the mount
- [x] Middleware chain: session, CSRF (419 on unsafe requests without a token), error page
- [x] Twig base layout; all strings through `t()` from the first template (i18n from day one)
- [x] Docroot is `public/`; `defined('COBALT') || exit;` in non-public PHP; README server snippets
- [x] Fallback entry point: when the repo root is the docroot (`/cobalt/`), `index.php` forwards
      to the front controller and the base path is still detected, so links come out as `/cobalt/...`
- Verify: `composer test` green; `/` and a 404 both render through Twig

## M0.5 — Design system + URL scheme
Tokens and the shell ported from `cobaltdesign/index v2-aurora.html`, so M1 pages are born
styled instead of being restyled later. Grid polish stays with M3.

- [x] Tokens in `public/assets/app.css`: neutral palette, one accent, type scale, radii,
      dark and light. Flat surfaces — no gradients, glow, or serif headings
- [x] Shell: fixed topbar, sidebar and content scroll independently; collapses under 860px
- [x] Components: button, field/input, card, table, badge, alert, empty state
- [x] Fonts named, not fetched — no CDN dependency on an intranet tool
- [x] PATH_INFO URLs by default (`/cobalt/index.php/databases`), no rewrite rules needed
- [x] `pretty_urls` config switch for `/cobalt/databases` where rewrites are configured
- [x] Asset URLs follow the deployment shape: repo-root docroot vs docroot=`public/`
- [x] Light/dark toggle in the topbar: cookie-backed, follows the OS until chosen, no JavaScript
- Deferred to M3: grid density, row states, pagination, modals, SQL editor chrome
- Verify: 31 tests green; both deployment shapes serve the stylesheet; shell markup renders

## M1 — Login + database list
- [x] `config/config.php`: `auth_mode: direct`, no secrets
- [x] Login form: host / user / password → PDO connect → credentials in session
- [x] `session_regenerate_id` on login; logout clears the session
- [x] CSRF enforced on every non-GET route
- [x] Connection errors mapped by driver code: 1045/1698 access denied, 2002/2003 unreachable,
      1130 host not allowed; unknown codes fall back to a generic message
- [x] Database list with table count and on-disk size from `information_schema`
- [x] A dead session (server gone, password rotated) drops the credentials and explains on login
- Verify: log in against the local MySQL, see 45 databases, reload stays connected, logout returns
  to login, wrong password shows "Access denied"

## M2 — Metadata model + MySQL introspection
The model every screen is generated from. ~2–3 sessions.

- [x] `docs/model.md`: fields of `Catalog`, `Schema`, `Table`, `Column`, `Index`, `ForeignKey`
      — reviewed before any driver code
- [x] Model classes: `Schema`, `Table`, `Column`, `Index`, `IndexPart`, `ForeignKey`
- [x] `MySqlIntrospector`: catalogs, tables, columns, indexes, FKs — four bulk queries per database
- [x] Type classifier: raw type → family (text, number, boolean, date, binary, enum, set, json,
      spatial), raw type kept for DDL
- [x] `Capabilities` for MySQL (no schemas, no sequences, DDL not transactional, prefix indexes)
- [x] `MetadataCache` per connection+db, 30s TTL, `forget()`/`clear()` for DDL paths
- [x] `bin/cobalt schema:dump --database=<name>` → JSON, for eyeballing and tests
- Verify: fixture database introspects with composite PK order, FK rules, enum raw type; CLI dumps
  `mysql` (38 tables) and exits 1 on a bad password

## M3 — Browse
- [x] Database → table list page, filterable by name
- [x] Table structure page: columns, indexes, FKs
- [x] Grid: identifiers quoted from the model, deterministic order by primary key, page size 25/50/100
- [x] Sort by column (click header, asc/desc), filter contains or exact on a chosen column
- [x] Cell rendering per family: NULL vs `''`, binary summarised, booleans, numbers, dates
- [x] Pagination + total count
- Verify: browsed a 38-row demo table through the real app — filter, sort, page 2, structure —
  plus integration tests over the fixture's composite-key `orders` table

## M4 — Row CRUD
- [x] Insert form generated from column metadata (widget per family, NULL and "Use default" toggles)
- [x] Edit row, identified by an encoded primary key that is re-validated against the table model
- [x] Delete with a confirmation page listing the key values
- [x] Error mapping: duplicate, FK missing, FK referenced, not-null, too-long, out-of-range → readable
- [x] Tables without a primary key say so instead of offering broken edit links
- Verify: insert → edit → duplicate rejection → delete roundtrip on the fixture, through both the
  editor and the HTTP routes

## M5 — DDL
- [x] Create table from a form (columns, types, nullability, defaults, auto-increment, primary key)
- [x] Add / change / drop column
- [x] Add / drop index, add / drop foreign key
- [x] SQL preview before apply, always: statements are built server-side, held in the session under a
      one-time token, and apply runs exactly those statements
- [x] Statements are qualified with the database, so they work without a selected schema
- Verify: created a table, added/modified/dropped columns, added/dropped an index and a foreign key,
  and re-introspected the result each time — plus the HTTP preview → apply round trip

## M6 — SQL console
- [x] Run arbitrary SQL, render results, timing, affected rows (500-row display cap)
- [x] Query history in session, with a "Use" link that pre-fills without re-running
- [x] Optional database selector (`USE db`) so unqualified statements work
- Verify: ran a real SELECT against `information_schema`, saw 2 rows in 0.7 ms, an error statement
  reported SQLSTATE, and history kept both

## M2.5 — Compare (ported ahead of browse)
- [x] Parity checklist: picker (replaces the welcome page), `__` grouping as optgroups,
      compare-any-table dropdown, summary + detail views, batch selection
- [x] Comparator ported onto the model: columns, indexes, foreign keys; direction is
      "make the target match the source"
- [x] Diff → SQL statements via `MigrationPlanner` + `MySqlDdl`, destructive statements flagged
- Verify: two demo databases (left with an extra column, right with an extra table, a narrowed
  column and a missing column) produce the expected badges and `ALTER`/`DROP` statements, then
  were dropped

## M7 — Migration apply
- [x] Apply to a target from the compare screen: select tables, review generated statements,
      apply with a one-time session token
- [x] Target-qualified statements (`right` database), destructive statements called out
- [x] Transactional only when `Capabilities::ddlInTransaction` says so; MySQL warns instead
- Verify: two divergent databases (one missing a column, one with an extra table) converged —
  2 identical tables, 0 different, 0 missing afterwards

## After v1
- **M8 Postgres** — done, with these limits:
  - [x] Driver seam: `Driver`, `Introspector`, `Ddl`; MySQL and Postgres implementations
  - [x] Postgres introspection via `pg_catalog`/`information_schema`: tables, columns, identity,
        indexes (primary/unique), foreign keys with rules, type families
  - [x] Postgres DDL: create table (identity, indexes, FKs), add/drop column, alter column,
        indexes, constraints; transactional DDL honoured by apply
  - [x] Quoting, login engine + database selection, capabilities, PG error mapping
  - [x] Browser/CRUD/DDL/console driver-aware; `PostgresTest` covers introspection, CRUD and
        HTTP DDL
  - [x] A blank database connects to `postgres`; every connectable database is listed, and
        selecting one reconnects to it (PostgreSQL needs one connection per database)
  - [x] Database list reports table counts for every PostgreSQL database (one short connection each)
  - [x] Schemas: every non-system schema is listed; the database page has a selector (kept per
        database in the session, `?schema=` overrides it for a link); browse, row CRUD, export,
        import and DDL all honour the selected schema, and new tables are created in it
  - [x] Cross-database compare and migration: source and target each get their own connection
  - [x] Apache crash fixed: libpq's GSS (Kerberos) negotiation segfaulted in Apache's forked
        child; the DSN disables GSS, and PostgreSQL now works in the browser (see D28).
- **M9 Accounts** — done:
  - [x] Account mode (`auth_mode = account`) with username/password login (`password_hash`)
  - [x] Saved connections per account (name, engine, host, port, user, database), passwords
        encrypted with AES-256-GCM; key in `config/app_key.php`, store in `config/cobalt.sqlite`
  - [x] Connection picker, select/delete; middleware requires a selected connection for other pages
  - [x] `php bin/cobalt key:generate` and `user:create --username=...`
  - Limits: no self-service signup or password reset, no roles between accounts; key beside the
    data protects files/backups, not a compromised host (as recorded earlier)
- **M10 Extras** — done:
  - [x] Export a table as CSV (streamed, no buffering)
  - [x] Create / drop database, with confirmation for drop
  - [x] Remove the pre-rewrite app; README rewritten for v1
  - [x] Import CSV (header names the columns, single transaction, row-level error reporting)
  - [x] Privileges: MySQL `SHOW GRANTS` parsed per database/table; PostgreSQL uses
        `has_table_privilege` and table ownership. The grid hides Insert and row Edit/Delete, and
        the structure page hides column/index/FK controls, when the user lacks the privilege
  - [x] Nine interface languages restored from the pre-rewrite dictionaries, with a locale
        switcher and English fallback (see D29)

## v1 definition
M0–M10 complete: MySQL/MariaDB and PostgreSQL (public schema), parity checklist green, tested at
unit, integration and HTTP level.

## Not now
Partitions; multi-table bulk export (bulk empty/drop/copy/move are done); process termination;
MSSQL/Oracle; SSH tunnels; roles between cobalt accounts.

## Testing
Written alongside the code, never after. A task is only `[x]` when its test exists and passes.

- `composer test` — unit + golden SQL assertions. No database required.
- `composer test:db` — integration against a throwaway `cobalt_test_*` database, dropped afterwards.
  Never touches an existing database.
- The integration target defaults to `127.0.0.1:3306` as `root` with no password, overridable with
  `COBALT_TEST_HOST/PORT/USER/PASSWORD`. Those variables are for tests only; the application reads
  no environment configuration (D8). Tests skip when no server answers.
- SQL/DDL is test-first: the expected statement is written down before the emitter.
- Introspection is integration-tested: apply `tests/fixtures/schema.sql`, introspect, compare to
  the expected model.
- Each route gets one functional test (login, list, browse, form post) — not unit tests of the router.
- Each milestone ends with a demo path in the Log: what to click, what to expect.

## Decisions
- **D1** PDO is the executor; providers add dialect knowledge only. No wrapper over `query`/`exec`.
- **D2** No ORM, no DBAL, no query builder, no third-party DB abstraction.
- **D3** Three-level model (`Catalog → Schema → Table`) even though MySQL flattens it.
- **D4** DDL emitters return statements, not strings, so preview/confirm/apply is one code path.
- **D5** Dependencies: Twig, PHPUnit. Nothing else.
- **D6** Own router/kernel, target ~300 lines.
- **D7** MySQL first; Postgres after v1; SQLite in-memory as the CI fixture.
- **D8** No env vars and no secrets in config. Database engines own auth and authorization; cobalt
  adds no accounts in v1.
- **D9** Dual auth mode is a *later* goal, not a v1 branch. v1 ships direct mode only.
- **D10** Docroot is `public/`. Never rely on `.htaccess` for confidentiality.
- **D11** Session stores credentials only; PDO is opened per request and never stored.
- **D12** URLs are PATH_INFO by default (`/cobalt/index.php/databases`), because that needs no
  rewrite rules on Apache, nginx or shared hosting. `pretty_urls` opts into `/cobalt/databases`.
- **D13** Design language is neutral and flat: charcoal surfaces, one accent, borders instead of
  shadows, monospace for data. The aurora mockup supplied the tokens, not the look — its gradients,
  glow and serif headings are not carried over, and it is not a 1:1 target. Grid density and
  interaction states wait for M3, where real rows exist. Fonts are named, not fetched from a CDN.
- **D14** Theme is a server-side preference: `?theme=light|dark` sets a one-year cookie, the page is
  rendered with `data-theme`, and without a cookie it follows `prefers-color-scheme`. No JavaScript,
  no flash of the wrong theme. Plain CSS palettes rather than `light-dark()` so older browsers still
  get a working page.
- **D15** CSRF failures answer 403, not the Laravel-style 419: Apache turns an unknown status code
  into a 500, and 403 Forbidden is accurate anyway.
- **D16** Directory protection is a `Require all denied` .htaccess inside each non-public directory,
  never a `RedirectMatch` in the root. A substring rule for `/data` silently ate `/databases`.
- **D17** `/compare` now serves the rebuilt comparison screen. The pre-rewrite classic pages were
  deleted in M10; the URL is kept for bookmarks, not backed by the old application.
- **D18** Introspection reads a whole database in four bulk queries and caches the model for 30
  seconds in `storage/cache/meta`, keyed by host, port, database and server version. DDL paths must
  call `forget()` for the affected database so the UI never shows a structure that just changed.
- **D36** The schema diagram is rendered from introspected JSON by a small client-side layout
  (drag/zoom/pan, saved positions), while relationships are created through the existing DDL
  preview/apply flow — no separate mutation path. PostgreSQL FK references use the schema name,
  not the database name. It follows the cobaltdesign prototype's ERD interaction model.
- **D35** The browse grid uses a small progressive-enhancement script (`browse.js`) for inline
  editing and bulk operations, backed by JSON endpoints that reuse `RowEditor`. Primary-key cells
  are not editable inline so a save cannot strand the row key; the row form remains the no-script
  fallback for all edits. Bulk actions run in a transaction and report per-batch success.
- **D34** Role administration covers creation (login or NOLOGIN role), membership with admin
  option, MySQL default roles, PostgreSQL role parameters and default privileges. Default
  privileges are edited as the objects' creating role (`ALTER DEFAULT PRIVILEGES FOR ROLE …`), and
  the owner's implicit default entries are hidden. MySQL roles are recognised as locked,
  passwordless accounts, the engine's own definition.
- **D33** The user page reads privileges from the system catalogs (grant tables, ACL arrays),
  never by parsing `SHOW GRANTS`, and shows only explicit grants for the account. Saving a scope
  computes the difference between checked and current and issues one grant/revoke per change.
  PostgreSQL schema/table/column scopes belong to the selected database; dropping a role revokes
  explicit grants in every database first. Ownership, PUBLIC and role-inherited rights are
  deliberately out of scope for the matrix.
- **D32** User management is driver-native: MySQL accounts are `user@host` with GRANT/REVOKE at
  `*.*` and `db.*`; PostgreSQL users are roles with attributes and per-database privileges. Cobalt
  never stores account passwords (it passes them to the server once) and does not manage
  table/schema-level grants yet. Role drops revoke database grants transactionally first.
- **D31** The compare screen uses vanilla-JS progressive enhancement (`compare.js`) for the
  dynamic behaviour the original had: results reload on database change, per-row table
  comparison and Summary/Detailed switching fetched as HTML fragments. Everything still renders
  server-side without JavaScript (full summary, detail page, migration form); no other page
  gains scripts, and the no-JS design stays the default elsewhere.
- **D30** The login form remembers only the engine, in a one-year `cobalt_login_driver` cookie —
  never the host, user or password. Failed attempts echo the engine, host, user, database and the
  exact host:port tried, because "cannot reach" is otherwise hard to act on.
- **D29** Messages are keyed by their English source string; missing keys fall back to English, so a
  partial dictionary degrades gracefully. The locale lives in a `cobalt_locale` cookie and is
  switched with a plain link (`?lang=xx`) plus a redirect — no JavaScript, like the theme toggle.
- **D28** PostgreSQL DSNs pass `gssencmode=disable`. On macOS/Homebrew, libpq's GSS negotiation
  calls Heimdal and CoreFoundation and segfaults inside Apache's forked child
  (`select_next_encryption_method` → `pg_GSS_have_cred_cache`); skipping GSS avoids it and leaves
  SSL untouched. `postgres_in_web` defaults to true again; the guard and circuit breaker remain as
  safety nets.
- **D27** Privileges come from the database, not from cobalt: MySQL grants are parsed from
  `SHOW GRANTS` and only *hide* UI affordances. Enforcement stays where it belongs — the server
  still rejects anything the user may not do, so a hidden button is convenience, not security.
- **D26** Account mode stores data in SQLite under `config/` (outside the docroot) and encrypts
  connection passwords with AES-256-GCM under `config/app_key.php`. Direct mode is untouched and
  remains the default; switching modes is a config change, not a data migration.
- **D25** The driver seam is four small interfaces (`Driver`, `Introspector`, `Ddl`, plus the
  existing model), not a query abstraction. PostgreSQL schemas are first-class for browsing and
  DDL: `Introspector::schemas()` lists namespaces, the selected one lives in the session per
  database (with a `?schema=` override), and every table operation carries `Table::$schema`.
  Comparison still pairs one schema at a time; per-schema compare across databases is future work.
- **D24** Migration statements are generated for the target database and the user must select the
  tables explicitly; there is no "apply everything" default. Apply reuses the DDL pattern (one-time
  token, server-generated statements) and wraps in a transaction only when the driver reports
  transactional DDL.
- **D23** The console runs one statement at a time, exactly as typed, against the selected database
  or none. Results are capped at 500 displayed rows; history keeps the last 10 statements in the
  session and pre-fills rather than re-runs them.
- **D22** DDL never round-trips SQL through the browser. Preview stores generated statements in the
  session under a single-use token (10 minute TTL); apply re-checks catalog and token, then executes
  them. Statements qualify `` `db`.`table` ``. Because MySQL commits DDL immediately, the preview says
  so and apply reports how many statements ran before a failure.
- **D21** Row writes: keys travel as an opaque base64 payload and are re-validated against the
  table's primary key before SQL. On insert an empty field means "let the database decide" (default
  or NULL); on update only submitted fields are written, so a partial form cannot blank other
  columns. Binary and generated columns are read-only in forms for now.
- **D20** Grid paging uses `LIMIT/OFFSET` with a deterministic primary-key order and the primary key
  appended as a tiebreaker. Keyset paging is deferred until a real table is slow enough to justify
  it; correctness (no duplicated rows across pages) comes from the order, not from the cursor.
- **D19** Diff direction is always source (left) → target (right). Generated statements are shown,
  never executed, and destructive ones (`DROP TABLE`, `DROP COLUMN`, `DROP INDEX`) are flagged so
  M7 can require confirmation.

## Log
- 2026-12-13 — plan created. Auth narrowed to direct mode for v1; accounts deferred to M9.
  Docroot revised to `public/` with no `.htaccess` dependency.
- 2026-12-13 — M0 done on branch `rewrite`. 20 tests green. Verified over real HTTP at `/` and
  at `/cobalt`: 200, 404 page, CSRF round-trip (200 with token, 419 without), HttpOnly session
  cookie. Demo: `php -S 127.0.0.1:8899 -t public`, open `/`, press "Check CSRF".
  Note: on this branch `public/index.php` is the new front controller, so the old UI is no
  longer at `/`; its pages remain reachable directly until M7 parity, then they get deleted.
- 2026-12-13 — M0 fix after review: `localhost/cobalt/` served the app at
  `/cobalt/public/index.php` and 404'd on the index route. Repo-root docroot now forwards via
  `index.php`; requesting the front controller counts as `/`. 22 tests green.
- 2026-12-13 — M0.5 done. Design tokens, shell and components in `public/assets/app.css`;
  PATH_INFO URLs by default with a `pretty_urls` switch; asset paths adapt to both deployment
  shapes. 24 tests green. Verified over Apache: `/cobalt/` 200 with stylesheet
  `/cobalt/public/assets/app.css`, `/cobalt/index.php/nope` reaches the router, CSRF POST accepted.
  Not verified: pixels — headless Chrome/Brave are blocked in this sandbox, so the visual result
  is unchecked until you open `http://localhost/cobalt/`.
- 2026-12-13 — visual revision after review: dropped the aurora gradients/glow/serif for a flat
  neutral system, fixed the shell (topbar pinned, sidebar and main scroll separately) and raised
  faint-text contrast. Screenshots now possible via headless Chrome with `HOME` redirected to
  `/tmp`; the strip at the bottom of the captures reproduces on plain HTML, so it is a renderer
  artifact, not a layout bug. 24 tests green.
- 2026-12-13 — light/dark toggle: cookie-backed redirect, OS preference as the default, toggle in
  the topbar. 31 tests green. Verified over HTTP: `?theme=light` → 302 + `Set-Cookie`
  (`Path=/cobalt`, one year), page then renders `data-theme="light"`, and the link flips to dark.
- 2026-12-13 — M1 done. Real login against MySQL 9.7.1 on 127.0.0.1: 302 to `/databases`, 45
  databases listed with table counts and sizes, logout returns to login, wrong password renders
  "Access denied". 54 unit tests + 5 integration tests green (`composer test`, `composer test:db`).
  Two bugs found only by testing through Apache: the old `RedirectMatch 404 /data` matched
  `/databases` and 404'd the route before PHP ran, and status 419 became a 500. Both fixed —
  per-directory deny files and 403 respectively.
- 2026-12-13 — restored the classic compare tool: `/compare` redirects to the classic welcome page,
  and its two guards (`tables.php`, `compare.php`) now bounce to the classic login instead of the
  path that the new front controller took over. Verified the whole classic flow responds again
  (login → welcome → tables → compare, all 200). Login screen polished: glyph mark, host hint,
  full-width primary button, footer with version. 56 tests green.
- 2026-12-13 — Destructive SQL guard. The console now parses every statement in a script and
  classifies DROP DATABASE/SCHEMA/TABLE, TRUNCATE, ALTER ... DROP, REPLACE and DELETE/UPDATE
  without WHERE. The confirmation page names the operation and object, reports multi-statement
  scripts, and requires an explicit acknowledgement before execution. 159 unit + 132 integration
  tests.
- 2026-12-13 — SQL autocomplete. Added a schema-backed autocomplete menu: FROM/JOIN/UPDATE/INTO
  suggest tables, SELECT/WHERE/ON/ORDER BY/etc. suggest columns, and `alias.` resolves columns
  from the aliases in the full statement. Includes Ctrl+Space, keyboard navigation and schema
  fetching per selected database. 157 unit + 132 integration tests.
- 2026-12-13 — Query builder SQL authoring. The SQL tab now has keyword highlighting and
  schema-aware autocomplete: tables after FROM/JOIN, columns after SELECT/WHERE/ON/ORDER BY, and
  alias-dot completion. Autocomplete refreshes its schema through `/sql/schema` so newly created
  tables work. Dragging a field onto another field/table opens an INNER/LEFT/RIGHT join dialog with
  target-field selection. Tables are added from a dropdown; selecting the same table again adds an
  aliased copy, with a selected-table list, remove controls and left/right reordering. Joins can be
  removed (auto-FK joins become CROSS JOINs), and the design canvas grows to the tallest table card.
  The SQL tab tracks design revisions, so adding fields or changing the design regenerates SQL even
  after a prior SQL edit. Ctrl+Space, keyboard navigation and Ctrl/Cmd+Enter are supported.
  162 unit + 132 integration tests.
- 2026-12-13 — Query builder round-trip and self-joins. The SQL view can now apply a constrained
  single-table or FK-joined SELECT back into Design: fields, aggregates, criteria, sort, limit and
  distinct. Expressions, subqueries, unions, non-FK joins and OFFSET are rejected as SQL-only.
  Design also supports duplicate table instances with aliases, custom field-to-field joins by drag
  and drop, and removing a copy. The light sidebar is tinted from the palette accent instead of a
  gray mix. 162 unit + 132 integration tests.
- 2026-12-13 — Query builder views. Added Design / SQL / Datasheet tabs. Design builds SQL through
  a new build-only endpoint; the SQL tab runs a single read-only SELECT/WITH through a restricted
  endpoint; Datasheet shows the current result with CSV export. The SQL→Design parser is queued
  next. 159 unit + 132 integration tests.
- 2026-12-13 — SQL console upgrade. Added a transparent-textarea syntax highlighter (keywords,
  strings, comments, numbers, operators), put results above the editor, added a persisted last
  query with a Fetch last query button, kept per-database history, added Ctrl/Cmd+Enter and Tab
  handling, and enabled phpMyAdmin-style inline cell editing for simple single-table SELECTs with
  a primary key. PostgreSQL database selection now reconnects instead of issuing USE. 157 unit +
  131 integration tests.
- 2026-12-13 — Export formats and SQLite import. Database/table Export menus now offer SQL, a
  zipped CSV archive and a SQLite database; SQLite exports carry table types, indexes and primary
  keys. SQLite files can be previewed and imported into the selected MySQL/PostgreSQL database,
  with type/index mapping and all-or-nothing table creation on PostgreSQL. 157 unit + 129
  integration tests.
- 2026-12-13 — Database actions and copy. Each database row has a ⋯ menu for Copy database,
  Export SQL and Delete (with the existing confirmation). Copy creates a new database and uses the
  bulk copy engine to carry tables, indexes, data, resolvable FKs and triggers; failures drop the
  partial target. MySQL and PostgreSQL paths are supported. 157 unit + 126 integration tests.
- 2026-12-13 — SQL restore. Database-level `.sql` uploads are parsed into statements, previewed
  with destructive-statement counts, confirmed, and applied sequentially with per-statement error
  reporting. The parser handles quoted strings/comments, MySQL DELIMITER and PostgreSQL dollar
  quoting; dumps now drop/recreate tables so a backup can be restored cleanly. 157 unit + 124
  integration tests.
- 2026-12-13 — SQL export/backup. Added database and table `.sql` downloads generated from the
  introspected model and DDL emitter, with structure/data selection and streamed row output.
  MySQL dumps disable FK checks during restore; PostgreSQL dumps handle identity sequences. This is
  an on-demand backup, not scheduling, and SQL restore/import is still pending. 153 unit + 122
  integration tests.
- 2026-12-13 — Bulk table actions. The database table list now has checkboxes, select-all and a
  bulk bar for Empty, Drop, Copy and Move. Every action goes through a confirmation page listing the
  tables, target database and a warning; destructive actions require an explicit acknowledgement.
  MySQL uses CREATE TABLE LIKE + transactional INSERT SELECT and native RENAME TABLE; PostgreSQL
  uses a second connection and a target transaction, recreating tables/indexes/FKs and streaming
  rows across databases, so its copy is atomic. Copy always carries indexes; foreign keys are
  optional and triggers are optional on MySQL (PostgreSQL trigger copying is not implemented).
  MySQL DDL itself cannot be transactional, so failed MySQL copies clean up created tables.
  157 unit + 125 integration tests.
- 2026-12-13 — Welcome dashboard. Replaced the four-block home page with a connection hero,
  quick actions, database/table/size stats, recent/favorite database lists, storage-share bars for
  the largest databases and quick-tool cards. 153 unit + 119 integration tests.
- 2026-12-13 — Six palettes with light/dark variants. Added Blue, Red, Green, Coffee, Violet and
  Teal token sets (surfaces, borders, text, accent, soft states, code editor and topbar), a
  top-bar palette picker with mode switch, cookie-backed palette selection, and tokenized the
  remaining hardcoded cobalt component colours. All palette labels translated. 153 unit + 118
  integration tests.
- 2026-12-13 — Grid controls, destructive-SQL guard, friendly errors and mobile layout. The browse
  grid gained persisted column hide/resize, a copy-cell action, sticky first column and arrow-key
  navigation. SQL console detects destructively broad DROP/TRUNCATE/DELETE/UPDATE/ALTER statements
  and requires a second confirmation before executing. Database failures are mapped to translated
  messages with the raw driver text behind a technical-details disclosure (SQL console and DDL
  apply). Added a mobile navigation drawer, responsive page headers/actions/forms/grids and
  touch-friendly controls. 153 unit + 117 integration tests.
- 2026-12-13 — Editable database objects. Views, routines, triggers and events now have a proper
  editor: definitions are loaded from the engine, editable in the SQL-style form, previewed and
  applied through the existing one-time DDL token. Existing objects are dropped/replaced
  atomically where the engine allows it (CREATE OR REPLACE on PostgreSQL views/routines, a
  destructive drop + create elsewhere), and each row has edit/drop actions plus create buttons.
  MySQL and PostgreSQL definitions are both supported. 149 unit + 115 integration tests.
- 2026-12-13 — Favorites and recent databases. The tree now has session-backed star toggles and a
  quick bar with pinned/recently opened databases, shown above the grouped tree. Read-only
  object inventory and server diagnostics remain available from each database and the sidebar.
- 2026-12-13 — Server and object inventory. Added a Server page backed by a driver-level
  `ServerAdmin`: uptime, connections, threads/queries, received/sent bytes and slow queries, a
  live process list, and collapsible status/server-variable tables (PostgreSQL uses
  `pg_stat_activity`/`pg_stat_database`/`pg_settings`). Added an Objects page listing views,
  routine/procedure/function definitions, triggers and events with their SQL, linked from each
  database. Both engines are covered by integration tests. 149 unit + 114 integration tests.
- 2026-12-13 — Database explorer navigation. Database names are grouped into a nested tree on
  `__` prefixes (shop__orders → shop › orders), with aggregate database/table/size totals,
  collapsible groups, instant filtering (including group prefix matches) and a root list for
  ungrouped databases. Table lists gained sortable name/engine/rows/size/comment headers while
  preserving the search filter. Covered by a tree unit test, page/sort integration tests and
  screenshots. 149 unit + 112 integration tests.
- 2026-12-13 — Complete translation pass. The eight non-English catalogs went from 59–90 stale
  comparison-tool keys to all 557 current UI keys each, with placeholders preserved. Added missing
  source strings (sidebar, query builder, schema diagram, user account/table detail labels, row and
  schema messages), moved JavaScript labels through a shared `cobalt-i18n` map, translated dynamic
  compare change labels, and set `<html lang>`/`dir` per locale. A catalog parity test now enforces
  key completeness, no empty values, and placeholder preservation. 147 unit + 110 integration tests.
- 2026-12-13 — Final UI overhaul. The light theme’s sidebar is now genuinely light (ice gradient,
  blue icon tiles, cobalt active pill) instead of an inverted rail, so the whole chrome switches
  with the theme. Added a split login hero, a dark SQL editor in both themes, Inter/system typography
  with a larger scale, roomier panels/forms, and fixed the legacy `--muted`/`--line` token aliases
  used by older components. Screenshotted home, browse, structure, users, SQL and login in both
  themes. 146 unit + 109 integration tests.
- 2026-12-13 — Professional polish pass. The sidebar is now a proper rail: connection card with
  green status dot, driver badge and version, per-section rules, rounded icon tiles, a raised
  cobalt active item with a status dot, a session footer note, and consistent hover motion. Home
  action cards gained icon tiles and arrows; page content fades in subtly; control focus states were
  normalized. Screenshotted home, browse, structure, users and databases in both themes.
  146 unit + 109 integration tests.
- 2026-12-13 — Light theme and page composition. Dark stays as-is; light mode gets a deep cobalt
  navigation rail, icy blue content, white/blue cards, stronger borders and a solid cobalt active
  nav item. Every page now has a gradient header card with a blue edge marker, tinted panel heads,
  zebra/hover tables, blue table headers and card-wrapped database/table lists. Fixed active-nav
  highlighting on nested database routes and duplicate catalog/schema labels. Under 1440px
  screenshots in both themes; tests remain green.
- 2026-12-13 — Visual refresh. Replaced the near-black monochrome chrome with a cobalt system:
  deep navy surfaces in dark mode and an icy blue light mode, one cobalt accent used for primary
  buttons, focus rings, active navigation, tabs and charts; blue-tinted borders, soft card shadows,
  larger headings, card-style stats and a branded cobalt mark. Also fixed the mono structure title
  and moved saved queries into a dropdown so the builder toolbar no longer wraps. 146 unit + 109
  integration tests.
- 2026-12-13 — Query builder upgraded and drag-to-relate added. The ERD now creates relationships
  by dragging one column onto another (PK→FK direction detected and swapped), pre-filling the
  preview form. The visual query builder supports editable INNER/LEFT/RIGHT joins (auto-derived
  from FKs), aggregates with GROUP BY/HAVING, DISTINCT, saved queries in localStorage, SQL copy,
  CSV export, and drag-or-click fields into the grid. Verified with unit SQL tests and HTTP runs;
  146 unit + 109 integration tests.
- 2026-12-13 — ERD interaction fixes and management. Wheel/trackpad now pans the canvas; Ctrl/Cmd
  + wheel zooms at the pointer (drag pan and zoom buttons remain). Added a Relationships panel that
  lists every FK with a delete action (through DDL preview), a Fields panel per table with drop
  actions plus Structure/Add column links, and per-card links/double-click to structure. Verified
  live and with a delete-relationship integration test; 140 unit + 108 integration tests.
- 2026-12-13 — Structure editor completed and the ERD shipped. Added editing table options
  (engine/collation/comment via preview), moving an existing column (MySQL FIRST/AFTER), and a
  visual index builder (column checkboxes, generated name when blank). Built the Schema diagram
  from the cobaltdesign prototype's ERD: draggable table cards, dotted canvas, curved
  foreign-key lines anchored to columns, zoom/pan/fit, localStorage layout, and an
  “Add relationship” form that posts through the DDL preview. PostgreSQL references are now
  schema-qualified (diagram and FK form), and DDL resolves the selected schema. Verified live with
  a users→orders foreign key; 140 unit + 107 integration tests.
- 2026-12-13 — Multi-column editing. A new "Add columns" screen (and the create-table form) uses a
  dynamic add/remove row editor; every row has name, type, null, default, auto-increment, comment,
  and the whole batch previews/applies as one statement (or a positioned chain on MySQL). Types are
  now free-form within a strict safe grammar (letter/space base, optional numeric precision and
  `unsigned`), with the curated list as suggestions, so `varchar(20)` and `decimal(10,2)` work.
  The batch can be inserted FIRST/AFTER an existing column. Verified live: five columns added in
  one ALTER with comments and custom types, in order. 139 unit + 103 integration tests.
- 2026-12-13 — Structure column workflow made editor-grade. Column checkboxes with a bulk bar:
  drop selected columns in one ALTER (preview/apply) and build an index from the selected columns;
  add-column gains FIRST / AFTER positioning on MySQL; the index form prefills selected columns.
  Verified live: bulk drop turned `id,a,b,c` into `id,a`, and AFTER positioning inserted `mid`
  between `id` and `a`. 138 unit + 102 integration tests.
- 2026-12-13 — Structure rebuilt as a schema workspace: summary cards (rows/size/columns/indexes/
  FKs/auto-increment), engine metadata (MySQL engine/collation/row format/timestamps, PostgreSQL
  owner/tablespace/size estimate), column table with PRI/UNQ/IDX/FK badges, comments, collation,
  per-column edit/index/drop actions, index and FK management, and table actions: rename,
  empty/truncate, optimize/analyze/check (MySQL) or vacuum/analyze (PostgreSQL), drop — each with a
  confirmation page. Column editor gained comments (MySQL generated in DDL, PostgreSQL displayed
  from the catalog) and existing custom types; add-index now prefills the clicked column. Verified
  live on both engines: rename, truncate, drop; metadata/comments rendered. 136 unit + 101
  integration tests.
- 2026-12-13 — Browse grid rebuilt for a modern editing experience. Inline cell editing with
  type-aware inputs (text, number, date/time, boolean, enum, textarea), NULL/default actions and
  keyboard save/cancel; multi-select with a bulk bar for duplicate/delete; per-row duplicate;
  compact sticky-header grid with hover/selection states; row form gains Save and continue,
  Duplicate and Delete actions. Backed by JSON endpoints (`/cell`, `/rows/delete`,
  `/rows/duplicate`) and `browse.js`; primary-key cells stay read-only inline. Asset URLs are
  versioned to avoid stale CSS/JS. Verified live: cell update persisted, duplicate and bulk delete
  returned counts and changed the table. 135 unit + 99 integration tests.
- 2026-12-13 — User management final gaps closed. Added role creation (CREATE ROLE / NOLOGIN),
  membership admin option (MySQL implemented by revoke+regrant, since MySQL 9 dropped REVOKE
  ADMIN OPTION), MySQL default roles (SET DEFAULT ROLE), full MySQL SSL requirements (SSL, X509,
  CIPHER/ISSUER/SUBJECT), PostgreSQL role parameters (`ALTER ROLE … SET/RESET` via
  pg_db_role_setting) and default privileges (`ALTER DEFAULT PRIVILEGES`, read from pg_default_acl,
  excluding the owner's implicit entries). Verified live: MySQL role creation, admin grant,
  default role, admin revoke and SPECIFIED SSL; PostgreSQL search_path setting, TABLES default
  privilege to PUBLIC, admin option, and revocation. 135 unit + 96 integration tests.
  Remaining by design: matrices show explicit grants only; PostgreSQL table/column scopes follow the
  selected database; per-database role settings and PostgreSQL 16 membership SET/INHERIT options
  are not edited yet.
- 2026-12-13 — User management round two: creating an account can apply initial global
  privileges and, on MySQL, create a database and grant all privileges on it; accounts can be
  renamed (MySQL including host, PostgreSQL ALTER ROLE RENAME); the global privilege form has
  Grant all / Revoke all; PostgreSQL shows the objects the role owns. Verified live: MySQL create
  with SELECT + a new database (grant visible in mysql.db) and rename; PostgreSQL create with
  LOGIN/CREATEDB and rename. 135 unit + 92 integration tests. Still open: default privileges,
  role admin options/default roles, PostgreSQL per-role parameters, and MySQL role creation.
- 2026-12-13 — User management completed to phpMyAdmin depth. Privileges are read from the
  engines' grant storage (MySQL `mysql.user`/`global_grants`/`db`/`tables_priv`/`columns_priv`;
  PostgreSQL ACL arrays via `aclexplode`) and presented as checked matrices for global, database,
  schema (PG), table and column scopes; saving computes the difference and grants/revokes each
  change. Account settings (MySQL lock/expiry/resource limits/SSL; PostgreSQL attributes,
  connection limit, valid-until), password change and role membership are editable. Dropping a
  PostgreSQL role clears explicit grants in every database first, then drops transactionally.
  Verified live on both engines: database/schema/table grants, account lock/connlimit, password
  change and role drop all took effect. 135 unit + 89 integration tests. Limits: only explicit
  grants are shown (owner/PUBLIC/role-inherited rights are not), PostgreSQL table/column scopes are
  for the selected database, and default privileges are not managed yet.
- 2026-12-13 — User management added. A `UserAdmin` seam per driver backs a Users area: list,
  create, drop, server-level privileges and per-database privileges. MySQL shows `SHOW GRANTS`
  and grants/revokes global or `db.*` privileges; PostgreSQL shows role attributes and a
  database-privilege matrix (CONNECT/CREATE/TEMPORARY via `has_database_privilege`) and edits
  attributes with ALTER ROLE. Dropping a PostgreSQL role revokes its database grants in the same
  transaction first, so grant-only dependencies no longer block the drop; owned objects still do,
  with the server's message shown. Passwords are sent to the server and never stored by cobalt.
  Verified live over Apache on both engines (create, grant, attribute change, drop) and covered by
  MySQL and PostgreSQL integration tests. 135 unit + 87 integration tests.
- 2026-12-13 — Compare now works on PostgreSQL schemas. Each side uses the schema selected for
  that database (falling back to `public`), shown in the header; the summary, fragments, row
  details and generated migration SQL all target those schemas. Verified live on PostgreSQL with
  two `app` schemas: integer/bigint and varchar differences rendered, and the migration changed
  the target as expected. MySQL is unchanged (one namespace). Added a PostgreSQL integration test
  covering schema-aware compare and apply; 135 unit + 83 integration tests.
- 2026-12-13 — Compare page rebuilt to match the original implementation. Read the old
  `compare.php`, `compare_tables.php`, `compare_single_table.php`, `get_table_details.php` and
  `comparison.js`; the new page now: reloads results via fetch when either database changes,
  shows the original summary card (tables per database, identical, missing in each), lists
  missing/mismatched tables, gives every row a “compare with” table picker and a
  Summary/Detailed switch that replaces the row via fetch, and renders detailed column/index/FK
  comparison tables with ✓ / ! / ≠ status. Select-all and the migration SQL flow are preserved;
  database choices are remembered in localStorage. A no-JS fallback still renders the full
  summary and detail page. This introduces a small progressive-enhancement script
  (`public/assets/compare.js`), the first JavaScript in the rewrite, scoped to this page.
  Verified over Apache: page, `/results` fragment and row-detail fragment all 200 with real
  type differences (`type: int → bigint`). 135 unit + 82 integration tests.
- 2026-12-13 — Compare page brought up to the original's information density. The summary now
  names missing/mismatched tables, each differing row carries change badges and an inline
  expandable list of the actual differences, and column/index/FK differences show real old→new
  values (e.g. `type: int → bigint`, `nullable: YES → NO`, `default: NULL → 'x'`). Verified over
  Apache with two purpose-built databases; 135 unit + 80 integration tests. No JavaScript was
  added: expansion uses native `<details>`, consistent with the server-rendered design.
- 2026-12-13 — PostgreSQL schemas supported. Non-system namespaces are enumerated; the database
  page offers a schema selector; browse, structure, row CRUD, export, import and DDL resolve tables
  in the selected schema, and new tables go there. Verified over Apache with a demo database:
  selecting `app` listed `app.widgets` only, opening it worked, and DDL previewed/created
  `"app"."gadgets"`. Session changes are now committed before responses are sent, fixing a race
  where a fast next request could read the old session. Compare remains single-schema.
  133 unit + 80 integration tests.
- 2026-12-13 — Final verification sweep: all PHP lints clean; 133 unit tests and 78 integration
  tests green; end-to-end over Apache with a throwaway database — login, home, databases, create
  database, DDL preview/apply (table created), SQL console, CSV export and drop database all
  behaved; PostgreSQL login with a blank database, home and database list all 200; French locale
  rendered. The plan is complete.
- 2026-12-13 — Session loss fixed. Adding the remembered-engine cookie used `header()` with its
  default replace behaviour, which discarded the session cookie PHP had just regenerated on login;
  the redirect looked successful but the next request had no credentials, so the login form came
  back. `Set-Cookie` headers are now appended instead of replaced. Verified with both engines:
  login 302, session cookie present, home/databases/grid/structure all 200. A transient parse error
  in `translations/en.php` (my append after a `var_export` file) briefly produced 500s and was
  repaired in the same pass.
- 2026-12-13 — Login fixes. A PostgreSQL host without an explicit port defaulted to MySQL's
  3306 (the driver was read after the port), so "localhost" produced "Cannot reach the server";
  the default now follows the engine (5432/3306). Failures re-render with engine, host, user and
  database intact and state the exact host:port tried; the engine is remembered in a
  `cobalt_login_driver` cookie for the next visit (nothing else is stored). Verified over Apache:
  `localhost` → 302, failed attempt → 422 with "Attempted: PostgreSQL at 127.0.0.1:59999".
  133 unit + 78 integration tests.
- 2026-12-13 — Translations restored. Recovered the eight non-English dictionaries from the
  pre-rewrite `init.php` (en, fr, es, de, pt, ar, ja, hi, zh; 83 keys each, 59 for ja/hi/zh),
  generated `translations/*.php`, and added a cookie-based locale switcher (`?lang=fr`) in the
  header with English fallback for keys the old app did not have. Verified over Apache: French
  login renders "Hôte"/"Connexion", Arabic renders "كلمة المرور". 129 unit + 75 integration tests.
- 2026-12-13 — PostgreSQL crash root-caused and fixed. Apache's crash report showed libpq's GSS
  negotiation (`select_next_encryption_method` → `pg_GSS_have_cred_cache`) segfaulting in Apache's
  forked child via Heimdal/CoreFoundation. The DSN now passes `gssencmode=disable`; verified over
  Apache with a real database: login 302, databases/database/grid/structure/export all 200.
  `postgres_in_web` is true again; guard and circuit breaker kept. 126 unit + 72 integration tests.
- 2026-12-13 — Diagnosed the PostgreSQL crash precisely: same PHP, ini, drivers and libpq under
  Apache and CLI; PDO *and* `pg_connect()` both die inside Apache (empty reply, SSL on or off),
  while CLI works. The app itself works with PostgreSQL under `cli-server` (verified: login 302,
  home 200). The web guard now allows `cli` and `cli-server`; `php -S` is the documented workaround,
  php-fpm the permanent fix. README updated.
- 2026-12-13 — PostgreSQL database list now counts tables per database by opening each catalog
  briefly; inaccessible ones keep zero. Verified with a second database containing a table.
  124 unit tests + 72 integration tests.
- 2026-12-13 — PostgreSQL cross-database compare and migration. Compare, detail and SQL preview
  open a connection per catalog; apply runs against the target catalog. Verified by comparing two
  PostgreSQL databases and applying the generated `ADD COLUMN` to the target, then re-introspecting
  it. 124 unit tests + 71 integration tests.
- 2026-12-13 — No more empty 500s from the PostgreSQL crash: `ServerConnection` refuses PostgreSQL
  in any non-CLI SAPI unless `postgres_in_web` is explicitly enabled, returning a 422 with an
  explanation. Verified over Apache; CLI/tests unchanged. 124 unit + 70 integration tests.
- 2026-12-13 — PostgreSQL privileges done. Per-table rules come from `has_table_privilege`
  (SELECT/INSERT/UPDATE/DELETE) plus table ownership for ALTER; the same grid and structure
  gating applies. Verified with a temporary role granted only SELECT: write and ALTER were
  correctly denied. 124 unit tests + 70 integration tests.
- 2026-12-13 — Driver circuit breaker: a marker is written before a PostgreSQL connect and cleared
  on success; a marker left by a crashed process suspends PostgreSQL for 10 minutes and renders an
  explanatory error instead of another empty page. Verified under Apache by planting a crashed
  marker: the login POST returned 422 with the explanation. 123 unit tests + 68 integration tests.
- 2026-12-13 — CLI `schema:dump` gains `--driver=pgsql` (default port 5432, database required);
  the login hint now says the PostgreSQL database field is optional. Verified dumping the local
  `postgres` database.
- 2026-12-13 — PostgreSQL database field is optional: blank connects to `postgres`, the database
  list comes from `pg_database`, and browsing another database reconnects automatically
  (`forCatalog`). Verified from CLI: 5 catalogs listed, target database browsed. Apache still
  can't exercise this until the local `pdo_pgsql` crash is fixed.
- 2026-12-13 — M10: structure-page DDL controls are now privilege-gated too. Verified again with
  a temporary read-only MySQL user: no Add column/index/foreign-key buttons and no drop forms
  rendered. 119 unit tests + 67 integration tests.
- 2026-12-13 — M10: privilege awareness for MySQL. `SHOW GRANTS` is parsed into global/database/
  table rules; the grid hides Insert and Edit/Delete when the user lacks them. Verified with a
  temporary read-only user: login worked, the grid rendered, and no write affordances appeared.
  119 unit tests + 67 integration tests. Still pending: PostgreSQL privileges, same gating on the
  structure page's DDL buttons, old translations.
- 2026-12-13 — M10: CSV import added. Header row maps to columns, unknown headers rejected, all
  rows in one transaction so a bad row rolls back, 5 MB / 5000 row limits. Verified over Apache:
  a two-row file imported, then the demo database was dropped. 115 unit tests + 67 integration
  tests. Remaining in M10: privileges view, old translations.
- 2026-12-13 — M10 partially done. CSV export (streamed; caught and fixed a PHP 8.4 fputcsv
  deprecation leaking into the file), create/drop database with confirmation, and the pre-rewrite
  app deleted (its entry point, pages, classes and assets). README rewritten for v1 and VERSION
  bumped to 1.0.0. 115 unit tests + 65 integration tests green. Remaining: import, privileges,
  old translations, plus the Postgres follow-ups.
- 2026-12-13 — M9 done. Account mode: cobalt users with saved connections, AES-256-GCM-encrypted
  passwords, connection picker, and a middleware gate that forces a connection before other pages.
  CLI gains `key:generate` and `user:create`. 115 unit tests + 63 integration tests, including
  account login and picker over HTTP. Found and fixed an empty-secret encryption edge case.
- 2026-12-13 — M8 implemented. Driver seam with MySQL and Postgres drivers: DSN, quoting,
  capabilities, introspection, DDL, type families, login engine/database selection and PG error
  mapping. Postgres runs browse/CRUD/DDL/console and is covered by `PostgresTest`; 110 unit tests
  + 59 integration tests green. Environment issue found: this machine's Apache crashes on
  `pdo_pgsql` connect (minimal probe reproduces), so PG cannot yet be used through the web server
  here even though CLI works. Postgres v1 is public-schema only.
- 2026-12-13 — M7 done, **v1 complete**. Compare gains "Apply to target": explicit table selection,
  reviewed statements targeted at the right database, destructive warnings, one-time apply token.
  Verified against two demo databases: right gained the missing `total` column and lost its extra
  `legacy` table; re-comparison reported 2 identical, 0 different. Fixed a real bug found here:
  migration statements were qualified with the source database, so CREATE/ALTER would have hit the
  wrong schema. 105 unit tests + 55 integration tests.
- 2026-12-13 — M6 done. SQL console: statement textarea with optional database, result grid with
  timing and affected/row counts, 500-row cap, and session history with pre-fill. Verified against
  `information_schema` (2 rows, 0.7 ms) and an invalid statement (SQLSTATE shown). 105 unit tests +
  52 integration tests.
- 2026-12-13 — M5 done. DDL forms for create table, add/change/drop column, add/drop index and
  add/drop foreign key, all behind a preview screen with a one-time apply token. Verified through the
  app: preview showed the qualified CREATE TABLE, apply created it, structure page listed the new
  table; column/index/FK operations covered by integration tests. Fixed two bugs found here:
  statements were unqualified ("no database selected") and the apply redirect dropped the
  subdirectory base path. 101 unit tests + 44 integration tests.
- 2026-12-13 — M4 done. Row CRUD: generated insert/edit forms, NULL and "use default" toggles,
  key-based edit/delete with a confirmation page, and write errors mapped to readable messages.
  Verified through the real app: insert → 302, edit form shows the row, update → "Renamed"/0 in the
  database, duplicate email → 422 "already exists", delete confirm → 200, delete → row gone.
  Integration tests cover duplicate, missing-FK and RESTRICT-referenced deletes. 101 unit tests +
  37 integration tests. Two design choices recorded in D21.
- 2026-12-13 — M3 done. Browse: database → table list (filterable), table grid with sortable headers,
  contains/exact filter, 25/50/100 page sizes, total counts and structure page (columns, indexes,
  FKs). Verified against a 38-row demo database (created and dropped): filter, sort, page 2 of 38
  and structure all correct. 84 unit tests + 29 integration tests. Notes: OFFSET paging with
  primary-key ordering (D20); binary cells are summarised rather than hex-dumped.
- 2026-12-13 — navigation fixes after review. Landing page is a Welcome dashboard (server, totals,
  largest databases, actions) instead of a raw database list; the sidebar is a grouped nav
  (Home / Databases / Compare) with icons, an active marker and Disconnect pinned to the bottom;
  `/compare` now opens on an actual comparison using default source/target, with the picker moved
  into a toolbar on the summary — clicking Compare no longer lands on an empty form. Login and
  post-login redirect go to `/`. 77 unit tests + 18 integration tests.
- 2026-12-13 — M2.5 done. Compare rebuilt on the model at `/compare`: picker with `__` optgroups,
  summary with counts and status badges, per-table detail with columns/indexes/FKs, compare against
  a differently named table, batch selection, and generated SQL (destructive statements flagged).
  Verified against two demo databases (created and dropped): narrowed column → `MODIFY`, missing
  column → `ADD`, extra table → `DROP` flagged destructive. 77 unit tests + 17 integration tests.
  Also fixed `Request::create` ignoring query strings, and a CSS specificity bug that left numeric
  table headers misaligned.
- 2026-12-13 — M2 done. Schema model, MySQL introspector, type classifier, capabilities, metadata
  cache and `bin/cobalt schema:dump`. 61 unit tests + 11 integration tests green. CLI dumps 38
  tables of the `mysql` schema and reports the composite primary key of `columns_priv` in key order.
  Brand fixed: glyph + wordmark in the top-left of both the login screen and the app shell.
- 2026-12-13 — Light-theme chrome retint. Replaced the hardcoded white sidebar, topbar, page
  header, panel header and table-header surfaces with palette-tinted `surface` tokens derived from
  the active palette. Kept the sidebar light rather than inverted; added the same treatment for
  OS-light fallback and fixed page-header action buttons wrapping off the right edge.
- 2026-12-13 — Query builder drag fix. Native HTML5 drag was cancelling because the source used
  `effectAllowed='copy'` while the join targets requested `dropEffect='link'`; changed the source
  to allow all effects. The duplicate-table button was also being clipped out of the table list;
  it is now visible beside each table and adds the base table plus a copy, in addition to the
  existing card `+` control.
- 2026-12-13 — Query workspace phases 1–3. Added a shared `QueryType` model, Select/Insert/Update/
  Delete/Console switch, console↔builder SQL/database handoff (including drafts), multi-statement
  SQL-tab execution with one result set/tab per SELECT, and simple visual action builders with
  preview, confirmation, full-table acknowledgement and parameterized execution. Parameters for
  saved queries and action transactions remain. 166 unit + 133 integration tests.
- 2026-12-13 — Database page simplification. The header is one compact row with a live
  table/engine/comment filter, Create table and a grouped Actions menu; the bulk bar stays hidden
  until at least one table is selected. Objects now explains views/routines/triggers/events in
  place. 166 unit + 132 integration tests.
- 2026-12-13 — Custom-join round-trip. The SQL parser no longer requires a foreign-key-backed
  join; designer-generated custom joins are restored as custom joins with their ON columns and
  INNER/LEFT/RIGHT type. Added parser unit coverage and verified Apply to design from the SQL tab.
  163 unit + 132 integration tests.
- 2026-12-13 — Query builder SQL visibility fix. Generated SQL was being written to the transparent
  editor textarea without refreshing the highlighted overlay, so the SQL appeared blank. Setting
  generated SQL now dispatches an editor update event; both build and run paths refresh the
  highlight layer.
- 2026-12-13 — Query builder join lines now terminate at the actual field rows. Each edge is drawn
  from the source field's left/right edge to the target field, so vertical field offsets and tall
  cards produce a visibly sloped field-to-field connection.
- 2026-12-13 — Query builder SQL editor fail-open. Added a fallback that renders plain visible
  textarea text if the highlight overlay ever fails to populate; generated SQL is highlighted once
  the overlay confirms content.
- 2026-12-13 — Clicking the Design tab from an edited SQL view now applies the SQL automatically
  (same constrained parser as Apply to design); unsupported SQL stays on the SQL tab with its
  error. This removes the extra Apply click for normal round-tripping.
- 2026-12-13 — Query builder join line visibility. Applying SQL rendered the join row while the
  Design pane was still hidden; card/field bounding boxes were zero, so the SVG path was drawn at
  0,0. The canvas is now redrawn after Design becomes visible, so custom/FK join edges render
  between the actual fields.
- 2026-12-13 — Query builder SQL robustness. An unqualified `JOIN` left the optional type capture
  undefined, emitting a PHP warning before the parse JSON (`Unexpected response`). Fixed the
  optional group, supported `table.*` in SQL→Design, made all JSON responses invalid-UTF8-safe
  with a JSON error fallback, and added diagnostics for non-JSON AJAX responses.
- 2026-12-13 — Action-query UX correction. Delete/Update now show the number of matching rows in
  Preview, Run becomes clickable after Preview and explains when confirmation/full-table
  acknowledgement is missing, stale errors are cleared after success, and auto-increment columns are
  not preselected as update values. 166 unit + 133 integration tests.
