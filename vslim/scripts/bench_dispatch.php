<?php
// Run: php -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_dispatch.php [layers] [batches] [iterations] [passthrough|mutate|native] [static|dynamic]
require __DIR__ . '/../tests/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

$layers = (int) ($argv[1] ?? 3);
$batches = (int) ($argv[2] ?? 5);
$iterations = (int) ($argv[3] ?? 1000);
$mode = $argv[4] ?? 'passthrough';
$route = $argv[5] ?? 'static';
if (!in_array($mode, ['passthrough', 'mutate', 'native'], true) || !in_array($route, ['static', 'dynamic'], true) || $layers < 0 || $batches < 1 || $iterations < 1) {
    throw new InvalidArgumentException('Invalid benchmark arguments');
}
$app = new VSlim\App();
for ($i = 0; $i < $layers; ++$i) {
    if ($mode === 'native') {
        $app->middleware(new VSlim\Middleware\AttributeHeader('bench.' . $i, (string) $i, 'x-bench-' . $i, (string) $i));
        continue;
    }
    $app->middleware(new class($mode, $i) implements MiddlewareInterface {
        public function __construct(private string $mode, private int $slot) {}
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
            if ($this->mode === 'mutate') {
                $request = $request->withAttribute('bench.' . $this->slot, (string) $this->slot);
                return $handler->handle($request)->withHeader('x-bench-' . $this->slot, (string) $request->getAttribute('bench.' . $this->slot));
            }
            return $handler->handle($request);
        }
    });
}
$app->get($route === 'dynamic' ? '/ping/:id' : '/ping', static function (ServerRequestInterface $request) use ($route) {
    if ($route === 'dynamic' && $request->getAttribute('id') !== '42') throw new RuntimeException('Incorrect route parameter');
    return new VSlim\VHttpd\Response(200, 'ok', 'text/plain');
});
$path = $route === 'dynamic' ? '/ping/42' : '/ping';
$run = static function (int $count) use ($app, $path, $mode, $layers): void {
    for ($i = 0; $i < $count; ++$i) {
        $response = $app->dispatch('GET', $path);
        if ($response->status !== 200 || $response->body !== 'ok' || ($mode !== 'passthrough' && $layers > 0 && $response->header('x-bench-0') !== '0')) {
            throw new RuntimeException('Unexpected dispatch response');
        }
    }
};
$run(100);
for ($batch = 1; $batch <= $batches; ++$batch) {
    $start = hrtime(true);
    $run($iterations);
    $seconds = (hrtime(true) - $start) / 1e9;
    printf("batch=%d req/s=%.1f us=%.1f php_bytes=%d peak_bytes=%d\n", $batch, $iterations / $seconds, $seconds * 1e6 / $iterations, memory_get_usage(), memory_get_peak_usage());
}
