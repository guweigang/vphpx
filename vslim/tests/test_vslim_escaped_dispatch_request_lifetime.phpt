--TEST--
VSlim requests retained by PHP survive dispatch scope and subsequent dispatches
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
$app = new VSlim\App();
$saved = [];
$app->get('/item/:id', static function (Psr\Http\Message\ServerRequestInterface $request) use (&$saved) {
    $saved[] = $request;
    return new VSlim\VHttpd\Response(200, 'ok', 'text/plain');
});
for ($i = 0; $i < 30; $i++) {
    $response = $app->dispatch('GET', '/item/' . $i);
    if ($response->status !== 200 || $response->body !== 'ok') throw new RuntimeException('bad response');
    unset($response);
}
gc_collect_cycles();
foreach ($saved as $i => $request) {
    $copy = $request->withAttribute('new', 'value-' . $i)->withHeader('x-new', (string) $i);
    if ($request->getAttribute('id') !== (string) $i || $request->getAttribute('new') !== null
        || $copy->getAttribute('new') !== 'value-' . $i || $copy->getHeaderLine('x-new') !== (string) $i
        || $request->getUri()->getPath() !== '/item/' . $i) {
        throw new RuntimeException('request did not survive dispatch');
    }
}
unset($copy, $request, $app);
gc_collect_cycles();
if ($saved[0]->withAttribute('after', 1)->getAttribute('after') !== 1) throw new RuntimeException('request lost after app cleanup');
if ($saved[0]->getAttributes() !== ['id' => '0']
    || $saved[29]->getAttributes() !== ['id' => '29']
    || $saved[15]->withoutAttribute('id')->getAttributes() !== []
    || $saved[15]->getAttributes() !== ['id' => '15']) {
    throw new RuntimeException('route attributes were reused across dispatches or mutated by a copy');
}
$retained = null;
$app = new VSlim\App();
$app->post('/late/:id', static function ($request) use (&$retained) {
    $retained = $request;
    return 'ok';
});
$app->dispatchEnvelope([
    'method' => 'POST', 'path' => '/late/42?term=a%20b',
    'scheme' => 'https', 'host' => 'Example.test', 'port' => '8443',
    'body' => 'content',
]);
unset($app);
gc_collect_cycles();
$withAttribute = $retained->withAttribute('late', true);
$clone = clone $retained;
$changed = $retained->withUri(new VSlim\Psr7\Uri('https://other.test/changed'));
$withBody = $retained->withBody(new VSlim\Psr7\Stream('replacement'));
$expectedUri = 'https://example.test:8443/late/42?term=a%20b';
if ((string) $retained->getUri() !== $expectedUri || (string) $clone->getUri() !== $expectedUri
    || (string) $changed->getUri() !== 'https://other.test/changed'
    || $retained->getQueryParams() !== ['term' => 'a b']
    || $clone->getAttribute('id') !== '42') {
    throw new RuntimeException('retained request lost its original URI or parameters');
}
$body = $retained->getBody();
if ($body !== $clone->getBody() || (string) $body !== 'content'
    || $body->getMetadata() !== ['mode' => 'r+', 'seekable' => '1']
    || $body->getMetadata('mode') !== 'r+') {
    throw new RuntimeException('retained request changed its shared body or stream metadata');
}
$body->seek(0, SEEK_END);
$body->write('!');
if ((string) $withAttribute->getBody() !== 'content!'
    || (string) $withBody->getBody() !== 'replacement') {
    throw new RuntimeException('request copies lost shared stream state or replaced the original body');
}
echo "retained requests valid\n";
?>
--EXPECT--
retained requests valid
