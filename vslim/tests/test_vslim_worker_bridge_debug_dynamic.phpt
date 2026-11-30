--TEST--
Persistent worker observes bridge debug putenv changes across requests
--SKIPIF--
<?php
if (!extension_loaded('vslim')) die('skip VSlim extension required');
if (getenv('CODEX_SANDBOX_NETWORK_DISABLED') === '1') die('skip local sockets unavailable');
$root = getenv('VHTTPD_ROOT') ?: dirname(__DIR__, 3) . '/vhttpd';
if (!is_file($root . '/php/package/bin/vphp-worker')) die('skip vhttpd PHP worker unavailable');
?>
--FILE--
<?php
require_once __DIR__ . '/worker_wire_fixture.php';
$path = sys_get_temp_dir() . '/vslim-worker-debug-' . getmypid() . '.log';
@unlink($path);
putenv('VSLIM_CLI_DEBUG=');
putenv('VSLIM_CLI_DEBUG_FILE=');
putenv('VSLIM_TEST_DEBUG_LOG=' . $path);
$worker = new WorkerWireFixture(__DIR__ . '/fixtures/vslim_worker_debug_app.php');
$request = static fn (string $route) => $worker->request(['method' => 'GET', 'path' => $route, 'headers' => [], 'body' => '']);
$on = $request('/on/42');
clearstatcache(true, $path);
if (($on['status'] ?? 0) !== 200 || !is_file($path) || !str_contains(file_get_contents($path), '[vphp-')) {
    throw new RuntimeException('worker failed to enable debug');
}
$off = $request('/off/42');
clearstatcache(true, $path);
$offSize = filesize($path);
$noop = $request('/noop/42');
clearstatcache(true, $path);
if ($offSize !== filesize($path)) throw new RuntimeException('worker failed to disable debug');
$again = $request('/on/42');
clearstatcache(true, $path);
if (filesize($path) <= $offSize) throw new RuntimeException('worker failed to re-enable debug');
if ($on['body'] !== $off['body'] || $on['body'] !== $noop['body'] || $on['body'] !== $again['body']) {
    throw new RuntimeException('worker process changed');
}
$worker->close();
putenv('VSLIM_TEST_DEBUG_LOG');
@unlink($path);
echo "worker-debug-ok\n";
?>
--EXPECT--
worker-debug-ok
