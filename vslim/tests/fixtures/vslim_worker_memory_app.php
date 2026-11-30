<?php
require_once __DIR__ . '/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

$app = new VSlim\App();
for ($i = 0; $i < (int) getenv('VSLIM_TEST_MEMORY_LAYERS'); $i++) {
    if (getenv('VSLIM_TEST_MEMORY_NATIVE') === '1') {
        $app->middleware(new VSlim\Middleware\AttributeHeader('slot.' . $i, (string) $i, 'x-slot-' . $i, (string) $i));
        continue;
    }
    $app->middleware(new class($i) implements MiddlewareInterface {
        public function __construct(private int $slot) {}
        public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface {
            return $next->handle($request->withAttribute('slot.' . $this->slot, $this->slot))
                ->withHeader('x-slot-' . $this->slot, (string) $this->slot);
        }
    });
}
$app->get('/work/:id', static fn (ServerRequestInterface $request) => new VSlim\VHttpd\Response(200, (string) $request->getAttribute('id'), 'text/plain'));
$app->get('/stats', static function () {
    gc_collect_cycles();
    return new VSlim\VHttpd\Response(200, json_encode(['pid' => getmypid(), 'php' => memory_get_usage()], JSON_THROW_ON_ERROR), 'application/json');
});
return $app;
