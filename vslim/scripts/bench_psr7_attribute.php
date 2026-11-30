<?php
// php -d extension=/path/to/vslim.so bench_psr7_attribute.php [headers] [iterations] [batches]
require __DIR__ . '/../tests/fixtures/vslim_envelope_map_fixture.php';
$headers = (int) ($argv[1] ?? 10);
$iterations = (int) ($argv[2] ?? 10000);
$batches = (int) ($argv[3] ?? 6);
if ($headers < 0 || $iterations < 1 || $batches < 1) throw new InvalidArgumentException('Invalid benchmark arguments');
$request = (new VSlim\Psr17\ServerRequestFactory())->createServerRequest('GET', 'https://example.com/a');
for ($i = 0; $i < $headers; ++$i) $request = $request->withHeader('X-Test-' . $i, ['one', 'two']);
$request = $request->withAttribute('existing', 'value');
foreach (['write', 'read'] as $mode) {
    for ($batch = 1; $batch <= $batches; ++$batch) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            if ($mode === 'write') {
                $copy = $request->withAttribute('key', 'value');
                unset($copy);
            } elseif ($request->getAttribute('existing') !== 'value') {
                throw new RuntimeException('Unexpected attribute');
            }
        }
        printf("%s batch=%d us=%.2f php_bytes=%d\n", $mode, $batch, (hrtime(true) - $start) / $iterations / 1000, memory_get_usage());
    }
}
