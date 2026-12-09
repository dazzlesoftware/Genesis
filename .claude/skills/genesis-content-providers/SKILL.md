---
name: genesis-content-providers
description: "Builds and fixes Genesis content providers and content particles: ContentProviderInterface, ContentQuery/ContentResult/ContentItem, capabilities, the registry and ContentManager cache, the Joomla articles provider and the Genesis Academy, Blog and Codex component provider, the WordPress post type provider, access-level and language filtering, the admin content endpoints and the genesis.content Twig API. Use when a particle lists CMS content, a content source returns wrong, missing or unauthorised items, or a new provider or capability is needed."
---
<!-- Generated from .ai/skills/genesis-content-providers/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis content providers

## When to use

- A particle that lists articles, posts or component items ("content source").
- Wrong items, wrong ordering, items the visitor should not see, missing images or fields, or a broken
  content picker in the admin.
- Adding a provider (a new component or post type) or a capability.

## Shared model (`src/classes/Genesis/Component/Content/Provider/`)

- `ContentProviderInterface` methods:
  - identity: `getName`, `getLabel`, `getGroup`;
  - support: `isAvailable`, `getCapabilities`, `supports`, `getOrderings`, `getTaxonomies`;
  - queries: `query(ContentQuery): ContentResult`, `search`, `searchTerms`;
  - caching: `getCacheContext`, `getCacheGroup`.
- `AbstractContentProvider`, `ContentProviderRegistry`, `ContentManager` (cache lifetime 900 s),
  `ContentItem`, `ContentQuery`, `ContentResult`, `NullContentCache`.
- `ContentCapability` lists what a provider can offer: ITEMS, CATEGORIES, SUBCATEGORIES, TAGS, AUTHORS,
  FEATURED, TAXONOMIES, FIELDS, EXCERPT, FULLTEXT, IMAGES, SECONDARY_IMAGE, HITS and PAGINATION. Shared code
  checks capabilities; it never checks the provider's name.
- The admin endpoints are in `src/classes/Genesis/Admin/Controller/Json/Content.php` (content, search,
  terms). The field types are `content.source`, `content.items`, `content.ordering` and `content.terms`.

## Providers per platform

| Platform | Provider(s) | Registration |
|:--|:--|:--|
| Joomla | `joomla.articles` (`ArticlesProvider`); `academy.posts`, `blog.posts`, `codex.posts` (`GenesisComponentProvider`) in `src/platforms/joomla/classes/Genesis/Joomla/Content/Provider/` | `Platform::registerContentProviders()`, then the Joomla plugin event `onGenesisContentProviders` |
| WordPress | `wordpress.<post_type>` (`PostTypeProvider`, public post types except attachments) in `src/platforms/wordpress/classes/Genesis/WordPress/Content/` | `registerContentProviders()`, the `genesis_content_post_types` filter, the `genesis_content_providers` action |
| Grav, phpBB | none: Manual Content only | base no-op |

The shared hook for themes is the Genesis event `content.providers`.

**Academy, Blog and Codex.** These are Genesis Joomla components. Their sources are not in this repository.
- They are read by `GenesisComponentProvider` from the tables `#__<family>`, `#__<family>_categories`,
  `_tags`, `_tag_map` and `_frontpage`.
- Routes come from each component's `RouteHelper`, falling back to `index.php?option=com_<family>`.
- A provider is available only when the component is enabled and its tables exist.
- They exist only in the Joomla adapter, and `PlatformIsolationTest` keeps them out of WordPress, Grav,
  phpBB and the common engine.
- To test them end to end, use the Docker extras (`docker/testing/extras/README.md`, Joomla 6) with
  `GENESIS_E2E_CONTENT_SOURCES=1`.

## Permissions and language (must be preserved)

- **Joomla:** filter categories and items by `$user->getAuthorisedViewLevels()` (item and category
  `access`), and by language when `Multilanguage::isEnabled()`. Tags and fields obey the same levels
  (`AbstractTableProvider`).
- **WordPress:** include private posts only when `current_user_can($cap->read_private_posts)`.
  Password-protected posts expose only their title and link.
- Cache keys must include whatever changes the result (user access levels, language), so one visitor's
  result is never served to another.

## In particles

```twig
{% set items = genesis.content.items(particle.content, particle.items, {title: 'title', link: 'url', image: 'image.src'}) %}
```

- Import `content/source` in the blueprint (theme particles use `content/query`). That gives the particle
  the choice between "Manual" and CMS content.
- `genesis.content.migrate()` converts the legacy per-CMS settings shape at render time.
- The legacy `joomla.finder()` and `wordpress.query_posts()` Twig APIs still exist, but new particles must not
  use them.

## Workflow for a fix

1. Reproduce the bug: in `tests/integration` (`ContentProviderTest`, `ContentManagerTest` and the JSON
   content tests), or in a Docker site with real content.
2. Fix it in the provider or the shared mapping, not in a template.
3. Add a regression test that covers the query, the access level, or the mapping.
4. Run the e2e `content-sources` spec when the change affects Joomla components.

## References

- `docs/architecture/content-providers.md`: interfaces, writing a provider, writing a content particle,
  isolation.

## Related skills

- `genesis-cms-integration`
- `genesis-joomla`
- `genesis-wordpress`
- `genesis-particles`
- `genesis-security`
- `genesis-performance`
