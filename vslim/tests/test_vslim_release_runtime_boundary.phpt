--TEST--
VSlim release bundles exclude the VPHP embedded runtime and reject legacy runtime packaging options
--SKIPIF--
<?php if (!class_exists('ZipArchive')) print 'skip ZipArchive unavailable'; ?>
--FILE--
<?php
$packager = realpath(__DIR__ . '/../scripts/package_release.php');
$base = sys_get_temp_dir() . '/vslim-release-boundary-' . getmypid();
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($packager);
exec($command . ' --server-path=missing --dist-dir=' . escapeshellarg($base) . ' 2>&1', $legacy, $legacyStatus);
echo ($legacyStatus !== 0 && str_contains(implode("\n", $legacy), 'vphp build --runtime=embedded') && !is_dir($base))
    ? "runtime_moved_yes\n" : "runtime_moved_no\n";
exec($command . ' --package-type=source --version=boundary-test --platform=test'
    . ' --dist-dir=' . escapeshellarg($base) . ' 2>&1', $lines, $status);
$zip = new ZipArchive();
if ($status !== 0 || $zip->open($base . '/vslim-boundary-test-test-source.zip') !== true) {
    echo "package_failed\n";
    exit;
}
$framework = false;
$runtime = false;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    $framework = $framework || str_ends_with($name, '/source/vslim/build.v');
    $runtime = $runtime || str_contains($name, '/vslim/server/') || str_contains($name, '/vphp/runtime/') || str_ends_with($name, '/bin/vslim-build');
}
$zip->close();
echo ($framework && !$runtime) ? "framework_only_yes\n" : "framework_only_no\n";
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($iterator as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($base);
?>
--EXPECT--
runtime_moved_yes
framework_only_yes
