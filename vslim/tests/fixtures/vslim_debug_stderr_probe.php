<?php
require __DIR__ . '/vslim_envelope_map_fixture.php';
putenv('VSLIM_CLI_DEBUG_FILE=');
putenv('VSLIM_CLI_DEBUG=');
$app = new VSlim\App();
$app->get('/ping', static fn () => new VSlim\VHttpd\Response(200, 'ok', 'text/plain'));
fwrite(STDERR, "debug-off-start\n");
$app->dispatch('GET', '/ping');
fwrite(STDERR, "debug-on-start\n");
putenv('VSLIM_CLI_DEBUG=1');
$app->dispatch('GET', '/ping');
fwrite(STDERR, "debug-mixed-case\n");
putenv('VSLIM_CLI_DEBUG=  YeS  ');
$app->dispatch('GET', '/ping');
fwrite(STDERR, "debug-off-again\n");
putenv('VSLIM_CLI_DEBUG=');
$app->dispatch('GET', '/ping');
fwrite(STDERR, "debug-end\n");
