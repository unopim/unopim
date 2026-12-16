/** Extract actionable advisories from a complete npm audit report. */
export function auditFindings({ vulnerabilities, error }) {
    if (error || !vulnerabilities || typeof vulnerabilities !== 'object' || Array.isArray(vulnerabilities)) {
        throw new Error('npm audit did not return a vulnerability report.');
    }

    const threshold = ['high', 'critical'];
    const advisories = new Map();

    for (const vulnerability of Object.values(vulnerabilities)) {
        for (const via of vulnerability.via) {
            if (typeof via === 'object' && threshold.includes(via.severity)) {
                advisories.set(via.url, { name: via.name, severity: via.severity });
            }
        }
    }

    return advisories;
}
