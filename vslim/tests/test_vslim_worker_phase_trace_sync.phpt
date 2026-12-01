--TEST--
VSlim Worker propagates trace headers to native and stream responses
--SKIPIF--
<?php if (!extension_loaded("vslim")) print "skip"; ?>
--FILE--
<?php
namespace {
    if (!interface_exists('Psr\\Http\\Message\\MessageInterface')) {
        eval('namespace Psr\\Http\\Message {
            interface MessageInterface {
                public function getProtocolVersion(): string;
                public function withProtocolVersion(string $version);
                public function getHeaders(): array;
                public function hasHeader(string $name): bool;
                public function getHeader($name): array;
                public function getHeaderLine($name): string;
                public function withHeader($name, $value);
                public function withAddedHeader($name, $value);
                public function withoutHeader($name);
                public function getBody(): StreamInterface;
                public function withBody(StreamInterface $body);
            }
            interface StreamInterface {
                public function __toString(): string;
                public function close(): void;
                public function detach();
                public function getSize(): ?int;
                public function tell(): int;
                public function eof(): bool;
                public function isSeekable(): bool;
                public function seek(int $offset, int $whence = SEEK_SET): void;
                public function rewind(): void;
                public function isWritable(): bool;
                public function write(string $string): int;
                public function isReadable(): bool;
                public function read(int $length): string;
                public function getContents(): string;
                public function getMetadata($key = null);
            }
            interface UriInterface {
                public function getScheme(): string;
                public function getAuthority(): string;
                public function getUserInfo(): string;
                public function getHost(): string;
                public function getPort(): ?int;
                public function getPath(): string;
                public function getQuery(): string;
                public function getFragment(): string;
                public function withScheme(string $scheme);
                public function withUserInfo(string $user, ?string $password = null);
                public function withHost(string $host);
                public function withPort(?int $port);
                public function withPath(string $path);
                public function withQuery(string $query);
                public function withFragment(string $fragment);
                public function __toString(): string;
            }
            interface RequestInterface extends MessageInterface {
                public function getRequestTarget(): string;
                public function withRequestTarget(string $requestTarget);
                public function getMethod(): string;
                public function withMethod(string $method);
                public function getUri(): UriInterface;
                public function withUri(UriInterface $uri, bool $preserveHost = false);
            }
            interface ServerRequestInterface extends RequestInterface {
                public function getServerParams(): array;
                public function getCookieParams(): array;
                public function withCookieParams(array $cookies);
                public function getQueryParams(): array;
                public function withQueryParams(array $query);
                public function getUploadedFiles(): array;
                public function withUploadedFiles(array $uploadedFiles);
                public function getParsedBody();
                public function withParsedBody($data);
                public function getAttributes(): array;
                public function getAttribute(string $name, $default = null);
                public function withAttribute(string $name, $value);
                public function withoutAttribute(string $name);
            }
            interface ResponseInterface extends MessageInterface {
                public function getStatusCode(): int;
                public function withStatus(int $code, string $reasonPhrase = "");
                public function getReasonPhrase(): string;
            }
        }');
    }
    if (!interface_exists('Psr\\Http\\Server\\RequestHandlerInterface')) {
        eval('namespace Psr\\Http\\Server {
            interface RequestHandlerInterface { public function handle(\\Psr\\Http\\Message\\ServerRequestInterface $request): \\Psr\\Http\\Message\\ResponseInterface; }
            interface MiddlewareInterface { public function process(\\Psr\\Http\\Message\\ServerRequestInterface $request, RequestHandlerInterface $handler): \\Psr\\Http\\Message\\ResponseInterface; }
        }');
    }
}

namespace {
    use Psr\Http\Message\ResponseInterface;
    use Psr\Http\Message\ServerRequestInterface;
    use Psr\Http\Server\MiddlewareInterface;
    use Psr\Http\Server\RequestHandlerInterface;

    define('VSLIM_HTTPD_WORKER_NOAUTO', true);

    $app = new VSlim\App();
    $app->before(new class implements MiddlewareInterface {
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            return $handler->handle($request->withHeader('x-trace-id', 'phase-worker'));
        }
    });
    $app->get('/stream/:name', static function ($request) {
        return VSlim\Stream\Response::text([
            'hello:',
            (string) $request->getAttribute('name', ''),
        ]);
    });

    $raw = $app->dispatchEnvelopeWorker([
        'method' => 'GET',
        'path' => '/stream/codex?trace_id=outer-worker',
        'query' => ['trace_id' => 'outer-worker'],
        'headers' => ['x-trace-id' => 'outer-worker'],
        'body' => '',
    ]);

    echo ($raw instanceof VSlim\Stream\Response ? 'stream' : 'not-stream') . PHP_EOL;
    echo $raw->header('x-trace-id') . '|' . $raw->header('x-vhttpd-trace-id') . PHP_EOL;
    echo implode('', iterator_to_array($raw->chunks(), false)) . PHP_EOL;

    $app->get('/buffer/:name', static fn (ServerRequestInterface $request) =>
        (new VSlim\VHttpd\Response(202, $request->getAttribute('name'), 'text/plain'))
            ->setHeader('x-trace-id', 'response-owned'));
    foreach (['GET' => 'codex', 'HEAD' => ''] as $method => $expectedBody) {
        $buffer = $app->dispatchEnvelopeWorker([
            'method' => $method,
            'path' => '/buffer/codex?trace_id=outer-worker',
            'server' => ['host' => 'localhost', 'method' => $method],
            'cookies' => ['source' => 'worker'],
        ]);
        if (!$buffer instanceof VSlim\VHttpd\Response
            || $buffer->status !== 202 || $buffer->body !== $expectedBody
            || $buffer->header('x-trace-id') !== 'response-owned'
            || $buffer->header('x-vhttpd-trace-id') !== 'phase-worker') {
            throw new RuntimeException('Buffered worker dispatch changed its response or trace headers');
        }
    }

    $source = (new VSlim\VHttpd\Response(200, 'id', 'text/plain'))
        ->setHeader('X-Request-Id', '');
    $app = new VSlim\App();
    $app->get('/id', static fn () => $source);
    $buffer = $app->dispatchEnvelopeWorker([
        'method' => 'GET',
        'path' => '/id?trace_id=query-trace',
        'headers' => ['x-request-id' => 'incoming', 'x-vhttpd-trace-id' => 'wire-trace'],
    ]);
    if (!$buffer->hasHeader('x-request-id') || $buffer->header('x-request-id') !== ''
        || $buffer->header('x-trace-id') !== 'wire-trace'
        || $buffer->header('x-vhttpd-trace-id') !== 'wire-trace'
        || $buffer->contentType !== 'text/plain' || $source->hasHeader('x-trace-id')) {
        throw new RuntimeException('Worker trace propagation changed response values or the route response');
    }
    $buffer = $app->dispatchEnvelopeWorker(['method' => 'GET', 'path' => '/id']);
    if ($buffer->hasHeader('x-trace-id') || $buffer->hasHeader('x-vhttpd-trace-id')) {
        throw new RuntimeException('Worker trace propagation added headers without an incoming ID');
    }

    $cookie = new class {
        public int $reads = 0;

        public function __toString(): string
        {
            ++$this->reads;
            return 'worker';
        }
    };
    $app = new VSlim\App();
    $app->middleware(new class($cookie) implements MiddlewareInterface {
        public function __construct(private object $cookie) {}
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            return $handler->handle($request->withCookieParams(['source' => $this->cookie]));
        }
    });
    $app->get('/cookie', static fn () => new VSlim\VHttpd\Response(200, 'cookie', 'text/plain'));
    $buffer = $app->dispatchEnvelopeWorker(['method' => 'GET', 'path' => '/cookie?trace_id=cookie-worker']);
    if ($buffer->header('x-trace-id') !== 'cookie-worker' || $cookie->reads !== 1) {
        throw new RuntimeException('Trace projection bypassed the PHP cookie conversion');
    }
}
?>
--EXPECT--
stream
phase-worker|phase-worker
hello:codex
