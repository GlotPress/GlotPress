#!/usr/bin/env python3
"""Generate docs/rest-api/openapi.yaml for the GlotPress REST API.

Usage (against a running WordPress with this GlotPress):

    python3 bin/openapi-generate.py http://localhost:8088

Sources of truth:
  the live route index     routes, methods and arguments, straight from WP_REST_Server
  each route's OPTIONS      the item schemas the controllers register
  docs/rest-api/README.md  the curated contract: summaries and status-code tables

The generated document is OpenAPI 3.0.3. After changing an endpoint, regenerate the
document; `GP_Test_REST_Contract` fails the suite if the two drift apart.
"""


import json
import re
import sys
import urllib.request
from pathlib import Path

import yaml

REPO = Path(__file__).resolve().parent.parent
NAMESPACE = 'glotpress/v1'
OUT = REPO / 'docs/rest-api/openapi.yaml'

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8088').rstrip('/')

def fetch_json(path, method='GET'):
    req = urllib.request.Request(BASE + path, method=method)
    with urllib.request.urlopen(req) as res:
        return json.load(res)

discovery = fetch_json('/wp-json/' + NAMESPACE)

# A concrete address for every route pattern, so each route's OPTIONS (and with it the
# registered item schema) can be fetched. Every named group the API uses is covered.
SYNTHETIC = {'slug': 'de', 'id': '1', 'key': 'sample'}
route_pattern = re.compile(r'\(\?P<(\w+)>[^)]*\)')

def probe_path(route):
    rel = route[len('/' + NAMESPACE):]
    def sub(m):
        if m.group(1) not in SYNTHETIC:
            raise SystemExit(f'add a synthetic value for the path argument {m.group(1)!r}')
        return SYNTHETIC[m.group(1)]
    return route_pattern.sub(sub, rel)

schemas = {}
for route in discovery['routes']:
    if route == '/' + NAMESPACE:
        continue
    body = fetch_json('/wp-json/' + NAMESPACE + probe_path(route), method='OPTIONS')
    title = (body.get('schema') or {}).get('title')
    if title and title not in schemas:
        schemas[title] = body['schema']


# ---------------------------------------------------------------------------
# Curated contract data (from docs/rest-api/README.md)
# ---------------------------------------------------------------------------

SCHEMA_NAMES = {
    'glotpress_format': 'Format',
    'glotpress_locale': 'Locale',
    'glotpress_locale_project': 'LocaleProject',
    'glotpress_locale_project_progress': 'ProjectProgress',
    'glotpress_project': 'Project',
    'glotpress_project_originals_import_report': 'OriginalsImportReport',
    'glotpress_translation_set': 'TranslationSet',
    'glotpress_translation_set_import_report': 'TranslationSetImportReport',
    'glotpress_translation_set_export_file': 'TranslationSetExportFile',
    'glotpress_translation_set_batch_report': 'TranslationSetBatchReport',
    'glotpress_translation_set_export_entry': 'ExportEntry',
    'glotpress_original': 'Original',
    'glotpress_original_batch_report': 'OriginalsBatchReport',
    'glotpress_translation': 'Translation',
    'glotpress_translation_batch_report': 'TranslationBatchReport',
    'glotpress_glossary': 'Glossary',
    'glotpress_glossary_entry': 'GlossaryEntry',
    'glotpress_glossary_entry_import_report': 'GlossaryEntryImportReport',
    'glotpress_glossary_entry_export_file': 'GlossaryExportFile',
    'glotpress_settings': 'Settings',
    'glotpress_permission': 'Permission',
}

# (template, method) -> (success status, schema name, paginated)
SUCCESS = {
    ('/formats', 'get'): (200, 'Format', True),
    ('/locales', 'get'): (200, 'Locale', True),
    ('/locales/{slug}', 'get'): (200, 'Locale', False),
    ('/locales/{slug}/projects', 'get'): (200, 'LocaleProject', True),
    ('/locales/{slug}/projects/progress', 'get'): (200, 'ProjectProgress', True),
    ('/projects', 'get'): (200, 'Project', True),
    ('/projects', 'post'): (201, 'Project', False),
    ('/projects/{id}', 'get'): (200, 'Project', False),
    ('/projects/{id}', 'patch'): (200, 'Project', False),
    ('/projects/{id}', 'delete'): (204, None, False),
    ('/projects/{id}/branch', 'post'): (201, 'Project', False),
    ('/projects/{id}/import-originals', 'post'): (200, 'OriginalsImportReport', False),
    ('/projects/{id}/import-originals-file', 'post'): (200, 'OriginalsImportReport', False),
    ('/projects/{id}/strings', 'get'): (200, 'Translation', True),
    ('/translation-sets', 'get'): (200, 'TranslationSet', True),
    ('/translation-sets', 'post'): (201, 'TranslationSet', False),
    ('/translation-sets/batch', 'post'): (200, 'TranslationSetBatchReport', False),
    ('/translation-sets/{id}', 'get'): (200, 'TranslationSet', False),
    ('/translation-sets/{id}', 'patch'): (200, 'TranslationSet', False),
    ('/translation-sets/{id}', 'delete'): (204, None, False),
    ('/translation-sets/{id}/import', 'post'): (200, 'TranslationSetImportReport', False),
    ('/translation-sets/{id}/import-file', 'post'): (200, 'TranslationSetImportReport', False),
    ('/translation-sets/{id}/export', 'get'): (200, 'ExportEntry', False),
    ('/translation-sets/{id}/export-file', 'get'): (200, 'TranslationSetExportFile', False),
    ('/originals', 'get'): (200, 'Original', True),
    ('/originals/batch', 'post'): (200, 'OriginalsBatchReport', False),
    ('/originals/{id}', 'get'): (200, 'Original', False),
    ('/originals/{id}', 'patch'): (200, 'Original', False),
    ('/translations', 'get'): (200, 'Translation', True),
    ('/translations', 'post'): (201, 'Translation', False),
    ('/translations/batch', 'post'): (200, 'TranslationBatchReport', False),
    ('/translations/{id}', 'get'): (200, 'Translation', False),
    ('/translations/{id}', 'patch'): (200, 'Translation', False),
    ('/translations/{id}', 'delete'): (204, None, False),
    ('/translations/{id}/warnings/{key}', 'delete'): (200, 'Translation', False),
    ('/glossaries', 'get'): (200, 'Glossary', True),
    ('/glossaries', 'post'): (201, 'Glossary', False),
    ('/glossaries/{id}', 'get'): (200, 'Glossary', False),
    ('/glossaries/{id}', 'patch'): (200, 'Glossary', False),
    ('/glossaries/{id}', 'delete'): (204, None, False),
    ('/glossary-entries', 'get'): (200, 'GlossaryEntry', True),
    ('/glossary-entries', 'post'): (201, 'GlossaryEntry', False),
    ('/glossary-entries/{id}', 'get'): (200, 'GlossaryEntry', False),
    ('/glossary-entries/{id}', 'patch'): (200, 'GlossaryEntry', False),
    ('/glossary-entries/{id}', 'delete'): (204, None, False),
    ('/glossary-entries/import', 'post'): (200, 'GlossaryEntryImportReport', False),
    ('/glossary-entries/import-file', 'post'): (200, 'GlossaryEntryImportReport', False),
    ('/glossary-entries/export', 'get'): (200, 'GlossaryEntry', False),
    ('/glossary-entries/export-file', 'get'): (200, 'GlossaryExportFile', False),
    ('/settings', 'get'): (200, 'Settings', False),
    ('/settings', 'patch'): (200, 'Settings', False),
    ('/permissions', 'get'): (200, 'Permission', True),
    ('/permissions', 'post'): (201, 'Permission', False),
    ('/permissions/{id}', 'delete'): (204, None, False),
}

OPERATION_IDS = {
    ('/formats', 'get'): 'listFormats',
    ('/locales', 'get'): 'listLocales',
    ('/locales/{slug}', 'get'): 'getLocale',
    ('/locales/{slug}/projects', 'get'): 'listLocaleProjects',
    ('/locales/{slug}/projects/progress', 'get'): 'listLocaleProjectProgress',
    ('/projects', 'get'): 'listProjects',
    ('/projects', 'post'): 'createProject',
    ('/projects/{id}', 'get'): 'getProject',
    ('/projects/{id}', 'patch'): 'updateProject',
    ('/projects/{id}', 'delete'): 'deleteProject',
    ('/projects/{id}/branch', 'post'): 'branchProject',
    ('/projects/{id}/import-originals', 'post'): 'importOriginals',
    ('/projects/{id}/import-originals-file', 'post'): 'importOriginalsFile',
    ('/projects/{id}/strings', 'get'): 'listProjectStrings',
    ('/translation-sets', 'get'): 'listTranslationSets',
    ('/translation-sets', 'post'): 'createTranslationSet',
    ('/translation-sets/batch', 'post'): 'batchCreateTranslationSets',
    ('/translation-sets/{id}', 'get'): 'getTranslationSet',
    ('/translation-sets/{id}', 'patch'): 'updateTranslationSet',
    ('/translation-sets/{id}', 'delete'): 'deleteTranslationSet',
    ('/translation-sets/{id}/import', 'post'): 'importTranslations',
    ('/translation-sets/{id}/import-file', 'post'): 'importTranslationsFile',
    ('/translation-sets/{id}/export', 'get'): 'exportTranslationSet',
    ('/translation-sets/{id}/export-file', 'get'): 'getTranslationSetExportFile',
    ('/originals', 'get'): 'listOriginals',
    ('/originals/batch', 'post'): 'batchUpdateOriginals',
    ('/originals/{id}', 'get'): 'getOriginal',
    ('/originals/{id}', 'patch'): 'updateOriginal',
    ('/translations', 'get'): 'listTranslations',
    ('/translations', 'post'): 'createTranslation',
    ('/translations/batch', 'post'): 'batchTranslations',
    ('/translations/{id}', 'get'): 'getTranslation',
    ('/translations/{id}', 'patch'): 'updateTranslation',
    ('/translations/{id}', 'delete'): 'deleteTranslation',
    ('/translations/{id}/warnings/{key}', 'delete'): 'discardTranslationWarning',
    ('/glossaries', 'get'): 'listGlossaries',
    ('/glossaries', 'post'): 'createGlossary',
    ('/glossaries/{id}', 'get'): 'getGlossary',
    ('/glossaries/{id}', 'patch'): 'updateGlossary',
    ('/glossaries/{id}', 'delete'): 'deleteGlossary',
    ('/glossary-entries', 'get'): 'listGlossaryEntries',
    ('/glossary-entries', 'post'): 'createGlossaryEntry',
    ('/glossary-entries/{id}', 'get'): 'getGlossaryEntry',
    ('/glossary-entries/{id}', 'patch'): 'updateGlossaryEntry',
    ('/glossary-entries/{id}', 'delete'): 'deleteGlossaryEntry',
    ('/glossary-entries/import', 'post'): 'importGlossaryEntries',
    ('/glossary-entries/import-file', 'post'): 'importGlossaryEntriesFile',
    ('/glossary-entries/export', 'get'): 'exportGlossaryEntries',
    ('/glossary-entries/export-file', 'get'): 'getGlossaryExportFile',
    ('/settings', 'get'): 'getSettings',
    ('/settings', 'patch'): 'updateSettings',
    ('/permissions', 'get'): 'listPermissions',
    ('/permissions', 'post'): 'createPermission',
    ('/permissions/{id}', 'delete'): 'deletePermission',
}

TAGS = [
    ('/formats', 'Formats'),
    ('/locales', 'Locales'),
    ('/projects', 'Projects'),
    ('/translation-sets', 'Translation sets'),
    ('/originals', 'Originals'),
    ('/translations', 'Translations'),
    ('/glossaries', 'Glossaries'),
    ('/glossary-entries', 'Glossary entries'),
    ('/permissions', 'Permissions'),
    ('/settings', 'Settings'),
]

def tag_for(template):
    for prefix, tag in TAGS:
        if template == prefix or template.startswith(prefix + '/'):
            if template == '/projects/{id}/strings':
                return 'Translations'
            if template.startswith('/locales/'):
                return 'Locales'
            return tag
    raise KeyError(template)

# Authenticated reads; every write is authenticated too. Reads not listed here are public.
AUTHENTICATED_READS = {
    ('/settings', 'get'),
    ('/permissions', 'get'),
}

# The multipart upload endpoints; their `file` argument is not part of the registered args.
# The last item names where the accepted formats come from: the `format` enum of the JSON
# import route that is the file endpoint's twin, so a format a plugin registers (or drops)
# follows into the document, or a literal list when the endpoint has no `format` argument.
MULTIPART = {
    '/projects/{id}/import-originals-file': ('file', 'The originals file, multipart.', ('route', '/projects/{id}/import-originals')),
    '/translation-sets/{id}/import-file': ('file', 'The translations file, multipart.', ('route', '/translation-sets/{id}/import')),
    '/glossary-entries/import-file': ('file', 'The glossary CSV file, multipart.', ('literal', 'csv')),
}

def route_args(template, method):
    """The registered arguments of one operation, as the live route index reports them."""
    for route, defn in discovery['routes'].items():
        if template_of(route) != template:
            continue
        for endpoint in defn['endpoints']:
            if method.upper() in endpoint['methods']:
                args = endpoint['args']
                return {} if isinstance(args, list) else args
    raise SystemExit(f'no route {method.upper()} {template} in the live route index')

def multipart_formats(source):
    kind, value = source
    if kind == 'literal':
        return value
    formats = route_args(value, 'post').get('format', {}).get('enum')
    if not formats:
        raise SystemExit(f'{value} registers no format enum; cannot list the formats of its file twin')
    return ', '.join(formats)

# ---------------------------------------------------------------------------
# README extraction: section summaries and error tables
# ---------------------------------------------------------------------------

readme = (REPO / 'docs/rest-api/README.md').read_text()
sections = re.split(r'^### ', readme, flags=re.M)[1:]

def readme_section(template, method):
    """Find the README section covering (template, method); return its text."""
    method = method.upper()
    for sec in sections:
        heading = sec.split('\n', 1)[0]
        for m in re.finditer(r'`([A-Z]+) (/[^`]+)`', heading):
            h_method, h_path = m.group(1), m.group(2)
            if h_method != method:
                continue
            h_template = re.sub(r'\{(\w+)\}', r'{\1}', h_path)
            if h_template == template:
                return sec
    return None

def section_summary(sec):
    text = sec.split('\n', 1)[1]
    # The summary is the opening prose: stop at the permission block, a bold label
    # (`**Export arguments**`) or a markdown table.
    cut = re.split(r'\*\*Permission:\*\*|^\*\*|^\|', text, maxsplit=1, flags=re.M)[0]
    lines = [ln.strip() for ln in cut.strip().splitlines()]
    summary = ' '.join(lines)
    summary = re.sub(r'\*\*([^*]+)\*\*', r'\1', summary)
    return re.sub(r'\s+', ' ', summary).strip()

def section_errors(sec):
    """(status, code, when) triples from the section's status-code table."""
    out = []
    for line in sec.splitlines():
        m = re.match(r'\| `(\d+)` \| (`[^`]+`|—) \| (.+) \|$', line.strip())
        if not m:
            continue
        status, code, when = m.group(1), m.group(2), m.group(3)
        if code == '—':
            continue  # success rows are curated separately
        out.append((int(status), code.strip('`'), when.strip()))
    return out

# ---------------------------------------------------------------------------
# Schema conversion: JSON Schema draft-04 (as WP serves it) -> OpenAPI 3.0.3
# ---------------------------------------------------------------------------

def to_oas3(node, drop_titles=False):
    if isinstance(node, list):
        return [to_oas3(x) for x in node]
    if not isinstance(node, dict):
        return node
    out = {}
    for key, value in node.items():
        if key == '$schema' or (key == 'context' and isinstance(value, list)):
            continue  # `context` with a list is the WordPress keyword; otherwise it is a property.
        if key == 'readonly':
            key = 'readOnly'
        if key == 'title' and drop_titles:
            continue
        if key == 'required' and isinstance(value, bool):
            continue  # The WordPress argument format; not valid inside a schema property.
        out[key] = to_oas3(value)
    types = out.get('type')
    if isinstance(types, list):
        nullable = 'null' in types
        rest = [t for t in types if t != 'null']
        if len(rest) == 1:
            out['type'] = rest[0]
            if nullable:
                out['nullable'] = True
        elif rest:
            # JSON Schema types can overlap (integer is also number).
            out.pop('type', None)
            out['anyOf'] = [{'type': t, **({'items': {}} if t == 'array' else {})} for t in rest]
            if nullable:
                out['anyOf'].append({'type': 'string', 'nullable': True, 'enum': [None]})
    properties = node.get('properties')
    if isinstance(properties, dict):
        required = set(out.get('required', []))
        required.update(name for name, prop in properties.items()
                        if isinstance(prop, dict) and prop.get('required') is True)
        if required:
            out['required'] = sorted(required)
    return out

def arg_to_schema(arg):
    """A discovery argument -> an OpenAPI schema object."""
    schema = {}
    for key in ('type', 'enum', 'minimum', 'maximum', 'default', 'items', 'minItems', 'maxItems', 'properties', 'additionalProperties'):
        if key in arg and arg[key] is not None:
            schema[key] = arg[key]
    schema = to_oas3(schema)
    if 'description' in arg:
        schema['description'] = arg['description']
    return schema

# ---------------------------------------------------------------------------
# Build the document
# ---------------------------------------------------------------------------

route_pattern = re.compile(r'\(\?P<(\w+)>[^)]*\)')

def template_of(route):
    rel = route[len('/' + NAMESPACE):]
    return route_pattern.sub(lambda m: '{' + m.group(1) + '}', rel)

component_schemas = {}
for title, schema in schemas.items():
    name = SCHEMA_NAMES[title]
    converted = to_oas3(dict(schema), drop_titles=True)
    component_schemas[name] = converted

# The one component the controllers do not register: WordPress builds the error body.
component_schemas['Error'] = {
    'type': 'object',
    'description': 'The WordPress REST error shape. `data` always carries `status`; '
                   'argument errors additionally carry `params` naming the offending arguments.',
    'required': ['code', 'message', 'data'],
    'properties': {
        'code': {'type': 'string', 'description': 'Stable error identifier, `glotpress_` prefixed or a reused WordPress core code.'},
        'message': {'type': 'string', 'description': 'Human readable message.'},
        'data': {
            'type': 'object',
            'properties': {
                'status': {'type': 'integer', 'description': 'The HTTP status the error was served with.'},
                'params': {
                    'anyOf': [{'type': 'object'}, {'type': 'array', 'items': {'type': 'string'}}],
                    'description': 'The offending arguments: keyed by name for `rest_invalid_param`, a list of names for `rest_missing_callback_param`.',
                },
                'details': {'type': 'object', 'description': 'Present for `rest_invalid_param` when an argument fails its schema: the WordPress error behind each entry of `params`.'},
                'json_error_code': {'type': 'integer', 'description': 'Present for `rest_invalid_json`: the PHP JSON error code.'},
                'json_error_message': {'type': 'string', 'description': 'Present for `rest_invalid_json`: the PHP JSON error message.'},
                'messages': {'type': 'array', 'items': {'type': 'string'}, 'description': 'Present for `glotpress_invalid_translation`: every blocking check message.'},
                'project_id': {'type': 'integer', 'description': 'Present when a branch could not be copied completely: the incomplete project.'},
                'counts': {'type': 'object', 'description': 'Present for `glotpress_project_has_children`: sub-project, original, translation set and translation counts.'},
            },
        },
    },
    'example': {'code': 'glotpress_project_not_found', 'message': 'Invalid project ID.', 'data': {'status': 404}},
}

# ---------------------------------------------------------------------------
# Paths
# ---------------------------------------------------------------------------

paths = {}
problems = []

def body_schema(body_args):
    props, required = {}, []
    for name, arg in body_args.items():
        props[name] = arg_to_schema(arg)
        if arg.get('required'):
            required.append(name)
    schema = {'type': 'object', 'properties': props}
    if required:
        schema['required'] = sorted(required)
    return schema

for route, defn in discovery['routes'].items():
    if route == '/' + NAMESPACE:
        continue
    template = template_of(route)
    path_item = {}
    for endpoint in defn['endpoints']:
        for method in endpoint['methods']:
            if method in ('OPTIONS', 'HEAD'):
                continue
            key = (template, method.lower())
            if key not in SUCCESS:
                problems.append(f'no success contract for {key}')
                continue
            status, schema_name, paginated = SUCCESS[key]

            sec = readme_section(template, method.lower())
            if sec is None:
                problems.append(f'no README section for {key}')
                continue
            summary = section_summary(sec)
            first_sentence = re.split(r'(?<=[.:])\s', summary, maxsplit=1)[0]

            args = endpoint['args']
            if isinstance(args, list):
                args = {}
            # In route-pattern order, deduplicated: parameter order must be stable
            # across runs of the generator.
            path_names = list(dict.fromkeys(route_pattern.findall(route)))
            op = {
                'tags': [tag_for(template)],
                'summary': first_sentence,
                'description': summary,
                'operationId': OPERATION_IDS[key],
            }
            if method == 'GET' and key not in AUTHENTICATED_READS:
                op['security'] = []
            else:
                op['security'] = [{'applicationPassword': []}, {'cookieNonce': []}]

            # Parameters: path arguments first, then query arguments for reads.
            params = []
            for name in path_names:
                spec = arg_to_schema(args.get(name, {'type': 'string'}))
                description = args.get(name, {}).get('description', '')
                spec.pop('description', None)
                params.append({
                    'name': name,
                    'in': 'path',
                    'required': True,
                    'description': description,
                    'schema': spec,
                })
            body_args = {k: v for k, v in args.items() if k not in path_names}

            if method in ('GET', 'DELETE'):
                for name, arg in body_args.items():
                    if name in ('page', 'per_page', 'offset') and method == 'GET':
                        params.append({'$ref': f'#/components/parameters/{name}'})
                        continue
                    param = {
                        'name': name,
                        'in': 'query',
                        'required': bool(arg.get('required')),
                        'description': arg.get('description', ''),
                        'schema': arg_to_schema(arg),
                    }
                    if param['schema'].get('description') == param['description']:
                        param['schema'].pop('description', None)
                    if param['schema'].get('type') == 'array':
                        param['style'] = 'form'
                        param['explode'] = False
                    params.append(param)
                if method == 'DELETE' and body_args:
                    op['requestBody'] = {
                        'required': True,
                        'content': {'application/json': {
                            'schema': body_schema(body_args),
                        }},
                    }
            else:
                if template in MULTIPART:
                    file_name, file_desc, file_formats = MULTIPART[template]
                    file_formats = multipart_formats(file_formats)
                    props = {file_name: {'type': 'string', 'format': 'binary', 'description': file_desc + ' Formats: ' + file_formats + '.'}}
                    required = [file_name]
                    for name, arg in body_args.items():
                        props[name] = arg_to_schema(arg)
                        if arg.get('required'):
                            required.append(name)
                    op['requestBody'] = {
                        'required': True,
                        'content': {'multipart/form-data': {'schema': {'type': 'object', 'required': required, 'properties': props}}},
                    }
                else:
                    op['requestBody'] = {
                        'required': True,
                        'content': {'application/json': {'schema': body_schema(body_args)}},
                    }
            if params:
                op['parameters'] = params

            responses = {}
            if status == 204:
                responses['204'] = {'description': 'Success. The resource was deleted; the response has no body.'}
            else:
                resp = {'description': 'Success.'}
                if schema_name:
                    resp['content'] = {'application/json': {'schema': {'$ref': f'#/components/schemas/{schema_name}'}}}
                    if paginated or key in {('/translation-sets/{id}/export', 'get'), ('/glossary-entries/export', 'get')}:
                        resp['content']['application/json']['schema'] = {
                            'type': 'array', 'items': {'$ref': f'#/components/schemas/{schema_name}'}
                        }
                headers = {}
                if paginated:
                    headers = {
                        'X-WP-Total': {'$ref': '#/components/headers/X-WP-Total'},
                        'X-WP-TotalPages': {'$ref': '#/components/headers/X-WP-TotalPages'},
                        'Link': {'$ref': '#/components/headers/Link'},
                    }
                if status == 201:
                    headers['Location'] = {'$ref': '#/components/headers/Location'}
                if headers:
                    resp['headers'] = headers
                responses[str(status)] = resp

            by_status = {}
            for err_status, code, when in section_errors(sec):
                by_status.setdefault(err_status, []).append((code, when))
            for err_status, entries in sorted(by_status.items()):
                desc = 'Error. ' + '; '.join(f'`{code}`: {when}' for code, when in entries)
                responses[str(err_status)] = {
                    'description': desc,
                    'content': {'application/json': {'schema': {'$ref': '#/components/schemas/Error'}}},
                }
            op['responses'] = responses
            path_item[method.lower()] = op
    paths[template] = path_item

if problems:
    print('PROBLEMS:', *problems, sep='\n  ')
    sys.exit(1)

op_count = sum(1 for item in paths.values() for m in item)
assert op_count == len(SUCCESS) == len(OPERATION_IDS), (op_count, len(SUCCESS), len(OPERATION_IDS))

# ---------------------------------------------------------------------------
# Assemble
# ---------------------------------------------------------------------------

info_description = """The GlotPress translation tool as JSON over the WordPress REST API.
Every route lives under `/wp-json/glotpress/v1`; only numeric IDs are addressable.

Authentication is WordPress': cookie plus `X-WP-Nonce` header, or an Application
Password sent as HTTP basic auth. The two failure cases are split: an
unauthenticated caller receives `401 rest_forbidden`, an authenticated caller
without the GlotPress permission receives `403 glotpress_forbidden`. The
self-scoped `/settings` pair follows the WordPress convention instead and answers
`401 rest_not_logged_in`.

Success responses are bare objects or arrays. Collections report their totals in
the `X-WP-Total` and `X-WP-TotalPages` headers and paginate through the RFC 5988
`Link` header when the request is paged by `page` (the default; a request that uses
`offset` gets no `Link` header); `per_page` defaults to 10 and is capped at 100.
`page` and `offset` describe the same thing and cannot be combined.

Errors use the WordPress error shape: `{ code, message, data: { status } }` with
stable, `glotpress_`-prefixed codes. Originals with priority -2 (hidden) are
omitted from collections and answer `404` on item routes for callers who cannot
write to the project. The `export-file` endpoints return the URL of the legacy
non-REST download route, which stays alive for them."""

spec = {
    'openapi': '3.0.3',
    'info': {
        'title': 'GlotPress REST API',
        'version': '1.0.0',
        'description': info_description,
    },
    'servers': [{'url': 'https://example.com/wp-json/glotpress/v1', 'description': 'The WordPress site GlotPress runs on.'}],
    'tags': [{'name': name, 'description': desc} for name, desc in [
        ('Formats', 'The import and export file formats.'),
        ('Locales', 'The locale registry and per-locale project views.'),
        ('Projects', 'Projects, including branching and originals imports.'),
        ('Translation sets', 'Translation sets, their imports and exports.'),
        ('Originals', 'Source strings and their priorities.'),
        ('Translations', 'Translations and the project strings collection.'),
        ('Glossaries', 'Glossaries.'),
        ('Glossary entries', 'Glossary entries, their imports and exports.'),
        ('Permissions', 'GlotPress permission grants.'),
        ('Settings', 'The calling user\'s editor settings.'),
    ]],
    'security': [{'applicationPassword': []}, {'cookieNonce': []}],
    'paths': paths,
    'components': {
        'securitySchemes': {
            'applicationPassword': {
                'type': 'http',
                'scheme': 'basic',
                'description': 'A WordPress Application Password (available in WordPress 5.6 and later) of a user with the '
                               'matching GlotPress right. Every write endpoint accepts it.',
            },
            'cookieNonce': {
                'type': 'apiKey',
                'in': 'header',
                'name': 'X-WP-Nonce',
                'description': 'WordPress cookie authentication: the logged-in cookie '
                               'plus the `wp_rest` nonce, taken from the site. Browser '
                               'clients get both automatically.',
            },
        },
        'parameters': {
            'page': {
                'name': 'page', 'in': 'query', 'required': False,
                'description': 'Current page of the collection.',
                'schema': {'type': 'integer', 'default': 1, 'minimum': 1},
            },
            'per_page': {
                'name': 'per_page', 'in': 'query', 'required': False,
                'description': 'Maximum number of items to be returned in result set.',
                'schema': {'type': 'integer', 'default': 10, 'minimum': 1, 'maximum': 100},
            },
            'offset': {
                'name': 'offset', 'in': 'query', 'required': False,
                'description': 'Number of items to skip before returning results. Cannot be combined with `page`.',
                'schema': {'type': 'integer', 'minimum': 0},
            },
        },
        'headers': {
            'X-WP-Total': {
                'description': 'Total number of items matching the query, not only this page.',
                'schema': {'type': 'integer'},
            },
            'X-WP-TotalPages': {
                'description': 'Total number of pages the collection spans.',
                'schema': {'type': 'integer'},
            },
            'Link': {
                'description': 'RFC 5988 pagination links: `first`, `prev`, `next` and `last` where they exist. The URLs keep the request\'s filters. Present when the request is paged by `page` (the default) and at least one link applies: a request that uses `offset` gets no `Link` header, and neither does a single-page collection.',
                'schema': {'type': 'string'},
            },
            'Location': {
                'description': 'The URL of the created resource.',
                'schema': {'type': 'string'},
            },
        },
        'schemas': component_schemas,
    },
}

class Dumper(yaml.SafeDumper):
    pass

def str_presenter(dumper, data):
    if '\n' in data:
        return dumper.represent_scalar('tag:yaml.org,2002:str', data, style='|')
    return dumper.represent_scalar('tag:yaml.org,2002:str', data)

Dumper.add_representer(str, str_presenter)

text = yaml.dump(spec, Dumper=Dumper, sort_keys=False, default_flow_style=False, width=1 << 30, allow_unicode=True)
OUT.write_text('# GlotPress REST API — OpenAPI 3.0.3 contract\n'
               '#\n'
               '# Generated from the live route index, the per-route schemas and\n'
               '# docs/rest-api/README.md. A PHPUnit contract test keeps this file in\n'
               '# sync with the registered routes.\n\n' + text)
print(f'wrote {OUT} ({len(text.splitlines())} lines, {op_count} operations, {len(component_schemas)} schemas)')
