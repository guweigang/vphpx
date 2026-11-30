--TEST--
VSlim dynamic middleware keeps the outer request URI isolated from downstream changes
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
$app = new VSlim\App();
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        $response = $next->handle($request);
        return $response->withHeader('x-outer-path', $request->getUri()->getPath());
    }
});
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        $request->getUri()->path = '/downstream';
        return $next->handle($request);
    }
});
$app->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
$response = $app->dispatch('GET', '/item/42');
echo $response->body, '|', $response->header('x-outer-path'), "\n";
$app = new VSlim\App();
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        return $next->handle($request)->withHeader('x-outer-path', $request->getUri()->getPath());
    }
});
$app->middleware(new VSlim\Middleware\AttributeHeader('native', 'yes', 'x-native', 'yes'));
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        $request->getUri()->path = '/downstream';
        return $next->handle($request);
    }
});
$app->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
$response = $app->dispatch('GET', '/item/42');
echo $response->body, '|', $response->header('x-outer-path'), '|', $response->header('x-native'), "\n";
?>
--EXPECT--
42|/item/42
42|/item/42|yes
