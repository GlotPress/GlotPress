# GlotPress REST API

The GlotPress REST API exposes projects, translation sets, translations, originals,
glossaries, locales and permissions over HTTP as JSON.

- **Base URL:** `<site-url>/wp-json/glotpress/v1`
- **Namespace:** `glotpress/v1`
- **Content type:** `application/json`
- **Machine-readable contract:** [`openapi.yaml`](openapi.yaml) — every route, argument,
  schema, response and error code as an OpenAPI 3.0.3 document.

## Authentication

The REST API uses WordPress authentication. GlotPress does not add an authentication layer
of its own — WordPress authenticates the request, GlotPress then authorises it.

Authentication methods include:

| Method | Use case |
| --- | --- |
| Cookie + `X-WP-Nonce` | Requests from a browser session already logged in to WordPress |
| Application Passwords (HTTP Basic) | Scripts, CLI tools and external services; built into WordPress 5.6 and later |
| Any WordPress authentication plugin | Whatever that plugin supports |

Anonymous requests are allowed on the public reads. Every write endpoint requires a
logged-in user with the matching GlotPress permission, and two reads are authenticated too:
`GET /settings` (the caller's own settings) and `GET /permissions` (permission rows are not
public).
A site can close the public reads with the `gp_rest_read_permission` filter; a refused read
answers `401 rest_forbidden` to anonymous callers and `403 glotpress_forbidden` to others.
The WordPress core `/wp/v2/users/me` endpoint is available on WordPress 4.7 and later.

### 401 vs 403

The two are deliberately different:

| Status | Code | Meaning |
| --- | --- | --- |
| `401` | `rest_forbidden` | You are not authenticated. Log in and retry. |
| `403` | `glotpress_forbidden` | You are authenticated but lack the GlotPress permission for this object. |

A `403` never reveals whether the object exists, so it cannot be used to enumerate IDs.

## Permissions

GlotPress permissions are stored in its own table, not in WordPress roles. A permission row
combines a user, an action, an object type and an object ID.

Actions: `read`, `write`, `approve`, `delete`, `edit`, `import-waiting`, `admin`.

Object types: `project`, `translation-set`, `translation`, `glossary`, and the validator
scope `project|locale|set-slug`.

A row with `action = admin` grants every action on every object. A row with `object_id = null`
grants the action on every object of that type. A row with neither type nor ID only has an
effect for `admin`: GlotPress looks up every other action by object type.

Each endpoint below states the permission it requires.

## Pagination

Every collection endpoint accepts:

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number, 1-based |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Number of items to skip |

`page` and `offset` cannot be combined; sending both returns
`400 glotpress_invalid_pagination`.

Responses carry three headers:

| Header | Content |
| --- | --- |
| `X-WP-Total` | Total number of matching items |
| `X-WP-TotalPages` | Total number of pages at the current `per_page` |
| `Link` | RFC 5988 links to `first`, `prev`, `next`, `last` where they exist. Sent when the collection is paged by `page` (the default); a request that uses `offset` gets none of them. WordPress adds its own `Link` to the API root to every response |

`prev` is omitted on page 1, and on a page past the end it points at the last page rather
than at an empty page. The `Link` URLs keep the request's filters.

## Response shape

Success responses contain the resource or the array of resources directly. There is no
envelope and no `data` wrapper:

```json
[
  { "id": 1, "name": "Plugins", "slug": "plugins" },
  { "id": 2, "name": "Themes", "slug": "themes" }
]
```

Item responses carry `_links`. Projects, translation sets, originals, translations,
glossaries and glossary entries link to themselves (`self`) and to their collection
(`collection`), and to their parent (`up`) when they have one. Locales, permissions and
settings carry only `self`; the rows of the per-locale project views carry `up` and
`project` links instead; formats carry no links. A translation row without an ID — an
untranslated string from `GET /projects/{id}/strings` — has no `self` link.

**Text is returned raw.** Originals, translations, contexts, comments, glossary terms and
descriptions can contain HTML, and the API returns them exactly as they are stored. Escape or
sanitize them for the place you render them in.

Fields a plugin registers with `register_rest_field()` for an object type — the schema title,
like `glotpress_project` or `glotpress_translation` — are part of that object's schema and of
its responses.

## Errors

Errors use the WordPress error shape:

```json
{
  "code": "glotpress_project_not_found",
  "message": "Invalid project ID.",
  "data": { "status": 404 }
}
```

Error codes are stable. Each endpoint's status table below names the codes its own logic
returns, including the `500` storage failures; `openapi.yaml` carries the same codes per
operation. Codes marked `glotpress_{type}_not_found` are per resource, e.g.
`glotpress_project_not_found`.

### General errors

These can come from any endpoint and are not repeated in every table:

| Status | Code | When |
| --- | --- | --- |
| `400` | `rest_invalid_json` | The request carries `Content-Type: application/json` but the body is not valid JSON |
| `400` | `rest_invalid_param` | An argument has the wrong type, is out of range, or is not one of the allowed values |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `404` | `rest_no_route` | The path does not match any route |
| `500` | `glotpress_{resource}_storage_failed` | A write that passed every check could not be stored; the tables name the codes per endpoint |

Creations and moves that check for an existing row run one at a time per resource. A request
that cannot get its turn within a few seconds answers the endpoint's `500` storage failure and
changes nothing; it is safe to retry.

## Endpoint index

Endpoints are documented here as they are implemented. Each entry lists arguments, an
example request, an example response, the status codes it can return, and the permission it
requires.

### `GET /formats`

Lists the file formats GlotPress can export and import.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/formats
```

```json
[
  {
    "key": "po",
    "name": "Portable Object Message Catalog (.po/.pot)",
    "extension": "po",
    "alt_extensions": ["pot"]
  },
  {
    "key": "mo",
    "name": "Machine Object Message Catalog (.mo)",
    "extension": "mo",
    "alt_extensions": []
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `key` | string | Identifier used as the `format` argument of the export endpoints |
| `name` | string | Human readable name |
| `extension` | string | File extension produced when exporting |
| `alt_extensions` | string[] | Additional extensions recognised on import |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |

**Differences from the legacy `/api/` surface:** none — this endpoint is new. The legacy
surface exposed formats only through the export route's `format` argument.

### `GET /locales`

Lists the locales GlotPress knows about. Locales are a static registry built into GlotPress,
not rows in the database, so this endpoint needs no project or translation set.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `in_use` | boolean | `false` | Only return locales that have at least one translation set |

The collection is sorted by English name, with the slug as a tie breaker.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/locales?per_page=2'
```

```json
[
  {
    "slug": "aa",
    "english_name": "Afar",
    "native_name": "Afaraf",
    "text_direction": "ltr",
    "lang_code_iso_639_1": "aa",
    "lang_code_iso_639_2": "aar",
    "lang_code_iso_639_3": null,
    "country_code": null,
    "wp_locale": null,
    "nplurals": 2,
    "plural_expression": "n != 1",
    "google_code": null,
    "preferred_sans_serif_font_family": null,
    "facebook_locale": null,
    "alphabet": "latin",
    "word_count_type": "words"
  },
  {
    "slug": "af",
    "english_name": "Afrikaans",
    "native_name": "Afrikaans",
    "text_direction": "ltr",
    "lang_code_iso_639_1": "af",
    "lang_code_iso_639_2": "afr",
    "lang_code_iso_639_3": null,
    "country_code": "za",
    "wp_locale": "af",
    "nplurals": 2,
    "plural_expression": "n != 1",
    "google_code": "af",
    "preferred_sans_serif_font_family": null,
    "facebook_locale": "af_ZA",
    "alphabet": "latin",
    "word_count_type": "words"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `slug` | string | Locale slug, as used in translation set routes |
| `english_name` | string | English name |
| `native_name` | string | Name in the locale itself |
| `text_direction` | string | `ltr` or `rtl` |
| `lang_code_iso_639_1` | string\|null | ISO 639-1 code |
| `lang_code_iso_639_2` | string\|null | ISO 639-2 code |
| `lang_code_iso_639_3` | string\|null | ISO 639-3 code |
| `country_code` | string\|null | ISO 3166 country code |
| `wp_locale` | string\|null | WordPress locale code |
| `nplurals` | integer | Number of plural forms |
| `plural_expression` | string | Gettext plural expression |
| `google_code` | string\|null | Google Translate code |
| `preferred_sans_serif_font_family` | string\|null | Font hint used by the UI |
| `facebook_locale` | string\|null | Facebook locale code |
| `alphabet` | string | Alphabet identifier, `latin` by default |
| `word_count_type` | string | How the locale counts words |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |

**Differences from the legacy `/api/` surface:** the legacy locale page under
`/glotpress/locales/` only lists locales that already have a translation set. This endpoint
lists every known locale by default; pass `in_use=true` for the legacy behaviour.

### `GET /locales/{slug}`

Returns a single locale.

**Permission:** none. The endpoint is public.

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/locales/de
```

```json
{
  "slug": "de",
  "english_name": "German",
  "native_name": "Deutsch",
  "text_direction": "ltr",
  "lang_code_iso_639_1": "de",
  "lang_code_iso_639_2": "deu",
  "lang_code_iso_639_3": "deu",
  "country_code": null,
  "wp_locale": "de_DE",
  "nplurals": 2,
  "plural_expression": "n != 1",
  "google_code": "de",
  "preferred_sans_serif_font_family": null,
  "facebook_locale": "de_DE",
  "alphabet": "latin",
  "word_count_type": "words"
}
```

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_locale_not_found` | No locale has that slug |
| `404` | `rest_no_route` | The path does not match the route pattern |

**Differences from the legacy `/api/` surface:** new. The legacy surface returned locale data
only embedded in translation set responses.

### `GET /projects`

Lists projects.

> **Difference from the legacy `/api/projects`:** this endpoint returns **every** project,
> including child projects. The legacy endpoint returns only top level projects. Pass
> `parent_project_id=0` to get the legacy behaviour.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `parent_project_id` | integer | — | Only direct children of this project. `0` selects top level projects |
| `path` | string | — | Only the project with this exact path |
| `locale` | string | — | Only projects that have a translation set in this locale |
| `search` | string | — | Only projects whose name or slug contains this string |
| `active` | boolean | — | Only active (`true`) or inactive (`false`) projects |

The collection is ordered by `path`, then by ID.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/projects?parent_project_id=0'
```

```json
[
  {
    "id": 1,
    "name": "Plugins",
    "slug": "plugins",
    "path": "plugins",
    "description": "All the plugins",
    "parent_project_id": null,
    "source_url_template": "",
    "active": true
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Project ID |
| `name` | string | Display name |
| `slug` | string | Slug, unique among siblings |
| `path` | string | Full path, including parent slugs, e.g. `plugins/akismet` |
| `description` | string | Description |
| `parent_project_id` | integer\|null | Parent project, or `null` for a top level project |
| `source_url_template` | string | Template used to build source URLs |
| `active` | boolean | Whether the project is active |

> **Hidden projects.** A project the `gp_projects` filter removes from the GlotPress project
> lists, and everything below it, is left out here as well: from the rows, the totals and the
> roll-ups.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_locale` | The `locale` filter names a locale that does not exist |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |

### `GET /projects/{id}`

Returns a single project.

**Permission:** none. The endpoint is public.

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/projects/1
```

```json
{
  "id": 1,
  "name": "Plugins",
  "slug": "plugins",
  "path": "plugins",
  "description": "All the plugins",
  "parent_project_id": null,
  "source_url_template": "",
  "active": true,
  "_links": {
    "self": [ { "href": "https://example.com/wp-json/glotpress/v1/projects/1" } ],
    "collection": [ { "href": "https://example.com/wp-json/glotpress/v1/projects" } ]
  }
}
```

A child project also carries an `up` link pointing at its parent.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_project_not_found` | No project has that ID, or the `gp_projects` filter hides it |
| `404` | `rest_no_route` | The path does not match the route pattern |

**Differences from the legacy `/api/` surface:** new — the legacy surface had no single
project route.


### `GET /translation-sets`

Lists translation sets, with their translation counts.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `project_id` | integer | — | Only sets of this project |
| `locale` | string | — | Only sets in this locale |
| `slug` | string | — | Only sets with this slug |

The collection is ordered by `project_id`, then `name`, then ID.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/translation-sets?project_id=1'
```

```json
[
  {
    "id": 1,
    "name": "German",
    "slug": "default",
    "project_id": 1,
    "locale": "de",
    "wp_locale": "de_DE",
    "current_count": 1,
    "untranslated_count": 0,
    "waiting_count": 1,
    "changesrequested_count": 0,
    "fuzzy_count": 1,
    "warnings_count": 0,
    "all_count": 3,
    "percent_translated": 33,
    "last_modified": "2026-12-08 09:12:44"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Translation set ID |
| `name` | string | Display name |
| `slug` | string | Slug, `default` for the primary set of a locale |
| `project_id` | integer | Project the set belongs to |
| `locale` | string | Locale slug |
| `wp_locale` | string\|null | WordPress locale code |
| `current_count` | integer | Current translations |
| `untranslated_count` | integer | Originals with no translation in this set |
| `waiting_count` | integer | Translations waiting for review |
| `changesrequested_count` | integer | Translations with changes requested |
| `fuzzy_count` | integer | Fuzzy translations |
| `warnings_count` | integer | Translations with warnings |
| `all_count` | integer | Originals in the project |
| `percent_translated` | integer | Percentage of originals that are current, rounded down |
| `last_modified` | string\|null | Date of the most recent `current` translation, `null` when there are none |

> **Counts and hidden strings.** The counts respect the caller's visibility. For a user with
> `write` on the project they include strings hidden from translation; for everyone else
> only the public strings are counted. `percent_translated` uses the same rule.

> **Difference from the legacy `/api/` surface:** the legacy payload reports
> `last_modified: false` when a set has no current translations. This API returns `null`,
> which is what a JSON client expects for "no value".

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_locale` | The `locale` filter names a locale that does not exist |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |

### `GET /translation-sets/{id}`

Returns a single translation set with its counts. The fields are the same as in the
collection.

**Permission:** none. The endpoint is public.

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/translation-sets/1
```

The response also carries `self`, `collection` and `up` links; `up` points at the project.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |
| `404` | `rest_no_route` | The path does not match the route pattern |

**Differences from the legacy `/api/` surface:** new — the legacy surface returned sets only
nested inside a project response.

### `GET /originals`

Lists the source strings of a project.

**Permission:** none, but hidden strings are only disclosed to users who can write to the
project (see below).

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `project_id` | integer | **required** | Project to list |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `status` | string | — | `active` or `obsolete` |
| `priority` | integer[] | — | Any of `-2` hidden, `-1` low, `0` normal, `1` high |
| `term` | string | — | Substring of the singular, plural or context |

The collection is ordered by ID.

> **Hidden strings.** Originals with priority `-2` are withheld from callers who cannot write
> to the project. They are omitted from the collection — and from `X-WP-Total` — and
> `GET /originals/{id}` answers `404` for them, so their existence is not disclosed.

> **Difference from the legacy `/api/` surface:** the legacy API had no originals route.
> Statuses are `active`/`obsolete` here; the database stores them as `+active`/`-obsolete`,
> but a `+` in a query string would decode to a space, so the sign is not part of the
> contract.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/originals?project_id=1&per_page=2'
```

```json
[
  {
    "id": 1,
    "project_id": 1,
    "context": null,
    "singular": "Hello world",
    "plural": null,
    "references": ["src/greeting.php:12"],
    "comment": null,
    "status": "active",
    "priority": 1,
    "date_added": "2026-12-08 09:12:44"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Original ID |
| `project_id` | integer | Project the original belongs to |
| `context` | string\|null | Gettext context |
| `singular` | string | Singular source string |
| `plural` | string\|null | Plural source string |
| `references` | string[] | Files and line numbers, split on whitespace |
| `comment` | string\|null | Extracted comment |
| `status` | string | `active` or `obsolete` |
| `priority` | integer | `-2` hidden, `-1` low, `0` normal, `1` high |
| `date_added` | string | Date the original was added |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_missing_callback_param` | `project_id` was not sent |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |
| `404` | `glotpress_project_not_found` | No project has that ID |

### `GET /originals/{id}`

Returns a single original. Hidden originals are a `404` for callers who cannot write to the
project.

**Permission:** none, subject to the hidden-string rule above.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_original_not_found` | No original has that ID, or it is hidden |

The response carries `self`, `collection` and `up` links; `up` points at the project.

### `GET /translations`

Lists the translations of a translation set, each joined with its original.

**Permission:** none, but translations of hidden strings are only disclosed to users who can
write to the project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `translation_set_id` | integer | **required** | Translation set to list |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `status` | string | — | `current`, `waiting`, `rejected`, `fuzzy`, `old` or `changesrequested` |
| `original_id` | integer | — | Only the translations of this original |
| `user_id` | integer | — | Only translations created by this user |
| `term` | string | — | Substring to search for, scoped by `term_scope` |
| `term_scope` | string | `any` | `any`, `originals`, `translations`, `context`, `references` or `both` |
| `priority` | integer[] | — | Any of `-2` hidden, `-1` low, `0` normal, `1` high (of the original) |
| `warnings` | boolean | — | `true` for translations with warnings, `false` for ones without |
| `with_context` | boolean | — | Only translations whose original has a context |
| `with_comment` | boolean | — | Only translations whose original has an extracted comment |
| `with_plural` | boolean | — | Only translations whose original has a plural form |
| `before_date_added` | string | — | Only translations added **after** this MySQL datetime. Despite the name this is a lower bound: it mirrors the legacy `GP_Translation::for_translation()` filter of the same name |

The collection is ordered by translation ID. Obsolete originals are not listed.

> **Hidden strings.** Translations whose original has priority `-2` are withheld from callers
> who cannot write to the project, and are excluded from `X-WP-Total`.

> **Query filters.** The `gp_for_translation_where`, `gp_for_translation_clauses` and
> `gp_for_translation_rows` filters of the editor apply here too, so a translation a site hides
> there is not listed. Ordering and pagination stay this endpoint's. `X-WP-Total` follows the
> first two; rows dropped by `gp_for_translation_rows` make a page shorter than `per_page`.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/translations?translation_set_id=1&status=current'
```

```json
[
  {
    "id": 1,
    "original_id": 1,
    "translation_set_id": 1,
    "user_id": null,
    "status": "current",
    "translations": ["Hallo Welt", null],
    "singular": "Hello world",
    "plural": null,
    "context": null,
    "references": ["src/greeting.php:12"],
    "extracted_comments": null,
    "priority": 1,
    "original_status": "active",
    "date_added": "2026-12-08 09:12:44",
    "date_modified": null,
    "warnings": null,
    "row_id": "1-1",
    "user": null,
    "user_last_modified": null,
    "flags": ["gp-priority: high"]
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Translation ID |
| `original_id` | integer | ID of the original |
| `translation_set_id` | integer | ID of the translation set |
| `user_id` | integer\|null | User who created the translation |
| `status` | string | Translation status |
| `translations` | (string\|null)[] | Translation forms, one per plural form of the locale |
| `singular` | string | Singular source string |
| `plural` | string\|null | Plural source string |
| `context` | string\|null | Gettext context |
| `references` | string[] | Files and line numbers of the original |
| `extracted_comments` | string\|null | Extracted comment of the original |
| `priority` | integer | Priority of the original |
| `original_status` | string | `active` or `obsolete` |
| `date_added` | string | Date the translation was added |
| `date_modified` | string\|null | Date the translation was last modified |
| `warnings` | array\|object\|null | Warnings of the translation |
| `row_id` | string | Legacy editor identifier, `original_id`-`id`. `id` is the canonical identifier |
| `user` | object\|null | `{ id, user_login, display_name, user_nicename }` of the creator |
| `user_last_modified` | object\|null | Same shape, for the last modifier |
| `flags` | string[] | Translate flags, such as `gp-priority: high` |

`user` objects never include the email address or roles.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_missing_callback_param` | `translation_set_id` was not sent |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |

**Differences from the legacy `/api/` surface:** the legacy API exposed translations only
through the editor's HTML pages and the export routes; there was no JSON collection. The
row shape follows the editor payload so existing tooling recognises the fields.

### `GET /translations/{id}`

Returns a single translation with its original's data. Translations of hidden originals are a
`404` for callers who cannot write to the project.

**Permission:** none, subject to the hidden-string rule above.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_translation_not_found` | No translation has that ID, its original is hidden, or a `gp_for_translation_*` filter excludes it |
| `404` | `rest_no_route` | The path does not match the route pattern |

The response carries `self`, `collection`, `up` (the translation set) and `original` links.

### `GET /projects/{id}/strings`

Returns the strings of a project — its own translation set and those of its sub-projects —
for one locale and set slug, filtered by category. The categories are the editor's filter
toolbar over REST: `translated`, `untranslated`, `waiting`, `fuzzy` and `warnings`, the same
queries the toolbar links produce. Point the route at a whole plugin to span every
sub-project's set, or at one sub-project to narrow to it; pass `translation_set_id` to
narrow to a single set you resolved once.

**Permission:** none. Hidden strings are only disclosed to callers who can write to the
addressed project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `locale` | string | — | **required**. Locale of the translation sets |
| `set` | string | `default` | Slug of the translation sets |
| `translation_set_id` | integer | — | Narrow the collection to the strings of this one set of the project |
| `filter` | string | `all` | `all`, `translated`, `untranslated`, `waiting`, `fuzzy` or `warnings` |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/projects/2/strings?locale=de&filter=untranslated'
```

```json
[
  {
    "id": null,
    "original_id": 41,
    "translation_set_id": 7,
    "user_id": null,
    "status": null,
    "translations": [ null, null ],
    "singular": "Hello world",
    "…": "… the same fields as GET /translations/{id}"
  }
]
```

The rows are the `GET /translations/{id}` shape, so they are directly actionable: a
`waiting` or `fuzzy` row can be approved with `PATCH /translations/{id}` using its `id`, and
an `untranslated` row carries the `original_id` and `translation_set_id` a
`POST /translations` submission needs. Each row names the set it belongs to in
`translation_set_id`.

`untranslated` is what the editor's Untranslated filter shows: originals with no translation
that is not `rejected` or `old` — the same definition `GET /translation-sets/{id}`'s
`untranslated_count` reports, so the collection and the counts cannot disagree. For an
untranslated row the translation fields (`id`, `status`, `user_id`, `row_id`, `date_added`)
and every entry of `translations` are `null`, and the row carries no `self` link — it has no ID to
address.

> **Hidden projects.** The strings of a sub-project the `gp_projects` filter removes from the
> GlotPress project lists are left out, and a removed project itself is a `404`.

> **Query filters.** The `gp_for_translation_where`, `gp_for_translation_clauses` and
> `gp_for_translation_rows` filters of the editor apply here too, so a translation a site hides
> there is not listed. Ordering and pagination stay this endpoint's. `X-WP-Total` follows the
> first two; rows dropped by `gp_for_translation_rows` make a page shorter than `per_page`.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `glotpress_invalid_locale` | The `locale` does not exist |
| `400` | `rest_invalid_param` | An argument is invalid, or `translation_set_id` names a set outside the addressed project, locale and set slug |
| `404` | `glotpress_project_not_found` | No project has that ID, or the `gp_projects` filter hides it |
| `404` | `glotpress_translation_set_not_found` | No set of that locale and slug exists in the project tree, or no set has the given `translation_set_id` |

**Differences from the legacy `/api/` surface:** the legacy filter toolbar only exists per
translation set page; this endpoint is new. It spans a whole project tree in one collection
and gives the Untranslated category a stable JSON contract — the legacy export's
`filters[status]=untranslated` has no REST counterpart on the export endpoints.

### `GET /glossaries`

Lists glossaries.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |
| `translation_set_id` | integer | — | Only the glossary of this translation set |
| `locale` | string | — | Only glossaries in this locale |
| `scope` | string | — | `project` or `locale` |
| `effective` | boolean | `false` | The glossary the editor would use for `translation_set_id`. Requires `translation_set_id` |

The collection is ordered by ID.

> **Locale glossaries** belong to a translation set with `project_id = 0`, so `scope` cannot be
> inferred and is an explicit filter.

> **`effective=true`** returns at most one glossary: the set's own, or the closest parent
> project's. It is still returned as a one-element list, so the response shape does not change
> with the filter. The locale and scope filters apply to the resolved glossary. Pagination applies
> after filtering, so a matching glossary gives a total of one and an empty second page.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/glossaries?translation_set_id=1'
```

```json
[
  {
    "id": 1,
    "translation_set_id": 1,
    "description": "German glossary"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Glossary ID |
| `translation_set_id` | integer | Translation set the glossary belongs to |
| `description` | string | Description |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_locale` | The `locale` filter names a locale that does not exist |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range, or `effective` was sent without `translation_set_id` |
| `404` | `glotpress_translation_set_not_found` | `translation_set_id` names a set that does not exist |

### `GET /glossaries/{id}`

Returns a single glossary.

**Permission:** none. The endpoint is public.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |
| `404` | `rest_no_route` | The path does not match the route pattern |

The response carries `self`, `collection` and `up` (the translation set) links.

**Differences from the legacy `/api/` surface:** the legacy surface had no glossary routes; a
glossary was reachable only through the HTML pages under the project/locale/set path. Those
paths disappear here because only numeric IDs are addressable.

### `GET /glossary-entries`

Lists glossary entries.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `glossary_id` | integer | — | Glossary to list. Required unless `translation_set_id` and `extended` are used |
| `translation_set_id` | integer | — | Set whose merged glossary is listed. Only valid with `extended=true` |
| `extended` | boolean | `false` | Merge the project glossary with the locale glossary, as the translation editor does |
| `term` | string | — | Only entries whose term matches exactly, case-insensitively |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

Entries are ordered by `term`, then `part_of_speech`, then ID.

> **Two ways to list.** Either name a single glossary with `glossary_id`, or ask for the
> glossary the editor shows with `translation_set_id` + `extended=true`. The two are
> mutually exclusive: an extended listing can span two glossaries, so a single `glossary_id`
> would contradict the result. Sending one without the other is a `400`.

> **`extended=true`** uses the project's glossary, falling back to the closest parent
> project's, then merges the locale glossary. A locale entry that duplicates a project entry
> (same term and part of speech) is not repeated.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/glossary-entries?glossary_id=1'
```

```json
[
  {
    "id": 1,
    "glossary_id": 1,
    "term": "glossary",
    "part_of_speech": "noun",
    "translation": "Glossar",
    "comment": "",
    "date_modified": "2026-12-08 09:20:11"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Entry ID |
| `glossary_id` | integer | Glossary the entry belongs to |
| `term` | string | Term |
| `part_of_speech` | string | `noun`, `verb`, `adjective`, … |
| `translation` | string | Translation of the term |
| `comment` | string | Comment about the term |
| `date_modified` | string\|null | Date the entry was last modified |

The editor-only fields `last_edited_by`, `user_login` and `user_display_name` are not
returned: they add nothing to a read-only glossary and would disclose who edited what.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument is invalid, or the `glossary_id` / `translation_set_id` + `extended` combination is inconsistent |
| `404` | `glotpress_glossary_not_found` | `glossary_id` names a glossary that does not exist |
| `404` | `glotpress_translation_set_not_found` | `translation_set_id` names a set that does not exist |

### `GET /glossary-entries/{id}`

Returns a single glossary entry.

**Permission:** none. The endpoint is public.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_glossary_entry_not_found` | No entry has that ID |
| `404` | `rest_no_route` | The path does not match the route pattern |

The response carries `self`, `collection` and `up` (the glossary) links.

**Differences from the legacy `/api/` surface:** the legacy API exposed glossary entries only
through `/{project}/{locale}/{set}/glossary?extended=1`. That is now
`translation_set_id` + `extended=true`; the project/locale/set path disappears because only
numeric IDs are addressable.

### `GET /locales/{slug}/projects`

Lists the active projects of a locale, with the translation counts of one of its translation
sets. One row per active project that has a set in this locale with the requested slug.

**Permission:** none. The endpoint is public.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `set` | string | `default` | Slug of the translation set each row reports |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

Rows are ordered by project `path`, so a parent project precedes its sub projects. Every row
carries **its own set's** counts; a parent does not absorb the counts of its sub projects, so
a client can build any grouping it needs.

**Example**

```bash
curl https://example.com/wp-json/glotpress/v1/locales/de/projects
```

```json
[
  {
    "project": {
      "id": 1,
      "name": "Integration",
      "slug": "integration",
      "path": "integration",
      "description": "Project used by the REST API integration tests.",
      "parent_project_id": null,
      "source_url_template": "",
      "active": true
    },
    "set": {
      "id": 1,
      "name": "German",
      "slug": "default",
      "locale": "de"
    },
    "waiting_count": 1,
    "current_count": 1,
    "fuzzy_count": 1,
    "all_count": 3
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `project` | object | The project, with the same fields as `GET /projects/{id}` returns |
| `set` | object | `{ id, name, slug, locale }` of the translation set the counts belong to |
| `waiting_count` | integer | Waiting translations in the set |
| `current_count` | integer | Current translations in the set |
| `fuzzy_count` | integer | Fuzzy translations in the set |
| `all_count` | integer | Originals of the project |

Hidden originals (priority `-2`) are not counted for callers who cannot write to the project,
matching the editor's counters. Rows carry `up` (the locale), `project` and `translation-set`
links.

> **Hidden projects.** A project the `gp_projects` filter removes from the GlotPress project
> lists, and everything below it, is left out here as well: from the rows, the totals and the
> roll-ups.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |
| `404` | `glotpress_locale_not_found` | No locale has that slug |
| `404` | `glotpress_translation_set_not_found` | The locale has no translation set with that `set` slug |

**Differences from the legacy `/api/` surface:** there was no JSON for this view — it existed
only as the locale HTML page, which nests sub projects under parents and adds their counts to
the parent's totals. The REST version returns flat rows without rollups. It also answers `404`
whenever the locale has no set with the requested slug, including `default`, where the legacy
page rendered an empty page.

### `GET /locales/{slug}/projects/progress`

Lists the projects of a locale **with rolled-up progress**: one row per project, its own
counts and those of its sub-projects added together — the way a locale page's project card
reports a whole plugin. The collection can be ordered by any of the counts and narrowed to
a percent band, so "the plugins with the most waiting strings" and "the projects between
50% and 99% translated, most complete first" are each one request.

**Permission:** none. The endpoint is public, and the counts follow the hidden-string rule:
callers who cannot write see the public counts.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `set` | string | `default` | Slug of the translation sets whose counts are rolled up |
| `project_id` | integer | — | Limit the collection to the active children of this project, e.g. the plugins of one family. Without it, every active top-level project of the locale is listed |
| `order_by` | string | `percent` | `percent`, `translated`, `untranslated`, `waiting`, `fuzzy` or `warnings` |
| `order` | string | `desc` | `desc` lists the biggest values first, `asc` the smallest |
| `percent_min` | integer | — | Leave out projects below this percent, inclusive |
| `percent_max` | integer | — | Leave out projects above this percent, inclusive |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/locales/de/projects/progress?project_id=1&order_by=untranslated&order=desc&percent_min=50&percent_max=99'
```

```json
[
  {
    "project": {
      "id": 12,
      "name": "A Plugin",
      "slug": "a-plugin",
      "path": "wp-plugins/a-plugin",
      "description": "",
      "parent_project_id": 1,
      "source_url_template": "",
      "active": true
    },
    "locale": "de",
    "set": "default",
    "current_count": 40,
    "untranslated_count": 8,
    "waiting_count": 0,
    "fuzzy_count": 0,
    "warnings_count": 0,
    "changesrequested_count": 0,
    "all_count": 48,
    "percent_translated": 83
  }
]
```

`percent_translated` is the share of the rolled-up originals that are current, floored like
`GET /translation-sets/{id}`'s `percent_translated`. Rows tie-break by project `path`, so
pagination is stable. Sets of inactive projects, and sets under inactive ancestors, are not
rolled up — the same projects the locale HTML page drops.

> **Hidden projects.** A project the `gp_projects` filter removes from the GlotPress project
> lists, and everything below it, is left out here as well: from the rows, the totals and the
> roll-ups.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument is invalid, out of range, or `percent_min` is greater than `percent_max` |
| `404` | `glotpress_locale_not_found` | No locale has that slug |
| `404` | `glotpress_project_not_found` | No project has the `project_id` given as scope |
| `404` | `glotpress_translation_set_not_found` | The locale has no translation set with that `set` slug |

**Differences from the legacy `/api/` surface:** none — this endpoint is new. The locale HTML
page computes the same rollups for its project cards, and translate.wordpress.org's
`?filter=percent-completed` view orders them by percent; the REST version makes both the
rollups and the ordering a documented contract.

### `GET /settings`

Reads the calling user's translation editor settings.

**Permission:** requires authentication.

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/settings' \
  -u application-password
```

```json
{
  "per_page": 15,
  "default_sort": {
    "by": "priority",
    "how": "desc"
  },
  "timezone": "UTC+0"
}
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `per_page` | integer | Items per page in the editor; `15` when the user never chose one |
| `default_sort.by` | string | Field the editor sorts by |
| `default_sort.how` | string | Sort direction |
| `timezone` | string | The user's timezone, or the site's when the user follows the site |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `401` | `rest_not_logged_in` | Not authenticated |

### `PATCH /settings`

Updates the calling user's translation editor settings and returns the saved settings.

**Permission:** requires authentication.

**PATCH arguments** — all optional; only the sent keys change:

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `per_page` | integer | — | Items per page in the translation editor, `1` to `500` |
| `default_sort.by` | string | — | Field to sort by: `original_date_added`, `translation_date_added`, `translation_date_modified`, `original`, `translation`, `priority`, `references`, `length` or `random` |
| `default_sort.how` | string | — | `asc` or `desc` |
| `timezone` | string | — | A WordPress timezone like `Europe/Berlin`, or an offset like `UTC+5.5`. Empty, or the site timezone, follows the site |

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/settings' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"per_page":30,"default_sort":{"by":"translation","how":"asc"},"timezone":"Europe/Berlin"}'
```

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_invalid_param` | A value is out of range or not one of the choices, or `default_sort` has an unknown key |
| `401` | `rest_not_logged_in` | Not authenticated |
| `500` | `glotpress_settings_storage_failed` | A requested value could not be saved |

On a storage error, some fields may already have been saved. Read the current settings before retrying.

The response links to itself.

**Differences from the legacy `/api/` surface:** the legacy settings were an HTML form only.
The REST pair covers the three settings the translation editor consumes: per page, the
default sort and the timezone. The settings page also offers a date format and 24-hour time;
those stay UI-only for v1.

### `POST /translations`

Submits a translation for an original — a first translation or a new version of one. A
submission never updates an existing row: every submission creates a new translation, so
the history stays visible, and approving supersedes the previous current row as `old`.

**Permission:** `edit` on the translation set — every logged-in user may suggest. Submitting
with `status=current` additionally requires the right to approve in the editor: `approve` on
the set, which validator permissions and administrators have, as adjusted by the
`gp_pre_can_set_translation_status` and `gp_can_set_translation_status` filters. `write` on the
project is not enough. A refused request stores nothing.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `original_id` | integer | — | **required**. The original being translated |
| `translation_set_id` | integer | — | **required**. The set the translation belongs to |
| `translations` | string[] | — | **required**. The translation forms, up to the locale's plural count; untranslated forms are empty strings |
| `status` | string | `waiting` | `waiting`, or `current` when the caller may approve |

This endpoint submits **one** translation. Importing a whole file is `POST
/translation-sets/{id}/import` — single-row submissions and bulk imports are separate
operations, exactly like the editor and the import screen are separate in the UI.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/translations' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"original_id":1,"translation_set_id":1,"translations":["Hallo Welt"]}'
```

```json
{
  "id": 4,
  "original_id": 1,
  "translation_set_id": 1,
  "user_id": 2,
  "status": "waiting",
  "translations": [ "Hallo Welt", null ],
  "singular": "Hello world",
  "…": "… the same fields as GET /translations/{id}"
}
```

The response is `201` with a `Location` header pointing at the new translation, and its body
has the same shape as `GET /translations/{id}`.

**What the submission runs through**, like the editor's save:

- the translation is validated against the original's placeholders and tags; blocking
  failures reject the submission with `422 glotpress_invalid_translation`, the messages in
  `data.messages`
- non-blocking warnings are recalculated and stored on the row
- an identical `current`, `waiting` or `fuzzy` translation of the same original is refused
  with `409 glotpress_duplicate_translation`
- a `waiting` submission identical to a `rejected` or `changesrequested` row of the same
  original is refused the same way — declined content is not silently resubmitted
- submitting `status=current` supersedes the original's previous current row, which becomes
  `old` and stays in the history

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the new translation |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | An argument is invalid, a visible original belongs to another project, or every form is empty |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `edit` right, or `status=current` without approval rights |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |
| `404` | `glotpress_original_not_found` | No original has that ID, or it is hidden from the caller — also when it belongs to another project, so a hidden original is never told apart from a missing one |
| `409` | `glotpress_duplicate_translation` | An identical translation already exists, or the content was declined |
| `422` | `glotpress_invalid_translation` | The translation failed GlotPress's blocking checks |
| `500` | `glotpress_translation_storage_failed` | The translation could not be stored |

**Differences from the legacy `/api/` surface:** the legacy flow was the editor's form post,
which also silently *approves* an identical existing waiting suggestion when its author
re-saves it. The REST endpoint refuses identical rows with `409` instead; approving a
suggestion is `PATCH /translations/{id}` with `status=current`. The editor stores a submission
its author may not approve as `waiting`; REST refuses `status=current` with `403` instead of
storing something the caller did not ask for.

### `PATCH /translations/{id}`

Moves a translation to another status. The transition itself is the same code path as the
editor's approve, reject and re-flag buttons.

**Permission:** the author of a `waiting` translation may withdraw or re-flag it without
approval rights. Judging any translation — approving, requesting changes, rejecting or
re-flagging someone else's — requires the `approve` right, which validator permissions
grant.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `status` | string | — | **required**. One of `current`, `waiting`, `rejected`, `fuzzy`, `changesrequested` |
| `translations` | string[] | — | Not supported: always rejected with `400 rest_invalid_param`, because changing the text is a new submission |

`old` cannot be requested: it marks superseded rows and is set by approving. Sending
`translations` is an error — changing the text is a new submission, so the endpoint points
at `POST /translations` with `400 rest_invalid_param`.

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/translations/2' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"status":"current"}'
```

Approving (`status=current`) supersedes the original's previous current row, which becomes
`old` and stays in the history; `user_last_modified` becomes the caller. Approving also
re-runs the blocking checks: a row that fails them is answered with `422
glotpress_invalid_translation` instead of becoming current.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_missing_callback_param` | `status` was not sent |
| `400` | `rest_invalid_param` | The status is not one of the choices, or `translations` was sent |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the required right |
| `404` | `glotpress_translation_not_found` | No translation has that ID, or its original is hidden from the caller |
| `422` | `glotpress_invalid_translation` | Approving failed the blocking checks |
| `500` | `glotpress_translation_storage_failed` | The status change could not be stored |

**Differences from the legacy `/api/` surface:** the legacy flow posted a status change to the
editor's HTML route. The REST version keeps the exact transition rules but addresses the
translation by its global ID.

### `POST /translations/batch`

Applies one bulk action to a translation set's translations, one result per ID. This is the
bulk of the editor's approve/reject toolbar.

**Permission:** `approve` on the translation set.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `translation_set_id` | integer | — | **required**. The set the batch operates on. IDs outside it are reported and never touched |
| `action` | string | — | **required**. `approve`, `reject`, `changesrequested`, `fuzzy` or `copy-original` |
| `ids` | (integer\|string)[] | — | **required**. Translation IDs, or the editor's row IDs `original_id-translation_id`. At least one and at most `100` |

`copy-original` addresses untranslated originals through the row ID form `original_id-`,
with an empty translation part. `set-priority` is not a batch action here: priorities belong
to originals, not translations. Both parts of a row ID have to belong together: an
`original_id-translation_id` whose translation is not one of that original is `not_found`.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/translations/batch' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"translation_set_id":1,"action":"approve","ids":[5,6,"2-7"]}'
```

```json
{
  "action": "approve",
  "translation_set_id": 1,
  "results": [
    { "input": "5", "id": 5, "row_id": "2-5", "result": "ok", "status": "current" },
    { "input": "6", "id": 6, "result": "refused" },
    { "input": "2-7", "id": 7, "row_id": "2-7", "result": "out_of_scope" }
  ]
}
```

**Result codes**

| Result | When |
| --- | --- |
| `ok` | The action was applied; `status` carries the new status |
| `refused` | The approval was blocked by the translation's blocking errors |
| `error` | The transition failed without reported errors |
| `copied` | `copy-original` created a translation; `translation_id` and `status` carry it |
| `skipped` | `copy-original` found the original already translated |
| `failed` | `copy-original` could not create a valid translation |
| `out_of_scope` | The visible record belongs to a different set or project |
| `not_found` | The record does not exist or is hidden from the caller |
| `invalid` | The ID is neither a number nor a row ID |

The legacy bulk route silently drops IDs outside the set; the REST version reports every ID
with its own result instead. Approvals blocked by translation errors leave the row `waiting`
(`refused`), and approving supersedes the original's other current, waiting, fuzzy and
changes-requested rows to `old`, exactly as approving in the editor does.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; per-ID results in the body |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | An argument is invalid, `ids` is empty or holds more than `100` entries, or the action is unknown |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |

**Differences from the legacy `/api/` surface:** the legacy bulk route was the editor's form
post with row IDs from checkboxes, reporting only aggregated counts. The REST version keeps
the same actions and transitions, accepts both ID forms, and reports each ID's outcome.

### `DELETE /translations/{id}/warnings/{key}`

Discards the warnings with one key from a translation, from every plural form it appears on.

**Permission:** the author of a `waiting` translation may discard its warnings; anyone else
needs the `approve` right, which validator permissions grant.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/translations/4/warnings/placeholders' \
  -u application-password
```

The response is the updated translation, with the same shape as
`GET /translations/{id}`; a translation left without warnings reports `null`. The legacy
`gp_warning_discarded` action fires, so plugins listening to it keep working.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the required right |
| `404` | `glotpress_translation_not_found` | No translation has that ID, or its original is hidden from the caller |
| `404` | `glotpress_warning_not_found` | The translation has no warning with that key |
| `500` | `glotpress_translation_storage_failed` | The translation could not be saved |

**Differences from the legacy `/api/` surface:** the editor discards a warning on one
plural form at a time; the REST version removes the key from every form, which is what a
caller seeing the same warning on several forms wants.

### `DELETE /translations/{id}`

Deletes a translation. This is new REST behaviour: nothing in the legacy UI deletes a
translation — the row is removed entirely, unlike a status change, which keeps the history.

**Permission:** the `approve` right, which validator permissions grant. Withdrawing your own
suggestion is `PATCH /translations/{id}` with `status=rejected`, which keeps the row.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/translations/4' \
  -u application-password
```

The response is `204` with no body. The set's cached counts are refreshed, and the legacy
`gp_translation_deleted` action fires.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_translation_not_found` | No translation has that ID, or its original is hidden from the caller |
| `500` | `glotpress_translation_storage_failed` | The translation could not be deleted |

**Differences from the legacy `/api/` surface:** none — this endpoint is new. Deleting is the
cleanup the UI never offered; everything else keeps rows and changes statuses.

### `POST /glossary-entries`

Adds an entry to a glossary.

**Permission:** the `approve` right on the glossary's translation set, which validator
permissions grant.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `glossary_id` | integer | — | **required**. Glossary to add the entry to |
| `term` | string | — | **required**. The term, printable ASCII characters — the rule GlotPress has for every glossary term |
| `translation` | string | `""` | Translation of the term |
| `part_of_speech` | string | `noun` | One of `noun`, `verb`, `adjective`, `adverb`, `interjection`, `conjunction`, `preposition`, `pronoun`, `expression`, `abbreviation` |
| `comment` | string | `""` | Comment about the term |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/glossary-entries' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"glossary_id":1,"term":"glossary","translation":"Glossar","part_of_speech":"noun"}'
```

The response is `201` with a `Location` header pointing at the entry, and the same shape as
`GET /glossary-entries/{id}`. An entry identical in term, translation and part of speech is
refused with `409 glotpress_duplicate_glossary_entry`. The creator is recorded as the last
editor, but the editor-only fields stay excluded from the response.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the entry |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | A term is empty or unprintable, or the part of speech is unknown |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |
| `409` | `glotpress_duplicate_glossary_entry` | An identical entry already exists in the glossary |
| `500` | `glotpress_glossary_entry_storage_failed` | The entry could not be stored |

### `PATCH /glossary-entries/{id}`

Changes a glossary entry. Only the sent keys change; the entry stays in its glossary — a
`glossary_id` in the request changes nothing, matching the legacy edit flow.

**Permission:** the `approve` right on the entry's glossary's translation set.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `term` | string | — | The term, printable ASCII characters — the rule GlotPress has for every glossary term |
| `translation` | string | — | Translation of the term |
| `part_of_speech` | string | — | One of the parts of speech above |
| `comment` | string | — | Comment about the term |

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/glossary-entries/1' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"translation":"Verzeichnis"}'
```

The response is the updated entry. `date_modified` is refreshed and the caller becomes the
last editor.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_invalid_param` | A term is empty or unprintable, or the part of speech is unknown |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_glossary_entry_not_found` | No entry has that ID |
| `409` | `glotpress_duplicate_glossary_entry` | The update would duplicate another entry in the glossary |
| `500` | `glotpress_glossary_entry_storage_failed` | The entry could not be stored |

### `DELETE /glossary-entries/{id}`

Deletes a glossary entry.

**Permission:** the `approve` right on the entry's glossary's translation set.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/glossary-entries/1' \
  -u application-password
```

The response is `204` with no body.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_glossary_entry_not_found` | No entry has that ID |
| `500` | `glotpress_glossary_entry_storage_failed` | The entry could not be deleted |

**Differences from the legacy `/api/` surface:** the legacy create, edit and delete flows
were form posts on the project/locale/set glossary page. The REST versions keep their rules —
the duplicate check, the model's term validation, the approve gate on the glossary's own set,
and the entry never moving between glossaries — while addressing entries by their global ID.

### `POST /glossary-entries/import`, `POST /glossary-entries/import-file`

Imports glossary entries from a CSV file. The import endpoint carries the CSV text in the
JSON body; the file endpoint takes the CSV as a multipart upload — one or the other, never
both.

**Permission:** the `approve` right on the glossary's translation set.

**Import arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `glossary_id` | integer | — | **required**. Glossary to import into |
| `content` | string | — | **required**. The CSV text: a header row, then one entry per row — term, translation, part of speech, comment |

**Import-file arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `glossary_id` | integer | — | **required**. Glossary to import into |
| `file` | upload | — | **required**. The CSV file, multipart |

The parser is the one the legacy import screen runs, so a CSV file behaves identically
wherever it enters GlotPress: the header row's second column must name the glossary's
locale, a value the export prefixed with a tab against formulas is read back without the
tab, and rows identical in term, translation and part of speech are skipped as existing. Send
at most four columns: from a longer row the parser drops the first two and the last two cells.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/glossary-entries/import' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"glossary_id":1,"content":"en,de,pos,description\nhouse,Haus,noun,\n"}'
```

```json
{
  "glossary_id": 1,
  "imported": 1,
  "invalid": 0,
  "existing": 0,
  "errors": []
}
```

The report describes the outcome instead of returning the rows: `imported` counts the
entries added, `invalid` the rows that failed the model's rules or could not be stored, `existing` the
rows skipped as duplicates, and `errors` identifies every invalid row by its `term` (null
when blank) and its `row` number in the file. The legacy screen listed only the first ten
invalid entries because the message reached the next page through a cookie; the REST report
lists them all.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; the report is the body, even when every row was skipped |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | The file endpoint was called without an uploaded file |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |
| `422` | `glotpress_import_failed` | The file could not be read, or the header row names another locale |
| `500` | `glotpress_glossary_entry_storage_failed` | The import endpoint could not write the request's CSV text to a temporary file, or another request kept the glossary locked |

**Differences from the legacy `/api/` surface:** the legacy import was the HTML form on the
project glossary page, reporting through a cookie message capped at ten invalid entries. The
REST pair keeps the parser and reports every invalid row. The form's flush option (delete
all entries before importing) is not part of v1; delete entries with
`DELETE /glossary-entries/{id}` first.

### `GET /glossary-entries/export`, `GET /glossary-entries/export-file`

`export` returns every entry of a glossary as JSON; `export-file` returns the URL of the CSV
download route. Exports are public, like the legacy download.

**Export arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `glossary_id` | integer | — | **required**. Glossary to export |

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/glossary-entries/export?glossary_id=1'
```

```json
[
  {
    "id": 1,
    "glossary_id": 1,
    "term": "world",
    "part_of_speech": "noun",
    "translation": "Welt",
    "comment": "Integration entry",
    "date_modified": "2026-12-08 09:20:11"
  }
]
```

The entries are ordered by term and the list is not paginated — an export is a whole
glossary. The shape is the same as `GET /glossary-entries/{id}`, editor-only fields
excluded.

```bash
curl 'https://example.com/wp-json/glotpress/v1/glossary-entries/export-file?glossary_id=1'
```

```json
{
  "url": "https://example.com/glotpress/projects/integration/de/default/glossary/-export",
  "format": "csv",
  "filename": "integration-de-glossary.csv"
}
```

The client follows `url` to download the CSV. The download is the **legacy non-REST route**,
which stays alive for it: a project glossary exports through
`/projects/{path}/{locale}/{set}/glossary/-export`, a locale glossary through
`/languages/{locale}/{set}/glossary/-export`. Glossary exports are CSV — that is all
GlotPress implements. For a locale glossary the filename is `{locale}-glossary.csv`; the
legacy route itself names its attachment slightly differently, which does not affect the
download.

> **The download URL is coupled to the legacy export route.** `export-file` returns the
> absolute URL of the existing glossary export route instead of serving bytes, so the
> attachment naming stays in one place. That route has no permission check — the download is
> public, like the legacy one. Changing the route means changing `export-file` too; a test
> pins the returned URL against the legacy router's pattern.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |

**Differences from the legacy `/api/` surface:** the legacy export was the CSV download
route only. The REST pair adds a JSON rendition (`export`) and keeps the download available
through `export-file` without duplicating the file-serving code.

### `POST /projects`

Creates a project.

**Permission:** the `write` right on the parent project. Creating a **top-level** project
needs the `admin` right, or a `write` row for the type `project` without an object ID, because
it has no parent to check against. `POST /permissions` cannot create that `write` row.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | string | — | **required**. Name of the project |
| `slug` | string | `""` | Slug; defaults to the sanitized name |
| `description` | string | `""` | Description |
| `parent_project_id` | integer\|null | `null` | Parent project, or null for a top-level project |
| `source_url_template` | string | `""` | URL template of the source code |
| `active` | boolean | `true` | Whether the project is active |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/projects' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"name":"My Plugin","description":"A plugin project."}'
```

The response is `201` with a `Location` header pointing at the project, and the same shape
as `GET /projects/{id}`. The `path` is computed from the parent's path and the slug.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the project |
| `400` | `rest_missing_callback_param` | `name` was not sent |
| `400` | `rest_invalid_param` | An argument has the wrong type |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right on the parent |
| `404` | `glotpress_project_not_found` | The parent does not exist |
| `422` | `glotpress_invalid_project` | The project's name or normalized slug fails model validation |
| `500` | `glotpress_project_storage_failed` | The project could not be stored |

### `PATCH /projects/{id}`

Changes a project. Only the sent keys change; the `path` is recomputed when the slug or
the parent changes.

**Permission:** the `write` right on the project. Moving a project under a new parent
additionally needs the `write` right on that parent, and a project can never be moved under
itself or one of its sub-projects.

**Arguments** — the same fields as `POST /projects`, all optional:

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | string | — | Name of the project; an empty name is a `422` |
| `slug` | string | — | Slug |
| `description` | string | — | Description |
| `parent_project_id` | integer\|null | — | New parent; null moves the project to the top level. Sending the value the project already has changes nothing and needs no extra right, so a client may PATCH a top-level project's `null` back |
| `source_url_template` | string | — | URL template of the source code |
| `active` | boolean | — | Whether the project is active |

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/projects/1' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"description":"A better description."}'
```

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_invalid_param` | An argument is invalid, or the move would put the project under itself or a sub-project |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the required right, including the `write` right on a new parent |
| `404` | `glotpress_project_not_found` | The project, or the requested new parent, does not exist |
| `422` | `glotpress_invalid_project` | The project fails model validation, for example an empty `name` |
| `500` | `glotpress_project_storage_failed` | The project could not be stored |

### `DELETE /projects/{id}`

Deletes a project. The deletion cascades through sub-projects, translation sets,
translations, originals, glossaries and permissions, like the UI's delete button.

**Permission:** the `delete` right on the project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `force` | boolean | `false` | Confirm deleting everything under the project |

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/projects/1?force=true' \
  -u application-password
```

Without `force`, a project with sub-projects, originals, translation sets, or translations
returns `409 glotpress_project_has_children`. The error's `data.counts` lists the blockers.
A translation set blocks deletion even when the set has no translations or has only a
glossary. An empty project deletes without `force`.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `delete` right |
| `404` | `glotpress_project_not_found` | No project has that ID |
| `409` | `glotpress_project_has_children` | The project has sub-projects, originals, translation sets or translations. Send `force=true` to confirm deletion |
| `500` | `glotpress_project_storage_failed` | The project could not be deleted |

**Differences from the legacy `/api/` surface:** none of these had JSON — the legacy flows
were the HTML forms on the project pages. The REST versions keep their rules (write on the
parent, the self-move check, the delete right) and add the `force` guard, which the legacy
confirm page provided in the UI instead.

### `POST /projects/{id}/branch`

Branches a project: creates a new project and copies the source's contents — originals,
translation sets, translations and glossaries, then the same for every sub-project, keeping
the hierarchy.

**Permission:** the `write` right on the project being branched, and on the parent the new
project will live under.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | string | — | **required**. Name of the new project |
| `slug` | string | — | Slug of the new project; defaults to the sanitized name |
| `description` | string | the source's | Description of the new project |
| `source_url_template` | string | the source's | URL template of the source code |
| `parent_project_id` | integer\|null | `null` | Parent of the new project, or null for a top-level project |

The new project inherits the source's `active` state, like the legacy branch form.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/projects/1/branch' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"name":"My Plugin 2.0"}'
```

The response is `201` with a `Location` header pointing at the new project.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the new project |
| `400` | `rest_missing_callback_param` | `name` was not sent |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the required right on the source or on the target parent |
| `404` | `glotpress_project_not_found` | The project, or the requested parent, does not exist |
| `422` | `glotpress_invalid_project` | The new project fails model validation |
| `500` | `glotpress_project_storage_failed` | The new project could not be created, or its contents could not be copied completely; in that case `data.project_id` names the incomplete project, which stays in place |

**Differences from the legacy `/api/` surface:** the legacy branch was the form on the
project page, prefilled with the source's description and source URL template. The REST
version keeps the prefilling as the defaults and reproduces
`GP_Project::duplicate_project_contents_from()` exactly.

### `POST /translation-sets`

Creates a translation set for one locale of a project.

**Permission:** the `write` right on the project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `project_id` | integer | — | **required**. Project the set belongs to |
| `locale` | string | — | **required**. Locale of the set |
| `name` | string | the locale's English name | Name of the set |
| `slug` | string | `default` | Slug of the set |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/translation-sets' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"project_id":1,"locale":"de"}'
```

The response is `201` with a `Location` header pointing at the set, and the same shape as
`GET /translation-sets/{id}` — counts at zero for a fresh set.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the set |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `glotpress_invalid_locale` | The `locale` does not exist, the same code the `locale` filters answer |
| `400` | `rest_invalid_param` | An argument is invalid |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right on the project |
| `404` | `glotpress_project_not_found` | The project does not exist |
| `409` | `glotpress_duplicate_translation_set` | The project and locale already have a set with this slug |
| `500` | `glotpress_translation_set_storage_failed` | The set could not be stored |

### `PATCH /translation-sets/{id}`

Changes a translation set. Only the sent keys change; the set's project and locale are
fixed.

**Permission:** the `write` right on the project the set belongs to.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | string | — | Name of the set. An empty name becomes the locale's English name |
| `slug` | string | — | Slug of the set |

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/translation-sets/1' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"name":"Deutsch"}'
```

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_invalid_param` | An argument is invalid |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right on the set's project |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |
| `409` | `glotpress_duplicate_translation_set` | The project and locale already have another set with this slug |
| `500` | `glotpress_translation_set_storage_failed` | The set could not be stored |

### `DELETE /translation-sets/{id}`

Deletes a translation set, with its translations, its glossary and the permissions granted
on it.

**Permission:** the `delete` right on the project the set belongs to.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/translation-sets/1' \
  -u application-password
```

The response is `204` with no body. There is no `force` flag: a set is scoped to one
locale of one project, so the deletion takes exactly the data that belongs to it — unlike a
project, which owns a tree.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `delete` right on the set's project |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |
| `500` | `glotpress_translation_set_storage_failed` | The set could not be deleted |

**Differences from the legacy `/api/` surface:** the legacy flows were the HTML forms on
the set pages, which could also move a set between projects. The REST pair keeps the gates
(write to create and edit, delete to delete) and pins the set to its project and locale.
A duplicate slug is answered with `409` instead of surfacing
the database's unique key as a storage failure.

### `POST /glossaries`

Creates a glossary. There are two ways, and they cannot be combined:

- for a named translation set, with `translation_set_id`;
- as the **locale glossary** of a locale, with `locale` and `scope=locale` — this resolves
  or creates the virtual locale set the glossary lives on.

**Permission:** the `approve` right on the set for the first form; for the locale glossary,
the validator right for the locale, which is what the legacy locale glossary creation
checks. A GlotPress administrator holds the validator right implicitly, so administrators
can create locale glossaries too; a caller without it gets
`403 glotpress_cannot_create_locale_glossary`.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `translation_set_id` | integer | — | Set to create the glossary for. Required unless `locale` is used |
| `locale` | string | — | Locale to create the locale glossary of. Requires `scope=locale` |
| `scope` | string | — | `locale` — the only scope a creation can name |
| `description` | string | `""` | Description. Stored and returned as raw text |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/glossaries' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"translation_set_id":1,"description":"German glossary"}'
```

The locale glossary's set is created with the slug `default` and the locale's English name,
like the legacy creation flow.

The response is `201` with a `Location` header pointing at the glossary, and the same shape
as `GET /glossaries/{id}`.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the glossary |
| `400` | `glotpress_invalid_locale` | The `locale` does not exist, the same code the `locale` filters answer |
| `400` | `rest_invalid_param` | Neither or both of the modes were sent, or `locale` and `scope=locale` did not come together |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right on the set |
| `403` | `glotpress_cannot_create_locale_glossary` | Authenticated without the validator right for the locale |
| `404` | `glotpress_translation_set_not_found` | The set does not exist |
| `409` | `glotpress_duplicate_glossary` | The set, or the locale, already has a glossary |
| `500` | `glotpress_glossary_storage_failed` | The glossary, or the locale's set, could not be stored |

### `PATCH /glossaries/{id}`

Changes a glossary's description.

**Permission:** the `approve` right on the glossary's set.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `description` | string | — | Description |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `approve` right |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |
| `500` | `glotpress_glossary_storage_failed` | The glossary could not be stored |

### `DELETE /glossaries/{id}`

Deletes a glossary, with its entries.

**Permission:** the `delete` right on the glossary's set.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/glossaries/1' \
  -u application-password
```

The response is `204` with no body.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `delete` right |
| `404` | `glotpress_glossary_not_found` | No glossary has that ID |
| `500` | `glotpress_glossary_storage_failed` | The glossary could not be deleted |

**Differences from the legacy `/api/` surface:** the legacy creation was the form on the
set page plus the locale glossary button on the languages page, which silently redirected
when the glossary already existed. The REST pair keeps both flows and their gates and
answers a duplicate with `409` instead.

### `PATCH /originals/{id}`

Changes an original's priority. The text and status belong to imports, so the priority is
the only writable field, and the only column a request writes.

**Permission:** the `write` right on the original's project. Hidden originals are a `404`
for callers without that right, as on the read endpoints.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `priority` | integer | — | **required**. `-2` hidden, `-1` low, `0` normal, `1` high |

**Example**

```bash
curl -X PATCH 'https://example.com/wp-json/glotpress/v1/originals/1' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"priority":1}'
```

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_missing_callback_param` | `priority` was not sent |
| `400` | `rest_invalid_param` | The priority is not one of the choices |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right |
| `404` | `glotpress_original_not_found` | No original has that ID, or it is hidden from the caller |
| `500` | `glotpress_original_storage_failed` | The priority could not be stored |

### `POST /originals/batch`

Applies one priority to many originals of a project, one result per ID. This is the
editor's bulk priority action.

**Permission:** the `write` right on the project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `project_id` | integer | — | **required**. Project the batch operates on. Originals outside it are reported and never touched |
| `ids` | integer[] | — | **required**. IDs of the originals. At least one and at most `100` |
| `priority` | integer | — | **required**. `-2` hidden, `-1` low, `0` normal, `1` high |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/originals/batch' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"project_id":1,"ids":[1,2,3],"priority":1}'
```

```json
{
  "project_id": 1,
  "priority": 1,
  "results": [
    { "input": "1", "id": 1, "result": "ok", "priority": 1 },
    { "input": "2", "id": 2, "result": "out_of_scope" },
    { "input": "3", "id": 3, "result": "not_found" }
  ]
}
```

**Result codes**

| Result | When |
| --- | --- |
| `ok` | The priority was applied |
| `out_of_scope` | The visible original belongs to another project |
| `not_found` | The original is missing or hidden from the caller |
| `error` | The update failed |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; per-ID results in the body |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | `ids` is empty or holds more than `100` entries, or the priority is not one of the choices |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right |
| `404` | `glotpress_project_not_found` | No project has that ID |

**Differences from the legacy `/api/` surface:** the legacy bulk action was the editor's
form post with row IDs. The REST version keeps the priority transitions, takes plain
original IDs, and reports every ID's outcome instead of only aggregate counts.

### `POST /translation-sets/batch`

Creates sets for a project in bulk, one result per set. This replaces the legacy
mass-create form **and** its preview route: `dry_run=true` reports what would happen
without creating anything.

**Permission:** the `write` right on the project.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `project_id` | integer | — | **required**. Project to create the sets in |
| `locales` | string[] | — | Locales to create a set for, each with the slug `default` and the locale's English name. Required unless `sets` is used |
| `sets` | object[] | — | Explicit set definitions, each with a required `locale` and optional `slug` (default `default`) and `name` (default the locale's English name). Required unless `locales` is used |
| `dry_run` | boolean | `false` | Preview without creating |

`locales` and `sets` are mutually exclusive.

`locales` and `sets` take at most `100` items each.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/translation-sets/batch' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"project_id":1,"locales":["de","fr","es"]}'
```

```json
{
  "project_id": 1,
  "dry_run": false,
  "results": [
    { "locale": "de", "slug": "default", "name": "German", "result": "created", "set": { "…": "… the set object" } },
    { "locale": "fr", "slug": "default", "name": "French (France)", "result": "exists", "set_id": 3 },
    { "locale": "zzz", "slug": "default", "result": "invalid_locale" }
  ]
}
```

**Result codes**

| Result | When |
| --- | --- |
| `created` | The set was created; `set` carries the new set object |
| `would_create` | `dry_run=true`: the set would be created; nothing was |
| `exists` | The project already has a set with this slug and locale (`set_id`), or the request repeats the entry |
| `invalid_locale` | The locale is not in GlotPress's registry |
| `error` | The set could not be created |

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; per-set results in the body |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | `locales` and `sets` were combined, neither was sent, or a `sets` entry lacks its `locale` |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right on the project |
| `404` | `glotpress_project_not_found` | No project has that ID |

**Differences from the legacy `/api/` surface:** the legacy mass-create form diffed this
project's sets against **another** project's, creating the missing ones and optionally
removing the extra ones. The REST version takes the target list explicitly — a client
reproduces the old flow by reading the donor's sets
(`GET /translation-sets?project_id=…`) and posting their locales — and never removes
anything: removing is `DELETE /translation-sets/{id}`.

### `GET /permissions`

Lists GlotPress permissions — the rows behind who may do what.

**Permission:** the global GlotPress `admin` right, or the `write` right on the project
named by `project_id`. Listing without a project needs the global right.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `user_id` | integer | — | Only permissions of this user |
| `action` | string | — | Only permissions with this action: `read`, `write`, `approve`, `delete`, `edit`, `import-waiting`, `admin` |
| `object_type` | string | — | Only permissions with this object type |
| `object_id` | string | — | Only permissions with this object ID |
| `project_id` | integer | — | Only the permissions of this project: its project rows and its validator rows. The request needs the `write` right on it |
| `page` | integer | `1` | Page number |
| `per_page` | integer | `10` | Items per page, maximum `100` |
| `offset` | integer | — | Items to skip |

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/permissions?project_id=1' \
  -u application-password
```

```json
[
  {
    "id": 5,
    "user_id": 2,
    "action": "approve",
    "object_type": "project|locale|set-slug",
    "object_id": "1|de|default"
  }
]
```

**Fields**

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Permission ID |
| `user_id` | integer\|null | The user the permission is granted to |
| `action` | string | The action the user may perform |
| `object_type` | string\|null | The object type, or null when the permission applies to everything |
| `object_id` | string\|null | The object ID, or null when the permission applies to everything |

The response carries `self` links. A validator's `object_type` is `project|locale|set-slug`
and its `object_id` is `project_id|locale|set_slug`. Users are owned by WordPress: to see who
`user_id` is, a client calls `/wp/v2/users/{id}`.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `glotpress_invalid_pagination` | `page` and `offset` sent together |
| `400` | `rest_invalid_param` | An argument has the wrong type or is out of range |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the required right |
| `404` | `glotpress_project_not_found` | `project_id` names a project that does not exist |

### `POST /permissions`

Grants a permission.

**Permission:** a caller with `write` on the project may grant a validator `approve`
permission scoped to the project, locale, and set. Other grants require the global
GlotPress `admin` right.

**Arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `user_id` | integer | — | **required**. User the permission is granted to |
| `action` | string | — | **required**. One of `read`, `write`, `approve`, `delete`, `edit`, `import-waiting`, `admin` |
| `object_type` | string | — | The object type. Omit, together with `object_id`, for `admin`; other actions have no effect without an object |
| `object_id` | string | — | The object ID. Omit, together with `object_type`, for `admin` |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/permissions' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"user_id":2,"action":"approve","object_type":"project|locale|set-slug","object_id":"1|de|default"}'
```

IDs are matched literally: the `object_id` of a `project`, `translation-set` or `translation`, and the
project part of a `project|locale|set-slug` scope, must be a positive integer without leading zeros or
other characters. That scope always has its three parts. Other object types take any non-empty
string except `0`.

The response is `201` with a `Location` header pointing at the permission. An identical
existing row is refused with `409`. A global grant and a scoped grant for the same user
and action can coexist. Concurrent REST requests for an identical grant create at most one row.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `201` | — | Success, `Location` points at the permission |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | Invalid action, incomplete object reference, an `object_id` that is not a plain ID where one is needed, or a malformed validator scope |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the right for this grant |
| `404` | `glotpress_user_not_found` | The grantee does not exist |
| `404` | `glotpress_project_not_found` | A `project` or validator target names a project that does not exist |
| `404` | `glotpress_translation_set_not_found` | A `translation-set` target names a set that does not exist |
| `409` | `glotpress_duplicate_permission` | The user already has this permission |
| `500` | `glotpress_permission_storage_failed` | The permission could not be stored |

### `DELETE /permissions/{id}`

Revokes a permission. A caller with `write` on the project may revoke a validator
`approve` permission scoped to that project. Other revocations require the global
GlotPress `admin` right.

**Example**

```bash
curl -X DELETE 'https://example.com/wp-json/glotpress/v1/permissions/5' \
  -u application-password
```

The response is `204` with no body.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `204` | — | Success |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | The caller can see the row in `GET /permissions` but may not revoke it, for example a project writer acting on a `write` row of their own project |
| `404` | `glotpress_permission_not_found` | No permission has that ID, or the caller could not see the row in `GET /permissions` — the same answer, so permission IDs cannot be probed |
| `500` | `glotpress_permission_storage_failed` | The permission could not be deleted |

**Differences from the legacy `/api/` surface:** the legacy surface was the project
permissions page — a project writer appointing and removing validators for one project.
The REST group keeps that scope for project writers. Other permission rows are manageable
with the `admin` right.

### `POST /translation-sets/{id}/import`, `POST /translation-sets/{id}/import-file`

Imports translations into a set. The import endpoint carries the file text in the JSON
body; the file endpoint takes the file as a multipart upload — one or the other, never
both.

**Permission:** importing as `current` needs the `approve` right on the set; importing as
`waiting` needs the `import-waiting` right (or `approve`).

**Import arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `format` | string | — | **required**. One of the import formats: `po`, `mo`, `android`, `strings`, `properties`, `json`, `jed1x`, `ngx`, `resx` |
| `content` | string | — | **required**. The translations file as text. `mo` files are binary; upload them to the file endpoint |
| `status` | string | `waiting` | `waiting`, or `current` when the caller may approve |

**Import-file arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `format` | string | the file's extension | One of the import formats |
| `status` | string | `waiting` | `waiting`, or `current` when the caller may approve |
| `file` | upload | — | **required**. The translations file, multipart |

The PHP format is export-only. The parsers are the format classes' own readers — the same
code the legacy import form runs — and the import is `GP_Translation_Set::import()`.

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/translation-sets/1/import' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"format":"po","content":"msgid \"Hello world\"\nmsgstr \"Hallo Welt\"\n"}'
```

```json
{
  "translation_set_id": 1,
  "format": "po",
  "status": "waiting",
  "imported": 1
}
```

The report counts the translations added. Strings without a matching original are not
counted and not imported, exactly as in the legacy flow, and neither is a translation the
database refuses.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; the report is the body, even when nothing matched |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | The format or status is not one of the choices, or the file endpoint was called without an upload |
| `400` | `glotpress_invalid_format` | The file endpoint could not resolve the uploaded file's format |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without an import right, or `status=current` without the approve right |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |
| `422` | `glotpress_import_failed` | The file could not be parsed |
| `500` | `glotpress_translation_set_storage_failed` | The import endpoint could not write the request's text to a temporary file, or storing the translations failed |

### `GET /translation-sets/{id}/export`, `GET /translation-sets/{id}/export-file`

`export` returns the set's entries as JSON; `export-file` returns the URL of the file
download route. Exports are public, like the legacy download.

**Export arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `status` | string | `current_or_untranslated` | `current_or_untranslated`, or a status like `current`, `waiting`, `fuzzy` |

**Example**

```bash
curl 'https://example.com/wp-json/glotpress/v1/translation-sets/1/export'
```

```json
[
  {
    "context": null,
    "singular": "Hello world",
    "plural": null,
    "translations": [ "Hallo Welt", null ]
  }
]
```

The entries are the export route's own selection — `GP_Translation::for_export()` — so
the JSON rendition and the file download always agree on what a set contains. The default
follows the export route: current strings and untranslated originals. Each entry carries
one translation form per plural form of the locale; untranslated forms are null.

**Export-file arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `format` | string | — | **required**. One of `po`, `mo`, `android`, `strings`, `properties`, `json`, `jed1x`, `ngx`, `php`, `resx` |

```bash
curl 'https://example.com/wp-json/glotpress/v1/translation-sets/1/export-file?format=mo'
```

```json
{
  "url": "https://example.com/glotpress/projects/integration/de/default/export-translations?format=mo",
  "format": "mo",
  "filename": "integration-de.mo"
}
```

The client follows `url` to download the file. The download is the **legacy non-REST export
route**, which stays alive for it.

> **The download URL is coupled to the legacy export route.** `export-file` does not serve
> bytes itself; it returns the absolute URL of the existing `export-translations` route, so
> filename generation and format handling stay in one place. That route has no permission
> check — the download is public, like the legacy one. If it is ever renamed or removed,
> `export-file` must change with it; a test pins the returned URL against the legacy
> router's pattern.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success |
| `400` | `rest_invalid_param` | The format or status is not one of the choices |
| `404` | `glotpress_translation_set_not_found` | No set has that ID |

### `POST /projects/{id}/import-originals`, `POST /projects/{id}/import-originals-file`

Imports a project's source strings. The import endpoint carries the file text in the JSON
body; the file endpoint takes the file as a multipart upload.

**Permission:** the `write` right on the project.

**Import arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `format` | string | — | **required**. One of the import formats: `po`, `mo`, `android`, `strings`, `properties`, `json`, `jed1x`, `ngx`, `resx` |
| `content` | string | — | **required**. The originals file as text. `mo` files are binary; upload them to the file endpoint |

**Import-file arguments**

| Argument | Type | Default | Description |
| --- | --- | --- | --- |
| `format` | string | the file's extension | One of the import formats |
| `file` | upload | — | **required**. The originals file, multipart |

**Example**

```bash
curl -X POST 'https://example.com/wp-json/glotpress/v1/projects/1/import-originals' \
  -H 'Content-Type: application/json' \
  -u application-password \
  -d '{"format":"po","content":"msgid \"Hello world\"\nmsgstr \"\"\n"}'
```

```json
{
  "project_id": 1,
  "format": "po",
  "added": 1,
  "updated": 0,
  "fuzzied": 0,
  "obsoleted": 0,
  "errors": 0
}
```

The import is `GP_Original::import_for_project()`, the exact code path the legacy import
form runs: new strings are added, changed strings updated, strings missing from the file
obsoleted, and strings that fail validation counted as `errors` without stopping the rest.

**Status codes**

| Status | Code | When |
| --- | --- | --- |
| `200` | — | Success; the report is the body |
| `400` | `rest_missing_callback_param` | A required argument was not sent |
| `400` | `rest_invalid_param` | The format is not one of the choices, or the file endpoint was called without an upload |
| `400` | `glotpress_invalid_format` | The file endpoint could not resolve the uploaded file's format |
| `401` | `rest_forbidden` | Not authenticated |
| `403` | `glotpress_forbidden` | Authenticated without the `write` right |
| `404` | `glotpress_project_not_found` | No project has that ID |
| `422` | `glotpress_import_failed` | The file could not be parsed |
| `500` | `glotpress_project_storage_failed` | The import endpoint could not write the request's text to a temporary file |

**Differences from the legacy `/api/` surface:** the legacy imports were the upload forms
on the project and set pages, reporting through a cookie message. The REST pair keeps the
parsers, the importers and the rights unchanged, answers in JSON, and adds the JSON export
rendition. The `status=current` import keeps the legacy rule that only approvers may import
straight to current.
