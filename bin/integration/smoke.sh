#!/usr/bin/env bash
#
# Smoke tests for the GlotPress REST API against a real WordPress install.
#
# Run bin/integration/setup.sh first. Every check makes a real HTTP request, so this
# exercises routing, authentication, permissions, serialisation and headers end to end.
#
# The write checks at the end mutate the seeded data, so a full green run requires freshly
# seeded data: run bin/integration/setup.sh --reset first when the write checks have run.
#
set -uo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
STATE_DIR="${HERE}/.state"
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "${TMP_DIR}"' EXIT

if [[ ! -f "${STATE_DIR}/env" ]]; then
	echo "No integration environment found. Run bin/integration/setup.sh first." >&2
	exit 1
fi

# shellcheck disable=SC1091
source "${STATE_DIR}/env"

BASE="${SITE_URL}/wp-json/glotpress/v1"
LEGACY="${SITE_URL}/glotpress/api"

PASSED=0
FAILED=0
FAILURES=()

# request METHOD PATH [USER] [JSON_BODY]
# Populates STATUS, BODY_FILE and HEADER_FILE for the current request.
request() {
	local method="$1"
	local path="$2"
	local user="${3:-}"
	local data="${4:-}"

	BODY_FILE="${TMP_DIR}/body.json"
	HEADER_FILE="${TMP_DIR}/headers.txt"

	local args=(-sS -X "${method}" -D "${HEADER_FILE}" -o "${BODY_FILE}" -w '%{http_code}' -H 'Accept: application/json')

	if [[ -n "${user}" && -s "${STATE_DIR}/${user}.password" ]]; then
		args+=(-u "${user}:$(cat "${STATE_DIR}/${user}.password")")
	fi

	if [[ -n "${data}" ]]; then
		args+=(-H 'Content-Type: application/json' -d "${data}")
	fi

	STATUS="$(curl "${args[@]}" "${path}")" || STATUS="000"
}

fail() {
	FAILED=$((FAILED + 1))
	FAILURES+=("$1")
	echo "  FAIL  $1"
}

pass() {
	PASSED=$((PASSED + 1))
	echo "  ok    $1"
}

# assert_status EXPECTED DESCRIPTION
assert_status() {
	if [[ "${STATUS}" == "$1" ]]; then
		pass "$2 (HTTP $1)"
	else
		fail "$2 — expected HTTP $1, got ${STATUS}: $(head -c 300 "${BODY_FILE}")"
	fi
}

# assert_body JQ_EXPRESSION DESCRIPTION
assert_body() {
	if jq -e "$1" "${BODY_FILE}" >/dev/null 2>&1; then
		pass "$2"
	else
		fail "$2 — body did not match: $1 ($(head -c 300 "${BODY_FILE}"))"
	fi
}

# assert_error_code CODE DESCRIPTION
assert_error_code() {
	assert_body ".code == \"$1\"" "$2"
}

# assert_header NAME EXPECTED DESCRIPTION
assert_header() {
	local actual
	actual="$(grep -i "^$1:" "${HEADER_FILE}" | tail -1 | cut -d' ' -f2- | tr -d '\r')"

	if [[ "${actual}" == "$2" ]]; then
		pass "$3"
	else
		fail "$3 — expected header $1: $2, got '${actual}'"
	fi
}

echo "GlotPress REST API smoke tests against ${BASE}"
echo

echo "GET /formats"
request GET "${BASE}/formats"
assert_status 200 "formats are listed anonymously"
assert_body 'type == "array" and length > 0' "returns a non-empty array"
assert_body '[.[].key] | index("po") != null' "contains the po format"
assert_body 'all(.[]; has("key") and has("name") and has("extension") and has("alt_extensions"))' "every item has the documented fields"
assert_header 'X-WP-Total' "$(jq 'length' "${BODY_FILE}")" "X-WP-Total matches the body length"
assert_header 'X-WP-TotalPages' "1" "X-WP-TotalPages is 1"

request GET "${BASE}/formats?per_page=2"
assert_status 200 "per_page limits the collection"
assert_body 'length == 2' "per_page=2 returns two items"

TOTAL="$(grep -i '^X-WP-Total:' "${HEADER_FILE}" | tail -1 | cut -d' ' -f2- | tr -d '\r')"
PAGES="$(grep -i '^X-WP-TotalPages:' "${HEADER_FILE}" | tail -1 | cut -d' ' -f2- | tr -d '\r')"
EXPECTED_PAGES=$(( (TOTAL + 1) / 2 ))

if [[ "${PAGES}" == "${EXPECTED_PAGES}" ]]; then
	pass "X-WP-TotalPages reflects per_page (${TOTAL} items, ${PAGES} pages)"
else
	fail "X-WP-TotalPages should be ${EXPECTED_PAGES} for ${TOTAL} items, got '${PAGES}'"
fi

if grep -qi '^Link:.*rel="next"' "${HEADER_FILE}" && grep -qi '^Link:.*rel="last"' "${HEADER_FILE}"; then
	pass "Link header offers next and last pages"
else
	fail "Link header should offer rel=next and rel=last for a partial page"
fi

if grep -qi '^Link:.*glotpress/v1/formats?' "${HEADER_FILE}"; then
	pass "Link URLs point at the formats collection"
else
	fail "Link URLs should point at the formats collection"
fi

echo
echo "GET /locales"
request GET "${BASE}/locales?per_page=100"
assert_status 200 "locales are listed anonymously"
assert_body 'type == "array" and length == 100' "returns a full page of locales"
LOCALE_TOTAL="$(grep -i '^X-WP-Total:' "${HEADER_FILE}" | tail -1 | cut -d' ' -f2- | tr -d '\r')"
if [[ "${LOCALE_TOTAL}" -gt 100 ]]; then
	pass "X-WP-Total reports more than 100 locales (${LOCALE_TOTAL})"
else
	fail "X-WP-Total should be greater than 100, got '${LOCALE_TOTAL}'"
fi
assert_body 'all(.[]; has("slug") and has("english_name") and has("native_name") and has("nplurals"))' "every item has the documented fields"
assert_body '[.[].english_name] == ([.[].english_name] | sort)' "items are sorted by English name"

request GET "${BASE}/locales?in_use=true"
assert_status 200 "in_use is accepted"
assert_body '[.[].slug] == ["de"]' "in_use only returns locales with a translation set"

# The Link URLs of the flat locale collection must point at /locales itself, not at the
# nested locale-projects route.
request GET "${BASE}/locales?per_page=100"
if grep -qi '^Link:' "${HEADER_FILE}" && grep -qiE '^Link:.*glotpress/v1/locales[?&]' "${HEADER_FILE}" && ! grep -qi 'locales//projects' "${HEADER_FILE}"; then
	pass "the /locales Link URLs stay on the flat collection"
else
	fail "the /locales Link URLs must stay on the flat collection, not the nested route"
fi

request GET "${BASE}/locales/de"
assert_status 200 "a single locale is returned"
assert_body '.slug == "de" and .english_name == "German" and .native_name == "Deutsch"' "the German locale has the expected names"
assert_body '.nplurals == 2 and .text_direction == "ltr"' "the German locale has the expected plural and direction"

request GET "${BASE}/locales/zzz"
assert_status 404 "an unknown locale is a 404"
assert_error_code 'glotpress_locale_not_found' "error code is glotpress_locale_not_found"

request GET "${BASE}/locales?in_use=maybe"
assert_status 400 "an invalid in_use value is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

echo
echo "GET /projects"
request GET "${BASE}/projects"
assert_status 200 "projects are listed anonymously"
assert_body 'type == "array" and length >= 2' "returns the seeded projects"
assert_body 'all(.[]; has("id") and has("name") and has("slug") and has("path") and has("parent_project_id") and has("active"))' "every item has the documented fields"
assert_body '[.[].path] == ([.[].path] | sort)' "items are ordered by path"
assert_body '[.[].id] | index(2) != null' "the child project is included by default"
assert_body '.[] | select(.id == 1) | .active == true' "active is a boolean"

request GET "${BASE}/projects?parent_project_id=0"
assert_status 200 "parent_project_id=0 is accepted"
assert_body '([.[].id] | index(2)) == null' "parent_project_id=0 returns only top level projects"

request GET "${BASE}/projects?locale=de"
assert_status 200 "the locale filter is accepted"
assert_body 'length == 1 and .[0].id == 1' "only the project with a German set is returned"

request GET "${BASE}/projects?search=integ"
assert_status 200 "the search filter is accepted"
assert_body 'length >= 1 and all(.[]; (.name + .slug) | test("integ"; "i"))' "search matches by name"

request GET "${BASE}/projects/1"
assert_status 200 "a single project is returned"
assert_body '.id == 1 and .name == "Integration" and .slug == "integration" and .path == "integration"' "the project has the seeded values"
assert_body '.parent_project_id == null and .active == true' "a top level project has no parent and is active"

request GET "${BASE}/projects/2"
assert_status 200 "the child project is returned"
assert_body '.parent_project_id == 1 and .path == "integration/child"' "the child reports its parent and path"

request GET "${BASE}/projects/999999"
assert_status 404 "an unknown project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request GET "${BASE}/projects?locale=zzz"
assert_status 400 "an unknown locale is rejected"
assert_error_code 'glotpress_invalid_locale' "error code is glotpress_invalid_locale"

echo
echo "GET /translation-sets"
request GET "${BASE}/translation-sets"
assert_status 200 "translation sets are listed anonymously"
assert_body 'type == "array" and length == 1' "returns the seeded set"
assert_body 'all(.[]; has("id") and has("project_id") and has("locale") and has("percent_translated") and has("last_modified"))' "every item has the documented fields"
assert_body '.[0].locale == "de" and .[0].wp_locale == "de_DE"' "the set carries the locale and WP locale"

request GET "${BASE}/translation-sets?project_id=1"
assert_status 200 "the project_id filter is accepted"
assert_body 'length == 1 and .[0].project_id == 1' "project_id filters by project"

request GET "${BASE}/translation-sets?project_id=2"
assert_body 'length == 0' "a project without sets returns an empty collection"

request GET "${BASE}/translation-sets?locale=de&slug=default"
assert_status 200 "the locale and slug filters are accepted"
assert_body 'length == 1' "locale and slug narrow to one set"

request GET "${BASE}/translation-sets?locale=zzz"
assert_status 400 "an unknown locale is rejected"
assert_error_code 'glotpress_invalid_locale' "error code is glotpress_invalid_locale"

request GET "${BASE}/translation-sets/1"
assert_status 200 "a single set is returned"
assert_body '.id == 1 and .project_id == 1 and .locale == "de"' "the set has the seeded values"
assert_body '.current_count == 1 and .waiting_count == 1 and .fuzzy_count == 1 and .all_count == 4' "the counts match the seeded originals"
assert_body '.untranslated_count == 1 and .percent_translated == 25' "three of the four originals are translated, one currently"
assert_body '.last_modified != null and (.last_modified | type) == "string"' "the set reports when it was last modified"

request GET "${BASE}/translation-sets/999999"
assert_status 404 "an unknown set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

echo
echo "GET /originals"
request GET "${BASE}/originals?project_id=1"
assert_status 200 "originals are listed anonymously"
assert_body 'type == "array" and length == 4' "returns the seeded originals"
assert_body '[.[].id] == [1, 2, 3, 4]' "items are ordered by id"
assert_body 'all(.[]; has("singular") and has("status") and has("priority") and has("references"))' "every item has the documented fields"
assert_body 'all(.[]; .status == "active")' "statuses are returned without the storage sign"
assert_body '.[] | select(.id == 1) | .singular == "Hello world" and .priority == 1' "the first original is high priority"

request GET "${BASE}/originals"
assert_status 400 "project_id is required"
assert_error_code 'rest_missing_callback_param' "error code is rest_missing_callback_param"

request GET "${BASE}/originals?project_id=999999"
assert_status 404 "an unknown project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request GET "${BASE}/originals?project_id=1&status=active"
assert_body 'length == 4' "status=active keeps every seeded original"

request GET "${BASE}/originals?project_id=1&status=obsolete"
assert_body 'length == 0' "status=obsolete matches nothing"

request GET "${BASE}/originals?project_id=1&priority=1"
assert_status 200 "the priority filter is accepted"
assert_body '[.[].id] == [1]' "priority=1 narrows to the high priority original"

request GET "${BASE}/originals?project_id=1&term=world"
assert_body '[.[].id] == [1, 2]' "term matches the singular strings"

request GET "${BASE}/originals/2"
assert_status 200 "a single original is returned"
assert_body '.id == 2 and .singular == "Goodbye world" and .project_id == 1' "the original has the seeded values"

request GET "${BASE}/originals/999999"
assert_status 404 "an unknown original is a 404"
assert_error_code 'glotpress_original_not_found' "error code is glotpress_original_not_found"

echo
echo "GET /translations"
request GET "${BASE}/translations?translation_set_id=1"
assert_status 200 "translations are listed anonymously"
assert_body 'type == "array" and length == 3' "returns the seeded translations"
assert_body '[.[].id] == [1, 2, 3]' "items are ordered by id"
assert_body '[.[].status] == ["current", "waiting", "fuzzy"]' "statuses match the seed"
assert_body 'all(.[]; has("translations") and has("singular") and has("row_id") and has("flags"))' "every item has the documented fields"
assert_body '.[] | select(.id == 1) | .plural == null and .context == null and .original_status == "active"' "the joined original is returned"
assert_body '.[] | select(.id == 1) | .row_id == "1-1"' "row_id is original_id-translation_id"
assert_body '.[] | select(.id == 1) | .flags == ["gp-priority: high"]' "the high priority original adds a flag"

request GET "${BASE}/translations"
assert_status 400 "translation_set_id is required"
assert_error_code 'rest_missing_callback_param' "error code is rest_missing_callback_param"

request GET "${BASE}/translations?translation_set_id=999999"
assert_status 404 "an unknown set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request GET "${BASE}/translations?translation_set_id=1&status=current"
assert_body '[.[].id] == [1]' "status=current narrows to the current translation"

request GET "${BASE}/translations?translation_set_id=1&status=rejected"
assert_body 'length == 0' "status=rejected matches nothing"

request GET "${BASE}/translations?translation_set_id=1&status=gone"
assert_status 400 "an unknown status is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/translations?translation_set_id=1&term=welt"
assert_status 200 "the term filter is accepted"
assert_body '[.[].id] == [1, 2]' "term matches the translated strings"

request GET "${BASE}/translations?translation_set_id=1&term=welt&term_scope=originals"
assert_body 'length == 0' "term_scope=originals does not search translations"

request GET "${BASE}/translations?translation_set_id=1&priority=1"
assert_body '[.[].id] == [1]' "priority filters on the original"

request GET "${BASE}/translations/2"
assert_status 200 "a single translation is returned"
assert_body '.id == 2 and .original_id == 2 and .translation_set_id == 1 and .status == "waiting"' "the translation has the seeded values"
assert_body '.translations[0] == "Auf Wiedersehen Welt"' "the translation form is returned"
assert_body '.singular == "Goodbye world"' "the original is joined"

request GET "${BASE}/translations/999999"
assert_status 404 "an unknown translation is a 404"
assert_error_code 'glotpress_translation_not_found' "error code is glotpress_translation_not_found"

echo
echo "GET /projects/{id}/strings"
request GET "${BASE}/projects/1/strings?locale=de"
assert_status 200 "the strings of the project are listed anonymously"
assert_body 'type == "array" and length == 4' "the seeded translations and the untranslated string are listed"
assert_body '[.[].status] == ["current", "waiting", "fuzzy", null]' "the rows are ordered by original, untranslated last"
assert_body '.[3].id == null and .[3].original_id == 4 and .[3].translation_set_id == 1 and .[3].row_id == null' "an untranslated row carries the original and set, not a translation"
assert_body '.[3].singular == "Hello %s"' "the untranslated original is returned"
assert_body 'all(.[]; has("translation_set_id"))' "every row names the set it belongs to"

request GET "${BASE}/projects/1/strings?locale=de&filter=translated"
assert_body '[.[].status] == ["current"]' "filter=translated lists the current strings"

request GET "${BASE}/projects/1/strings?locale=de&filter=waiting"
assert_body '[.[].status] == ["waiting"]' "filter=waiting lists the waiting strings"

request GET "${BASE}/projects/1/strings?locale=de&filter=untranslated"
assert_body 'length == 1 and .[0].id == null and .[0].singular == "Hello %s"' "filter=untranslated lists the strings without a translation"
assert_body '(.[0]._links // {}) | has("self") | not' "a row without a translation carries no self link"

request GET "${BASE}/projects/1/strings?locale=de&translation_set_id=1&filter=waiting"
assert_body 'length == 1 and .[0].translation_set_id == 1' "translation_set_id narrows to one set"

request GET "${BASE}/projects/1/strings?locale=zzz"
assert_status 400 "an unknown locale argument is rejected"
assert_error_code 'glotpress_invalid_locale' "error code is glotpress_invalid_locale"

request GET "${BASE}/projects/1/strings?locale=de&set=missing"
assert_status 404 "a set slug the project does not have is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request GET "${BASE}/projects/999999/strings?locale=de"
assert_status 404 "an unknown project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

echo
echo "GET /glossaries"
request GET "${BASE}/glossaries"
assert_status 200 "glossaries are listed anonymously"
assert_body 'length == 1 and .[0].id == 1 and .[0].translation_set_id == 1' "returns the seeded glossary"
assert_body '.[0] | has("description")' "every item has the documented fields"

request GET "${BASE}/glossaries?translation_set_id=1"
assert_body 'length == 1 and .[0].id == 1' "the translation_set_id filter narrows to the seeded glossary"

request GET "${BASE}/glossaries?translation_set_id=999999"
assert_status 404 "an unknown translation set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request GET "${BASE}/glossaries?scope=project"
assert_body 'length == 1' "the seeded glossary is a project glossary"

request GET "${BASE}/glossaries?scope=locale"
assert_body 'length == 0' "no locale glossary is seeded"

request GET "${BASE}/glossaries?scope=global"
assert_status 400 "an unknown scope is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/glossaries?translation_set_id=1&effective=true"
assert_status 200 "effective is accepted"
assert_body 'length == 1 and .[0].id == 1' "effective returns the set glossary"

request GET "${BASE}/glossaries?effective=true"
assert_status 400 "effective requires translation_set_id"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/glossaries/1"
assert_status 200 "a single glossary is returned"
assert_body '.id == 1 and .translation_set_id == 1 and (.description | type) == "string"' "the glossary has the documented fields"

request GET "${BASE}/glossaries/999999"
assert_status 404 "an unknown glossary is a 404"
assert_error_code 'glotpress_glossary_not_found' "error code is glotpress_glossary_not_found"

echo
echo "GET /glossary-entries"
request GET "${BASE}/glossary-entries?glossary_id=1"
assert_status 200 "glossary entries are listed anonymously"
assert_body 'length == 1 and .[0].glossary_id == 1' "returns the seeded entry"
assert_body '.[0].term == "world" and .[0].part_of_speech == "noun" and .[0].translation == "Welt"' "the entry has the seeded values"
assert_body '.[0] | has("comment") and has("date_modified")' "every item has the documented fields"
assert_body '.[0] | (has("last_edited_by") or has("user_login") or has("user_display_name")) | not' "editor-only fields are not exposed"

request GET "${BASE}/glossary-entries?glossary_id=1&term=WORLD"
assert_status 200 "the term filter is accepted"
assert_body 'length == 1' "term matches case-insensitively"

request GET "${BASE}/glossary-entries?glossary_id=1&term=missing"
assert_body 'length == 0' "a term that does not exist returns nothing"

request GET "${BASE}/glossary-entries"
assert_status 400 "a scope is required"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/glossary-entries?glossary_id=999999"
assert_status 404 "an unknown glossary is a 404"
assert_error_code 'glotpress_glossary_not_found' "error code is glotpress_glossary_not_found"

request GET "${BASE}/glossary-entries?translation_set_id=1"
assert_status 400 "translation_set_id without extended is ambiguous"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/glossary-entries?translation_set_id=1&extended=true"
assert_status 200 "the extended listing is accepted"
assert_body 'length == 1 and .[0].term == "world"' "extended returns the effective glossary"

request GET "${BASE}/glossary-entries/1"
assert_status 200 "a single entry is returned"
assert_body '.id == 1 and .glossary_id == 1 and .term == "world"' "the entry has the seeded values"

request GET "${BASE}/glossary-entries/999999"
assert_status 404 "an unknown entry is a 404"
assert_error_code 'glotpress_glossary_entry_not_found' "error code is glotpress_glossary_entry_not_found"

echo
echo "GET /users — removed (WordPress owns users)"
request GET "${BASE}/users/1"
assert_status 404 "the users routes are gone"
assert_error_code 'rest_no_route' "error code is rest_no_route"

echo
echo "GET /locales/{slug}/projects"
request GET "${BASE}/locales/de/projects"
assert_status 200 "locale projects are listed anonymously"
assert_body 'length == 1 and .[0].project.id == 1 and .[0].project.path == "integration" and .[0].project.active == true and .[0].project.parent_project_id == null' "the row carries the project"
assert_body '.[0].set.id == 1 and .[0].set.slug == "default" and .[0].set.locale == "de"' "the row carries the set"
assert_body '.[0].current_count == 1 and .[0].waiting_count == 1 and .[0].fuzzy_count == 1 and .[0].all_count == 4' "the counts match the seed"
assert_body '.[0]._links.up[0].href | endswith("/locales/de")' "rows link to the locale"

request GET "${BASE}/locales/de/projects?set=missing"
assert_status 404 "an unknown set slug is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request GET "${BASE}/locales/zzz/projects"
assert_status 404 "an unknown locale is a 404"
assert_error_code 'glotpress_locale_not_found' "error code is glotpress_locale_not_found"

echo
echo "GET /locales/{slug}/projects/progress"
request GET "${BASE}/locales/de/projects/progress"
assert_status 200 "the progress rows are listed anonymously"
assert_body 'length == 1 and .[0].project.id == 1 and .[0].project.path == "integration"' "one row per project with a set"
assert_body '.[0].locale == "de" and .[0].set == "default"' "the locale and set slug are echoed"
assert_body '.[0].current_count == 1 and .[0].waiting_count == 1 and .[0].fuzzy_count == 1 and .[0].untranslated_count == 1 and .[0].all_count == 4' "the counts are rolled up"
assert_body '.[0].percent_translated == 25' "percent is floor(current / all * 100)"
assert_body '.[0]._links.up[0].href | endswith("/locales/de")' "rows link to the locale"
assert_body '.[0]._links.project[0].href | endswith("/projects/1")' "rows link to the project"

request GET "${BASE}/locales/de/projects/progress?order_by=untranslated&order=desc"
assert_status 200 "ordering by a count is accepted"
assert_body 'length == 1 and .[0].project.id == 1' "the ordering contract holds"

request GET "${BASE}/locales/de/projects/progress?percent_min=26"
assert_status 200 "a band above the project's percent is accepted"
assert_body 'length == 0' "the percent band filters server-side"

request GET "${BASE}/locales/de/projects/progress?percent_min=25&percent_max=25"
assert_body 'length == 1' "the band bounds are inclusive"

request GET "${BASE}/locales/de/projects/progress?percent_min=90&percent_max=10"
assert_status 400 "a crossed band is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/locales/de/projects/progress?project_id=999999"
assert_status 404 "an unknown scope project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

echo
echo "GET /users/me — removed, identity is WordPress' /wp/v2/users/me"
request GET "${BASE}/users/me" admin
assert_status 404 "the current-user route is gone"
assert_error_code 'rest_no_route' "error code is rest_no_route"

echo
echo "GET/PATCH /settings"
request GET "${BASE}/settings" admin
assert_status 200 "the settings are returned"
assert_body '.per_page == 15 and .default_sort.by == "priority" and .default_sort.how == "desc" and (.timezone | type) == "string"' "the defaults match the settings page"

request GET "${BASE}/settings"
assert_status 401 "GET requires authentication"
assert_error_code 'rest_not_logged_in' "error code is rest_not_logged_in"

request PATCH "${BASE}/settings" admin '{"per_page":30,"default_sort":{"by":"translation","how":"asc"},"timezone":"Europe/Berlin"}'
assert_status 200 "the settings are updated"
assert_body '.per_page == 30 and .default_sort.by == "translation" and .default_sort.how == "asc" and .timezone == "Europe/Berlin"' "the new settings are echoed"

request GET "${BASE}/settings" admin
assert_body '.per_page == 30 and .timezone == "Europe/Berlin"' "the update persisted"

request PATCH "${BASE}/settings" admin '{"timezone":""}'
assert_body '.timezone != "Europe/Berlin"' "an empty timezone follows the site again"

request PATCH "${BASE}/settings" admin '{"default_sort":{"by":"banana"}}'
assert_status 400 "an unknown sort field is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request PATCH "${BASE}/settings" admin '{"timezone":"Mars/Phobos"}'
assert_status 400 "an unknown timezone is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request PATCH "${BASE}/settings" admin '{"per_page":501}'
assert_status 400 "per_page above 500 is rejected"

request PATCH "${BASE}/settings" admin '{"default_sort":{"unknown":"asc"}}'
assert_status 400 "an unknown default_sort key is rejected"

request PATCH "${BASE}/settings" '' '{"per_page":10}'
assert_status 401 "PATCH requires authentication"
assert_error_code 'rest_not_logged_in' "error code is rest_not_logged_in"

request POST "${BASE}/settings" admin
assert_status 404 "only GET and PATCH are supported"
assert_error_code 'rest_no_route' "error code is rest_no_route"

# Restore the defaults so repeated runs of this script see the same starting state.
request PATCH "${BASE}/settings" admin '{"per_page":15,"default_sort":{"by":"priority","how":"desc"},"timezone":""}'
assert_status 200 "the defaults are restored"

echo
echo "POST /translations/batch"
request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"approve","ids":[3]}'
assert_status 200 "the batch is accepted"
assert_body '.action == "approve" and .translation_set_id == 1 and .results[0].input == "3" and .results[0].result == "ok" and .results[0].status == "current"' "the fuzzy seed is approved"

request GET "${BASE}/translations/3"
assert_body '.status == "current"' "the batch approval persisted"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"copy-original","ids":["4-"]}'
assert_status 200 "copy-original is accepted"
assert_body '.results[0].result == "copied" and .results[0].status == "current"' "the untranslated original is copied"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"copy-original","ids":["1-"]}'
assert_body '.results[0].result == "skipped"' "a translated original is skipped"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"approve","ids":[999999,"nonsense"]}'
assert_status 200 "every ID gets its own result"
assert_body '.results[0].result == "not_found" and .results[1].result == "invalid"' "unknown and malformed IDs are reported"

request POST "${BASE}/translations/batch" stranger '{"translation_set_id":1,"action":"approve","ids":[1]}'
assert_status 403 "the batch needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/translations/batch" '' '{"translation_set_id":1,"action":"approve","ids":[1]}'
assert_status 401 "an anonymous batch is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":999999,"action":"approve","ids":[1]}'
assert_status 404 "an unknown set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"set-priority","ids":[1]}'
assert_status 400 "set-priority is not a batch action here"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/translations/batch" translator '{"translation_set_id":1,"action":"approve","ids":[]}'
assert_status 400 "ids may not be empty"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/translations/batch" translator "$(jq -nc '{translation_set_id:1,action:"approve",ids:[range(1;102)]}')"
assert_status 400 "more than 100 ids are rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

echo
echo "POST /translations"
request POST "${BASE}/translations" translator '{"original_id":1,"translation_set_id":1,"translations":["Moin Welt"]}'
assert_status 201 "a logged-in user submits a translation"
assert_body '.status == "waiting" and .translations[0] == "Moin Welt" and .user.id == 2 and .original_id == 1 and .translation_set_id == 1' "the suggestion is stored as waiting"
assert_header 'Location' "$(jq -r '.id' "${BODY_FILE}" | sed "s|^|${SITE_URL}/wp-json/glotpress/v1/translations/|")" "Location points at the new translation"
NEW_TRANSLATION_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/translations" stranger '{"original_id":3,"translation_set_id":1,"translations":["Vorschlag"]}'
assert_status 201 "any logged-in user may suggest"
STRANGER_TRANSLATION_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/translations" translator '{"original_id":4,"translation_set_id":1,"translations":["Hallo"]}'
assert_status 201 "a warning does not block the submission"
assert_body '.warnings[0].placeholders != null' "warnings are recalculated and stored"
WARNED_TRANSLATION_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/translations" translator '{"original_id":4,"translation_set_id":1,"translations":["Hallo %1$s und %2$s"]}'
assert_status 422 "a translation with blocking errors is rejected"
assert_error_code 'glotpress_invalid_translation' "error code is glotpress_invalid_translation"
assert_body '.data.messages | type == "array" and length > 0' "the failed checks are reported"

request POST "${BASE}/translations" translator '{"original_id":1,"translation_set_id":1,"translations":["Moin Welt"]}'
assert_status 409 "an identical waiting suggestion is refused"
assert_error_code 'glotpress_duplicate_translation' "error code is glotpress_duplicate_translation"

request POST "${BASE}/translations" stranger '{"original_id":3,"translation_set_id":1,"translations":["Nope"],"status":"current"}'
assert_status 403 "approving without the right is forbidden"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/translations" '' '{"original_id":3,"translation_set_id":1,"translations":["Nope"]}'
assert_status 401 "an anonymous submission is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/translations" translator '{"original_id":999999,"translation_set_id":1,"translations":["Nope"]}'
assert_status 404 "an unknown original is a 404"
assert_error_code 'glotpress_original_not_found' "error code is glotpress_original_not_found"

request POST "${BASE}/translations" translator '{"original_id":4,"translation_set_id":1,"translations":["Hallo %s"],"status":"current"}'
assert_status 201 "a validator may submit straight to current"
assert_body '.status == "current"' "the translation is current"

echo
echo "PATCH /translations/{id}"
request PATCH "${BASE}/translations/${NEW_TRANSLATION_ID}" translator '{"status":"current"}'
assert_status 200 "a validator approves the new version"
assert_body '.status == "current" and .user_last_modified.id == 2' "the approval is recorded"

request GET "${BASE}/translations/1"
assert_status 200 "the previous current row is still readable"
assert_body '.status == "old"' "the previous current row is preserved as old"

request PATCH "${BASE}/translations/2" translator '{"status":"current"}'
assert_status 200 "a validator approves the seeded waiting suggestion"

request PATCH "${BASE}/translations/${STRANGER_TRANSLATION_ID}" stranger '{"status":"rejected"}'
assert_status 200 "the author may withdraw their own suggestion"
assert_body '.status == "rejected"' "the suggestion is withdrawn"

request PATCH "${BASE}/translations/3" stranger '{"status":"rejected"}'
assert_status 403 "judging someone else's translation needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request PATCH "${BASE}/translations/3" '' '{"status":"rejected"}'
assert_status 401 "an anonymous status change is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request PATCH "${BASE}/translations/999999" translator '{"status":"rejected"}'
assert_status 404 "an unknown translation is a 404"
assert_error_code 'glotpress_translation_not_found' "error code is glotpress_translation_not_found"

request PATCH "${BASE}/translations/2" translator
assert_status 400 "the status argument is required"
assert_error_code 'rest_missing_callback_param' "error code is rest_missing_callback_param"

request PATCH "${BASE}/translations/2" translator '{"status":"old"}'
assert_status 400 "old is not a requestable status"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request PATCH "${BASE}/translations/2" translator '{"status":"rejected","translations":["Neu"]}'
assert_status 400 "the translations argument points at the submit endpoint"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

echo
echo "DELETE /translations/{id}"
request DELETE "${BASE}/translations/${STRANGER_TRANSLATION_ID}" translator
assert_status 204 "a validator deletes a translation"

request GET "${BASE}/translations/${STRANGER_TRANSLATION_ID}"
assert_status 404 "the deleted translation is gone"
assert_error_code 'glotpress_translation_not_found' "error code is glotpress_translation_not_found"

request DELETE "${BASE}/translations/1" stranger
assert_status 403 "deleting needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/translations/1" ''
assert_status 401 "an anonymous delete is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request DELETE "${BASE}/translations/999999" translator
assert_status 404 "an unknown translation is a 404"
assert_error_code 'glotpress_translation_not_found' "error code is glotpress_translation_not_found"

echo
echo "DELETE /translations/{id}/warnings/{key}"
request DELETE "${BASE}/translations/${WARNED_TRANSLATION_ID}/warnings/placeholders" translator
assert_status 200 "a warning is discarded"
assert_body '.warnings == null' "the translation has no warnings left"

request DELETE "${BASE}/translations/${WARNED_TRANSLATION_ID}/warnings/length" translator
assert_status 404 "a key the translation does not have is a 404"
assert_error_code 'glotpress_warning_not_found' "error code is glotpress_warning_not_found"

request DELETE "${BASE}/translations/999999/warnings/placeholders" translator
assert_status 404 "an unknown translation is a 404"
assert_error_code 'glotpress_translation_not_found' "error code is glotpress_translation_not_found"

request DELETE "${BASE}/translations/1/warnings/placeholders" stranger
assert_status 403 "discarding someone else's warnings needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/translations/1/warnings/placeholders" ''
assert_status 401 "an anonymous discard is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

echo
echo "POST/PATCH/DELETE /glossary-entries"
request POST "${BASE}/glossary-entries" translator '{"glossary_id":1,"term":"planet","translation":"Planet","part_of_speech":"noun","comment":"A note"}'
assert_status 201 "a validator adds an entry"
assert_body '.term == "planet" and .translation == "Planet" and .part_of_speech == "noun" and .comment == "A note" and .glossary_id == 1' "the entry is stored"
assert_body '(has("last_edited_by") or has("user_login") or has("user_display_name")) | not' "editor-only fields are not exposed"
NEW_ENTRY_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/glossary-entries" translator '{"glossary_id":1,"term":"planet","translation":"Planet","part_of_speech":"noun"}'
assert_status 409 "an identical entry is refused"
assert_error_code 'glotpress_duplicate_glossary_entry' "error code is glotpress_duplicate_glossary_entry"

request POST "${BASE}/glossary-entries" translator '{"glossary_id":1,"term":"planet","part_of_speech":"banana"}'
assert_status 400 "an unknown part of speech is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/glossary-entries" translator '{"glossary_id":1,"term":"broken\u0001term"}'
assert_status 400 "an unprintable term is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/glossary-entries" stranger '{"glossary_id":1,"term":"x","translation":"y"}'
assert_status 403 "adding needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/glossary-entries" '' '{"glossary_id":1,"term":"x"}'
assert_status 401 "an anonymous add is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request PATCH "${BASE}/glossary-entries/${NEW_ENTRY_ID}" translator '{"translation":"Planet Erde"}'
assert_status 200 "a validator changes the translation"
assert_body '.term == "planet" and .translation == "Planet Erde"' "only the sent key changed"

request PATCH "${BASE}/glossary-entries/1" stranger '{"term":"x"}'
assert_status 403 "editing needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request PATCH "${BASE}/glossary-entries/999999" translator '{"term":"x"}'
assert_status 404 "an unknown entry is a 404"
assert_error_code 'glotpress_glossary_entry_not_found' "error code is glotpress_glossary_entry_not_found"

request DELETE "${BASE}/glossary-entries/${NEW_ENTRY_ID}" translator
assert_status 204 "a validator deletes an entry"

request DELETE "${BASE}/glossary-entries/${NEW_ENTRY_ID}" translator
assert_status 404 "the deleted entry is gone"
assert_error_code 'glotpress_glossary_entry_not_found' "error code is glotpress_glossary_entry_not_found"

request DELETE "${BASE}/glossary-entries/1" stranger
assert_status 403 "deleting needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

echo
echo "Glossary entry export"
request GET "${BASE}/glossary-entries/export?glossary_id=1"
assert_status 200 "the export is public"
assert_body 'type == "array" and length == 1 and .[0].term == "world" and .[0].translation == "Welt"' "the export returns the glossary"

request GET "${BASE}/glossary-entries/export?glossary_id=999999"
assert_status 404 "an unknown glossary is a 404"
assert_error_code 'glotpress_glossary_not_found' "error code is glotpress_glossary_not_found"

request GET "${BASE}/glossary-entries/export-file?glossary_id=1"
assert_status 200 "the download URL is returned"
assert_body '.format == "csv" and .filename == "integration-de-glossary.csv" and (.url | test("^https?://.*/projects/integration/de/default/glossary/-export/?$"))' "the URL is the legacy project route"

# The URL must actually serve the glossary, so follow it like a client would.
DOWNLOAD_URL="$(jq -r '.url' "${BODY_FILE}")"
DOWNLOAD_STATUS="$(curl -sSL -o "${TMP_DIR}/glossary.csv" -w '%{http_code}' "${DOWNLOAD_URL}")"
if [[ "${DOWNLOAD_STATUS}" == "200" ]] && head -1 "${TMP_DIR}/glossary.csv" | grep -q '^en,de,pos,description$' && grep -q 'world,Welt,noun' "${TMP_DIR}/glossary.csv"; then
	pass "the download URL serves the seeded glossary as CSV"
else
	fail "the download URL does not serve the glossary (HTTP ${DOWNLOAD_STATUS})"
fi

echo
echo "Glossary entry import"
request POST "${BASE}/glossary-entries/import" translator '{"glossary_id":1,"content":"en,de,pos,description\nHaus,house,noun,\n"}'
assert_status 200 "a validator imports CSV text"
assert_body '.imported == 1 and .invalid == 0 and .existing == 0 and .errors == []' "the report counts the added entry"

request POST "${BASE}/glossary-entries/import" translator '{"glossary_id":1,"content":"en,de,pos,description\nHaus,house,noun,\n"}'
assert_status 200 "re-importing reports the duplicate"
assert_body '.imported == 0 and .existing == 1' "the identical row is skipped as existing"

request POST "${BASE}/glossary-entries/import" translator '{"glossary_id":1,"content":"en,de,pos,description\nkaputt,broken,banana,\n"}'
assert_body '.imported == 0 and .invalid == 1 and .errors[0].term == "kaputt" and .errors[0].row == 2' "invalid rows are identified"

request POST "${BASE}/glossary-entries/import" translator '{"glossary_id":1,"content":"en,fr,pos,description\n"}'
assert_status 422 "a header naming another locale fails"
assert_error_code 'glotpress_import_failed' "error code is glotpress_import_failed"

request POST "${BASE}/glossary-entries/import" stranger '{"glossary_id":1,"content":"en,de,pos,description\n"}'
assert_status 403 "importing needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/glossary-entries/import" '' '{"glossary_id":1,"content":"en,de,pos,description\n"}'
assert_status 401 "an anonymous import is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

# The multipart endpoint takes a real upload, which needs a real multipart request.
printf 'en,de,pos,description\nSonne,sun,noun,\n' > "${TMP_DIR}/import.csv"
MULTIPART_STATUS="$(curl -sS -X POST -o "${TMP_DIR}/import-report.json" -w '%{http_code}' -u "translator:$(cat "${STATE_DIR}/translator.password")" -F "file=@${TMP_DIR}/import.csv;type=text/csv" "${BASE}/glossary-entries/import-file?glossary_id=1")"
if [[ "${MULTIPART_STATUS}" == "200" ]] && jq -e '.imported == 1 and .errors == []' "${TMP_DIR}/import-report.json" >/dev/null 2>&1; then
	pass "the multipart import uses the same parser"
else
	fail "the multipart import failed (HTTP ${MULTIPART_STATUS}): $(head -c 300 "${TMP_DIR}/import-report.json")"
fi

request POST "${BASE}/glossary-entries/import-file" translator '{"glossary_id":1}'
assert_status 400 "the file endpoint requires an uploaded file"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

echo
echo "POST/PATCH/DELETE /projects and branch"
request POST "${BASE}/projects" admin '{"name":"Smoke Project","description":"Created by the smoke tests."}'
assert_status 201 "an admin creates a project"
assert_body '.name == "Smoke Project" and .slug == "smoke-project" and .path == "smoke-project" and .active == true' "the slug and path are derived"
NEW_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/projects" admin '{"name":"Smoke Child","parent_project_id":'"${NEW_PROJECT_ID}"'}'
assert_status 201 "a sub-project is created"
assert_body '.path == "smoke-project/smoke-child"' "the sub-project path nests"
CHILD_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"description":"Renamed by the smoke tests."}'
assert_status 200 "the description changes"
assert_body '.name == "Smoke Project" and .description == "Renamed by the smoke tests."' "only the sent key changed"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"slug":"smoke-renamed"}'
assert_body '.slug == "smoke-renamed" and .path == "smoke-renamed"' "the path follows the slug"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"name":"Smoke Renamed"}'
assert_status 200 "the name changes"
assert_body '.name == "Smoke Renamed" and .slug == "smoke-renamed"' "only the name changed"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"name":""}'
assert_status 422 "an empty name is refused"
assert_error_code 'glotpress_invalid_project' "error code is glotpress_invalid_project"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"parent_project_id":null}'
assert_status 200 "sending a top-level project's null parent back is not a move"
assert_body '.parent_project_id == null and .path == "smoke-renamed"' "the project stays at the top level"

request PATCH "${BASE}/projects/${NEW_PROJECT_ID}" admin '{"parent_project_id":'"${NEW_PROJECT_ID}"'}'
assert_status 400 "a project cannot be moved under itself"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/projects" translator '{"name":"Nope"}'
assert_status 403 "a validator may not create top-level projects"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/projects" '' '{"name":"Nope"}'
assert_status 401 "an anonymous create is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/projects" admin '{"name":"Nope","parent_project_id":999999}'
assert_status 404 "an unknown parent is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request POST "${BASE}/projects/1/branch" admin '{"name":"Integration Branch"}'
assert_status 201 "an admin branches the seeded project"
assert_body '.name == "Integration Branch" and .path == "integration-branch" and .description == "Project used by the REST API integration tests."' "the branch inherits the source values"
BRANCH_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

request GET "${BASE}/originals?project_id=${BRANCH_PROJECT_ID}"
assert_body 'length == 4' "the branch copies the source originals"

request GET "${BASE}/translation-sets?project_id=${BRANCH_PROJECT_ID}"
assert_body 'length == 1' "the branch copies the source set"

request POST "${BASE}/projects/1/branch" translator '{"name":"Nope"}'
assert_status 403 "branching needs the write right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

# The write checks earlier in this run added translations to the seeded set, so count what
# the source has now and expect the branch to have copied exactly that.
request GET "${BASE}/translations?translation_set_id=1&per_page=100"
SOURCE_TRANSLATIONS="$(jq 'length' "${BODY_FILE}")"

request DELETE "${BASE}/projects/${BRANCH_PROJECT_ID}" admin
assert_status 409 "a project with contents needs force"
assert_error_code 'glotpress_project_has_children' "error code is glotpress_project_has_children"
assert_body ".data.counts.sub_projects == 1 and .data.counts.originals == 4 and .data.counts.translations == ${SOURCE_TRANSLATIONS}" "the counts name what would be deleted"

request DELETE "${BASE}/projects/${BRANCH_PROJECT_ID}?force=true" admin
assert_status 204 "force deletes the branch and its contents"

request GET "${BASE}/projects/${BRANCH_PROJECT_ID}"
assert_status 404 "the branch is gone"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request DELETE "${BASE}/projects/${CHILD_PROJECT_ID}" admin
assert_status 204 "an empty sub-project deletes without force"

request DELETE "${BASE}/projects/${NEW_PROJECT_ID}" admin
assert_status 204 "an empty project deletes without force"

request DELETE "${BASE}/projects/999999" admin
assert_status 404 "an unknown project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request DELETE "${BASE}/projects/1" translator
assert_status 403 "deleting needs the delete right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

echo
echo "POST/PATCH/DELETE /translation-sets"
request POST "${BASE}/translation-sets" admin '{"project_id":1,"locale":"fr"}'
assert_status 201 "an admin creates a French set"
assert_body '.project_id == 1 and .locale == "fr" and .name == "French (France)" and .slug == "default" and .current_count == 0' "the set defaults match the locale"
NEW_SET_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/translation-sets" admin '{"project_id":1,"locale":"fr"}'
assert_status 409 "a duplicate set is refused"
assert_error_code 'glotpress_duplicate_translation_set' "error code is glotpress_duplicate_translation_set"

request POST "${BASE}/translation-sets" admin '{"project_id":1,"locale":"zzz"}'
assert_status 400 "an unknown locale is rejected"
assert_error_code 'glotpress_invalid_locale' "error code is glotpress_invalid_locale"

request POST "${BASE}/translation-sets" translator '{"project_id":1,"locale":"fr"}'
assert_status 403 "a validator may not create sets"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/translation-sets" '' '{"project_id":1,"locale":"fr"}'
assert_status 401 "an anonymous create is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request PATCH "${BASE}/translation-sets/${NEW_SET_ID}" admin '{"name":"Französisch"}'
assert_status 200 "the name changes"
assert_body '.name == "Französisch" and .slug == "default"' "only the sent key changed"

request DELETE "${BASE}/translation-sets/${NEW_SET_ID}" translator
assert_status 403 "deleting needs the delete right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/translation-sets/${NEW_SET_ID}" admin
assert_status 204 "the admin deletes the set"

request GET "${BASE}/translation-sets/${NEW_SET_ID}"
assert_status 404 "the set is gone"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request DELETE "${BASE}/translation-sets/999999" admin
assert_status 404 "an unknown set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

echo
echo "POST/PATCH/DELETE /glossaries"
request POST "${BASE}/translation-sets" admin '{"project_id":1,"locale":"fr"}'
FRENCH_SET_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/glossaries" admin '{"translation_set_id":'"${FRENCH_SET_ID}"',"description":"French glossary."}'
assert_status 201 "an admin creates a glossary for a set"
assert_body '.translation_set_id == '"${FRENCH_SET_ID}"' and .description == "French glossary."' "the glossary belongs to the set"
NEW_GLOSSARY_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/glossaries" admin '{"translation_set_id":'"${FRENCH_SET_ID}"'}'
assert_status 409 "a duplicate glossary is refused"
assert_error_code 'glotpress_duplicate_glossary' "error code is glotpress_duplicate_glossary"

request POST "${BASE}/glossaries" admin '{"translation_set_id":'"${FRENCH_SET_ID}"',"locale":"fr","scope":"locale"}'
assert_status 400 "the two creation modes cannot be combined"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/glossaries" translator '{"locale":"de","scope":"locale"}'
assert_status 403 "a project validator may not create the locale glossary"
assert_error_code 'glotpress_cannot_create_locale_glossary' "error code is glotpress_cannot_create_locale_glossary"

request POST "${BASE}/glossaries" admin '{"locale":"zzz","scope":"locale"}'
assert_status 400 "an unknown locale is rejected"
assert_error_code 'glotpress_invalid_locale' "error code is glotpress_invalid_locale"

# An administrator holds the validator right implicitly, so the locale glossary is allowed.
request POST "${BASE}/glossaries" admin '{"locale":"de","scope":"locale","description":"German locale glossary."}'
assert_status 201 "an administrator creates the locale glossary"
LOCALE_GLOSSARY_ID="$(jq -r '.id' "${BODY_FILE}")"

request DELETE "${BASE}/glossaries/${LOCALE_GLOSSARY_ID}" admin
assert_status 204 "the locale glossary is cleaned up"

request POST "${BASE}/glossaries" '' '{"translation_set_id":'"${FRENCH_SET_ID}"'}'
assert_status 401 "an anonymous create is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request PATCH "${BASE}/glossaries/${NEW_GLOSSARY_ID}" admin '{"description":"Renamed."}'
assert_status 200 "the description changes"
assert_body '.description == "Renamed."' "the description is persisted"

request PATCH "${BASE}/glossaries/1" stranger '{"description":"X"}'
assert_status 403 "editing needs the approve right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/glossaries/1" translator
assert_status 403 "the approve right does not include deleting"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/glossaries/${NEW_GLOSSARY_ID}" admin
assert_status 204 "the admin deletes the glossary"

request GET "${BASE}/glossaries/${NEW_GLOSSARY_ID}"
assert_status 404 "the glossary is gone"
assert_error_code 'glotpress_glossary_not_found' "error code is glotpress_glossary_not_found"

echo
echo "PATCH /originals and POST /originals/batch"
request PATCH "${BASE}/originals/2" admin '{"priority":1}'
assert_status 200 "a writer raises an original's priority"
assert_body '.id == 2 and .priority == 1' "the priority is changed"

request PATCH "${BASE}/originals/2" translator '{"priority":0}'
assert_status 403 "a validator may not write originals"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request PATCH "${BASE}/originals/2" '' '{"priority":0}'
assert_status 401 "an anonymous edit is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request PATCH "${BASE}/originals/2" admin '{"priority":5}'
assert_status 400 "an unknown priority is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request PATCH "${BASE}/originals/999999" admin '{"priority":1}'
assert_status 404 "an unknown original is a 404"
assert_error_code 'glotpress_original_not_found' "error code is glotpress_original_not_found"

request POST "${BASE}/originals/batch" admin '{"project_id":1,"ids":[1,2,3,4],"priority":0}'
assert_status 200 "the batch is accepted"
assert_body '.results | length == 4 and all(.[]; .result == "ok" and .priority == 0)' "every seeded original is updated"

request POST "${BASE}/originals/batch" admin '{"project_id":1,"ids":[999999],"priority":1}'
assert_body '.results[0].result == "not_found"' "an unknown ID is reported"

request POST "${BASE}/originals/batch" admin '{"project_id":1,"ids":[1],"priority":5}'
assert_status 400 "the batch rejects an unknown priority"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/originals/batch" admin "$(jq -nc '{project_id:1,priority:0,ids:[range(1;102)]}')"
assert_status 400 "more than 100 ids are rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/originals/batch" translator '{"project_id":1,"ids":[1],"priority":1}'
assert_status 403 "the batch needs the write right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/originals/batch" '' '{"project_id":1,"ids":[1],"priority":1}'
assert_status 401 "an anonymous batch is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

echo
echo "POST /translation-sets/batch"
request POST "${BASE}/translation-sets/batch" admin '{"project_id":2,"locales":["de","fr","zzz"]}'
assert_status 200 "the batch runs"
assert_body '.project_id == 2 and .dry_run == false and (.results | length) == 3' "one result per locale"
assert_body '.results[0].result == "created" and .results[0].slug == "default" and .results[0].name == "German" and .results[0].set.project_id == 2' "German is created"
assert_body '.results[1].result == "created" and .results[1].name == "French (France)"' "French is created"
assert_body '.results[2].result == "invalid_locale"' "the unknown locale is reported"

request POST "${BASE}/translation-sets/batch" admin '{"project_id":2,"locales":["de"]}'
assert_body '.results[0].result == "exists" and .results[0].set_id > 0' "an existing set is skipped"

request POST "${BASE}/translation-sets/batch" admin '{"project_id":2,"locales":["es"],"dry_run":true}'
assert_body '.dry_run == true and .results[0].result == "would_create"' "a dry run previews"
assert_body '(.results[0] | has("set")) | not' "a dry run returns no set object"

request GET "${BASE}/translation-sets?project_id=2"
assert_body '[.[] | select(.locale == "es")] | length == 0' "the dry run created nothing"

request POST "${BASE}/translation-sets/batch" admin '{"project_id":2,"locales":["de"],"sets":[{"locale":"es"}]}'
assert_status 400 "the two list forms cannot be combined"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/translation-sets/batch" translator '{"project_id":2,"locales":["es"]}'
assert_status 403 "the batch needs the write right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/translation-sets/batch" '' '{"project_id":2,"locales":["es"]}'
assert_status 401 "an anonymous batch is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

echo
echo "GET/POST/DELETE /permissions"
request GET "${BASE}/permissions" admin
assert_status 200 "an administrator lists every permission"
assert_body '[.[].action] | index("approve") != null' "the validator row is listed"

request GET "${BASE}/permissions?project_id=1" admin
assert_status 200 "the project filter is accepted"
assert_body 'all(.[]; (.object_type == "project|locale|set-slug" and (.object_id | startswith("1|"))) or (.object_type == "project" and .object_id == "1"))' "only the project's rows are returned"

request GET "${BASE}/permissions?project_id=1" translator
assert_status 403 "a project validator may not list permissions"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request GET "${BASE}/permissions" translator
assert_status 403 "listing without a project needs the admin right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request GET "${BASE}/permissions" ''
assert_status 401 "anonymous callers may not list"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/permissions" admin '{"user_id":3,"action":"approve","object_type":"project|locale|set-slug","object_id":"2|de|default"}'
assert_status 201 "an admin grants a validator right"
assert_body '.user_id == 3 and .action == "approve" and .object_id == "2|de|default"' "the permission is echoed"
NEW_PERMISSION_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/permissions" admin '{"user_id":3,"action":"approve","object_type":"project|locale|set-slug","object_id":"2|de|default"}'
assert_status 409 "an identical grant is refused"
assert_error_code 'glotpress_duplicate_permission' "error code is glotpress_duplicate_permission"

request GET "${BASE}/permissions?user_id=3" admin
assert_body '[.[].id] | index('"${NEW_PERMISSION_ID}"') != null' "the grantee's row is listed"

request POST "${BASE}/permissions" translator '{"user_id":3,"action":"admin"}'
assert_status 403 "granting the admin right needs an administrator"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request POST "${BASE}/permissions" '' '{"user_id":3,"action":"read","object_type":"project","object_id":"1"}'
assert_status 401 "an anonymous grant is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/permissions" admin '{"user_id":999999,"action":"write","object_type":"project","object_id":"1"}'
assert_status 404 "an unknown grantee is a 404"
assert_error_code 'glotpress_user_not_found' "error code is glotpress_user_not_found"

request DELETE "${BASE}/permissions/${NEW_PERMISSION_ID}" translator
assert_status 404 "a row the caller could not list answers like a missing one"
assert_error_code 'glotpress_permission_not_found' "error code is glotpress_permission_not_found"

# A project writer sees the rows of their project, so a row they may not revoke is a 403,
# and a top-level project's writer may send its null parent back without the global right.
request POST "${BASE}/projects" admin '{"name":"Writer Project"}'
WRITER_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/permissions" admin '{"user_id":2,"action":"write","object_type":"project","object_id":"'"${WRITER_PROJECT_ID}"'"}'
assert_status 201 "an admin makes the validator a writer of the new project"
WRITER_PERMISSION_ID="$(jq -r '.id' "${BODY_FILE}")"

request DELETE "${BASE}/permissions/${WRITER_PERMISSION_ID}" translator
assert_status 403 "a writer may not revoke a write row, though they can see it"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request PATCH "${BASE}/projects/${WRITER_PROJECT_ID}" translator '{"parent_project_id":null}'
assert_status 200 "a writer of a top-level project may send its null parent back"
assert_body '.parent_project_id == null' "the project stays at the top level"

request DELETE "${BASE}/permissions/${WRITER_PERMISSION_ID}" admin
assert_status 204 "the admin revokes the write row"

request DELETE "${BASE}/projects/${WRITER_PROJECT_ID}" admin
assert_status 204 "the writer project is cleaned up"

request DELETE "${BASE}/permissions/${NEW_PERMISSION_ID}" admin
assert_status 204 "the admin revokes the permission"

request GET "${BASE}/permissions?user_id=3" admin
assert_body 'length == 0' "the row is gone"

request DELETE "${BASE}/permissions/999999" admin
assert_status 404 "an unknown permission is a 404"
assert_error_code 'glotpress_permission_not_found' "error code is glotpress_permission_not_found"

echo
echo "POST translation-set import/export"
# The seeded validator has rights on project 1 and its children, so a fresh top-level project
# gives a set the validator may not import into.
request POST "${BASE}/projects" admin '{"name":"Rights Project"}'
RIGHTS_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

request POST "${BASE}/translation-sets" admin '{"project_id":'"${RIGHTS_PROJECT_ID}"',"locale":"de"}'
RIGHTS_SET_ID="$(jq -r '.id' "${BODY_FILE}")"

printf 'msgid "Hello world"\nmsgstr "Hallo Welt import"\n\nmsgid "Settings"\nmsgstr "Einstellungen import"\n' > "${TMP_DIR}/translations.po"
TRANSLATIONS_PAYLOAD="$(jq -Rs '{format:"po",content:.,status:"waiting"}' "${TMP_DIR}/translations.po")"

request POST "${BASE}/translation-sets/1/import" translator "${TRANSLATIONS_PAYLOAD}"
assert_status 200 "a validator imports translations"
assert_body '.translation_set_id == 1 and .format == "po" and .status == "waiting" and .imported == 2' "the import report counts both entries"

request POST "${BASE}/translation-sets/1/import" admin "$(jq -Rs '{format:"po",content:.,status:"current"}' <<< 'msgid "Not in the project"
msgstr "Nicht dabei"
')"
assert_status 200 "an admin imports as current"
assert_body '.status == "current" and .imported == 0' "strings that match no original are reported as zero"

request POST "${BASE}/translation-sets/1/import" translator '{"format":"po","content":"msgid \"Not in the project\"\nmsgstr \"Nicht dabei\"\n","status":"current"}'
assert_status 200 "a set validator may import as current"
assert_body '.status == "current" and .imported == 0' "the approver right covers current imports"

request POST "${BASE}/translation-sets/${RIGHTS_SET_ID}/import" translator "$(jq -Rs '{format:"po",content:.,status:"current"}' <<< 'msgid "Anything"
msgstr "Egal"
')"
assert_status 403 "importing needs a right on the set's project"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

request DELETE "${BASE}/projects/${RIGHTS_PROJECT_ID}?force=true" admin
assert_status 204 "the rights project is cleaned up"

request POST "${BASE}/translation-sets/1/import" admin '{"format":"banana","content":"msgid \"\"\n"}'
assert_status 400 "an unknown import format is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/translation-sets/1/import" admin '{"format":"po","content":"this is not a PO file {\u0001\u0002"}'
assert_status 422 "unparseable translations are a 422"
assert_error_code 'glotpress_import_failed' "error code is glotpress_import_failed"

request POST "${BASE}/translation-sets/1/import" admin '{"format":"po","content":"msgid \"\"\n","status":"fuzzy"}'
assert_status 400 "only waiting and current are import statuses"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/translation-sets/999999/import" admin '{"format":"po","content":"msgid \"\"\n"}'
assert_status 404 "an unknown import set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request POST "${BASE}/translation-sets/1/import" '' '{"format":"po","content":"msgid \"\"\n"}'
assert_status 401 "an anonymous import is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

printf 'msgid "Goodbye world"\nmsgstr "Auf Wiedersehen Welt import"\n' > "${TMP_DIR}/translations-file.po"
BODY_FILE="${TMP_DIR}/translations-file-report.json"
STATUS="$(curl -sS -X POST -o "${BODY_FILE}" -w '%{http_code}' -u "translator:$(cat "${STATE_DIR}/translator.password")" -F "file=@${TMP_DIR}/translations-file.po;type=text/x-po" "${BASE}/translation-sets/1/import-file")"
if [[ "${STATUS}" == "200" ]]; then
	pass "the multipart translations import succeeds (HTTP 200)"
else
	fail "the multipart translations import failed (HTTP ${STATUS})"
fi
assert_body '.format == "po" and .status == "waiting" and .imported == 1' "the file import uses the same parser"

request POST "${BASE}/translation-sets/1/import-file" translator
assert_status 400 "the translations file endpoint requires a file"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/translation-sets/1/export" admin
assert_status 200 "the export returns the entries"
assert_body 'type == "array" and length == 4' "the default export has every current string"
assert_body 'all(.[]; has("context") and has("singular") and has("plural") and (.translations | type == "array" and length == 2))' "every entry has the export shape"
assert_body '([.[] | select(.singular == "Hello world")][0].translations[0]) == "Moin Welt"' "the current translation is included"

request GET "${BASE}/translation-sets/1/export?status=waiting" admin
assert_body 'length == 3' "the status filter narrows the export to the imported suggestions"

request GET "${BASE}/translation-sets/999999/export" admin
assert_status 404 "an unknown export set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

request GET "${BASE}/translation-sets/1/export-file?format=po" admin
assert_status 200 "the export-file endpoint returns a download URL"
assert_body '.format == "po" and .filename == "integration-de.po"' "the file name follows the format"
assert_body '.url | test("/projects/integration/de/default/export-translations/?\\?format=po$")' "the URL points at the legacy download route"
assert_body ".url | startswith(\"${SITE_URL}\")" "the URL is absolute"
EXPORT_URL="$(jq -r '.url' "${BODY_FILE}")"

EXPORT_STATUS="$(curl -sSL -o "${TMP_DIR}/export.po" -w '%{http_code}' "${EXPORT_URL}")"
if [[ "${EXPORT_STATUS}" == "200" ]] && grep -q 'msgid "Hello world"' "${TMP_DIR}/export.po"; then
	pass "the exported URL serves the PO file (HTTP 200)"
else
	fail "the exported URL did not serve the file (HTTP ${EXPORT_STATUS})"
fi

request GET "${BASE}/translation-sets/1/export-file?format=banana" admin
assert_status 400 "an unknown export format is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/translation-sets/999999/export-file?format=po" admin
assert_status 404 "an unknown export-file set is a 404"
assert_error_code 'glotpress_translation_set_not_found' "error code is glotpress_translation_set_not_found"

echo
echo "POST project import-originals"
request POST "${BASE}/projects" admin '{"name":"Originals Import"}'
assert_status 201 "an admin creates a project for the originals import"
ORIGINALS_PROJECT_ID="$(jq -r '.id' "${BODY_FILE}")"

printf 'msgid "Import one"\nmsgstr ""\n\nmsgid "Import two"\nmsgstr ""\n' > "${TMP_DIR}/originals.po"
request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" admin "$(jq -Rs '{format:"po",content:.}' "${TMP_DIR}/originals.po")"
assert_status 200 "a writer imports originals"
assert_body '.project_id == '"${ORIGINALS_PROJECT_ID}"' and .format == "po" and .added == 2 and .updated == 0 and .fuzzied == 0 and .obsoleted == 0 and .errors == 0' "the report counts the new strings"

printf '#: src/one.php:10\nmsgid "Import one"\nmsgstr ""\n\nmsgid "Import two"\nmsgstr ""\n' > "${TMP_DIR}/originals-update.po"
request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" admin "$(jq -Rs '{format:"po",content:.}' "${TMP_DIR}/originals-update.po")"
assert_status 200 "a re-import is accepted"
assert_body '.added == 0 and .updated == 1 and .obsoleted == 0' "a changed string is updated, not added"

printf '#: src/one.php:10\nmsgid "Import one"\nmsgstr ""\n' > "${TMP_DIR}/originals-obsolete.po"
request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" admin "$(jq -Rs '{format:"po",content:.}' "${TMP_DIR}/originals-obsolete.po")"
assert_body '.added == 0 and .updated == 0 and .obsoleted == 1' "a missing string is obsoleted"

request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" admin '{"format":"banana","content":"msgid \"\"\n"}'
assert_status 400 "an unknown originals format is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" admin '{"format":"po","content":"this is not a PO file {\u0001\u0002"}'
assert_status 422 "unparseable originals are a 422"
assert_error_code 'glotpress_import_failed' "error code is glotpress_import_failed"

request POST "${BASE}/projects/999999/import-originals" admin '{"format":"po","content":"msgid \"\"\n"}'
assert_status 404 "an unknown originals project is a 404"
assert_error_code 'glotpress_project_not_found' "error code is glotpress_project_not_found"

request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" '' '{"format":"po","content":"msgid \"\"\n"}'
assert_status 401 "an anonymous originals import is rejected"
assert_error_code 'rest_forbidden' "error code is rest_forbidden"

request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals" translator '{"format":"po","content":"msgid \"\"\n"}'
assert_status 403 "the originals import needs the write right"
assert_error_code 'glotpress_forbidden' "error code is glotpress_forbidden"

printf 'msgid "Import three"\nmsgstr ""\n' > "${TMP_DIR}/originals-file.po"
BODY_FILE="${TMP_DIR}/originals-file-report.json"
STATUS="$(curl -sS -X POST -o "${BODY_FILE}" -w '%{http_code}' -u "admin:$(cat "${STATE_DIR}/admin.password")" -F "file=@${TMP_DIR}/originals-file.po;type=text/x-po" "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals-file")"
if [[ "${STATUS}" == "200" ]]; then
	pass "the multipart originals import succeeds (HTTP 200)"
else
	fail "the multipart originals import failed (HTTP ${STATUS})"
fi
assert_body '.format == "po" and .added == 1' "the file import uses the same parser"

request POST "${BASE}/projects/${ORIGINALS_PROJECT_ID}/import-originals-file" admin
assert_status 400 "the originals file endpoint requires a file"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request DELETE "${BASE}/projects/${ORIGINALS_PROJECT_ID}?force=true" admin
assert_status 204 "the import project is cleaned up"

echo
echo "Pagination errors"
request GET "${BASE}/formats?page=1&offset=1"
assert_status 400 "page and offset together are rejected"
assert_error_code 'glotpress_invalid_pagination' "error code is glotpress_invalid_pagination"

request GET "${BASE}/formats?per_page=101"
assert_status 400 "per_page above the maximum is rejected"
assert_error_code 'rest_invalid_param' "error code is rest_invalid_param"

request GET "${BASE}/formats?page=0"
assert_status 400 "page below the minimum is rejected"

# Past the last page, prev points at the last page; an offset-paged request gets no Link.
request GET "${BASE}/formats?per_page=2&page=999"
assert_status 200 "a page past the end is an empty page"
assert_body 'length == 0' "a page past the end has no rows"
if grep -qiE "^Link:.*page=${PAGES}>; rel=\"prev\"" "${HEADER_FILE}" && ! grep -qi '^Link:.*rel="next"' "${HEADER_FILE}"; then
	pass "prev points at the last page and there is no next"
else
	fail "prev should point at page ${PAGES} and next should be absent past the end"
fi

request GET "${BASE}/formats?per_page=2&offset=2"
assert_status 200 "offset pagination is accepted"
if grep -qiE '^Link:.*rel="(first|prev|next|last)"' "${HEADER_FILE}"; then
	fail "an offset-paged request must not get a Link header"
else
	pass "an offset-paged request gets no Link header"
fi

echo
echo "Routing"
request GET "${BASE}/formats/unknown"
assert_status 404 "unknown child route is a 404"
assert_error_code 'rest_no_route' "error code is rest_no_route"

request POST "${BASE}/formats"
assert_status 404 "unsupported method is a 404"
assert_error_code 'rest_no_route' "unsupported method returns rest_no_route"

request OPTIONS "${BASE}/formats"
assert_status 200 "OPTIONS describes the route"
assert_body '.namespace == "glotpress/v1"' "OPTIONS reports the namespace"
assert_body '.methods | index("GET") != null' "OPTIONS lists GET"
assert_body '.schema.properties | has("key") and has("name")' "OPTIONS includes the item schema"

echo
echo "Authenticated access"
request GET "${SITE_URL}/wp-json/wp/v2/users/me" admin
assert_status 200 "the Application Password authenticates"
assert_body '.id == 1 and .slug == "admin"' "the authenticated user is the admin"

request GET "${BASE}/formats" admin
assert_status 200 "an Application Password request succeeds"
assert_body '[.[].key] | index("po") != null' "authenticated response has the same shape"

echo
echo "No regressions"
# WordPress canonicalises these to a trailing slash with a 302, so follow redirects.
LEGACY_STATUS="$(curl -sSL -o "${TMP_DIR}/legacy.json" -w '%{http_code}' "${LEGACY}/projects/")"
if [[ "${LEGACY_STATUS}" == "200" ]] && jq -e 'type == "array"' "${TMP_DIR}/legacy.json" >/dev/null 2>&1; then
	pass "legacy /api/projects still returns JSON (HTTP 200)"
else
	fail "legacy /api/projects is broken (HTTP ${LEGACY_STATUS})"
fi

# The GlotPress home page redirects to /glotpress/projects/.
UI_STATUS="$(curl -sSL -o "${TMP_DIR}/ui.html" -w '%{http_code}' "${SITE_URL}/glotpress/")"
if [[ "${UI_STATUS}" == "200" ]] && grep -qi 'glotpress' "${TMP_DIR}/ui.html"; then
	pass "GlotPress home page still renders (HTTP 200)"
else
	fail "GlotPress home page is broken (HTTP ${UI_STATUS})"
fi

echo
echo "Passed: ${PASSED}  Failed: ${FAILED}"

if [[ "${FAILED}" -gt 0 ]]; then
	echo
	echo "Failures:"
	printf ' - %s\n' "${FAILURES[@]}"
	exit 1
fi

exit 0
