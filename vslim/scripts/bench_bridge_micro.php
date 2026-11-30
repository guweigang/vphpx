<?php
// php -n -d extension=/path/to/vslim.so bench_bridge_micro.php [iterations] [batches]
// This compares complete PHP-visible calls, not the cost of V machine code alone.
require __DIR__ . '/../tests/fixtures/vslim_envelope_map_fixture.php';
final class BenchPhpRequest {
    public function getMethod(): string { return 'GET'; }
}
$iterations = (int) ($argv[1] ?? 200000);
$batches = (int) ($argv[2] ?? 5);
if ($iterations < 1 || $batches < 1) throw new InvalidArgumentException('Invalid benchmark arguments');
$native = (new VSlim\Psr17\ServerRequestFactory())->createServerRequest('GET', '/');
$php = new BenchPhpRequest();
foreach (['php' => $php, 'vslim' => $native] as $label => $request) {
    for ($batch = 1; $batch <= $batches; ++$batch) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            if ($request->getMethod() !== 'GET') throw new RuntimeException('Unexpected method');
        }
        printf("%s batch=%d us=%.3f\n", $label, $batch, (hrtime(true) - $start) / $iterations / 1000);
    }
}
