import assert from 'node:assert/strict';
import { test } from 'node:test';
import { auditFindings } from '../../.github/scripts/audit-findings.mjs';

test('an incomplete npm audit cannot be mistaken for a clean report', () => {
    for (const result of [{ error: {} }, {}, { vulnerabilities: null }, { vulnerabilities: [] }]) {
        assert.throws(() => auditFindings(result));
    }
    assert.equal(auditFindings({ vulnerabilities: {} }).size, 0);
});

test('reports high and critical advisories once per URL', () => {
    const via = [{ name: 'package', severity: 'high', url: 'https://example.org/advisory' }];
    const findings = auditFindings({ vulnerabilities: { direct: { via }, indirect: { via } } });

    assert.equal(findings.size, 1);
    assert.equal(findings.get(via[0].url).severity, 'high');
});
