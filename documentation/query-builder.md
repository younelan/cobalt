# Query builder

The query builder lets you create a query by choosing tables and fields instead of
writing SQL. You can open the generated SQL at any time, and simple Select queries can
be brought back from SQL into the designer.

Use it when you want to look at data, filter it, group it, or prepare a safe change
without remembering SQL syntax.

![Query types in the Query workspace](images/query-types.jpg)

## The four steps

Cobalt asks for the same four things every time:

1. **Type** — what kind of query do you want?
2. **Database** — which database should it run against?
3. **Query** — which tables, fields and conditions?
4. **Result** — run it and read the answer.

Start with **Select**. It only reads data.

## Choose a query type

The types are grouped by what they do:

| Group | Types | Use it for |
|---|---|---|
| **Read & analyse** | Select, Crosstab, Find Duplicates, Find Unmatched, Union | Answers without changing data |
| **Change data** | Insert, Append, Update, Delete, Make Table | Adding, changing or removing rows |
| **Advanced** | Pass-Through, SQL/Console | Writing SQL directly |

Quick descriptions:

- **Select** — choose tables and fields, filter and sort, then view the rows.
- **Crosstab** — summarise rows against columns, with totals.
- **Find Duplicates** — find rows that share the same values in chosen fields.
- **Find Unmatched** — find rows with no match in another table.
- **Union** — combine two or more Select results.
- **Insert** — add a row by filling in values.
- **Append** — copy rows from one table into another.
- **Update** — change values in existing rows.
- **Delete** — remove rows from one table.
- **Make Table** — create a new table from a query result.
- **Pass-Through** — send database-specific SQL directly.
- **SQL/Console** — paste SELECT, INSERT, UPDATE, DELETE or DDL.

The type cards show a **Guided**, **SQL** or **Console** badge. Guided types build the
query visually. SQL and Console types start from the SQL editor.

## Add tables

In the Design view:

1. Open **Add a table** in the Tables panel.
2. Choose a table.
3. Choose another table if you need data from both.

The table cards show their columns and types. You can:

- move a table left or right;
- duplicate it for a self-join;
- remove it with **×**;
- add a field by clicking the column (or its **+** control).

If you choose the same table twice, Cobalt gives the copy an alias such as
`citations_2`.

## Add fields

Each field you add appears in the field grid below the designer. In the grid you can:

- choose the field;
- set an aggregate;
- choose ascending or descending sort;
- choose whether the field is shown;
- remove the field.

Use **Add field** if you prefer choosing from a list instead of clicking the table card.

![Query builder with a table selected](images/query-builder.jpg)

## Joins

If two tables are connected by a foreign key, Cobalt can create the join for you.

Choose the join type:

- **INNER** — only rows that match on both sides.
- **LEFT** — keep all rows from the left table, even when there is no match.
- **RIGHT** — keep all rows from the right table.

For a relationship the database does not know about, use the join dialog or edit the
SQL directly. A custom join stays represented in the designer where possible.

If the selected tables have no foreign-key relationship, Cobalt warns you that they
will be combined with a **CROSS JOIN**. That can produce a very large result; check the
row count before running it.

## Filter rows

Use filters to answer a specific question instead of loading a whole table.

1. Open **Filters**.
2. Choose **Add filter**.
3. Pick a field, an operator and a value.
4. Choose whether **all** conditions must be true or **any** one can be true.
5. Add a group when you need parentheses-like logic.

The **Advanced criteria** option is there for a raw condition when the controls cannot
express what you need.

Examples:

- `created_at` is after `2025-01-01`
- `email` contains `@example.com`
- `status` is not `archived`
- `name` is empty (NULL)

## Summarize

Open **Summarize** to turn rows into totals:

- group by one or more fields;
- count rows;
- count non-empty values;
- sum, average, minimum or maximum a numeric field.

For example, group by `owner_id` and count rows to get "how many records each owner
has".

## Calculated fields

Calculated fields create a new column in the result. The guided options are:

- **Join text together** — combine two fields or add a prefix.
- **Round a number** — round to a chosen number of decimal places.
- **Show a label based on a condition** — for example, "Active" or "Inactive".

Use the SQL view for anything more advanced.

## Design, SQL and Datasheet

- **Design** — the visual editor.
- **SQL** — the generated statement. You can edit it and run it from here.
- **Datasheet** — the rows returned by the query.

Design changes refresh the SQL. To go the other way, paste a supported Select into the
SQL view and choose **Open in designer**. If Cobalt cannot parse it, the SQL remains
usable in the SQL view.

The SQL view detects the statement type and asks before running a write. A parse
failure never silently changes your query; Cobalt offers to stay in SQL.

## Run the query

Click **Run query**. The result count and rows appear in the Datasheet.

For a simple single-table Select, result cells can be edited in place when the query
supports it. This is a convenience for small corrections; a multi-table query may be
read-only.

Use **Check query** to run an EXPLAIN and see the database plan before running something
heavy.

## Undo, redo and drafts

- Use **Undo** and **Redo** for designer changes.
- Keyboard shortcuts are available for common actions.
- Drafts save automatically per database.
- Leaving with unsaved work warns you.
- On return, Cobalt offers to restore or discard the saved draft.

Drafts live in the browser. Copy important SQL into a file if you need a permanent
record.

## Change queries are different

Insert, Update, Delete and Append can change real data. Cobalt shows a preview or
generated statement first. Read it, then confirm.

Before running an Update or Delete:

1. Add a filter so only the intended rows match.
2. Run the same conditions as a Select first.
3. Check the preview and the affected row count.
4. Take a backup if the data matters.

**Make Table** creates a new table. **Append** writes into an existing table. Both are
harder to undo than a Select.

## Beginner recipes

Try these in a test database:

**Show the newest records**

1. Choose **Select**.
2. Add the table and the fields you want.
3. Add a sort on `created_at`, descending.
4. Run the query.

**Count records per group**

1. Choose **Select**.
2. Add the grouping field.
3. Open **Summarize** and group by that field.
4. Choose **Count rows**.
5. Run the query.

**Find duplicate emails**

1. Choose **Find Duplicates**.
2. Pick the table and the email field.
3. Run the query and review the duplicate groups.

**Update one row safely**

1. Choose **Update**.
2. Pick the table.
3. Set the new value.
4. Add a filter that identifies exactly one row.
5. Preview the action and confirm it.

## If something goes wrong

- **A table is missing** — check the selected database and PostgreSQL schema.
- **No rows** — remove filters, check NULL values, or try a simpler Select.
- **SQL cannot be parsed** — keep working in SQL; the designer only supports a subset.
- **The result is huge** — add filters or choose fewer fields.
- **A write is blocked** — read the confirmation; the statement may be classified as
  destructive.

Next: [SQL console](sql-console.md)

[Back to documentation](README.md)
