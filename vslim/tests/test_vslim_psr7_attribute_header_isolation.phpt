--TEST--
VSlim PSR-7 request and response copies keep metadata isolated
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
$base = (new VSlim\Psr17\ServerRequestFactory())->createServerRequest('GET', 'https://example.test/original')
    ->withHeader('X-Trace', 'one')->withAttribute('a', ['nested' => 'value']);
$copy = $base->withAttribute('b', 'two');
$without = $copy->withoutAttribute('a');
$changed = $copy->withHeader('x-trace', 'changed')->withAddedHeader('X-Extra', 'new');
if ($base->getHeaderLine('x-trace') !== 'one' || $copy->getHeaderLine('x-trace') !== 'one'
    || $without->getHeaderLine('x-trace') !== 'one' || $changed->getHeaderLine('x-trace') !== 'changed'
    || $base->hasHeader('x-extra') || $copy->hasHeader('x-extra')
    || $base->getAttribute('b') !== null || $copy->getAttribute('b') !== 'two'
    || $without->getAttribute('a') !== null || $base->getAttribute('a')['nested'] !== 'value') {
    throw new RuntimeException('request copy changed another instance');
}
$uri = $copy->getUri();
$uri->path = '/changed';
if ($base->getUri()->getPath() !== '/original' || $copy->getUri()->getPath() !== '/changed') {
    throw new RuntimeException('request copies unexpectedly share mutable URI');
}
unset($base, $copy, $uri);
gc_collect_cycles();
if ($without->getHeaderLine('x-trace') !== 'one' || $without->withHeader('x-trace', 'later')->getHeaderLine('x-trace') !== 'later') {
    throw new RuntimeException('shared headers lost after source request destruction');
}

$stream = new VSlim\Psr7\Stream('shared');
$response = (new VSlim\Psr7\Response())->withBody($stream)->withHeader('X-Test', ['first', 'second']);
$replacement = $response->withHeader('x-test', 'new');
$added = $response->withAddedHeader('x-TEST', 'third');
$removed = $added->withoutHeader('X-TEST');
if ($response->getHeaders() !== ['X-Test' => ['first', 'second']]
    || $replacement->getHeaders() !== ['x-test' => ['new']]
    || $added->getHeaders() !== ['X-Test' => ['first', 'second', 'third']]
    || $removed->hasHeader('X-Test')
    || $removed->getBody() !== $stream) {
    throw new RuntimeException('response headers or shared stream changed across copies');
}
echo "isolated\n";
?>
--EXPECT--
isolated
