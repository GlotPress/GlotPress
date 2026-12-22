"""Compares the three descriptions of the REST contract.

  code      the route definitions and item schemas the controllers register (dump-code.php)
  wp-json   the route index and the OPTIONS responses the site serves over HTTP
  openapi   docs/rest-api/openapi.yaml

Each is read on its own and reduced to the same facts, so none is checked against itself. The
normalisation is deliberately separate from bin/openapi-generate.py: a generator mistake shows
up as a difference here. Exits 1 and lists every difference when they disagree.
"""
import json
import re
import sys
import urllib.request

import yaml

code_path, site, openapi_path = sys.argv[1:4]
NAMESPACE = 'glotpress/v1'
KEYWORDS = ('enum', 'default', 'minimum', 'maximum', 'minItems', 'maxItems', 'format', 'pattern', 'description')
GROUP = re.compile(r'\(\?P<(\w+)>[^)]*\)')
SAMPLE = {'slug': 'de', 'id': '1', 'key': 'sample'}


def fetch(path, method='GET'):
    with urllib.request.urlopen(urllib.request.Request(site + path, method=method)) as response:
        return json.load(response)


def template(route):
    return GROUP.sub(lambda m: '{' + m.group(1) + '}', route[len('/' + NAMESPACE):])


def types_of(schema):
    types = schema.get('type', [])
    types = {types} if isinstance(types, str) else set(types)
    for option in schema.get('anyOf', []):
        types |= {'null'} if option.get('enum') == [None] else types_of(option)
    if schema.get('nullable'):
        types.add('null')
    return types


def facts(schema, doc=None):
    """The contract of one value, the same whichever dialect describes it."""
    schema = dict(schema or {})
    if doc:
        for ref in [schema.pop('$ref', None)] + [part.get('$ref') for part in schema.pop('allOf', [])]:
            if ref:
                node = doc
                for part in ref.lstrip('#/').split('/'):
                    node = node[part]
                schema = {**node, **schema}
    out = {'type': sorted(types_of(schema))}
    for key in KEYWORDS:
        if schema.get(key) is not None:
            out[key] = schema[key]
    if schema.get('additionalProperties') is False:
        out['additionalProperties'] = False
    if schema.get('readonly') or schema.get('readOnly'):
        out['readonly'] = True
    if schema.get('items'):
        out['items'] = facts(schema['items'], doc)
    properties = schema.get('properties') or {}
    if properties:
        listed = schema.get('required')
        required = set(listed if isinstance(listed, list) else [])
        required |= {n for n, p in properties.items() if p.get('required') is True}
        out['properties'] = {n: facts(p, doc) for n, p in properties.items()}
        out['required'] = sorted(required)
    return out


def argument(schema, required):
    return {**facts(schema), 'is_required': bool(required)}


def from_wordpress(routes):
    """Facts by operation from route definitions; `routes` maps a route to methods -> args."""
    out = {}
    for route, operations in routes.items():
        path_names = GROUP.findall(route)
        for method, args in operations.items():
            if method in ('OPTIONS', 'HEAD'):
                continue
            entry = {}
            for name, arg in dict(args or {}).items():
                entry[name] = argument(arg, arg.get('required') or name in path_names)
            for name in path_names:
                entry.setdefault(name, {'type': ['string'], 'is_required': True})
            out[f'{method} {template(route)}'] = entry
    return out


# --- code ---------------------------------------------------------------------------------
code = json.load(open(code_path))
code_ops = from_wordpress({r: d['operations'] for r, d in code.items()})
code_schemas = {template(r): facts(d['schema']) for r, d in code.items() if d['schema']}

# --- wp-json ------------------------------------------------------------------------------
index = fetch('/wp-json/' + NAMESPACE)['routes']
index.pop('/' + NAMESPACE)
json_ops = from_wordpress({
    route: {m: e['args'] for e in definition['endpoints'] for m in e['methods']}
    for route, definition in index.items()
})
json_schemas = {}
for route in index:
    path = GROUP.sub(lambda m: SAMPLE[m.group(1)], route)
    schema = fetch('/wp-json' + path, 'OPTIONS').get('schema')
    if schema:
        json_schemas[template(route)] = facts(schema)

# --- openapi ------------------------------------------------------------------------------
doc = yaml.safe_load(open(openapi_path))
api_ops, api_schemas, uploads = {}, {}, []
for path, item in doc['paths'].items():
    for method, op in item.items():
        entry = {}
        for parameter in op.get('parameters', []):
            if '$ref' in parameter:
                parameter = doc['components']['parameters'][parameter['$ref'].rsplit('/', 1)[1]]
            schema = dict(parameter['schema'])
            if parameter.get('description'):
                schema['description'] = parameter['description']
            entry[parameter['name']] = argument(schema, parameter.get('required'))
        for kind, content in op.get('requestBody', {}).get('content', {}).items():
            schema = content['schema']
            for name, prop in schema.get('properties', {}).items():
                if kind == 'multipart/form-data' and prop.get('format') == 'binary':
                    uploads.append(f'{method.upper()} {path}')  # An upload is not a WordPress argument.
                    continue
                entry[name] = argument(prop, name in schema.get('required', []))
        api_ops[f'{method.upper()} {path}'] = entry
        for status, response in op['responses'].items():
            if str(status) in ('200', '201') and 'content' in response:
                body = response['content']['application/json']['schema']
                body = body['items'] if body.get('type') == 'array' else body
                found = facts(body, doc)
                known = api_schemas.setdefault(path, found)
                if known != found:
                    api_schemas[path] = {'conflict': 'operations of this path document different bodies'}

# WordPress needs a schema on every route; one whose operations answer 204 documents no body.
bodiless = set(code_schemas) - {p for p, item in doc['paths'].items() if set(item) - {'delete'}} - set(api_schemas)
for path in bodiless:
    code_schemas.pop(path)
    json_schemas.pop(path, None)

# --- compare ------------------------------------------------------------------------------
differences = []


def compare(where, left_name, left, right_name, right):
    if isinstance(left, dict) and isinstance(right, dict):
        for key in sorted(set(left) | set(right), key=str):
            if key not in left:
                differences.append(f'{where}.{key}: only in {right_name}')
            elif key not in right:
                differences.append(f'{where}.{key}: only in {left_name}')
            else:
                compare(f'{where}.{key}', left_name, left[key], right_name, right[key])
    elif left != right:
        differences.append(f'{where}: {left_name}={left!r} {right_name}={right!r}')


compare('operation', 'code', code_ops, 'wp-json', json_ops)
compare('operation', 'code', code_ops, 'openapi', api_ops)
compare('schema', 'code', code_schemas, 'wp-json', json_schemas)
compare('schema', 'code', code_schemas, 'openapi', api_schemas)

arguments = sum(len(a) for a in code_ops.values())
print(f'Compared {len(code_ops)} operations, {arguments} arguments and {len(code_schemas)} response schemas '
      f'across code, wp-json and openapi ({len(uploads)} upload endpoints).')
if differences:
    print(f'{len(differences)} differences:')
    print('\n'.join('  ' + d for d in differences))
    sys.exit(1)
print('All three agree.')
