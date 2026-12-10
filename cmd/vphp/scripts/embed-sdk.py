import json
import pathlib
import sys

root = pathlib.Path(sys.argv[1])
files = {}
for path in sorted(root.rglob('*')):
    relative = path.relative_to(root)
    if any(part.startswith('.') or part in ('compiler', 'docs', 'assets', 'tests') for part in relative.parts):
        continue
    if path.is_file() and not path.name.endswith('_test.v') and (
        path.suffix in ('.v', '.c', '.h', '.php') or path.name == 'v.mod'
    ):
        files[relative.as_posix()] = path.read_text(encoding='utf-8')
# Application compilation is owned by the CLI; ship the sources it consumes.
repo = root.parent
files['app-build/image-builder.php'] = (repo / 'cmd/vphp/assets/image-builder.php').read_text(encoding='utf-8')
files['app-build/embedded-build.php'] = (repo / 'cmd/vphp/assets/embedded-build.php').read_text(encoding='utf-8')
server = repo / 'cmd/vphp/runtime'
for path in sorted(server.rglob('*')):
    relative = path.relative_to(server)
    if any(part.startswith('.') or part in ('tests', 'examples') for part in relative.parts):
        continue
    if not path.is_file() or path.name.endswith('_test.v'):
        continue
    if relative.as_posix() not in ('build.v', 'v.mod') and relative.parts[0] not in ('src', 'runtime', 'cmd'):
        continue
    if path.suffix in ('.v', '.h', '.c', '.json') or path.name == 'v.mod':
        files['app-build/server/' + relative.as_posix()] = path.read_text(encoding='utf-8')

pathlib.Path(sys.argv[2]).write_text(json.dumps(files, ensure_ascii=False), encoding='utf-8')
