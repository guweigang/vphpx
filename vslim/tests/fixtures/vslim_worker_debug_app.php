<?php
require_once __DIR__ . '/vslim_envelope_map_fixture.php';
$app = new VSlim\App();
$app->get('/on/:id', static function ($request) {
    putenv('VSLIM_CLI_DEBUG_FILE=' . getenv('VSLIM_TEST_DEBUG_LOG'));
    $request->getAttribute('id');
    return new VSlim\VHttpd\Response(200, (string) getmypid(), 'text/plain');
});
$app->get('/off/:id', static function ($request) {
    putenv('VSLIM_CLI_DEBUG_FILE=');
    $request->getAttribute('id');
    return new VSlim\VHttpd\Response(200, (string) getmypid(), 'text/plain');
});
$app->get('/noop/:id', static fn () => new VSlim\VHttpd\Response(200, (string) getmypid(), 'text/plain'));
return $app;
