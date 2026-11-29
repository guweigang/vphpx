<?php
// php -d extension=/path/to/yaf.so bench_yaf_dispatch.php [batches] [iterations]
// Compare against bench_dispatch.php 0 <batches> <iterations> passthrough dynamic.
$batches = (int) ($argv[1] ?? 5);
$iterations = (int) ($argv[2] ?? 1000);
if ($batches < 1 || $iterations < 1) throw new InvalidArgumentException('Invalid benchmark arguments');
class BenchController extends Yaf_Controller_Abstract {
    public function itemAction(): bool {
        if ($this->getRequest()->getParam('id') !== '42') throw new RuntimeException('Incorrect route parameter');
        $this->getResponse()->setBody('ok');
        return false;
    }
}
$app = new Yaf_Application(['application' => ['directory' => sys_get_temp_dir()]]);
$dispatcher = $app->getDispatcher();
$dispatcher->autoRender(false)->returnResponse(true);
$dispatcher->getRouter()->addRoute('target', new Yaf_Route_Rewrite('/ping/:id', ['controller' => 'bench', 'action' => 'item']));
$run = static function (int $count) use ($dispatcher): void {
    for ($i = 0; $i < $count; $i++) {
        $response = $dispatcher->dispatch(new Yaf_Request_Http('/ping/42'));
        if ($response->getBody() !== 'ok') throw new RuntimeException('Unexpected dispatch response');
    }
};
$run(100);
for ($batch = 1; $batch <= $batches; $batch++) {
    $start = hrtime(true);
    $run($iterations);
    $seconds = (hrtime(true) - $start) / 1e9;
    printf("batch=%d req/s=%.1f us=%.1f php_bytes=%d peak_bytes=%d\n", $batch, $iterations / $seconds, $seconds * 1e6 / $iterations, memory_get_usage(), memory_get_peak_usage());
}
