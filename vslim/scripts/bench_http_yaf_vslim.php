<?php
// Run under php -S with BENCH_FRAMEWORK=yaf or vslim and the corresponding extension.
// Both apps register 50 unrelated routes and return the same dynamic JSON body.
$framework = getenv('BENCH_FRAMEWORK');
if ($framework === 'yaf') {
    class BenchController extends Yaf_Controller_Abstract {
        public function itemAction(): bool {
            $request = $this->getRequest();
            $this->getResponse()->setBody(json_encode(['user' => $request->getParam('user'), 'post' => $request->getParam('post')]));
            return false;
        }
    }
    $application = new Yaf_Application(['application' => ['directory' => sys_get_temp_dir()]]);
    $dispatcher = $application->getDispatcher();
    $dispatcher->autoRender(false)->returnResponse(true);
    $router = $dispatcher->getRouter();
    $router->addRoute('target', new Yaf_Route_Rewrite('/users/:user/posts/:post', ['controller' => 'bench', 'action' => 'item']));
    for ($i = 0; $i < 50; $i++) {
        $router->addRoute('dummy' . $i, new Yaf_Route_Rewrite('/api/res' . $i . '/:id', ['controller' => 'bench', 'action' => 'item']));
    }
    $response = $dispatcher->dispatch(new Yaf_Request_Http($_SERVER['REQUEST_URI']));
    header('Content-Type: application/json');
    $body = $response->getBody();
    header('Content-Length: ' . strlen($body));
    echo $body;
} elseif ($framework === 'vslim') {
    require __DIR__ . '/../tests/fixtures/vslim_envelope_map_fixture.php';
    $app = new VSlim\App();
    $middleware = getenv('BENCH_MIDDLEWARE') ?: 'none';
    if (!in_array($middleware, ['none', 'passthrough', 'mutate', 'native'], true)) throw new InvalidArgumentException('Invalid middleware mode');
    if ($middleware !== 'none') {
        for ($i = 0; $i < 3; $i++) {
            if ($middleware === 'native') {
                $app->middleware(new VSlim\Middleware\AttributeHeader('bench.' . $i, (string) $i, 'x-bench-' . $i, (string) $i));
                continue;
            }
            $app->middleware(new class($middleware, $i) implements Psr\Http\Server\MiddlewareInterface {
                public function __construct(private string $mode, private int $slot) {}
                public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $next): Psr\Http\Message\ResponseInterface {
                    if ($this->mode === 'mutate') {
                        $request = $request->withAttribute('bench.' . $this->slot, (string) $this->slot);
                        return $next->handle($request)->withHeader('x-bench-' . $this->slot, (string) $request->getAttribute('bench.' . $this->slot));
                    }
                    return $next->handle($request);
                }
            });
        }
    }
    $app->get('/users/:user/posts/:post', static function (Psr\Http\Message\ServerRequestInterface $request) {
        return new VSlim\VHttpd\Response(200, json_encode(['user' => $request->getAttribute('user'), 'post' => $request->getAttribute('post')]), 'application/json');
    });
    for ($i = 0; $i < 50; $i++) {
        $app->get('/api/res' . $i . '/:id', static fn () => new VSlim\VHttpd\Response(200, '{}', 'application/json'));
    }
    $response = $app->dispatch('GET', $_SERVER['REQUEST_URI']);
    http_response_code($response->status);
    header('Content-Type: application/json');
    if ($middleware === 'mutate' || $middleware === 'native') {
        for ($i = 0; $i < 3; $i++) {
            $value = $response->header('x-bench-' . $i);
            if ($value !== (string) $i) throw new RuntimeException('Middleware header lost');
            header('X-Bench-' . $i . ': ' . $value);
        }
    }
    header('Content-Length: ' . strlen($response->body));
    echo $response->body;
} else {
    throw new RuntimeException('Set BENCH_FRAMEWORK to yaf or vslim');
}
