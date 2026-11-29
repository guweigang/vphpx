--TEST--
VSlim PSR-7 adapter converts requests and responses at the bridge boundary
--SKIPIF--
<?php if (!extension_loaded("vslim")) print "skip"; ?>
--FILE--
<?php
final class TestUri {
    public function __construct(
        public string $scheme,
        public string $host,
        public ?int $port,
        public string $path,
        public string $query,
    ) {}
    public function getScheme(): string { return $this->scheme; }
    public function getHost(): string { return $this->host; }
    public function getPort(): ?int { return $this->port; }
    public function getPath(): string { return $this->path; }
    public function getQuery(): string { return $this->query; }
}

final class TestBody {
    public function __construct(private string $content) {}
    public function __toString(): string { return $this->content; }
}

class TestServerRequest {
    public function __construct(
        private string $method,
        protected TestUri $uri,
        protected array $headers,
        private array $cookies,
        private array $query,
        private array $attributes,
        private array $server,
        private TestBody $body,
    ) {}
    public function getMethod(): string { return $this->method; }
    public function getUri(): TestUri { return $this->uri; }
    public function getProtocolVersion(): string { return '2'; }
    public function getHeaders(): array { return $this->headers; }
    public function getCookieParams(): array { return $this->cookies; }
    public function getQueryParams(): array { return $this->query; }
    public function getAttributes(): array { return $this->attributes; }
    public function getServerParams(): array { return $this->server; }
    public function getUploadedFiles(): array { return []; }
    public function getBody(): TestBody { return $this->body; }
}

$req = new TestServerRequest(
    'GET',
    new TestUri('https', 'demo.local', 443, '/users/55', 'trace_id=psr-bridge'),
    ['x-trace-id' => ['from-psr7']],
    ['sid' => 'cookie-55'],
    ['trace_id' => 'psr-bridge'],
    ['actor' => 'psr-user'],
    ['REMOTE_ADDR' => '127.0.0.1'],
    new TestBody(''),
);

$vreq = VSlim\Psr7Adapter::toVSlimRequest($req);
echo $vreq->method . '|' . $vreq->rawPath . '|' . $vreq->scheme . '|' . $vreq->host . '|' . $vreq->port . '|' . $vreq->protocolVersion . PHP_EOL;
echo $vreq->query('trace_id') . '|' . $vreq->cookie('sid') . '|' . $vreq->attribute('actor') . '|' . $vreq->header('x-trace-id') . PHP_EOL;

$env = VSlim\Psr7Adapter::toWorkerEnvelope($req);
echo $env['method'] . '|' . $env['path'] . '|' . $env['headers']['x-trace-id'] . '|' . $env['cookies']['sid'] . '|' . $env['query']['trace_id'] . PHP_EOL;

$byReference = new class('POST', new TestUri('https', 'example.com', null, '/ref', ''),
    ['X-Reference' => ['first', 'second']], [], [], [], [], new TestBody("a\0b")) extends TestServerRequest {
    public function &getUri(): TestUri { return $this->uri; }
    public function &getHeaders(): array { return $this->headers; }
};
$converted = VSlim\Psr7Adapter::toWorkerEnvelope($byReference);
if ($converted['host'] !== 'example.com' || $converted['path'] !== '/ref'
    || $converted['headers']['x-reference'] !== 'first, second' || $converted['body'] !== "a\0b") {
    throw new RuntimeException('The request adapter lost a referenced URI, headers, or body bytes');
}

$uriRefs = [];
for ($i = 0; $i < 100; $i++) {
    $uri = new TestUri('https', 'example.com', null, '/leak-check', '');
    $uriRefs[] = WeakReference::create($uri);
    $request = new TestServerRequest('GET', $uri, [], [], [], [], [], new TestBody(''));
    $converted = VSlim\Psr7Adapter::toWorkerEnvelope($request);
    if ($converted['path'] !== '/leak-check') throw new RuntimeException('Unexpected foreign URI');
    unset($uri, $request, $converted);
}
gc_collect_cycles();
foreach ($uriRefs as $ref) if ($ref->get() !== null) throw new RuntimeException('Adapter retained a foreign URI');
echo "foreign-uri-released\n";

$psr = (new VSlim\Psr7\Response())
    ->withStatus(200)
    ->withHeader('content-type', 'application/json; charset=utf-8')
    ->withBody(new VSlim\Psr7\Stream('{"user":"55","trace":"psr-bridge"}'));
$res = VSlim\Psr7Adapter::toVSlimResponse($psr);
echo $res->status . '|' . $res->body . '|' . $res->contentType . PHP_EOL;
?>
--EXPECT--
GET|/users/55?trace_id=psr-bridge|https|demo.local|443|2
psr-bridge|cookie-55|psr-user|from-psr7
GET|/users/55?trace_id=psr-bridge|from-psr7|cookie-55|psr-bridge
foreign-uri-released
200|{"user":"55","trace":"psr-bridge"}|application/json; charset=utf-8
