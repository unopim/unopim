# How we would like patches made

## Size and scope of a fix
- Fix the root cause. If the same flaw exists in sibling routes or methods of the same controller or repository, fix all of them in the same patch.
- Keep backward compatibility: no changes to public method signatures, events, or config keys unless the fix requires it.

## Code style
- Laravel 13 / PHP 8.4 idiom: FormRequest validation, typed parameters and return types, repository classes for database access.
- SQL must work on MySQL 8, MariaDB and PostgreSQL 16 and respect `DB_PREFIX`; use the query builder, not raw table names.
- Any new user-facing text goes through `trans()` with the key added to `en_US`.
- Few comments: a short PHPDoc on public methods, no comments that restate the code.
- Format with `vendor/bin/pint`.

## Tests
- Add a Pest regression test in the nearest existing test file of the affected package (`packages/Webkul/<Package>/tests`), proving the attack fails.

## Branch and commit message
- Against the `3.x` branch; Conventional Commits subject, e.g. `fix(data-transfer): reject path traversal in archive import`.
