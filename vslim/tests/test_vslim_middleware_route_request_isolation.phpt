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
        $forwarded = $request->withAttribute('id', 'replacement')
            ->withAttribute('discard', true)->withoutAttribute('discard');
        $response = $next->handle($forwarded);
        if ($forwarded->getAttribute('id') !== 'replacement') {
            throw new RuntimeException('Route parameter normalization modified the caller request');
        }
        $uri = $forwarded->getUri();
        return $response->withHeader('x-outer-path', $uri->getPath() . '?' . $uri->getQuery());
    }
});
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        if ($request->getAttribute('id') !== '42') {
            throw new RuntimeException('The next middleware lost the matched route parameter');
        }
        $request->getUri()->path = '/downstream';
        return $next->handle($request);
    }
});
$app->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
$response = $app->dispatch('GET', '/item/42?trace=outer');
echo $response->body, '|', $response->header('x-outer-path'), "\n";
$spaced = $app->dispatch('GET', '/item/42???  ?trace=outer');
if ($spaced->body !== '42' || $spaced->header('x-outer-path') !== '/item/42?trace=outer') {
    throw new RuntimeException('The URI snapshot changed query normalization');
}
$app = new VSlim\App();
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        $uri = $request->getUri();
        $uri->path = '/materialized';
        return $next->handle($request)->withHeader('x-outer-path', $uri->getPath());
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

$app = new VSlim\App();
$outerRequest = null;
$app->middleware(new class($outerRequest) implements MiddlewareInterface {
    public function __construct(private ?ServerRequestInterface &$outer) {}
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        $this->outer = $request;
        $response = $next->handle($request);
        if ($request->getUri()->getPath() !== '/item/42' || $request->getAttributes() !== ['id' => '42']) {
            throw new RuntimeException('Layer handoff modified the caller request');
        }
        return $response;
    }
});
$app->middleware(new class($outerRequest) implements MiddlewareInterface {
    public function __construct(private ?ServerRequestInterface &$outer) {}
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        if ($request === $this->outer || $request->getAttributes() !== ['id' => '42']) {
            throw new RuntimeException('Layer handoff changed request identity or matched attributes');
        }
        $request->getUri()->path = '/new-uri';
        return $next->handle($request);
    }
});
$app->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
$response = $app->dispatchEnvelopeWorker(['method' => 'GET', 'path' => '/item/42']);
if ($response->status !== 200 || $response->body !== '42') {
    throw new RuntimeException('Worker handoff changed the matched route');
}

$app = new VSlim\App();
$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
        return $next->handle(new class extends VSlim\Psr7\ServerRequest {});
    }
});
$app->get('/item/:id', static fn (ServerRequestInterface $request) =>
    new VSlim\VHttpd\Response(200, $request->getAttribute('id'), 'text/plain'));
$response = $app->dispatch('GET', '/item/42');
if ($response->status !== 200 || $response->body !== '42') {
    throw new RuntimeException('Normalizing a request subclass lost the matched route parameter');
}
?>
--EXPECT--
42|/item/42?trace=outer
42|/materialized|yes
