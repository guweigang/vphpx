--TEST--
VSlim request/response trace id helpers and header propagation
--SKIPIF--
<?php if (!extension_loaded("vslim")) print "skip"; ?>
--FILE--
<?php
$app = new VSlim\App();
$app->get('/ids', function ($req) {
    return [
        'status' => 200,
        'content_type' => 'application/json; charset=utf-8',
        'body' => json_encode([
            'rid' => $req->getHeaderLine('x-request-id'),
            'tid' => $req->getHeaderLine('x-trace-id') ?: $req->getHeaderLine('x-request-id'),
        ], JSON_UNESCAPED_UNICODE),
    ];
});

$req = new VSlim\VHttpd\Request('GET', '/ids?trace_id=q-trace&request_id=q-rid', '');
$req->setHeaders([
    'x-request-id' => 'hdr-rid',
    'x-trace-id' => 'hdr-trace',
]);
$res = $app->dispatchRequest($req);
echo $res->status . '|' . $res->body . PHP_EOL;
echo $res->header('x-request-id') . '|' . $res->header('x-trace-id') . '|' . $res->header('x-vhttpd-trace-id') . PHP_EOL;

$req2 = new VSlim\VHttpd\Request('GET', '/ids', '');
$req2->setHeaders(['x-request-id' => 'only-rid']);
$res2 = $app->dispatchRequest($req2);
echo $res2->status . '|' . $res2->body . PHP_EOL;
echo $res2->header('x-request-id') . '|' . $res2->header('x-trace-id') . '|' . $res2->header('x-vhttpd-trace-id') . PHP_EOL;

$resp = new VSlim\VHttpd\Response(200, 'ok', 'text/plain; charset=utf-8');
$resp->withRequestId('rid-7')->withTraceId('trace-7');
echo $resp->header('x-request-id') . '|' . $resp->header('x-trace-id') . '|' . $resp->header('x-vhttpd-trace-id') . PHP_EOL;

$priority = new VSlim\VHttpd\Request('GET', '/ids?request_id=query-rid&trace_id=query-trace', '');
$priority->setAttributes(['request_id' => 'attr-rid', 'trace_id' => 'attr-trace']);
$priorityResult = $app->dispatchRequest($priority);
if ($priority->requestId() !== 'attr-rid' || $priority->traceId() !== 'query-trace'
    || $priorityResult->header('x-request-id') !== 'attr-rid'
    || $priorityResult->header('x-vhttpd-trace-id') !== 'query-trace') {
    throw new RuntimeException('request and trace IDs changed attribute and query precedence');
}

$stored = new VSlim\VHttpd\Request('GET', '/ids', '');
$stored->setQuery(['request_id' => 'stored-rid', 'trace_id' => 'stored-trace']);
if ($stored->requestId() !== 'stored-rid' || $stored->traceId() !== 'stored-trace') {
    throw new RuntimeException('trace IDs ignored the authoritative stored query');
}
$stored->rawPath = '/ids?trace_id=updated%3Ftrace&trace_id=ignored&request_id=new-rid';
if ($stored->requestId() !== 'new-rid' || $stored->traceId() !== 'updated?trace') {
    throw new RuntimeException('trace IDs reused stale query data after a raw target change');
}

$protect = new VSlim\App();
$protect->get('/keep', static fn () => (new VSlim\VHttpd\Response(200, 'ok', 'text/plain'))
    ->setHeader('X-Request-ID', '')->setHeader('x-trace-id', 'handler-trace'));
$kept = $protect->dispatchEnvelope([
    'method' => 'GET',
    'path' => '/keep?trace_id=query&request_id=query-rid',
    'headers' => ['x-request-id' => 'header-rid', 'x-trace-id' => 'header-trace', 'x-vhttpd-trace-id' => 'worker-trace'],
]);
if (!$kept->hasHeader('x-request-id') || $kept->header('x-request-id') !== ''
    || $kept->header('x-trace-id') !== 'handler-trace'
    || $kept->header('x-vhttpd-trace-id') !== 'worker-trace') {
    throw new RuntimeException('trace propagation overwrote an existing header or lost header precedence');
}
$empty = $app->dispatch('GET', '/ids?other=value');
if ($empty->hasHeader('x-request-id') || $empty->hasHeader('x-trace-id')
    || $empty->hasHeader('x-vhttpd-trace-id')) {
    throw new RuntimeException('trace propagation created headers without IDs');
}

require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
$projected = new VSlim\App();
$projected->middleware(new class implements Psr\Http\Server\MiddlewareInterface {
    public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $next): Psr\Http\Message\ResponseInterface
    {
        return $next->handle($request
            ->withUri(new VSlim\Psr7\Uri('/project/route-rid?trace_id=rewritten%3Ftrace&request_id=query-rid'))
            ->withAttribute('request_id', 'replaced-rid')
            ->withAttribute('trace_id', 'attr-trace'));
    }
});
$projected->get('/project/:request_id', static fn () => 'ok');
$light = $projected->dispatch('GET', '/project/route-rid?trace_id=original');
$input = new VSlim\VHttpd\Request('GET', '/project/route-rid?trace_id=original', '');
$full = $projected->dispatchRequest($input);
foreach ([$light, $full] as $response) {
    if ($response->header('x-request-id') !== 'route-rid'
        || $response->header('x-trace-id') !== 'rewritten?trace'
        || $response->header('x-vhttpd-trace-id') !== 'rewritten?trace') {
        throw new RuntimeException('Trace projection lost final query or matched route attribute');
    }
}
if ($input->traceId() !== 'rewritten?trace') {
    throw new RuntimeException('Request dispatch lost its full snapshot');
}

if (function_exists('stream_socket_pair') && defined('STREAM_PF_UNIX')
    && ($pair = @stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0))) {
    [$reader, $writer] = $pair;
    fwrite($writer, 'non-seekable body');
    fclose($writer);
    $body = (new VSlim\Psr17\StreamFactory())->createStreamFromResource($reader);
    $app = new VSlim\App();
    $app->middleware(new class($body) implements Psr\Http\Server\MiddlewareInterface {
        public function __construct(private Psr\Http\Message\StreamInterface $body) {}
        public function process(Psr\Http\Message\ServerRequestInterface $request, Psr\Http\Server\RequestHandlerInterface $next): Psr\Http\Message\ResponseInterface
        {
            return $next->handle($request->withBody($this->body));
        }
    });
    $app->get('/stream', static fn () => 'ok');
    $response = $app->dispatch('GET', '/stream?trace_id=stream-trace');
    if ($response->header('x-trace-id') !== 'stream-trace' || stream_get_contents($reader) !== '') {
        throw new RuntimeException('Trace projection bypassed full non-seekable stream processing');
    }
    fclose($reader);
}
?>
--EXPECT--
200|{"rid":"hdr-rid","tid":"hdr-trace"}
hdr-rid|hdr-trace|hdr-trace
200|{"rid":"only-rid","tid":"only-rid"}
only-rid|only-rid|only-rid
rid-7|trace-7|trace-7
