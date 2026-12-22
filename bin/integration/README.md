# Integration environment

A real WordPress installation with GlotPress activated and seeded with fixtures, used to prove
that the REST API behaves correctly over HTTP — not just in PHPUnit.

```
WordPress + Apache  →  http://localhost:8088
GlotPress           →  http://localhost:8088/glotpress/
REST namespace      →  http://localhost:8088/wp-json/glotpress/v1
```

The plugin is bind mounted from the repository root, so whatever branch is checked out is what
gets exercised. No rebuild is needed after editing PHP.

## Usage

```bash
bin/integration/setup.sh            # start containers, install WP, seed data
bin/integration/smoke.sh            # run the HTTP smoke tests
bin/integration/setup.sh --reset    # drop the database and start over
docker compose -f bin/integration/docker-compose.yml down
```

`setup.sh` also creates Application Passwords for three users and writes them to
`bin/integration/.state/` (gitignored), so the smoke tests can authenticate:

| User | GlotPress rights |
| --- | --- |
| `admin` | `admin` (global) |
| `translator` | `approve` on the integration translation set |
| `stranger` | none |

## Seeded data

| Object | Value |
| --- | --- |
| Project | `integration` — "Integration", active |
| Child project | `integration/child` |
| Translation set | `de`, slug `default` |
| Originals | "Hello world" (priority high), "Goodbye world", "Settings", "Hello %s" (carries a placeholder, so warning and error validation can be exercised) |
| Translations | one `current`, one `waiting`, one `fuzzy` |
| Glossary | "Integration glossary" with one entry, `world` → `Welt` |

The seed script is idempotent: running it twice does nothing the second time.

The smoke tests' write checks mutate the seeded data, so a fully green run needs freshly
seeded data: `bin/integration/setup.sh --reset` before `bin/integration/smoke.sh`.

## What the smoke tests cover

- the endpoint returns the documented shape over real HTTP
- pagination headers (`X-WP-Total`, `X-WP-TotalPages`, `Link`)
- pagination argument validation (`page` + `offset`, `per_page` bounds)
- error codes for unknown routes and unsupported methods
- `OPTIONS` discovery and the item schema
- Application Password authentication
- **regressions:** the legacy `/api/` surface and the GlotPress UI still work

New endpoints add checks to `smoke.sh` as they land. The script fails with a non-zero exit code
if any check fails, so it can gate a merge.

## Host notes

This host runs **rootless podman** behind the `docker` CLI, with SELinux enforcing. The plugin
bind mount therefore carries the `z` option; without it the container can stat the directory but
cannot read files inside it, and wp-cli reports the plugin as missing.

`wp-env` cannot be used here: it runs the containers as uid 33, which cannot write to the
bind-mounted tree, and it fails on `wp-cli.yml` with `Permission denied`. This compose setup
avoids that by letting the WordPress image run its own entrypoint and keeping the plugin mount
read-only.
