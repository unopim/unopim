# How we would like reports written

## Layout and length
- One root cause per report, under one page, with these sections in this order: Summary, Affected component and versions, Attacker position, Reproduction, Impact, Suggested fix.

## What every report should state
- The affected package under `packages/Webkul/` and the file and method that holds the flaw.
- The route name or API endpoint that reaches it, the HTTP method, and the minimum role or ACL permission the attacker needs (unauthenticated, custom role with which permissions, API integration with which permissions, or super-admin).
- Whether it depends on configuration (database driver, Elasticsearch enabled, `DB_PREFIX`, queue driver).
- A CVSS 4.0 or 3.1 vector next to the severity.
- Other routes or methods with the same flaw, if any were found.

## Style
- Plain English, short sentences. Start the title with the package name, e.g. "DataTransfer: path traversal in archive import".
