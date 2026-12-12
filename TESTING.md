# Running the NKS EMS tests safely

The tests use their **own database, `nks_hrms_test`**. They never connect to `nks_hrms` (or whatever your real database is called). Run them on your own computer, not on the live server.

## One-time setup

**1. Back up the two files this package replaces** (copy them somewhere, or commit first):
`phpunit.xml` and `tests/TestCase.php`.

**2. Copy the package into the project root.** The folders line up with your repo: `phpunit.xml`, `.env.testing`, and everything under `tests/`. Nothing else in your project is changed.

**3. Create the test database and a user who can only see it.** Open `tests/database/setup-test-db.sql`, replace `CHANGE_ME` with a password, and run it once as a MySQL admin:

```
mysql -u root -p < tests/database/setup-test-db.sql
```

(or paste it into phpMyAdmin's SQL tab). It only *creates* things; it drops nothing.

**4. Put the same password in `.env.testing`** (`DB_PASSWORD=`). The `APP_KEY` in that file is a throw-away test key, leave it.

## Every time you run the tests

```
php artisan config:clear
php artisan test tests/Feature/Safety
php artisan test
```

- `config:clear` matters: a cached config makes Laravel ignore the test settings. The tests refuse to start if the config is cached.
- Run the Safety folder first. It must be fully green; it proves you are on the `_test` database.

Useful variations:

```
php artisan test --testsuite=Unit                      # fast, no database
php artisan test tests/Feature/Rbac                    # roles and permissions only
php artisan test --filter=test_manager_access          # one test
php artisan test --stop-on-failure
```

## Why it cannot hurt your real data

1. `phpunit.xml` forces the database name to `nks_hrms_test`, overriding `.env` and your shell.
2. Before any test touches a table, `tests/TestCase.php` checks all of: config is not cached, `APP_ENV` is `testing`, the host is this machine, the configured name ends in `_test`, **and** the server confirms the open connection is on a `_test` database. If any check fails, the run stops with a message.
3. The MySQL user from step 3 has no rights on any other database, so even a coding mistake could not reach it.
4. Each test runs inside a transaction that is rolled back. The test database is rebuilt from `tests/database/schema.sql` at the start of each run, so it is disposable. Do not keep anything in it.
5. Outgoing HTTP, email and file storage are faked in the page and API tests.

## What is covered

| Area | File | What it checks |
|---|---|---|
| Safety | `Feature/Safety/TestDatabaseIsolationTest` | Test DB in use, no live users present, schema complete, guard refuses a live-looking name, remote host, wrong environment |
| Roles | `Unit/RouteRoleTest`, `Unit/RoleLabelsTest`, `Feature/Rbac/RoleCheckTest` | Role to dashboard mapping, priority, director = operational manager, Spatie roles |
| Page access | `Feature/Rbac/PortalRouteAccessTest` | Logs in as **each of the 7 roles** and opens **every portal page**: allowed pages must give 200 with no PHP errors (catches `Undefined variable $flash` style bugs), forbidden pages must give 403, guests go to login |
| Sidebar | `Feature/Rbac/PortalNavConsistencyTest` | Every sidebar link has a real route, and no role is shown a link it cannot open |
| API | `Feature/Rbac/ApiAccessTest` | Guests get JSON 401 on every protected GET route, employees get 403 on role-restricted ones, deactivated users are rejected |
| Login/session | `Feature/Auth/SessionFlowTest` | Redirects per role, deactivated user logged out, API token issued |
| Notifications | `Feature/Notifications/NotificationEmailTest` | Every notification queues and sends an email, no double sends, inactive users flagged, tone/priority, ownership rules |
| Email layout | `Feature/Mail/BrandedMailTest` | All parts render, text is escaped, OTP code, tones, attachments |
| Flash notices | `Feature/Portal/NoticeStackTest`, `Unit/HasFlashMessagesTest` | Notice component renders with any combination of messages |

Your existing tests (leave, timesheets, assets, contracts, access, lifecycle) are untouched and now run on the safe setup too.

## Reading a failure

The access and page tests list **all** problems in one go, each tagged:

- `[ACCESS]` a role can open something it should not, or is blocked from something it should open.
- `[RENDER]` a page it is allowed to open crashes or shows a PHP error (the line includes the exception).

A new portal route fails `test_every_portal_page_is_listed_in_the_access_matrix` until you add it to `tests/Support/PortalAccess.php`. That is deliberate: every new page needs an access decision.

## Things to know

- **13 stock Jetstream tests are excluded in `phpunit.xml`** (files left in place). They call `User::factory()`, but your `User` has no `HasFactory` trait and `users` has no `name` column, so they cannot pass. Remove an `<exclude>` line to bring one back.
- `tests/database/structure.sql` is out of date: 38 tables against 65 in your live schema. The tests now use `tests/database/schema.sql` (all 65). If your CI loads `structure.sql` for something else, leave it; otherwise you can retire it.
- `tests/Feature/Timesheets/TimesheetHolidayRowsTable.php` has no `Test` suffix, so PHPUnit never runs it. Rename it to `...Test.php` if you want it to run.
- After you change the database structure, regenerate the schema (this only reads the dump; it never connects to a database):
  `python3 tests/database/strip-data.py path/to/full-dump.sql > tests/database/schema.sql`
- Do not import your full dump (`nks_hrms_str-dt.sql`) into the test database. It contains real accounts and password hashes. `schema.sql` has none of that.
