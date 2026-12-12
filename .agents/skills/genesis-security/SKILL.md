---
name: genesis-security
description: "Applies and reviews Genesis security: CSRF token checks per platform in the admin router, Platform::authorize permissions and restricted module-editor access, PathGuard path and upload validation, archive and SQL import limits, output escaping in Twig and HtmlDocument, error detail exposure, remote resources and secrets. Use when handling request input, files, uploads, archives, permissions or HTML output, when reviewing a change for vulnerabilities, or when a security hardening test fails."
---
<!-- Generated from .ai/skills/genesis-security/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis security

## When to use

- Code that reads request input, writes files, accepts uploads or archives, runs imported data, or prints user
  or editor content.
- New admin actions (permissions and CSRF).
- Security reviews, and failures in `tests/integration/Security/` or
  `tests/php83/SecurityHardeningSourceTest.php`.

## Mechanisms to use (do not re-implement them)

| Concern | Use |
|:--|:--|
| CSRF | `Router::execute()` requires the platform's `checkSecurityToken()` for every method except GET and HEAD: Joomla `Session::checkToken`, WordPress `check_admin_referer('genesis-layout-manager')`, Grav `Utils::verifyNonce`, phpBB nonce with `hash_equals`. State-changing actions must not be GET |
| Permissions | `$genesis['platform']->authorize('<action>', $id)` (actions such as `outline.create`, `outline.delete`, `menu.edit`, `filemanager.manage`, `updates.manage`). Restricted module-editor access is the allow-list in `Component/Admin/ModuleEditorAccess` |
| Paths | `Component/Filesystem/PathGuard`: `assertCleanInput()` (NUL, control characters, `..` even URL-encoded, drive letters, UNC), `resolveExisting()`, `resolveNewFile()`, `isUnderRoots()`, `isForbiddenFile()`, `assertSafeFilename()` |
| Uploads | `PathGuard::assertUploadAllowed()`: an extension and MIME allow-list checked with finfo; SVG size limit and script scan. Store files through the platform's `storeUploadedFile()` |
| Archives | `PathGuard::assertSafeArchive()` / `assertSafeArchiveEntry()`; `OutlineArchive` limits (64 MB, 5000 entries) |
| Imported SQL | `Component/Outline/SqlImportValidator` (validated INSERT/UPDATE subset only) |
| Output | Twig autoescape (`html`), `|e('html_attr')`, `|css_value`, `|css_url`, `|js_value`; in PHP `HtmlDocument::escape($s, 'html'|'js'|'css'|'html_attr')` |
| Errors | Whoops only when `Platform::canViewErrorDetails()` allows it; `ErrorServiceProvider` masks superglobals and environment variables |

## Rules

- Validate on the server, and normalise with `Validation` filters. Client-side checks are only for the user's
  convenience.
- Never pass request data to file functions without `PathGuard`, to `include`/`require`, to `unserialize`,
  or to blueprint `dynamicData` function names.
- Use content provider queries for content. They apply the CMS access levels (Joomla view levels, WordPress
  `read_private_posts`); do not bypass them with raw SQL (`genesis-content-providers`).
- `|raw` and `markdown` output HTML. Use them only for trusted, intentionally HTML values; for text from an
  untrusted source, use `markdown(true, {safe: true})`, which outputs HTML as text, neutralises script links
  and does not pass Twig through.
- No remote CDN assets (`CompromisedCdnTest`). Vendor third-party files.
- Never commit credentials, tokens, personal data or production data. The Docker test credentials are
  test-only values.
- Report security issues privately, as `SECURITY.md` describes. Do not describe exploitable details in public
  issues, pull requests or commit messages before a fix is released.

## Known weak spots (see `.ai/FINDINGS.md`)

- `Platform::authorize()` denies everything in the base class by design; each platform grants its actions.
- `markdown` trusts its input unless `{safe: true}` is passed.
- `BlueprintForm::dynamicData()` calls the PHP function or static method a blueprint names (`data-*@`), so
  blueprint YAML is code. Blueprints are read only from theme and engine files (`genesis-blueprints://`);
  never load one from an upload, an outline import or other user-supplied data.

Do not widen a task to fix these without approval, but never make them worse.

## Testing

- `tests/integration/Security/` and `tests/php83/SecurityHardeningSourceTest.php`.
- Particle output escaping: `tests/integration/Particles/Output/ParticleOutputTestCase.php`.
- Injection probes: the themes suite, plus the showcase `security-attributes` scenarios.
- Add a regression test for every vulnerability you fix.

## Related skills

- `genesis-admin`
- `genesis-twig`
- `genesis-content-providers`
- `genesis-configuration`
- `genesis-code-review`
- `genesis-dependency-management`
