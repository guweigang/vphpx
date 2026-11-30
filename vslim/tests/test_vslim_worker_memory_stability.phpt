--TEST--
Persistent vhttpd worker releases dispatch responses across requests with and without PSR-15 middleware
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
foreach ([[0, false], [3, false], [3, true]] as [$layers, $native]) {
    putenv('VSLIM_TEST_MEMORY_LAYERS=' . $layers);
    putenv('VSLIM_TEST_MEMORY_NATIVE=' . ($native ? '1' : '0'));
    $worker = new WorkerWireFixture(__DIR__ . '/fixtures/vslim_worker_memory_app.php');
    $request = ['method' => 'GET', 'path' => '/work/42', 'body' => '', 'headers' => ['x-trace-id' => 'memory-test']];
    for ($i = 0; $i < 1200; $i++) {
        $response = $worker->request($request);
        if (($response['status'] ?? 0) !== 200 || ($response['body'] ?? '') !== '42') throw new RuntimeException('Bad worker response');
        if ($i === 199) {
            $baseline = json_decode($worker->request(['method' => 'GET', 'path' => '/stats'])['body'], true, flags: JSON_THROW_ON_ERROR);
        }
    }
    $after = json_decode($worker->request(['method' => 'GET', 'path' => '/stats'])['body'], true, flags: JSON_THROW_ON_ERROR);
    if ($baseline['pid'] !== $after['pid']) throw new RuntimeException('Worker process changed');
    if ($after['php'] - $baseline['php'] > 256 * 1024) throw new RuntimeException('Persistent worker retained PHP heap');
    $worker->close();
    echo $native ? "stable:native\n" : "stable:$layers\n";
}
putenv('VSLIM_TEST_MEMORY_LAYERS');
putenv('VSLIM_TEST_MEMORY_NATIVE');
?>
--EXPECT--
stable:0
stable:3
stable:native
