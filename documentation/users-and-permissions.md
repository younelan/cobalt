# Users and permissions

The **Users** page lists database accounts and roles. What you can change depends on
the database account Cobalt is connected with.

![Users and privileges](images/users.jpg)

## What you can see

For each account you can inspect:

- its name and host (MySQL),
- whether it is locked,
- password expiry and connection limits,
- role membership,
- privileges at the server, database, schema, table and column level.

Cobalt reads privileges from the database's grant tables or access control list. It does
not merely show the text of `SHOW GRANTS`.

## Create an account

1. Click **Users**.
2. Choose **Create user**.
3. Enter the account name and password.
4. Choose the initial privileges.
5. On MySQL you can optionally create and grant a database at the same time.
6. Confirm.

The password is sent to the database server. Cobalt does not store it.

> Use a strong, unique password. A database account with broad privileges can read or
> destroy every database it can reach.

## Edit privileges

Privileges are checkboxes grouped by level:

- **Global/server**
- **Database**
- **Schema** (PostgreSQL)
- **Table**
- **Column**

Changing a checkbox updates the account's privileges. Use **Grant all** or
**Revoke all** with care; both affect a whole level.

## Account settings

Use the account menu to:

- change the password,
- lock or unlock the account,
- set password expiry,
- set connection or resource limits,
- manage role membership,
- on PostgreSQL, review objects the role owns.

## Cobalt accounts vs database accounts

These are different:

- A **Cobalt account** signs you in to Cobalt in account mode.
- A **database account** is what Cobalt uses to talk to MySQL or PostgreSQL.

The **Users** page manages database accounts. Cobalt accounts are created from the
command line by an administrator.

Next: [Troubleshooting](troubleshooting.md)

[Back to documentation](README.md)
