--TEST--
Native request construction and response import preserve facade and after middleware behavior
--SKIPIF--
<?php if (!extension_loaded('vslim')) echo 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';

$app = new VSlim\App();
$retained = null;
$cached = new VSlim\VHttpd\Response(0, "data\0here", 'application/octet-stream');
$rebuilt = new VSlim\VHttpd\Response(200, 'old', 'text/plain');
$rebuilt->setHeader('X-Old', 'old');
$reconstructed = $rebuilt->__construct(contentType: 'Application/Example; Profile=V', body: "new\0body", status: 202);
if ($reconstructed !== $rebuilt || $rebuilt->status !== 202 || $rebuilt->body !== "new\0body"
    || $rebuilt->contentType !== 'Application/Example; Profile=V'
    || $rebuilt->headers() !== ['content-type' => 'Application/Example; Profile=V']) {
    throw new RuntimeException('response construction changed content type or retained stale headers');
}
$app->get('/probe/:id', static function ($request) use (&$retained, $cached) {
    if ($request->getAttribute('id') !== '42' || $request->getUri()->getPath() !== '/probe/42'
        || $request->getQueryParams() !== ['q' => 'one'] || $request->getCookieParams() !== []
        || $request->getUploadedFiles() !== [] || $request->getServerParams() !== []
        || $request->getParsedBody() !== null || (string) $request->getBody() !== ''
        || $request->getBody() !== $request->getBody()) {
        throw new RuntimeException('incorrect native request');
    }
    $retained = $request;
    return $cached;
});
$app->get('/array', static fn () => [
    'status' => 0, 'body' => 'array', 'content_type' => 'example/type',
    'headers' => ['X-Mixed' => 'value'],
]);
$after = new class implements Psr\Http\Server\MiddlewareInterface {
    public int $calls = 0;
    public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface {
        ++$this->calls;
        return $handler->handle($request);
    }
};
$app->groupAfter('/array', $after);
$first = $app->dispatch('GET', '/probe/42?q=one');
$arrayWithAfter = $app->dispatch('GET', '/array');
if ($after->calls !== 1 || $cached->status !== 0 || $first->status !== 200 || $first->body !== "data\0here") {
    throw new RuntimeException('no-after response changed cached object or bypassed group matching');
}
$app->after($after);
$withAfter = $app->dispatch('GET', '/probe/42?q=one');
if ($after->calls !== 2 || [$first->status, $first->body, $first->contentType, $first->headers()]
    !== [$withAfter->status, $withAfter->body, $withAfter->contentType, $withAfter->headers()]) {
    throw new RuntimeException('after and no-after responses differ');
}
$without = new VSlim\App();
$without->get('/array', static fn () => [
    'status' => 0, 'body' => 'array', 'content_type' => 'example/type',
    'headers' => ['X-Mixed' => 'value'],
]);
$arrayWithout = $without->dispatch('GET', '/array');
if ([$arrayWithAfter->status, $arrayWithAfter->body, $arrayWithAfter->headers()]
    !== [$arrayWithout->status, $arrayWithout->body, $arrayWithout->headers()]
    || $arrayWithout->header('X-Mixed') !== 'value') {
    throw new RuntimeException('array response lost normalization');
}
$trace = new VSlim\App();
$trace->get('/trace/:id', static fn ($request) => $request->getAttribute('id'));
$fromPath = $trace->dispatch('GET', '/trace/42?request_id=from-query&trace_id=trace-query');
$envelope = ['method' => 'GET', 'path' => '/trace/42', 'body' => '',
    'headers' => ['x-trace-id' => 'from-header', 'x-request-id' => 'request-header']];
$fromEnvelope = $trace->dispatchEnvelope($envelope);
$fromMap = $trace->dispatchEnvelopeMap($envelope);
$explicitRequest = new VSlim\VHttpd\Request('GET', '/trace/42', '');
$explicitRequest->setHeaders($envelope['headers']);
$fromRequest = $trace->dispatchRequest($explicitRequest);
if ($fromPath->header('x-request-id') !== 'from-query' || $fromPath->header('x-trace-id') !== 'trace-query'
    || $fromEnvelope->header('x-trace-id') !== 'from-header'
    || $fromMap['headers_x-trace-id'] !== 'from-header'
    || $fromRequest->header('x-trace-id') !== 'from-header' || $explicitRequest->param('id') !== '42') {
    throw new RuntimeException('trace propagation or dispatchRequest synchronization changed');
}
$isolation = new VSlim\App();
$shared = new VSlim\VHttpd\Response(201, "bin\0data", '');
$isolation->get('/isolated', static fn () => $shared);
$returned = $isolation->dispatchEnvelope([
    'method' => 'GET', 'path' => '/isolated', 'headers' => ['x-request-id' => 'first'],
]);
if ($returned === $shared || $returned->contentType !== ''
    || $returned->header('x-request-id') !== 'first' || $shared->hasHeader('x-request-id')) {
    throw new RuntimeException('dispatch failed to isolate the cached response or its trace headers');
}
$returned->setHeader('x-client-change', 'one')->setContentType('text/plain');
$returned->body = 'changed';
$returned->status = 418;
$head = $isolation->dispatch('HEAD', '/isolated');
$next = $isolation->dispatch('GET', '/isolated');
if ($head->body !== '' || $head->status !== 201 || $next->body !== "bin\0data"
    || $next->status !== 201 || $next->contentType !== '' || $next->hasHeader('x-client-change')
    || $next->hasHeader('x-request-id') || $shared->body !== "bin\0data") {
    throw new RuntimeException('returned response mutation or HEAD affected the cached response');
}
unset($isolation, $shared);
gc_collect_cycles();
$next->setHeader('x-kept', 'yes');
if ($next->body !== "bin\0data" || $next->header('x-kept') !== 'yes') {
    throw new RuntimeException('returned response was lost when the app and cached response were released');
}
$snapshots = new VSlim\App();
$source = new VSlim\VHttpd\Response(202, "old\0body", 'text/plain');
$source->contentType = 'application/example';
$snapshots->get('/snapshot', static fn () => $source);
$oldSnapshot = $snapshots->dispatch('GET', '/snapshot');
$source->body = 'new body';
$source->setContentType('application/json');
$newSnapshot = $snapshots->dispatch('GET', '/snapshot');
if ($oldSnapshot->body !== "old\0body" || $oldSnapshot->contentType !== 'text/plain'
    || $oldSnapshot->headers() !== ['content-type' => 'text/plain']
    || $newSnapshot->body !== 'new body' || $newSnapshot->contentType !== 'application/json') {
    throw new RuntimeException('native response snapshots lost body or header isolation');
}
$dispatch = new VSlim\App();
$dispatch->post('/group/:id', static function ($request) {
    return $request->getAttribute('id') . ':' . $request->getHeaderLine('x-phase')
        . ':' . (string) $request->getBody();
});
$dispatch->groupBefore('/group', new class implements Psr\Http\Server\MiddlewareInterface {
    public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface {
        return $handler->handle($request->withHeader('x-phase', 'before'));
    }
});
$dispatch->groupMiddleware('/group', new class implements Psr\Http\Server\MiddlewareInterface {
    public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $handler): Psr\Http\Message\ResponseInterface {
        return $handler->handle($request->withAddedHeader('x-phase', 'middle'));
    }
});
if ($dispatch->dispatchBody('POST', '/group/42', 'payload')->body !== '42:before, middle:payload') {
    throw new RuntimeException('matching before or standard middleware was skipped');
}
$queryApp = new VSlim\App();
$queryApp->get('/query', static function ($request) {
    $params = $request->getQueryParams();
    $params[] = 'append';
    return json_encode($params);
});
foreach ([
    '0=a&1=b' => ['a', 'b'],
    '7=a&-4=b' => [7 => 'a', -4 => 'b'],
    '-4=a' => [-4 => 'a'],
    '00=a&%00=b' => ['00' => 'a', "\0" => 'b'],
    'q=a' => ['q' => 'a'],
] as $query => $expected) {
    $expected[] = 'append';
    if ($queryApp->dispatch('GET', '/query?' . $query)->body !== json_encode($expected)) {
        throw new RuntimeException('query parameter array changed its keys or append index');
    }
}
$direct = new VSlim\App();
$direct->setNotFoundHandler(static fn ($request) => new VSlim\VHttpd\Response(
    404, 'missing:' . $request->getAttribute('id'), 'text/plain'
));
$direct->setErrorHandler(static fn ($request, $message, $status) => new VSlim\VHttpd\Response(
    $status, $message . ':' . $request->getAttribute('id'), 'text/plain'
));
$direct->get('/missing/:id', static fn () => null);
$direct->get('/invalid/:id', static fn () => new stdClass());
$receiver = new class {
    private string $message = '';
    public function &boundHandler($request): string {
        $this->message = 'bound:' . $request->getAttribute('id');
        return $this->message;
    }
};
$direct->get('/bound/:id', $receiver->boundHandler(...));
$direct->patch('/override/:id', static fn ($request) => $request->getMethod() . ':' . $request->getAttribute('id'));
$direct->get('/late-after/:id', static function ($request) use ($direct, $after) {
    $direct->groupAfter('/late-after', $after);
    return $request->getAttribute('id');
});
$direct->get('/attributes/:0/:00', static function ($request) {
    $values = [$request->getAttribute('0'), $request->getAttribute('00'),
        $request->getAttribute('missing', ['fallback']),
        $request->getAttribute('', 'empty-name'), $request->getAttribute(0)];
    $name = new class($request) implements Stringable {
        public function __construct(private object $request) {}
        public function __toString(): string {
            $this->request->getAttributes();
            return '00';
        }
    };
    $converted = $request->getAttribute($name);
    $all = $request->getAttributes();
    $copy = $request->withAttribute('0', 'changed')->withoutAttribute('00');
    if ($values !== ['zero', 'double-zero', ['fallback'], 'empty-name', 'zero']
        || $converted !== 'double-zero'
        || $all !== [0 => 'zero', '00' => 'double-zero']
        || $request->getAttributes() !== $all || $copy->getAttributes() !== [0 => 'changed']) {
        throw new RuntimeException('deferred route attributes changed keys, defaults or immutability');
    }
    return 'attributes-ok';
});
$direct->get("/binary/:a\0b", static function ($request) {
    return $request->getAttribute("a\0b", 'missing');
});
$missing = $direct->dispatch('GET', '/missing/42');
$invalid = $direct->dispatch('GET', '/invalid/42');
$override = $direct->dispatchEnvelope(['method' => 'POST', 'path' => '/override/42',
    'headers' => ['x-http-method-override' => 'PATCH']]);
$lateAfter = $direct->dispatch('GET', '/late-after/42');
$attributes = $direct->dispatch('GET', '/attributes/zero/double-zero');
$binary = $direct->dispatch('GET', "/binary/x\0y");
$boundFirst = $direct->dispatch('GET', '/bound/42');
$boundNext = $direct->dispatch('GET', '/bound/43');
if ($missing->status !== 404 || $missing->body !== 'missing:42'
    || $invalid->status !== 500 || $invalid->body !== 'Invalid route response:42'
    || $override->body !== 'PATCH:42' || $lateAfter->body !== '42' || $after->calls !== 3
    || $attributes->body !== 'attributes-ok' || $binary->body !== "x\0y"
    || $boundFirst->body !== 'bound:42' || $boundNext->body !== 'bound:43') {
    throw new RuntimeException('direct closure dispatch changed fallback, method override or after behavior');
}
unset($app);
gc_collect_cycles();
echo $retained->withAttribute('new', 'value')->getAttribute('id'), "\n";
?>
--EXPECT--
42
