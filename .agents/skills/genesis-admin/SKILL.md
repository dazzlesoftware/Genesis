---
name: genesis-admin
description: "Develops the Genesis administrator: admin routing and RESTful Html/Json controllers, JSON responses, platform admin entry points, outline pages (layout, styles, settings, page, assignments), navigation and templates in platforms/common/templates, admin SCSS and light/dark colour modes, server-side validation on save, permissions and CSRF. Use when adding or changing an admin page, controller, AJAX endpoint, navigation, admin styling or save behaviour on any platform."
---
<!-- Generated from .ai/skills/genesis-admin/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis administrator

## When to use

- A new or changed admin page, dialog, AJAX endpoint or save flow.
- Navigation and outline pages: Themes, Outlines, Layout, Styles, Settings, Page, Assignments, Menu,
  Positions, Import/Export, About.
- Admin styling and the light and dark colour modes.

Field types themselves: `genesis-admin-fields`. The layout editor: `genesis-layout-manager`.

## Request flow

1. Each platform's admin entry checks the CMS permission, runs `Loader::setup()`, then dispatches the
   platform's `Genesis\Admin\Router`.
   - Joomla: the `com_genesis` component.
   - WordPress: the `wp_ajax_genesis` hook and admin pages.
   - Grav: `/admin/genesis`, or Admin2 through a handoff.
   - phpBB: an ACP module.
2. `Component/Router/Router::execute()` maps the path to `Genesis\Admin\Controller\{Html|Json}\<Resource>`,
   where slashes become namespace separators.
   - Every method except GET and HEAD must pass the platform's `checkSecurityToken()`.
   - If no JSON controller exists, it falls back to the HTML controller wrapped in JSON. That fallback is
     disabled for restricted (module-editor) access.
3. Controllers extend `Component/Admin/HtmlController` or `JsonController` (on top of `BaseController`).
   - Routes are declared in `$httpVerbs`: `/*` matches one segment, `/**` the rest of the path.
   - Results are rendered through `admin.theme`.
4. JSON replies are `Component/Response/JsonResponse`: `{code, success, messages?, html|data, ...}`. The
   admin JavaScript and the e2e diagnostics treat `success:false` or a non-JSON reply as an error.

Shared controllers are in `src/classes/Genesis/Admin/Controller/{Html,Json}/`. Platform-only controllers go in
`src/platforms/<platform>/classes/Genesis/Admin/Controller/`, for example the WordPress widget controller.

## Templates, scripts and styles

- Twig: `platforms/common/templates/` (`pages/`, `forms/`, `modals/`, `partials/`, `layouts/`, `menu/`,
  `ajax/`). Template lookup goes through `genesis-admin://`, so a platform or theme can override a template.
- JavaScript: `platforms/common/application/` (see `genesis-javascript`).
- Styles:
  - Admin SCSS is in `platforms/common/scss/admin/` and compiles to `platforms/common/css-compiled/g-admin.css`.
  - Platform admin SCSS compiles to `joomla-g-admin.css`, `wordpress-g-admin.css` and `grav-g-admin.css`.
  - Colours are `--g-admin-*` tokens from `platforms/common/scss/admin/_color-modes.scss`. The mode follows
    the host's `data-bs-theme`; Genesis has no switch of its own (`docs/architecture/admin-color-modes.md`).
- Strings: YAML in `platforms/common/translations/<lang>/`. Joomla uses INI files, WordPress `.po`/`.mo`
  files, and phpBB PHP arrays (see the platform skills).
- The phpBB package carries a tracked copy of the admin under `platforms/phpbb/genesis/admin/`. When you
  change shared admin templates or the bundle, check whether the copy needs the same change.

## Saving and validation

- Saves validate on the server with `Admin\Validator::validate()` against the blueprint, using
  `Component/Config/Validation`. Never trust client-side validation alone.
- Saves fire events such as `admin.layout.save` and `admin.styles.save`. The platform `EventListener`
  persists the data and handles side effects (for example, Joomla template styles).
- Save, load, reset and inheritance must behave the same on every platform.

## Permissions and security

- The platforms implement `Platform::authorize($action)` (`outline.create`, `outline.delete`, `menu.edit`,
  `filemanager.manage`, `updates.manage`, ...). Call it for privileged actions. The base implementation
  denies everything, so each platform grants access through its own override.
- State changes are POST (or PUT, PATCH, DELETE) requests: the router checks the security token only for
  those. Never make a GET route change state (clearing the cache is POST-only, `Html/Cache::$httpVerbs`).
- Restricted module-editor access allows only the JSON views listed in `Component/Admin/ModuleEditorAccess`.
- Escape everything in templates (autoescape is on). File paths from requests go through `PathGuard` (see
  `genesis-security`).

## Testing

- **Server side:** `tests/integration/Admin/`, using the `AdminRequest`, `RendersAdmin` and `DrivesAdmin`
  helpers. Run with `php bin/test --suite=integration --filter=Admin`.
- **Admin JavaScript:** `tests/js/admin/`.
- **Browser:** `tests/e2e/specs/admin*.spec.ts` on every platform, plus `admin-a11y` and `admin-color-modes`.

## Related skills

- `genesis-admin-fields`
- `genesis-layout-manager`
- `genesis-javascript`
- `genesis-security`
- `genesis-configuration`
- `genesis-cms-integration`
- `genesis-playwright`
