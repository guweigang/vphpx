--TEST--
Repeated PSR-15 dispatch releases request and intermediate response wrappers
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
$requests = [];
$responses = [];
$app = new VSlim\App();
for ($i = 0; $i < 3; $i++) {
    $app->middleware(new class($requests, $responses) implements MiddlewareInterface {
        private $requests;
        private $responses;
        public function __construct(&$requests, &$responses) {
            $this->requests =& $requests;
            $this->responses =& $responses;
        }
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
            $this->requests[] = WeakReference::create($request);
            $response = $handler->handle($request);
            $this->responses[] = WeakReference::create($response);
            return $response;
        }
    });
}
$app->get('/ping', static fn () => new VSlim\VHttpd\Response(200, 'ok', 'text/plain'));
for ($i = 0; $i < 20; $i++) {
    $result = $app->dispatch('GET', '/ping');
    if ($result->status !== 200 || $result->body !== 'ok') throw new RuntimeException('bad response');
    unset($result);
}
gc_collect_cycles();
foreach (array_merge($requests, $responses) as $ref) {
    if ($ref->get() !== null) throw new RuntimeException('dispatch retained an intermediate object');
}
echo "released\n";
?>
--EXPECT--
released
