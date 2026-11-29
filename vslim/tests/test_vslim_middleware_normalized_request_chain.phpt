--TEST--
VSlim middleware propagates request changes and route parameters across repeated dynamic dispatches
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
        return $next->handle($request->withAttribute('from_outer', $request->getAttribute('id'))->withAttribute('id', 'spoof'))
            ->withHeader('x-outer', 'yes');
    }
});
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        return $next->handle($request->withAttribute('from_inner', $request->getAttribute('from_outer')))
            ->withHeader('x-inner', 'yes');
    }
});
$app->get('/item/:id', static function (ServerRequestInterface $request) {
    return new VSlim\VHttpd\Response(200, implode('|', [$request->getAttribute('id'),
        $request->getAttribute('from_outer'), $request->getAttribute('from_inner')]), 'text/plain');
});
foreach (['42', '99'] as $id) {
    $response = $app->dispatch('GET', '/item/' . $id);
    echo $response->status, '|', $response->body, '|', $response->header('x-outer'), '|', $response->header('x-inner'), "\n";
}
?>
--EXPECT--
200|42|42|42|yes|yes
200|99|99|99|yes|yes
