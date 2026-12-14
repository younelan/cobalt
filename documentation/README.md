# Cobalt documentation

**COBALT** stands for **CO**mpare, **B**rowse, **A**ccess, **L**ist and **T**ools: a focused
database explorer for MySQL, MariaDB and PostgreSQL. Show tables, browse and edit data, inspect
schemas, and compare databases or the tables inside them.

These guides are written for people who are new to database tools as well as for experienced
users who want a quick reminder.

Cobalt lets you look at databases, edit data, change tables, compare two databases,
run queries, and import or export data from a web browser. You do not need to know SQL
to do most everyday work.

> **New here?** Read [Getting started](getting-started.md) first. It explains the screen,
> the words Cobalt uses, and the safest way to explore.

## Guides

| Guide | What it covers |
|---|---|
| [Getting started](getting-started.md) | Sign in, choose a database, understand the layout, learn the basic words |
| [Browsing and editing](browsing-and-editing.md) | Open tables, edit rows, sort and filter, inspect columns, indexes and foreign keys |
| [Compare and harmonize](compare-and-harmonize.md) | Compare two databases, choose fixes, preview the SQL and apply changes |
| [Query builder](query-builder.md) | Build a query without writing SQL, use filters and summaries, run it |
| [SQL console](sql-console.md) | Run SQL, use autocomplete, read results and handle destructive statements |
| [Import and export](import-and-export.md) | Back up a database, export CSV, restore SQL, copy or move tables |
| [Users and permissions](users-and-permissions.md) | Create accounts, read grants, change passwords and roles |
| [Troubleshooting](troubleshooting.md) | Fix common connection, PostgreSQL, permission and safety problems |

## The words you will see

- **Server** — the computer running MySQL/MariaDB or PostgreSQL.
- **Database** — a container for related tables. One server can hold many databases.
- **Table** — data arranged in rows and columns, like a spreadsheet.
- **Row** — one record, such as one user or one order.
- **Column** — one field in every row, such as `email` or `created_at`.
- **Primary key** — the column (or columns) that identifies each row.
- **Index** — a lookup structure that makes some searches faster.
- **Foreign key** — a rule that links a row to a row in another table.
- **Schema** — a namespace inside a PostgreSQL database. MySQL uses the database name
  as the schema. In Cobalt you normally just pick the database or schema from a list.
- **SQL** — the language databases use. Cobalt writes it for you in many places and
  always shows it before a schema change.

## A safe way to learn

1. Start by **looking**: browse tables and open the structure view.
2. Use **Summary** and **Detailed** without changing anything.
3. Before editing, make a backup or export the table.
4. When Cobalt shows a **SQL preview**, read it before you confirm.
5. Destructive actions — drop, truncate, delete, empty — are marked. They cannot always
   be undone.

> Cobalt never hides the SQL for a schema change. If you are unsure, copy the preview
> and ask someone to check it before applying.

## Cobalt version

These guides describe Cobalt 0.5.

[Back to Cobalt](../index.php)
