<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    require __DIR__ . '/verify.php';
    echo 'ok';
    return;
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException("Cannot reserve test port: $error");
$address = stream_socket_get_name($socket, false);
fclose($socket);
$extension = $argv[1];
$process = proc_open([
    PHP_BINARY, '-d', "extension=$extension", '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.jit_buffer_size=32M', '-d', 'opcache.jit=1255',
    '-S', $address, __FILE__,
], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
if (!is_resource($process)) throw new RuntimeException('Cannot start PHP test server');
try {
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $probe = @stream_socket_client("tcp://$address", $errno, $error, 0.1);
        if ($probe) { fclose($probe); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('PHP test server did not start');
    for ($i = 0; $i < 2; $i++) {
        if (file_get_contents("http://$address/") !== 'ok') {
            throw new RuntimeException('Property hook failed across HTTP requests');
        }
    }
} finally {
    proc_terminate($process);
    proc_close($process);
}
