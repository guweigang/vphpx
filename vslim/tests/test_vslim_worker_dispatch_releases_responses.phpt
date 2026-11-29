--TEST--
VSlim worker dispatch releases responses and retains bounded PHP memory across repeated requests
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
foreach ([0, 3] as $layers) {
    $app = new VSlim\App();
    for ($i = 0; $i < $layers; $i++) {
        $app->middleware(new class($i) implements MiddlewareInterface {
            public function __construct(private int $slot) {}
            public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
                return $next->handle($request->withAttribute('mw.' . $this->slot, $this->slot))
                    ->withHeader('x-mw-' . $this->slot, (string) $this->slot);
            }
        });
    }
    $app->get('/item/:id', static fn (ServerRequestInterface $request) => new VSlim\VHttpd\Response(200, (string) $request->getAttribute('id'), 'text/plain'));
    $envelope = ['method' => 'GET', 'path' => '/item/42', 'body' => '', 'headers' => ['x-trace-id' => 'trace-42'], 'query' => []];
    $refs = [];
    for ($i = 0; $i < 1500; $i++) {
        $response = $app->dispatchEnvelopeWorker($envelope);
        if ($response->status !== 200 || $response->body !== '42') throw new RuntimeException('Bad worker response');
        if ($i >= 1000) $refs[] = WeakReference::create($response);
        unset($response);
        if ($i === 499) { gc_collect_cycles(); $baseline = memory_get_usage(); }
    }
    gc_collect_cycles();
    foreach ($refs as $ref) if ($ref->get() !== null) throw new RuntimeException('Worker retained a response');
    if (memory_get_usage() - $baseline > 128 * 1024) throw new RuntimeException('Worker retained PHP heap');
    echo "released:$layers\n";
}
$app = new VSlim\App();
$app->get('/stream', static fn () => VSlim\Stream\Response::text(['a', 'b']));
$refs = [];
for ($i = 0; $i < 300; $i++) {
    $response = $app->dispatchEnvelopeWorker(['method' => 'GET', 'path' => '/stream',
        'headers' => ['x-trace-id' => 'stream-trace'], 'body' => '']);
    if (!$response instanceof VSlim\Stream\Response || implode('', $response->chunks()) !== 'ab'
        || $response->header('x-trace-id') !== 'stream-trace') throw new RuntimeException('Bad stream response');
    $refs[] = WeakReference::create($response);
    unset($response);
}
gc_collect_cycles();
foreach ($refs as $ref) if ($ref->get() !== null) throw new RuntimeException('Worker retained a stream response');
echo "released:stream\n";
?>
--EXPECT--
released:0
released:3
released:stream
