#!/bin/sh
set -eu
cli=$1
repo=$(CDPATH='' cd "$(dirname "$0")/../../.." && pwd -P)
# Keep the historical deterministic image and exclusion regressions in the CLI entry.
VPHP_TEST_BINARY="$cli" VPHP_V=/missing-v-for-image-builds VPHP_CC=/missing-cc-for-image-builds \
    "${VPHP_PHP:-php}" "$repo/vphptest/run-tests.php" -q --artifact-prefix ".vphp-application-$$-" \
    "$repo/cmd/vphp/tests/application_image.phpt"
tmp=$(mktemp -d "${TMPDIR:-/tmp}/vphp-application.XXXXXX")
cleanup() {
    status=$?
    if [ "$status" -eq 0 ]; then rm -rf "$tmp"; else echo "Application test artifacts: $tmp" >&2; fi
}
trap cleanup 0
app="$tmp/PHP Application"
mkdir -p "$app/public"
printf '%s\n' '{"name":"probe/app","require":{"ext-json":"*"}}' > "$app/composer.json"
cat > "$app/public/index.php" <<'PHP'
<?php
header('Content-Type: application/json');
echo json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'path' => $_SERVER['REQUEST_URI'], 'input' => file_get_contents('php://input')]);
PHP
printf '%s\n' 'static-payload' > "$app/public/probe.txt"
cat > "$app/vslim.yaml" <<'YAML'
server:
  host: 127.0.0.1
  port: 8088
  workers: 1
  php_lanes: 1
routes:
  - match: /probe.txt
    mode: static
    root: public
  - match: /*
    mode: embed_php
    root: public
    entry: public/index.php
YAML
# Always exercise extraction from the downloaded binary, including outside a checkout.
# The missing SDK stops before V compilation, after image assembly and profile lookup.
printf '%s\n' dummy > "$tmp/extension.so"
if "$cli" build "$app" --runtime=embedded --allow-missing-vendor \
    --extension="$tmp/extension.so" --embed-prefix="$tmp/missing-sdk" \
    --link-mode=shared --output="$tmp/missing-app" > "$tmp/missing.log" 2>&1; then
    echo 'embedded build unexpectedly accepted a missing SDK' >&2
    exit 1
fi
grep -q 'shared PHP embed library not found' "$tmp/missing.log"
test -f "$tmp/missing-app.vslim-app"
test -f "$tmp/missing-app.manifest.json"
test ! -f "$tmp/missing-app"
python3 - "$tmp/missing-app.vslim-app" <<'PYZIP'
import sys, zipfile
with zipfile.ZipFile(sys.argv[1]) as image:
    assert b"REQUEST_METHOD" in image.read('public/index.php')
    assert image.read('public/probe.txt') == b'static-payload\n'
PYZIP
if [ -z "${VPHP_TEST_EMBED_PREFIX:-}" ]; then
    echo 'Embedded asset smoke passed (set VPHP_TEST_EMBED_PREFIX and VPHP_TEST_APP_EXTENSION for HTTP regression)'
    exit 0
fi
: "${VPHP_TEST_APP_EXTENSION:?Matching ZTS application extension required}"
"$cli" build "$app" --runtime=embedded --allow-missing-vendor \
    --embed-prefix="$VPHP_TEST_EMBED_PREFIX" --extension="$VPHP_TEST_APP_EXTENSION" \
    --link-mode=shared --output="$tmp/native-app"
# Hide the source application: requests must use the executable's embedded image.
mv "$app" "$tmp/Hidden Sources"
python3 - "$tmp/native-app" "$tmp" <<'PY'
import json, os, pathlib, socket, subprocess, sys, time, urllib.request
binary, tmp = sys.argv[1:]
urllib.request.install_opener(urllib.request.build_opener(urllib.request.ProxyHandler({})))
audit = json.loads(pathlib.Path(binary + '.runtime.json').read_text())
assert audit['link_mode'] == 'shared' and not audit['self_contained']
assert 'json' in audit['required_extensions']
with socket.socket() as sock:
    sock.bind(('127.0.0.1', 0))
    port = sock.getsockname()[1]
env = dict(os.environ, VPHP_APP_CACHE=tmp + '/cache', VPHP_SERVER_PORT=str(port))
with open(tmp + '/server.log', 'w+') as log:
    process = subprocess.Popen([binary], cwd=tmp, env=env, stdout=log, stderr=log)
    try:
        base = 'http://127.0.0.1:' + str(port)
        for attempt in range(100):
            try:
                with urllib.request.urlopen(base + '/health', timeout=1) as response:
                    assert json.load(response) == {'method':'GET', 'path':'/health', 'input':''}
                break
            except urllib.error.HTTPError as error:
                raise AssertionError(f'HTTP {error.code}: {error.read()!r}') from error
            except OSError:
                if process.poll() is not None:
                    log.seek(0)
                    raise AssertionError(log.read())
                time.sleep(.1)
        else:
            log.seek(0)
            raise AssertionError('runtime did not start: ' + log.read())
        request = urllib.request.Request(base + '/echo?q=1', data=b'payload', method='POST')
        with urllib.request.urlopen(request, timeout=3) as response:
            assert json.load(response) == {'method':'POST', 'path':'/echo?q=1', 'input':'payload'}
        with urllib.request.urlopen(base + '/probe.txt', timeout=3) as response:
            assert response.read() == b'static-payload\n'
        with urllib.request.urlopen(base + '/after', timeout=3) as response:
            assert json.load(response)['path'] == '/after'
    finally:
        process.terminate()
        process.wait(timeout=10)
print('Embedded executable HTTP regression passed')
PY
