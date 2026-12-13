# Schema model

The driver-independent shape every screen is generated from. Introspection produces it; the UI
and the DDL emitters consume it. Nothing downstream of the model knows which driver produced it.

## Levels

`Server → Catalog → Schema → Table`

- **Catalog** — a MySQL database. For Postgres it will be the database, with real schemas inside.
- **Schema** — a namespace of tables. MySQL has exactly one per catalog, named after it, so
  `Schema::$catalog` and `Schema::$name` are equal today. Postgres will report `public` and friends
  without changing callers.
- **Table** — a base table. Views are out of scope for now.

## Table

| Field | Type | Notes |
|---|---|---|
| `name`, `schema` | string | |
| `engine` | string | `InnoDB`, empty for engines that do not report one |
| `rows` | int | `TABLE_ROWS`, an estimate for InnoDB |
| `bytes` | int | `DATA_LENGTH + INDEX_LENGTH` |
| `comment` | string | table comment |
| `columns` | list\<Column\> | ordinal order |
| `indexes` | list\<Index\> | includes `PRIMARY` |
| `foreignKeys` | list\<ForeignKey\> | outgoing constraints only |

Helpers: `column($name)`, `primaryIndex()`, `primaryKeyColumns()` (key order — what safe paging needs).

## Column

| Field | Notes |
|---|---|
| `position` | ordinal position |
| `rawType` | `varchar(190)`, `int unsigned`, `enum('a','b')` — used for DDL |
| `family` | `text`, `number`, `boolean`, `date`, `binary`, `enum`, `set`, `json`, `spatial`, `other` — used to pick a widget |
| `nullable`, `default`, `autoIncrement`, `generated` | from the catalog |
| `comment`, `collation` | |

`family` never replaces `rawType`. Generating SQL from a family would silently lose unsigned,
length, enum values and collation.

## Index and IndexPart

`Index`: `name`, `unique`, `type` (`BTREE`, `FULLTEXT`, `SPATIAL`, `HASH`), `parts`.
`IndexPart`: `column`, `subPart` (MySQL prefix length, e.g. `KEY (email(20))`), `expression`
(functional indexes, where `column` is empty).

`Index::isPrimary()` is `name === 'PRIMARY'`.

## ForeignKey

`name`, `columns`, `referencedSchema`, `referencedTable`, `referencedColumns`, `onDelete`,
`onUpdate`. Column arrays are in constraint order and may be composite.

## Capabilities

`Capabilities` describes the driver, not the user: `schemas`, `sequences`, `ddlInTransaction`,
`unsignedTypes`, `indexPrefixLength`, `fulltextIndex`, `identifierQuote`, `maxIdentifierLength`.
The UI hides actions the driver cannot express.

## Caching

`MetadataCache` stores an introspected `Schema` for 30 seconds in `storage/cache/meta`, keyed by
host, port, database and server version. Any DDL path must call `forget()` for the affected
database, and `clear()` after a schema-wide change.
