import { execFileSync } from 'node:child_process';

import { auditFindings } from './audit-findings.mjs';

const allowed = new Set(process.argv.slice(2));

let report;
try {
    report = execFileSync('npm', ['audit', '--json'], { encoding: 'utf8' });
} catch (error) {
    report = error.stdout;
}

const advisories = auditFindings(JSON.parse(report));

let blocking = 0;

for (const [url, { name, severity }] of advisories) {
    const id = url.split('/').pop();

    if (allowed.has(id)) {
        console.log(`::notice::Accepted risk, not failing: ${name} ${id} (${severity})`);
        continue;
    }

    blocking++;
    console.log(`::error::${name} ${id} (${severity}) has an unresolved advisory`);
}

process.exit(blocking > 0 ? 1 : 0);
