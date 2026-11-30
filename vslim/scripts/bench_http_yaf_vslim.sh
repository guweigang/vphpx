#!/bin/sh
# Usage: sh bench_http_yaf_vslim.sh <yaf|vslim> <extension.so> [none|passthrough|mutate|native] [jit|nojit]
set -eu
framework=$1
extension=$2
middleware=${3:-none}
jit=${4:-nojit}
case "$framework" in yaf|vslim) ;; *) echo 'invalid framework' >&2; exit 2;; esac
case "$middleware" in none|passthrough|mutate|native) ;; *) echo 'invalid middleware' >&2; exit 2;; esac
case "$jit" in jit) jit_option=1255;; nojit) jit_option=disable;; *) echo 'invalid JIT setting' >&2; exit 2;; esac
script_dir=$(CDPATH='' cd "$(dirname "$0")" && pwd)
port=${BENCH_PORT:-19897}
log=$(mktemp "${TMPDIR:-/tmp}/vslim-http-bench.XXXXXX")
wrk_log=$(mktemp "${TMPDIR:-/tmp}/vslim-wrk-bench.XXXXXX")
BENCH_FRAMEWORK="$framework" BENCH_MIDDLEWARE="$middleware" php \
    -d opcache.enable_cli=1 -d opcache.jit_buffer_size=64M -d "opcache.jit=$jit_option" \
    -d "extension=$extension" -S "127.0.0.1:$port" "$script_dir/bench_http_yaf_vslim.php" >"$log" 2>&1 &
pid=$!
cleanup() { kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; rm -f "$log" "$wrk_log"; }
trap cleanup EXIT HUP INT TERM
ready=0
for _ in 1 2 3 4 5 6 7 8 9 10; do
    if body=$(curl -fsS "http://127.0.0.1:$port/users/42/posts/99" 2>/dev/null); then ready=1; break; fi
    sleep 1
done
if [ "$ready" != 1 ] || [ "$body" != '{"user":"42","post":"99"}' ]; then
    cat "$log" >&2
    echo "unexpected benchmark response: ${body:-<none>}" >&2
    exit 1
fi
printf 'framework=%s middleware=%s jit=%s\n' "$framework" "$middleware" "$jit"
wrk -t2 -c8 -d"${BENCH_DURATION:-10s}" --latency "http://127.0.0.1:$port/users/42/posts/99" >"$wrk_log"
cat "$wrk_log"
if grep -Eq 'Socket errors:|Non-2xx or 3xx responses:' "$wrk_log"; then
    echo 'Invalid benchmark: wrk reported socket or HTTP errors' >&2
    exit 1
fi
