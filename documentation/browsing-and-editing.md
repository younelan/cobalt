# Browsing and editing

This guide covers everyday table work: reading rows, editing a cell, filtering, and
understanding a table's structure.

![Browsing a table](images/browse.jpg)

## Browse rows

1. Open a database.
2. Click a table.
3. The **Browse** tab shows one page of rows.

You can:

- Change the page size.
- Sort by clicking a column heading.
- Move between pages.
- Filter or search the table, depending on the table page controls.

The grid shows the real stored values. `NULL` means "no value"; it is different from an
empty string.

## Edit one cell

1. Click the cell you want to change.
2. Cobalt opens an editor suited to the column type.
3. For nullable columns, use the **NULL** control when you mean "no value".
4. For columns with a default, use the **default** control to let the database choose.
5. Save the edit.

Cobalt reports readable errors for common problems, such as:

- duplicate primary keys,
- a value that breaks a foreign-key link,
- a required column left empty,
- a value that is too long or has the wrong type.

If an edit fails, the database was not changed. Correct the value and try again.

## Select rows for bulk work

Use the row checkboxes to select several rows, then choose a bulk action such as
duplicate or delete. The action applies to the selected rows only.

> Deleting rows cannot be undone unless you have a backup. Check the selection count
> before you confirm.

## Duplicate a row

Use the row's duplicate action. Cobalt copies the values into a new row. You usually
need to change the primary key or another unique value before saving.

## Understand the structure

Open the **Structure** tab to see:

- **Columns** — name, type, nullability, default, comments and key badges.
- **Indexes** — which columns are indexed and whether the index is unique.
- **Foreign keys** — which table and columns a relationship points to.

![Table structure](images/structure.jpg)

The structure view is the safest place to check what a column really stores before you
edit data.

## Change a table

From the structure workspace you can, when your account has permission:

- add one or several columns;
- rename or change a table;
- add or drop indexes;
- add or drop foreign keys;
- empty, truncate, optimize, analyze, vacuum or drop a table.

Every schema change shows a SQL preview. Read it before confirming.

> **Drop**, **truncate** and **empty** are destructive. They can remove data or the whole
> table. Export first if the data matters.

## Add several columns at once

The add-column editor lets you add multiple rows before applying. Each row has a name,
type, nullable/default settings and optional comment. Custom types such as
`varchar(20)` or `decimal(10,2)` are accepted. On MySQL you can also choose where the
new columns go: first, or after a named column.

Next: [Compare and harmonize](compare-and-harmonize.md)

[Back to documentation](README.md)
