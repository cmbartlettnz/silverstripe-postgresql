# PostgreSQL Module Module

[![CI](https://github.com/silverstripe/silverstripe-postgresql/actions/workflows/ci.yml/badge.svg)](https://github.com/silverstripe/silverstripe-postgresql/actions/workflows/ci.yml)

## Installation

```sh
composer require silverstripe/postgresql
```

## Configuration

### Environment file

Add the following settings to your `.env` file:

```
SS_DATABASE_CLASS=PostgreSQLDatabase
SS_DATABASE_USERNAME=
SS_DATABASE_PASSWORD=
```

See [environment variables](https://docs.silverstripe.org/en/getting_started/environment_management) for more details. Note that a database will automatically be created via `dev/build`.

### Through the installer

Open the installer by browsing to install.php, e.g. http://localhost/install.php
Select PostgreSQL in the database list and enter your database details

## Usage Overview

See [docs/en](docs/en/README.md) for more information about configuring the module.
	
## Known issues

All column and table names must be double-quoted.  PostgreSQL automatically 
lower-cases columns, and your queries will fail if you don't.

Collations have known issues when installed on Alpine, MacOS X and BSD derivatives
(see [PostgreSQL FAQ](https://wiki.postgresql.org/wiki/FAQ#Why_do_my_strings_sort_incorrectly.3F)).
We do not support such installations, although they still may work correctly for you.
As a workaround for PostgreSQL 10+ you could manually switch to ICU collations (e.g. und-x-icu).
There are no known workarounds for PostgreSQL <10.

Ts_vector columns are not automatically detected by the built-in search 
filters.  That means if you're doing a search through the CMS on a ModelAdmin
object, it will use LIKE queries which are very slow.  If you're writing your 
own front-end search system, you can specify the columns to use for search 
purposes, and you get the full benefits of T-Search.

If you are using unsupported modules, there may be instances of MySQL-specific 
SQL queries which will need to be made database-agnostic where possible.

## About this branch (`merged-ss6`)

An unofficial Silverstripe CMS 6 version of this module. The upstream module has no CMS 6 release yet. This branch combines:

- [silverstripe/silverstripe-postgresql#153](https://github.com/silverstripe/silverstripe-postgresql/pull/153) (work in progress): index names and sort directions are recovered in `indexList()`, there is no `VACUUM` inside transactions, and a NULL enum default is handled.
- The `oireachtas-ss6` branch of [Oireachtas/silverstripe-postgresql](https://github.com/Oireachtas/silverstripe-postgresql): it has the CMS 6 namespace moves (`SilverStripe\Model\List`), `getColumnNames()`, and index columns with a sort direction.
- One more fix: `indexKey()` matches indexes by their original name, so repeat `dev/build` runs don't drop and recreate every index.

Two changes from the Oireachtas branch are left out on purpose: `fixWhereClause()`, which rewrote the text of prepared SQL, and returning PHP `null` from `quoteString()`.

It was tested on CMS 6.3 with PHP 8.3 and PostgreSQL 16. It is not an official release, so use it at your own risk.
