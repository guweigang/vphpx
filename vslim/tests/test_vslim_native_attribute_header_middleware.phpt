--TEST--
Native attribute/header middleware preserves PSR-15 behavior when mixed with PHP middleware
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
$native = new VSlim\Middleware\AttributeHeader('first', 'one', 'x-first', 'one');
if (!$native instanceof MiddlewareInterface) throw new RuntimeException('missing PSR-15 contract');
$input = (new VSlim\Psr17\ServerRequestFactory())->createServerRequest('GET', '/');
$direct = $native->process($input, new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface {
        if ($request->getAttribute('first') !== 'one') throw new RuntimeException('direct process lost attribute');
        return (new VSlim\Psr17\ResponseFactory())->createResponse(200);
    }
});
if ($input->getAttribute('first') !== null || $direct->getHeaderLine('x-first') !== 'one') {
    throw new RuntimeException('incorrect standalone PSR-15 behavior');
}
$app = new VSlim\App();
$app->middleware($native);
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        if ($request->getAttribute('first') !== 'one') throw new RuntimeException('wrong order');
        return $next->handle($request->withAttribute('middle', 'two'))->withHeader('x-middle', 'two');
    }
});
$app->middleware(new VSlim\Middleware\AttributeHeader('last', 'three', 'x-last', 'three'));
$app->get('/item/:id', static fn (ServerRequestInterface $request) => new VSlim\VHttpd\Response(200,
    implode('|', [$request->getAttribute('id'), $request->getAttribute('first'),
        $request->getAttribute('middle'), $request->getAttribute('last')]), 'text/plain'));
$refs = [];
for ($i = 0; $i < 1500; ++$i) {
    $response = $app->dispatch('GET', '/item/42');
    if ($response->body !== '42|one|two|three' || $response->header('x-first') !== 'one'
        || $response->header('x-middle') !== 'two' || $response->header('x-last') !== 'three') {
        throw new RuntimeException('incorrect mixed middleware result');
    }
    if ($i >= 1000) $refs[] = WeakReference::create($response);
    unset($response);
    if ($i === 499) { gc_collect_cycles(); $baseline = memory_get_usage(); }
}
gc_collect_cycles();
foreach ($refs as $ref) if ($ref->get() !== null) throw new RuntimeException('retained response');
if (memory_get_usage() - $baseline > 128 * 1024) throw new RuntimeException('retained PHP heap');
echo "mixed-ok\n";
$worker = new VSlim\App();
for ($i = 0; $i < 3; ++$i) {
    $worker->middleware(new VSlim\Middleware\AttributeHeader('v' . $i, (string) $i, 'x-v' . $i, (string) $i));
}
$worker->get('/item/:id', static fn (ServerRequestInterface $request) => new VSlim\VHttpd\Response(200,
    $request->getAttribute('id') . $request->getAttribute('v2'), 'text/plain'));
$envelope = ['method' => 'GET', 'path' => '/item/42', 'body' => '', 'headers' => [], 'query' => []];
$refs = [];
for ($i = 0; $i < 1500; ++$i) {
    $response = $worker->dispatchEnvelopeWorker($envelope);
    if ($response->body !== '422' || $response->header('x-v0') !== '0' || $response->header('x-v2') !== '2') {
        throw new RuntimeException('incorrect native worker result');
    }
    if ($i >= 1000) $refs[] = WeakReference::create($response);
    unset($response);
    if ($i === 499) { gc_collect_cycles(); $baseline = memory_get_usage(); }
}
gc_collect_cycles();
foreach ($refs as $ref) if ($ref->get() !== null) throw new RuntimeException('worker retained response');
if (memory_get_usage() - $baseline > 128 * 1024) throw new RuntimeException('worker retained PHP heap');
echo "worker-ok\n";
$route = new VSlim\App();
$route->middleware(new VSlim\Middleware\AttributeHeader('id', 'spoof', 'x-route', 'yes'));
$route->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
if ($route->dispatch('GET', '/item/42')->body !== '42') throw new RuntimeException('route parameter override changed');
echo "route-ok\n";
$held = null;
$escape = new VSlim\App();
$escape->middleware(new VSlim\Middleware\AttributeHeader('native', 'retained', 'x-test', 'yes'));
$escape->get('/item/:id', static function (ServerRequestInterface $request) use (&$held) {
    $held = $request;
    return new VSlim\VHttpd\Response(200, 'ok', 'text/plain');
});
$escape->dispatch('GET', '/item/42');
unset($escape);
gc_collect_cycles();
if ($held->withAttribute('later', 'safe')->getAttribute('native') !== 'retained') {
    throw new RuntimeException('escaped request lost native attribute');
}
echo "escape-ok\n";
class CustomizedNative extends VSlim\Middleware\AttributeHeader {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        return $handler->handle($request)->withHeader('x-override', 'called');
    }
}
$overridden = new VSlim\App();
$overridden->middleware(new CustomizedNative('ignored', 'ignored', 'x-ignored', 'ignored'));
$overridden->get('/item/:id', static fn () => new VSlim\VHttpd\Response(200, 'ok', 'text/plain'));
$out = $overridden->dispatch('GET', '/item/42');
if ($out->header('x-override') !== 'called' || $out->header('x-ignored') !== '') {
    throw new RuntimeException('PHP subclass override bypassed');
}
echo "override-ok\n";
$short = new VSlim\App();
$short->middleware(new VSlim\Middleware\AttributeHeader('guard', 'yes', 'x-native', 'yes'));
$short->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        return (new VSlim\Psr17\ResponseFactory())->createResponse(403);
    }
});
$short->get('/item/:id', static function () { throw new RuntimeException('short circuit failed'); });
$out = $short->dispatch('GET', '/item/42');
if ($out->status !== 403 || $out->header('x-native') !== 'yes') throw new RuntimeException('short circuit changed');
echo "short-ok\n";
?>
--EXPECT--
mixed-ok
worker-ok
route-ok
escape-ok
override-ok
short-ok
