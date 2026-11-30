--TEST--
VSlim request scalar attribute updates preserve immutability and complex values
--SKIPIF--
<?php if (!extension_loaded('vslim')) print 'skip'; ?>
--FILE--
<?php
require __DIR__ . '/fixtures/vslim_envelope_map_fixture.php';
$base = (new VSlim\Psr17\ServerRequestFactory())->createServerRequest('GET', '/');
$values = ['nil' => null, 'bool' => true, 'int' => 42, 'float' => 1.5, 'text' => 'value'];
$r = $base;
foreach ($values as $key => $value) {
    $old = $r;
    $r = $r->withAttribute($key, $value);
    if ($old->getAttributes() === $r->getAttributes() || $r->getAttribute($key, 'missing') !== $value) {
        throw new RuntimeException('scalar update failed: ' . $key);
    }
}
if ($base->getAttributes() !== [] || $r->withAttribute('int', 99)->getAttribute('int') !== 99
    || $r->getAttribute('int') !== 42) {
    throw new RuntimeException('scalar updates mutated source');
}
if ($r->getAttribute(defaultValue: 'fallback', name: 'missing') !== 'fallback'
    || $r->getAttribute(defaultValue: null, name: 'missing') !== null
    || $r->getAttribute(name: 'missing') !== null
    || $r->getAttribute(defaultValue: 'fallback', name: 'nil') !== null) {
    throw new RuntimeException('named or optional attribute argument changed');
}
$object = (object)['x' => 1];
$complex = $r->withAttribute('object', $object)->withAttribute('array', ['nested' => [1, 2]])
    ->withAttribute('another', 'value');
if ($complex->getAttribute('object') !== $object || $complex->getAttribute('array') !== ['nested' => [1, 2]]) {
    throw new RuntimeException('complex values changed');
}
foreach (['0', '01', '-1'] as $key) {
    $numeric = $r->withAttribute($key, 'numeric');
    if ($numeric->getAttribute($key) !== 'numeric') throw new RuntimeException('numeric key: ' . $key);
}
unset($r, $base);
gc_collect_cycles();
if ($complex->getAttribute('text') !== 'value') throw new RuntimeException('lost retained value');
echo "ok\n";
?>
--EXPECT--
ok
