--TEST--
VSlim permits OPcache JIT to compile PHP code
--SKIPIF--
<?php
if (!extension_loaded('vslim') || !extension_loaded('Zend OPcache')) die('skip requires VSlim and OPcache');
if (PHP_VERSION_ID < 80500) die('skip requires PHP 8.5 or later');
if (ini_get('opcache.jit') === false) die('skip OPcache was built without JIT support');
?>
--INI--
opcache.enable_cli=1
opcache.jit_buffer_size=32M
opcache.jit=1255
opcache.jit_hot_func=1
opcache.jit_hot_loop=1
--FILE--
<?php
function vslim_jit_hot_loop(int $n): int {
    $sum = 0;
    for ($i = 0; $i < $n; $i++) $sum += $i;
    return $sum;
}
$status = opcache_get_status(false);
if (!$status['jit']['enabled'] || !$status['jit']['on']) throw new RuntimeException('JIT is disabled');
$before = $status['jit']['buffer_free'];
for ($i = 0; $i < 200; $i++) {
    if (vslim_jit_hot_loop(100) !== 4950) throw new RuntimeException('bad result');
}
$after = opcache_get_status(false)['jit']['buffer_free'];
if ($after >= $before) throw new RuntimeException('JIT did not compile hot code');
echo "jit compiled\n";
?>
--EXPECT--
jit compiled
