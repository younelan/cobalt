# Troubleshooting

## I cannot connect

Check these in order:

1. **Host and port** — `127.0.0.1:3306` for MySQL/MariaDB, `127.0.0.1:5432` for
   PostgreSQL.
2. **Username and password** — a database account, not your computer login.
3. **Server is running** — ask the person who runs the database.
4. **Network access** — a firewall or VPN may block the port.
5. **PHP extensions** — `pdo_mysql` and/or `pdo_pgsql` must be installed.

If you use account mode, check that the saved connection still has the right host and
password.

## PostgreSQL: I do not see my tables

PostgreSQL databases contain schemas. Use the **schema** selector on the database page.
Cobalt remembers the schema per database. A link can also include `?schema=name`.

The compare page compares one schema on each side; the selected schema is shown in the
header.

## I was disconnected

In direct mode, Cobalt keeps database credentials only for the browser session. If the
session expires or the server restarts, sign in again. In account mode, your Cobalt
session may have expired; sign in again and choose the saved connection.

## A table or database is missing

- Check that you are connected to the right server and database.
- On PostgreSQL, check the selected schema.
- Your database account may not have permission to see the object.
- Use the filter on the database page to clear a search.

## My change failed

Cobalt shows the database's error message. Common causes:

- a duplicate primary key or unique value;
- a foreign key pointing to a row that does not exist;
- a required column left empty;
- a value of the wrong type or too long;
- the database account lacks permission.

The failed change was not applied. Correct the value and try again.

## A destructive action asks for confirmation

This is intentional. Read the SQL or the object list before confirming. If you are not
sure, cancel, export the data, and ask someone to review the change.

## I lost a query draft

Drafts are saved per database in the browser. They can be lost if you clear browser
storage, use another browser, or work in a private window. Copy important SQL into a
file as well.

## The interface is in the wrong language

Use the language button in the top bar. Cobalt remembers the choice in a cookie. Missing
translations fall back to English.

## Everything looks slow

- Add a `LIMIT` to exploratory queries.
- Use **Check query** in the query builder to inspect the plan.
- Compare large schemas one selected group of tables at a time.
- Export and import large data sets instead of copying many rows through the compare
  wizard.

## Still stuck?

Write down:

1. what you clicked,
2. the exact error message,
3. the database type and version,
4. whether you were comparing, editing, importing or running SQL.

That information makes it much easier for someone to help.

[Back to documentation](README.md)
