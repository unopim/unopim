# Releasing UnoPim

## Branches

| Branch | Holds | Receives |
| --- | --- | --- |
| `master` | Next major version | Breaking changes and new major features |
| `3.x` | Next minor release | Features and fixes for the 3.x line |
| `3.1` | Current stable minor | Backported bug and security fixes only |

Only the latest 3.x minor receives patch releases. When a new minor ships, its branch (for example `3.2`) becomes the patch branch and the previous one stops receiving fixes.

## Cadence

- **Patch releases** (`3.1.x`): every two weeks when the patch branch has merged fixes. Skip the cycle when it has none.
- **Security fixes**: released as soon as the fix is reviewed, outside the two-week cycle.
- **Minor releases** (`3.x.0`): when the features planned for the minor are merged and the full CI matrix is green on `3.x`.

## Cutting a patch release

1. Land each fix on `3.x` first, then backport it to the patch branch with its own pull request. Each one needs an approving review and green CI, the same as on `3.x`.
2. Open a release pull request on the patch branch that:
   - bumps `Webkul\Core\Core::VERSION` and the `version` in `package.json`
   - renames `# Unreleased` in `CHANGELOG.md` to `# 3.1.x — <Month Dayth, Year>`
   - adds any upgrade steps to `UPGRADE.md`
3. Merge it after approval and wait for CI to pass on the merge commit.
4. Publish a GitHub release with tag `v3.1.x` on the patch branch, using the changelog entry as the release notes.
5. Publishing the release triggers:
   - `release-provenance.yml`, which attaches the source archive and its SLSA provenance
   - `docker-publish.yml`, which publishes the Docker image
6. Check that both workflows succeeded and that the release assets are attached.
7. Open a pull request on `3.x` that adds the release's changelog entry, and any fix that was made only on the patch branch, so the next minor does not lose them.
