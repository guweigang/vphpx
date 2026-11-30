--TEST--
VSlim handles a Composer-loaded Slim PSR-7 request and binds its response interface
--SKIPIF--
<?php
if (!extension_loaded('vslim')) {
    die('skip vslim extension unavailable');
}
$autoload = getenv('VSLIM_SLIM_PSR7_AUTOLOAD');
if ($autoload === false || !is_file($autoload)) {
    die('skip set VSLIM_SLIM_PSR7_AUTOLOAD to a Composer autoloader with slim/psr7');
}
require $autoload;
if (!class_exists(Slim\Psr7\Factory\ServerRequestFactory::class)) {
    die('skip slim/psr7 unavailable');
}
?>
--FILE--
<?php
require getenv('VSLIM_SLIM_PSR7_AUTOLOAD');

$factory = new Slim\Psr7\Factory\ServerRequestFactory();
$request = $factory->createServerRequest('GET', '/interop/42')->withHeader('X-Interop', 'slim');

$app = new VSlim\App();
$app->get('/interop/:id', static function (Psr\Http\Message\ServerRequestInterface $request) {
    return new VSlim\VHttpd\Response(
        200,
        $request->getAttribute('id') . ':' . $request->getHeaderLine('X-Interop'),
        'text/plain'
    );
});

$response = $app->handle($request);
var_dump($request instanceof Psr\Http\Message\ServerRequestInterface);
var_dump($response instanceof Psr\Http\Message\ResponseInterface);
echo $response->getStatusCode(), ' ', (string) $response->getBody(), "\n";
?>
--EXPECT--
bool(true)
bool(true)
200 42:slim
