## What this changes

## How it was tested

- [ ] `php tests/phpunit.phar -c phpunit.xml.dist` (unit suite, includes the legacy branding check)
- [ ] `npx vitest run`
- [ ] `php tests/phpunit.phar -c phpunit.integration.xml.dist --exclude-group theme-particles,showcase`
- [ ] `node bin/audit-javascript.mjs --check` (after `node bin/audit-javascript.mjs` when JavaScript changed)
- [ ] End-to-end or showcase checks, for UI, theme or particle changes
- [ ] CHANGELOG.md updated for user-visible changes

Platform-specific code stays in its platform (Joomla-only features are not added to WordPress, Grav or phpBB).
