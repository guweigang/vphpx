--TEST--
VSlim Request input helpers merge query and parsed body values
--SKIPIF--
<?php if (!extension_loaded("vslim")) print "skip"; ?>
--FILE--
<?php
$req = new VSlim\VHttpd\Request('POST', '/submit?from=query&same=qv', 'from=body&same=bv&n=1');
$req->setHeaders(['content-type' => 'application/x-www-form-urlencoded']);
echo $req->input('from') . PHP_EOL;
echo $req->input('same') . PHP_EOL;
echo ($req->hasInput('n') ? 'yes' : 'no') . PHP_EOL;
echo $req->inputOr('none', 'fallback') . PHP_EOL;
echo $req->parsedBody()['from'] . PHP_EOL;
echo $req->allInputs()['from'] . '|' . $req->allInputs()['same'] . PHP_EOL;

$jsonReq = new VSlim\VHttpd\Request('POST', '/json?trace=query', '{"trace":"body","ok":"yes"}');
$jsonReq->setHeaders(['content-type' => 'application/json']);
echo $jsonReq->input('trace') . PHP_EOL;
echo $jsonReq->input('ok') . PHP_EOL;
echo $jsonReq->parsedBody()['ok'] . PHP_EOL;

$app = new VSlim\App();
$app->get('/lookup/:key', static function ($request) {
    return new VSlim\VHttpd\Response(200,
        $request->getAttribute('key') . '|' . $request->getQueryParams()['q'], 'text/plain');
});
$app->get('/', static fn ($request) => new VSlim\VHttpd\Response(200,
    $request->getQueryParams()['q'], 'text/plain'));
$redirected = new VSlim\VHttpd\Request('GET', '/unused?q=kept', '');
$redirected->rawPath = '/lookup/43?q=kept';
if ($app->dispatch('get', 'lookup/42?q=one?two')->body !== '42|one?two'
    || $app->dispatch('GET', '?q=root')->body !== 'root'
    || $app->dispatch('head', '/lookup/42?q=value')->body !== ''
    || $app->dispatchRequest($redirected)->body !== '43|kept') {
    throw new RuntimeException('dispatch changed target or HTTP method handling');
}
?>
--EXPECT--
body
bv
yes
fallback
body
body|bv
body
yes
yes
