# Cobalt

**COBALT** — **CO**mpare, **B**rowse, **A**ccess, **L**ist, **T**ools.

A focused database explorer for MySQL/MariaDB and PostgreSQL. Show tables, browse and edit rows,
inspect schemas, and compare databases — including individual tables — in one lightweight web app.
Small PHP core, PDO only, no ORM.

## Features

- **Browse** databases → tables → rows in a modern grid: click a cell to edit it in place (type-aware
  inputs, NULL/default), select rows for bulk duplicate or delete, duplicate single rows, sort,
  filter, change page size, and jump to the structure view (columns, indexes, foreign keys).
- **Row editing** generated from column metadata: NULL and "use default" toggles, enum/boolean
  widgets, readable duplicate-key / foreign-key / not-null errors.
- **Structure workspace**: table summary (rows, size, indexes, foreign keys, engine metadata),
  column tables with key badges, comments and per-column actions, plus rename, empty/truncate,
  optimize/analyze/vacuum and drop. Columns can be selected in bulk to drop together or build an
  index, and **several columns can be added at once** with an add/remove-row editor (custom types
  such as `varchar(20)` or `decimal(10,2)` are accepted with suggestions, comments included, and a
  batch can be inserted FIRST or AFTER a column on MySQL). The create-table form uses the same
  dynamic rows. Schema changes always show the SQL first and apply from a single-use token.
- **Compare and harmonize** two databases with the original tool's workflow: results load as you
  pick databases, the header and every result show which database is the source and which is the
  target, and the summary counts tables/identical/missing for both sides. Each table can be compared
  with a differently named table on the other side. Differences keep the classic color coding —
  red missing pills, amber mismatches, blue index pills — with type icons for columns, indexes and
  foreign keys, concrete values (`type: int → bigint`, nullability/defaults, index columns), and a
  Summary/Detailed switch. On PostgreSQL each side uses the schema selected for that database
  (shown in the header), so schemas beyond `public` are compared correctly.
- **Guided fixes**: tick the tables you want, choose **Fix selected**, then filter the work on a
  **What to fix** screen (missing tables/columns/indexes/foreign keys and their changed variants;
  only applicable categories appear). The wizard then shows one screen per selected table with every
  difference of the checked kinds and a direction choice per item: add to the target, remove from the
  source, or use the source/target version. Missing tables can copy their definition, copy
  definition and rows, or be deleted from the extra side. Review the generated SQL for each side,
  including destructive statements and data copies, then apply it. The compare page works without
  JavaScript; dynamic reloads and the fix wizard are progressive enhancement.
- **Visual query builder**: pick tables, drag fields into an Access-style grid, auto-joins from
  foreign keys with editable INNER/LEFT/RIGHT types, aggregates (COUNT/SUM/AVG/MIN/MAX with
  GROUP BY/HAVING), DISTINCT, criteria, sorting, saved queries, SQL copy and CSV export. Design,
  SQL and Datasheet views can be switched without leaving the builder. The SQL view runs read-only
  SELECTs and can apply the supported SELECT subset back into Design; unsupported SQL stays
  SQL-only. Tables can be duplicated for self-joins. Dragging a field onto another field or table
  opens a join dialog where INNER/LEFT/RIGHT is chosen; custom joins round-trip back into Design.
  Tables are added from a dropdown; choosing the same table again creates an aliased copy, copies
  can be removed/reordered, joins can be removed, and the canvas grows to fit tall tables. The SQL
  view has the same keyword highlighting and FROM/JOIN/alias-aware autocomplete as the SQL console.
  Queries start with a type-first flow, grouped into read/analyse (Select, Crosstab, Find
  Duplicates, Find Unmatched, Union), change data (Insert, Append, Update, Delete, Make Table) and
  advanced SQL (Pass-Through, SQL/Console). Guided types use Design, SQL and Datasheet views.
  Drafts autosave per database and can be restored or discarded, destructive SQL is confirmed,
  undo/redo and keyboard shortcuts work across the designer, and filters support nested All/Any
  groups, summarize (group/count/sum/avg/min/max), calculated fields and an EXPLAIN-based check.
- **SQL console** with syntax highlighting, schema-backed autocomplete (tables after FROM/JOIN,
  columns after SELECT/WHERE and alias-dot completion), results above the editor, inline editing
  for simple single-table SELECTs, last-query recall, timings and session history. Destructive
  statements — including DROP DATABASE/TABLE, TRUNCATE, unqualified DELETE/UPDATE and multi-
  statement scripts — are classified and require an explicit acknowledgement before running.
- **Exports and restore**: SQL dumps, zipped CSV archives and SQLite databases from the database or
  table Export menus; import SQL scripts with statement preview, or SQLite files with table/row
  review. Bulk table actions support empty, drop, copy and move, including PostgreSQL cross-database
  copy; database rows have Copy/Export/Delete actions.
- **Create/drop databases** and copy them, with partial-target cleanup on failure.
- **Two auth modes**: direct (database credentials per session) or cobalt accounts with saved
  connections and encrypted passwords. The login form remembers the engine you used last.
- **User management**: list, create and drop accounts/roles, and edit **current** privileges as
  checkboxes at every level — global/server, database, schema (PostgreSQL), table and column — read
  from the engine's grant tables/ACLs, not from `SHOW GRANTS` text. Create an account with initial
  privileges (and on MySQL optionally a database granted to it), rename accounts, use Grant all /
  Revoke all, see objects a PostgreSQL role owns, edit account settings (lock, password expiry,
  resource limits, SSL for MySQL; attributes, connection limit, password expiry for PostgreSQL),
  change passwords and manage role membership. Passwords are sent to the server
  and never stored by cobalt.
- **Nine interface languages** — English, French, Spanish, German, Portuguese, Arabic, Japanese,
  Hindi and Chinese — switched from the header and remembered in a cookie. Missing strings fall
  back to English.

## Documentation

Beginner-oriented guides are available as HTML in
[`documentation/index.html`](documentation/index.html). Markdown sources sit beside the rendered
pages:

- [Getting started](documentation/getting-started.md) — sign in, choose a database, learn the layout
- [Browsing and editing](documentation/browsing-and-editing.md) — rows, cells, columns and indexes
- [Compare and harmonize](documentation/compare-and-harmonize.md) — compare, select fixes, apply
- [Query builder](documentation/query-builder.md) — build queries without writing SQL
- [SQL console](documentation/sql-console.md) — run SQL directly and handle warnings
- [Import and export](documentation/import-and-export.md) — backups, restores and bulk table work
- [Users and permissions](documentation/users-and-permissions.md) — accounts, grants and roles
- [Troubleshooting](documentation/troubleshooting.md) — common connection and permission problems

## Requirements

- PHP 8.3+ with `pdo_mysql` and/or `pdo_pgsql`, `openssl`, `sqlite3`/`pdo_sqlite` and `zip` for
  SQLite exports, account mode and CSV archives.
- Composer.

## Install

```bash
composer install
```

Point the web server at `public/` (recommended). If you cannot set a virtual host, the repository
root also works: `index.php` forwards to the front controller.

Apache:

```apache
<VirtualHost *:443>
    ServerName cobalt.example.com
    DocumentRoot /var/www/cobalt/public
    <Directory /var/www/cobalt/public>
        AllowOverride None
        Require all granted
        FallbackResource /index.php
    </Directory>
</VirtualHost>
```

nginx:

```nginx
server {
    listen 443 ssl;
    server_name cobalt.example.com;
    root /var/www/cobalt/public;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }
}
```

Subdirectory installs: expose `public/` at that path (`ln -s /var/www/cobalt/public /var/www/site/cobalt`).
URLs default to PATH_INFO (`/cobalt/index.php/databases`), which needs no rewrite rules; set
`pretty_urls => true` in config once rewriting is configured.

Do not rely on `.htaccess` for confidentiality. Non-public directories ship their own deny file, but
a document root outside the code is the real protection.

## Configuration

`config/config.php`:

| Key | Meaning |
|---|---|
| `auth_mode` | `direct` (default) or `account` |
| `base_path` | `null` to detect, or e.g. `/cobalt` |
| `pretty_urls` | `false` = PATH_INFO URLs, `true` = clean paths (needs rewriting) |
| `debug` | show exception details |
| `account_store`, `app_key_file` | account mode paths (defaults under `config/`) |

### Account mode

```bash
php bin/cobalt key:generate                    # config/app_key.php (0600)
php bin/cobalt user:create --username=youness  # prompts for a password
```

Set `auth_mode => 'account'`, sign in, then add connections from the picker. Passwords are encrypted
with AES-256-GCM. The key sits next to the data, so it protects backups and stolen files, not a
compromised host.

## CLI

```bash
php bin/cobalt schema:dump --database=mysql --host=127.0.0.1 --user=root
```

Prints the introspected schema model as JSON (used by tests and handy for debugging).

## Tests

```bash
composer test       # unit and golden SQL tests, no database needed
composer test:db    # integration: MySQL and PostgreSQL when available
```

Integration targets default to local servers and can be overridden:

- MySQL: `COBALT_TEST_HOST`, `COBALT_TEST_PORT`, `COBALT_TEST_USER`, `COBALT_TEST_PASSWORD`
- PostgreSQL: `COBALT_TEST_PG_HOST`, `COBALT_TEST_PG_PORT`, `COBALT_TEST_PG_USER`,
  `COBALT_TEST_PG_PASSWORD`, `COBALT_TEST_PG_DATABASE`

Tests create throwaway databases and drop them afterwards.

## PostgreSQL notes

Databases are listed and switchable; a blank database connects to `postgres`. Every non-system
**schema** is browsable: pick one on the database page (remembered per database) and browse, edit,
export, import or create tables there. A `?schema=name` query parameter overrides the selection for a
single link. Comparison pairs one schema at a time.

cobalt passes `gssencmode=disable` in the libpq DSN. On some macOS/Homebrew builds, libpq's GSS
(Kerberos) negotiation crashes Apache's forked child — a segfault inside
`select_next_encryption_method` → `pg_GSS_have_cred_cache` → Heimdal → CoreFoundation. Skipping GSS
avoids the crash entirely; SSL/TLS still works normally. This was diagnosed from Apache's own crash
report, not guessed.

`postgres_in_web` (default `true`) can be set to `false` to refuse PostgreSQL in the browser. The
driver circuit breaker (`storage/cache/pgsql-health.json`) suspends PostgreSQL for ten minutes if a
connect still kills the process, and the login shows an explanatory error instead of a blank page.

## License

MIT — see [LICENSE](LICENSE).
