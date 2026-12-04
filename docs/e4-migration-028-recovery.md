# E4 migration 028 preflight and recovery plan

This is a design for a future isolated test, not an executable migration. Do not run migration 028 against an application or production database. The metadata decision function in `php/e4_migration_028_plan.php` is pure and has no connection or SQL execution capability.

## Target isolation

Before connecting, provision a separate test server with an independently created data directory and an endpoint inaccessible to production. Use synthetic data, a dedicated test-only account and credentials, and an explicitly designated test database name distinct from every application database. Verify the server process and canonical data directory independently, then verify the connected server identity, `DATABASE()`, endpoint, and `@@datadir` against that independently established identity. Reject Railway/production environment markers and application configuration; never load `config.php`: it opens a connection and performs schema changes on startup. A test-like name or loopback address alone is not evidence of isolation. If any identity cannot be verified, stop.

## Metadata decision

Check that the exact selected database contains the base table `e4_consolidated_verdicts`. Query `INFORMATION_SCHEMA.COLUMNS` using bound values for both `TABLE_SCHEMA` and `TABLE_NAME`, and retrieve `TABLE_SCHEMA`, `TABLE_NAME`, `COLUMN_NAME`, `DATA_TYPE`, `COLUMN_TYPE` and `IS_NULLABLE`. Preserve the raw metadata and pass all rows to the pure decision function. It rejects missing/mismatched table identity, incomplete metadata, duplicate expected names, and any expected column whose data type or column type is not exactly `text` or whose nullability is not `YES`. Unrelated columns are not altered. A missing table must not be interpreted as five missing columns.

No expected columns yields a plan for five additions; a compatible subset yields only the missing names; five compatible columns yields no additions. Any incompatible expected column stops the entire operation before DDL. This deliberately does not depend on `ADD COLUMN IF NOT EXISTS`, which alone would not validate an existing column's definition.

## Future execution and recovery

### Future real-adapter acceptance checklist

- Independently verify server process, endpoint and canonical data directory against isolated infrastructure, not adapter claims alone.
- Use dedicated test-only credentials, a separate database and synthetic data; exclude application and production targets.
- Bind exact database and table values in `INFORMATION_SCHEMA` queries and reject incomplete or incompatible metadata.
- Acquire a real server-scoped advisory lock and verify it remains held for the complete operation.
- Reinspect schema immediately before and after each DDL; account for changes by non-cooperating processes.
- Stop on DDL errors, then perform a full preflight before any partial-migration recovery.
- Verify the actual resulting names, `TEXT` types and nullability after every change and at completion.
- Keep audit output and exception handling free of credentials and untrusted identity claims.

The mock-only harness in `php/e4_migration_028_test_executor.php` checks the consistency of supplied flags and adapter responses; it cannot prove any of them. A caller can assert false test flags, and an injected adapter can fabricate identity, metadata, lock ownership, and DDL outcomes or perform unrelated operations. Database-name filtering is an additional guard, not proof of isolation. Only an independently trusted future adapter and infrastructure can verify a real process, endpoint, canonical data directory, database, credentials, and server-scoped lock. The harness provides no real adapter or SQL connection. Do not use it as an authorization boundary for a real database.

The harness checks expected-column metadata before and after mocked operations, but cannot prevent a non-cooperating process from changing schema between a check and a DDL operation. It stops on DDL failure and requires a new full inspection; it does not automatically inspect after failure or claim rollback. A successful mocked result means only that the mock returned consistent values.

Execution is not implemented or authorized by this document. A separately reviewed test-only executor must reverify the isolated server identity and metadata immediately before DDL, serialize migration attempts using a server-scoped advisory lock, and ensure no other process alters the table. Generate identifiers only from the fixed five-name allowlist, never directly from metadata or command-line input. Add only planned columns with `TEXT NULL`, stop on any SQL error, re-query metadata after every DDL and at completion, and report actual definitions and failures without logging credentials or private data.

MariaDB DDL can commit independently of surrounding transactions; never promise all-or-nothing rollback. If interrupted or a DDL fails, stop and inspect the exact same verified isolated server and database again. Run the complete preflight again; resume only if every existing expected column is compatible and the remaining plan is understood. Do not automatically repair incompatible definitions, drop columns, or suppress duplicate-column errors. Keep a tested backup and record the verified before/after schema before any future non-test application migration.

The existing `bin/migrate_workflow_schema.php` invokes helper migrations 018–020 and does not discover or run migration 028. It loads application configuration with startup schema mutations, so it is unsuitable for this preflight. Conditional recovery requires a separate, deliberately scoped executor after independent review and isolated testing. This plan does not establish MariaDB version-specific execution compatibility or prove MySQL runtime behavior.
