# Compare and harmonize

Compare helps you answer two questions:

1. How are these two databases different?
2. Which differences do I want to fix?

Cobalt calls the database on the left the **source** and the one on the right the
**target**. The usual goal is "make the target match the source", but you can choose
the opposite direction for individual changes.

![Compare results](images/compare.jpg)

## Compare two databases

1. Click **Compare** in the sidebar.
2. Choose a **Source** database.
3. Choose a **Target** database.
4. Click **Compare**.

The results update without reloading the page. The source and target names stay visible
at the top and on every result row.

The summary shows:

- how many tables each database has,
- how many are identical,
- how many are missing from the source,
- how many are missing from the target.

## Read the differences

Each table row has a status:

- **Identical** — no differences found.
- **Missing in source** — the table exists only in the target.
- **Missing in target** — the table exists only in the source.
- **Structure mismatch** — both sides have the table, but something differs.

The comparison uses the original color coding:

- **Red** pills — missing columns or foreign keys.
- **Amber** pills — changed columns.
- **Blue** pills — indexes.

Icons and labels distinguish a **column**, an **index** and a **foreign key**. A key
icon marks a foreign key. The pills also show which database an item belongs to.

Use **Summary** for the short list and **Detailed** for complete column, index and
foreign-key tables.

## Fix selected tables

1. Tick the tables you want to work on.
2. Click **Fix selected**.
3. The wizard opens on **What to fix**.

### What to fix

Only categories that apply to the selected tables are shown:

- Missing tables
- Missing columns
- Column differences
- Missing indexes
- Index differences
- Missing foreign keys
- Foreign key differences

Each category shows how many items it contains. Uncheck a category you do not want to
touch. For example, unchecking the index categories hides index-only work and skips
tables that only have index differences.

### One table at a time

Click **Next** after choosing the categories. The wizard shows one table per screen.
Every item of the chosen kinds is listed with:

- its type icon and name,
- the source and target values,
- a status such as **Changed**, **Only in source** or **Only in target**,
- a direction choice.

The choices mean:

- **Add to target** — the source version wins and is created on the target.
- **Remove from source** — the target version wins and the source copy is removed.
- **Use source version** — change the target to match the source.
- **Use target version** — change the source to match the target.
- **Skip** — leave this item alone.

Use **Back** and **Next** to move through the tables. **Review changes** builds the
preview.

![Choosing what to fix](images/fix-what-to-fix.jpg)

![Fixing one table](images/fix-table.jpg)

## Tables that exist on only one side

For a missing table you can choose to:

- copy only the table definition,
- copy the definition and all rows,
- delete the table from the side where it is extra.

Copying rows is useful for a small lookup table. For large tables, use an export and
import instead, or plan a maintenance window.

## Review before applying

The preview lists the actions you chose and groups the generated SQL under:

- **Run on source**
- **Run on target**

Data copies are listed separately. Destructive statements are flagged.

Read the preview carefully, then click **Harmonize**. Cobalt applies each statement to
the correct database.

> **Schema changes are immediately applied.** MySQL DDL cannot always be rolled back
> automatically. Test on a copy of the database first when the data matters.

## If something looks wrong

- Check the source and target labels at the top.
- Open **Detailed** for the table.
- Remember that an index with a different name is still a different index to Cobalt.
- Use **Fix selected** only for the tables you are ready to change.

Next: [Query builder](query-builder.md)

[Back to documentation](README.md)
