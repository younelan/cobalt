# SQL console

The SQL console is for writing SQL directly. You can use it for quick checks, complex
queries, or statements the visual builder does not cover.

![SQL console](images/sql-console.jpg)

## Run a query

1. Click **SQL** in the sidebar. This opens the **Query workspace**.
2. Choose **SQL / Console** as the query type.
3. Choose the database.
4. Write or paste SQL.
5. Click **Run**.

Autocomplete suggests table names after `FROM` or `JOIN`, and column names after
`SELECT` or `WHERE`. Alias completion such as `u.` also works.

The result appears above the editor. The console shows the execution time, and keeps a
session history and the last query.

## Edit results

For a simple single-table Select, Cobalt can edit a result cell in place. This is a
shortcut for small corrections, not a replacement for a controlled update.

## Destructive SQL

Cobalt classifies statements that can remove or change a lot of data, including:

- `DROP DATABASE`
- `DROP TABLE`
- `TRUNCATE`
- `DELETE` or `UPDATE` without a `WHERE`
- scripts with multiple statements

You must acknowledge the warning before those statements run. Read the warning and the
statement carefully.

> A `DELETE` without a `WHERE` removes every row. A `DROP` removes the object. Neither is
> automatically undoable.

## Multi-statement scripts

You can run several statements separated by semicolons. Cobalt shows the statement
preview and treats the script as destructive when appropriate. If one statement fails,
check the error and the data before retrying.

## Tips for beginners

- End with `LIMIT 100` while exploring a large table.
- Use `SELECT * FROM table LIMIT 10` to see the shape of the data.
- Copy and keep the SQL that worked; the session history can help.
- Ask before running an `UPDATE`, `DELETE` or `DROP` on a shared database.

Next: [Import and export](import-and-export.md)

[Back to documentation](README.md)
