# Content source fixtures (sourced by joomla.sh for every theme; TEST ONLY). Uses API(), SQL(), log(), install_zip(),
# $WEB, $THEME and $style_id from joomla.sh. Checked by tests/e2e/specs/content-sources.spec.ts.
#
#  1. Genesis Academy, Blog and Codex (optional): the packages in /extras (GENESIS_JOOMLA_EXTRAS on the host, a folder
#     with pkg_academy.zip, pkg_blog.zip and pkg_codex.zip, or the Genesis Joomla repository with <family>/dist/;
#     docker/testing/extras when unset). Each installed family
#     gets three posts, in the category it installs, through its Web Services API (v1/<family>/posts).
#  2. One more article whose title holds markup and quotes: the providers must escape it.
#  3. A template style "<Theme> - Content Sources" whose outline (custom/config/<style id>/layout.yaml) shows one
#     Articles Scroller per content source, and a "Content Sources" item (alias content-sources) of its own menu that uses it.

families=()
for family in academy blog codex; do
  zip="/extras/pkg_${family}.zip"
  [[ -f $zip ]] || zip="/extras/${family}/dist/pkg_${family}.zip"   # the Genesis Joomla repository itself
  [[ -f $zip ]] || continue
  install_zip "$zip" || true
  if [[ -n $(SQL "SELECT extension_id FROM #__extensions WHERE type='component' AND element='com_${family}'" --scalar) ]]; then
    SQL "UPDATE #__extensions SET enabled=1 WHERE type='plugin' AND folder='webservices' AND element='${family}'" || true
    families+=("$family")
  else
    log "content sources: ${family} did not install (see above); its checks are skipped"
  fi
done

family_post() { # family catid title alias
  API -X POST "http://localhost/api/index.php/v1/$1/posts" --data @- >/dev/null <<JSON
{"title":"$3","alias":"$4","summary":"<p>Deterministic $1 post for the Genesis end-to-end tests.</p>","body":"","catid":$2,"language":"*","state":1,"access":1,"publish_up":"2026-01-01 10:00:00","created":"2026-01-01 10:00:00"}
JSON
}
for family in "${families[@]}"; do
  # The category the family installs (Uncategorised): its categories live in a table of their own
  # (#__<family>_categories), and v1/<family>/categories is routed to a controller the packages do not ship (HTTP 500).
  catid=$(SQL "SELECT id FROM #__${family}_categories WHERE published=1 ORDER BY lft LIMIT 1" --scalar || true)
  if [[ -z $catid ]]; then
    log "content sources: no published ${family} category; its checks are skipped"
    continue
  fi
  for n in One Two Three; do
    family_post "$family" "$catid" "Genesis ${family^} Post ${n}" "genesis-${family}-post-${n,,}" || log "content sources: ${family} post ${n} failed"
  done
done

# Stored as Joomla stores titles (raw); the provider escapes it (AbstractTableProvider: htmlspecialchars). In a category
# of its own, so the category pages of the other tests keep their three articles.
xcat=$(API -X POST http://localhost/api/index.php/v1/content/categories --data '{"title":"E2E Escaping","alias":"e2e-escaping","published":1,"language":"*","access":1,"parent_id":1}'   | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["id"] ?? $j["data"]["attributes"]["id"] ?? "";')
xss=$(API -X POST http://localhost/api/index.php/v1/content/articles --data @- <<JSON | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["id"] ?? $j["data"]["attributes"]["id"] ?? "";'
{"title":"Genesis <b data-xss=\"1\">Markup</b> & \"Quotes\"","alias":"genesis-markup-title","articletext":"<p>Title with markup for the escaping check.</p>","catid":${xcat:-2},"language":"*","state":1,"featured":0,"publish_up":"2026-01-01 10:00:00","created":"2026-01-01 10:00:00"}
JSON
)
log "content sources: markup title article ${xss:-not created}"

# The outline: a copy of the theme style whose layout shows the content sources.
SQL "INSERT INTO #__template_styles (template, client_id, home, title, inheritable, parent, params) SELECT template, client_id, '0', '${THEME^} - Content Sources', inheritable, parent, params FROM #__template_styles WHERE id=${style_id}"
cs_style=$(SQL "SELECT MAX(id) FROM #__template_styles WHERE title='${THEME^} - Content Sources'" --scalar)
# The template folder is the style's template element (tpl_<theme>), not the theme name.
template_dir="$WEB/templates/$(SQL "SELECT template FROM #__template_styles WHERE id=${style_id}" --scalar)"
outline="${template_dir}/custom/config/${cs_style}"
mkdir -p "$outline"
scroller() { # block title source [limit]
  cat <<YAML
  $1:
    title: '$2'
    attributes:
      title: left
      layout: carousel
      class: 'e2e-source e2e-source-$3'
      autoplay: disable
      content: {source: '$3', limit: ${4:-3}, orderby: title, ordering: ASC}
YAML
}
{
  cat <<YAML
version: 3
preset: {name: default, timestamp: 1767225600}
layout:
  /content-sources/:
    - [articlesscroller-2001]
YAML
  n=2002
  for family in "${families[@]}"; do echo "    - [articlesscroller-${n}]"; n=$((n + 1)); done
  cat <<YAML
  /mainbar/:
    - [system-content-1001]
structure:
  content-sources: {type: section, attributes: {boxed: '', class: e2e-content-sources}}
  mainbar: {type: section, attributes: {boxed: ''}}
content:
YAML
  scroller articlesscroller-2001 'Joomla Articles' joomla.articles 4
  n=2002
  for family in "${families[@]}"; do scroller "articlesscroller-${n}" "${family^} Posts" "${family}.posts"; n=$((n + 1)); done
} > "$outline/layout.yaml"
chown -R www-data:www-data "${template_dir}/custom"

# Its own menu: the main menu (and the screenshots of the other pages) stays as it is.
API -X POST http://localhost/api/index.php/v1/menus/site --data '{"menutype":"e2e-content","title":"E2E Content","description":"Content source pages of the E2E tests"}' >/dev/null
cs_cid=$(SQL "SELECT extension_id FROM #__extensions WHERE type='component' AND element='com_content'" --scalar)
cs_alias=$(API -X POST http://localhost/api/index.php/v1/menus/site/items --data @- <<JSON | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["attributes"]["alias"] ?? "";'
{"title":"Content Sources","menutype":"e2e-content","type":"component","component_id":${cs_cid},
 "link":"index.php?option=com_content&view=article&id=${a1}","request":{"id":"${a1}"},
 "parent_id":1,"published":1,"language":"*","access":1,"browserNav":0}
JSON
)
[[ "$cs_alias" == content-sources ]] || { log "content sources menu item: alias '${cs_alias}', expected 'content-sources'"; exit 1; }
SQL "UPDATE #__menu SET template_style_id=${cs_style} WHERE menutype='e2e-content' AND alias='content-sources' AND client_id=0"
echo "${families[*]}" > "$WEB/.e2e-content-families"
log "content sources: style #${cs_style}, families: ${families[*]:-none}"
