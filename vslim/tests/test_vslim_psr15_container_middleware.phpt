--TEST--
VSlim PSR-15 middleware supports container service ids and class-string resolution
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

    final class TestPsr15AutoGlobalMiddleware implements MiddlewareInterface {
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            $current = (string) $request->getAttribute('mw', '');
            return $handler->handle($request->withAttribute('mw', $current . 'auto>'));
        }
    }

    $app = new VSlim\App();
    $container = $app->container();

    $container->set('mw.group', new class implements MiddlewareInterface {
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            $current = (string) $request->getAttribute('mw', '');
            return $handler->handle($request->withAttribute('mw', $current . 'group>'));
        }
    });

    $container->set('mw.tail', new class implements MiddlewareInterface {
        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            $current = (string) $request->getAttribute('mw', '');
            return $handler->handle($request->withAttribute('mw', $current . 'tail>'));
        }
    });

    $container->set('handler.psr', new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            $response = new VSlim\Psr7\Response(208, '');
            $body = $response->getBody();
            $body->write(sprintf(
                'stack|%s|%s',
                (string) $request->getAttribute('id', ''),
                (string) $request->getAttribute('mw', '')
            ));
            return $response->withBody($body);
        }
    });

    $app->middleware(TestPsr15AutoGlobalMiddleware::class);
    $api = $app->group('/api');
    $api->middleware(['mw.group', ' process ']);
    $api->middleware('mw.tail');
    $app->get('/api/items/:id', 'handler.psr');

    $request = (new VSlim\Psr7\ServerRequest())
        ->withMethod('GET')
        ->withUri(new VSlim\Psr7\Uri('http://localhost/api/items/77'));

    $response = $app->handle($request);

    echo get_class($response), PHP_EOL;
    echo $response->getStatusCode(), PHP_EOL;
    echo (string) $response->getBody(), PHP_EOL;

    $app = new VSlim\App();
    $middleware = new class {
        public int $bindings = 0;

        public function setApp(VSlim\App $app): void
        {
            ++$this->bindings;
        }

        public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
        {
            if ($this->bindings !== 2) {
                throw new RuntimeException('Method-based middleware lost its dispatch binding');
            }
            return new VSlim\Psr7\Response(204);
        }
    };
    $app->middleware($middleware);
    $app->get('/short-circuit', static fn () => throw new RuntimeException('Route should be skipped'));
    $response = $app->dispatch('GET', '/short-circuit');
    if ($response->status !== 204) {
        throw new RuntimeException('Middleware with a process method did not short-circuit');
    }
}
?>
--EXPECT--
VSlim\Psr7\Response
208
stack|77|auto>group>tail>
