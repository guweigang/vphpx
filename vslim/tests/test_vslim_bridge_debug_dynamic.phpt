--TEST--
Bridge debug settings change across dispatches and inside PHP callbacks
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
$first = sys_get_temp_dir() . '/vslim-debug-first-' . getmypid() . '.log';
$second = sys_get_temp_dir() . '/vslim-debug-second-' . getmypid() . '.log';
@unlink($first); @unlink($second);
putenv('VSLIM_CLI_DEBUG=');
putenv('VSLIM_CLI_DEBUG_FILE=');
$app = new VSlim\App();
$app->get('/switch/:id', static function ($request) use ($second) {
    putenv('VSLIM_CLI_DEBUG_FILE=' . $second);
    $request->getAttribute('id');
    clearstatcache(true, $second);
    if (!is_file($second) || !str_contains(file_get_contents($second), '[vphp-')) {
        throw new RuntimeException('debug did not switch on inside callback');
    }
    putenv('VSLIM_CLI_DEBUG_FILE=');
    $before = filesize($second);
    $request->getAttribute('id');
    clearstatcache(true, $second);
    if (filesize($second) !== $before) throw new RuntimeException('debug did not switch off inside callback');
    return new VSlim\VHttpd\Response(200, 'ok', 'text/plain');
});
putenv('VSLIM_CLI_DEBUG_FILE=' . $first);
$response = $app->dispatch('GET', '/switch/42');
if ($response->body !== 'ok' || !str_contains(file_get_contents($first), '[vphp-')) {
    throw new RuntimeException('debug did not switch on before dispatch');
}
$size = filesize($first);
$app->dispatch('GET', '/switch/43');
clearstatcache(true, $first);
if (filesize($first) !== $size) throw new RuntimeException('old debug path was used after switching');
@unlink($first); @unlink($second);
$app->get('/enable-debug', static function () use ($second) {
    putenv('VSLIM_CLI_DEBUG_FILE=' . $second);
    return 'enabled';
});
if ($app->dispatch('GET', '/enable-debug')->body !== 'enabled'
    || !str_contains(file_get_contents($second), '[vslim-cli-debug] kernel.after_dispatch')) {
    throw new RuntimeException('VSlim did not see debug enabled by the route handler');
}
@unlink($second);
putenv('VSLIM_CLI_DEBUG_FILE');
putenv('VSLIM_CLI_DEBUG');
$envFile = sys_get_temp_dir() . '/vslim-debug-env-' . getmypid();
file_put_contents($envFile, 'VSLIM_CLI_DEBUG_FILE=' . $first . "\n");
VSlim\EnvLoader::load($envFile);
if (!is_file($first) || !str_contains(file_get_contents($first), '[vphp-')) {
    throw new RuntimeException('native environment loader did not enable bridge debug');
}
putenv('VSLIM_CLI_DEBUG_FILE');
@unlink($first); @unlink($envFile);
echo "dynamic-ok\n";
?>
--EXPECT--
dynamic-ok
