# Import and export

Use export before a risky change, to move data between servers, or to keep a copy.

## Export a database or table

Open a database or table and choose **Export**. Depending on the page, you can create:

- a **SQL dump** — schema and data, ready to restore;
- a **zipped CSV archive** — one CSV per table for spreadsheets;
- a **SQLite database** — a portable single-file copy.

Choose the format you need, then download the file. For a full backup, use the SQL
format and keep the file somewhere safe.

## Import SQL

1. Open the database that should receive the data.
2. Choose **Import**.
3. Select a `.sql` file.
4. Review the statement preview.
5. Confirm the import.

The preview shows the statements before they run. Check the target database name at the
top; importing into the wrong database is a common mistake.

> A SQL file can contain `DROP` or `DELETE` statements. Read the preview, and restore
> only files you trust.

## Import SQLite

Choose a SQLite file, then review the tables and rows Cobalt found. Select what you want
to import and confirm. Cobalt creates the tables or inserts the rows into existing
tables where the structure allows it.

## Copy, move, empty and drop tables

Database pages and table lists offer bulk actions:

- **Copy** — create a copy, including PostgreSQL cross-database copy.
- **Move** — copy and then remove the original; review the confirmation.
- **Empty** — remove all rows but keep the table.
- **Drop** — remove the table completely.

Destructive bulk actions show which tables will be affected.

> If a copy fails halfway, Cobalt reports the partial result. Check what was created
> before retrying.

## A safe backup habit

Before a schema change or a large import:

1. Export the database as SQL.
2. Store the file outside the web server.
3. Test the restore on a small copy if the data is important.

Next: [Users and permissions](users-and-permissions.md)

[Back to documentation](README.md)
