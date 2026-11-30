--TEST--
Bridge debug flag dynamically enables and disables stderr output
--SKIPIF--
<?php
if (!extension_loaded('vslim')) die('skip VSlim extension required');
if (PHP_OS_FAMILY === 'Windows' || !function_exists('proc_open')) die('skip child process unavailable');
?>
--FILE--
<?php
$cmd = [PHP_BINARY, '-n', '-d', 'extension=' . dirname(__DIR__) . '/vslim.so', __DIR__ . '/fixtures/vslim_debug_stderr_probe.php'];
$stderrFile = tempnam(sys_get_temp_dir(), 'vslim-stderr-');
$process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $stderrFile, 'w']], $pipes);
if (!is_resource($process)) throw new RuntimeException('failed to start child');
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
if (proc_close($process) !== 0 || $stdout !== '') throw new RuntimeException('child failed');
$stderr = file_get_contents($stderrFile);
unlink($stderrFile);
$start = strpos($stderr, "debug-off-start\n");
$on = strpos($stderr, "debug-on-start\n");
$mixed = strpos($stderr, "debug-mixed-case\n");
$off = strpos($stderr, "debug-off-again\n");
$end = strpos($stderr, "debug-end\n");
if ($start === false || $on === false || $off === false || $end === false || !($start < $on && $on < $off && $off < $end)) {
    throw new RuntimeException('missing markers');
}
if (str_contains(substr($stderr, $start, $on - $start), '[vphp-')
    || !str_contains(substr($stderr, $on, $off - $on), '[vphp-')
    || str_contains(substr($stderr, $off, $end - $off), '[vphp-')) {
    throw new RuntimeException('debug flag changed incorrectly');
}
if ($mixed === false || !($on < $mixed && $mixed < $off)
    || !str_contains(substr($stderr, $mixed, $off - $mixed), '[vslim-cli-debug]')
    || str_contains(substr($stderr, $off, $end - $off), '[vslim-cli-debug]')) {
    throw new RuntimeException('framework debug did not preserve mixed case or disabled behavior');
}
echo "stderr-toggle-ok\n";
?>
--EXPECT--
stderr-toggle-ok
