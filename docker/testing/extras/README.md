# Genesis Academy, Blog and Codex packages for the E2E content source checks

Empty on purpose. Point `GENESIS_JOOMLA_EXTRAS` at a folder with `pkg_academy.zip`, `pkg_blog.zip` and `pkg_codex.zip`,
or at the Genesis Joomla repository itself (packages in `<family>/dist/`), to install them in the Joomla E2E site.
Without them the Academy, Blog and Codex checks of `tests/e2e/specs/content-sources.spec.ts` are skipped.
The packages need Joomla 6: start the environments with `GENESIS_JOOMLA_TAG=6-php8.3-apache` (compose.yaml), e.g.

    GENESIS_E2E_CONTENT_SOURCES=1 GENESIS_JOOMLA_TAG=6-php8.3-apache GENESIS_JOOMLA_EXTRAS=/path/to/Genesis/Joomla \
      E2E_PLATFORMS=joomla node tests/e2e/scripts/run.mjs -- specs/content-sources.spec.ts
