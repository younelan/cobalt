# Getting started

This page takes you from the login screen to your first table.

## 1. Sign in

Your administrator chooses one of two sign-in modes:

- **Direct mode** — you enter the database host, port, username and password. Cobalt keeps
  those credentials only for the current browser session.
- **Account mode** — you sign in with a Cobalt username and password, then choose a saved
  connection. An administrator creates the account for you.

If the connection form is shown, fill in:

- **Host** — usually `localhost`, `127.0.0.1`, or a server name.
- **Port** — `3306` for MySQL/MariaDB, `5432` for PostgreSQL.
- **Database** — optional on some servers; you can choose it after connecting.
- **Username** and **Password** — the database account, not your computer login.

Then choose **Connect**.

> If the connection fails, check the host, port and password first. The
> [troubleshooting guide](troubleshooting.md) lists the usual causes.

## 2. Find your way around

After connecting, the left sidebar is your main map:

- **Home** — a short overview of the server.
- **Databases** — the list of databases you can open.
- **Compare** — compare two databases.
- **Users** — database accounts and permissions.
- **Server** — status and server-level information.
- **SQL** — run SQL directly.

The top bar shows the Cobalt version and the interface language. The **EN** button
switches language; your choice is remembered.

![Cobalt home screen](images/home.jpg)

## 3. Open a database

1. Click **Databases** in the sidebar.
2. Click a database name.
3. You will see its tables.
4. Click a table name to browse its rows.

The database page can show more than tables on PostgreSQL: use the **schema** selector
when your database has more than one schema. On MySQL, the database is also the schema.

## 4. Open a table

On the table page you will usually see:

- **Browse** — the rows in a grid.
- **Structure** — columns, indexes and foreign keys.
- **Export** — save the data in a file.
- Other actions, depending on your permissions.

Start with **Structure** if you want to understand the table without changing any data.
Start with **Browse** if you want to look at the records.

## 5. Your first safe look

Try this:

1. Open a small table.
2. Click **Structure**.
3. Read the column names and types.
4. Look at the **Indexes** and **Foreign keys** sections.
5. Go back to **Browse** and change the page size or sort a column.

None of those steps changes the database.

## 6. When you are ready to change something

Cobalt asks for confirmation before destructive changes. Schema changes show the exact
SQL first and use a one-time confirmation. Read the preview, then confirm only if it
matches what you expect.

> Looking is safe. Applying a change is not always reversible. Export important data
> before a large change.

Next: [Browsing and editing](browsing-and-editing.md)

[Back to documentation](README.md)
