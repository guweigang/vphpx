<?php
declare(strict_types=1);

if (!defined('VPHP_APPLICATION_IMAGE_LIBRARY')) {
    build_application_image($_SERVER['argv'] ?? []);
}

function build_application_image(array $argv): void
{
    $options = parse_options($argv);
    if (isset($options['help'])) {
        echo "Usage: vphp build [--output=PATH] [--target=OS-ARCH] [--runtime=image]\n\n";
        echo "Builds a deterministic PHP application image and runtime manifest.\n";
        echo "The image is an input for the forthcoming static embedded runtime; it is not yet a standalone executable.\n";
        echo "For an executable, use vphp build --runtime=embedded [project-directory].\n";
        echo "Use --allow-missing-vendor only for builder tests; such an image may not run independently.\n";
        exit(0);
    }

    $runtime = (string) ($options['runtime'] ?? 'image');
    if ($runtime !== 'image') {
        fail('Use vphp build --runtime=image or --runtime=embedded [project-directory].');
    }
    foreach (['link-mode', 'cc', 'server-root', 'extension', 'embed-prefix'] as $option) {
        if (isset($options[$option])) {
            fail('Runtime compiler options require vphp build --runtime=embedded: --' . $option);
        }
    }

    $root = realpath((string) ($options['root'] ?? getcwd())) ?: '';
    if ($root === '' || !is_file($root . '/composer.json') || !is_file($root . '/public/index.php')) {
        fail('Not a supported PHP application root: ' . ($root !== '' ? $root : '(unresolved)'));
    }
    if (!isset($options['allow-missing-vendor']) && !is_file($root . '/vendor/autoload.php')) {
        fail('Production dependencies are missing; run composer install --no-dev before building.');
    }
    if (!class_exists('ZipArchive')) {
        fail('ZipArchive is required to build a PHP application image.');
    }

    $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $name = normalize_name((string) ($composer['name'] ?? basename($root)));
    $target = normalize_target((string) ($options['target'] ?? default_target()));
    $defaultBase = 'dist/' . $name . '-' . $target;
    $output = absolute_path($root, (string) ($options['output'] ?? ($defaultBase . '.vslim-app')));
    $imageOutput = $output;
    $manifestPath = preg_replace('/\.vslim-app$/', '', $imageOutput) . '.manifest.json';
    ensure_dir(dirname($imageOutput));

    $files = collect_files($root, dirname($output));
    $extensions = collect_extensions($composer, $root . '/composer.lock');
    $manifest = [
        'format' => 'vslim-app-image-v1',
        'name' => $name,
        'target' => $target,
        'entry' => 'public/index.php',
        'server_config' => is_file($root . '/vslim.yaml') ? 'vslim.yaml' : null,
        'php' => [
            'constraint' => (string) (($composer['require']['php'] ?? '*')),
            'extensions' => $extensions,
        ],
        'files' => count($files),
    ];

    $zip = new ZipArchive();
    if ($zip->open($imageOutput, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail('Unable to create application image: ' . $imageOutput);
    }
    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    $zip->addFromString('.vslim/manifest.json', $manifestJson);
    if (method_exists($zip, 'setMtimeName')) {
        $zip->setMtimeName('.vslim/manifest.json', 0);
    }
    foreach ($files as $relative => $absolute) {
        $zip->addFile($absolute, $relative);
        if (method_exists($zip, 'setMtimeName')) {
            $zip->setMtimeName($relative, 0);
        }
    }
    if (!$zip->close()) {
        fail('Unable to finalize application image: ' . $imageOutput);
    }
    file_put_contents($manifestPath, $manifestJson);

    echo "Created application image: {$imageOutput}\n";
    echo "Created runtime manifest: {$manifestPath}\n";
    echo "Required PHP extensions: " . ($extensions !== [] ? implode(', ', $extensions) : '(none)') . "\n";
    echo "Next stage: vphp build --runtime=embedded {$root}\n";
}

function parse_options(array $argv): array
{
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            $options['help'] = '1';
            continue;
        }
        if (!str_starts_with($arg, '--')) {
            fail('Unexpected argument: ' . $arg);
        }
        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        if (!in_array($key, ['root', 'output', 'target', 'runtime', 'link-mode', 'cc', 'server-root', 'extension', 'embed-prefix', 'allow-missing-vendor'], true)) {
            fail('Unknown build option: --' . $key);
        }
        $options[$key] = $value;
    }
    return $options;
}

function collect_files(string $root, string $outputDir): array
{
    $files = [];
    $outputDir = realpath($outputDir) ?: $outputDir;
    $excludeOutputDir = $outputDir !== $root
        && str_starts_with($outputDir . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR);
    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $file) use ($root, $outputDir, $excludeOutputDir): bool {
                $path = $file->getPathname();
                $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
                $first = explode('/', $relative, 2)[0];
                if (in_array($first, ['.git', '.idea', '.vscode', 'node_modules', 'dist', 'tests'], true)) {
                    return false;
                }
                if ($excludeOutputDir && $file->isDir() && str_starts_with($path . DIRECTORY_SEPARATOR, $outputDir . DIRECTORY_SEPARATOR)) {
                    return false;
                }
                return !in_array($relative, ['.env', '.DS_Store', 'bin/vslim-build'], true);
            }
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        $files[$relative] = $file->getPathname();
    }
    ksort($files, SORT_STRING);
    return $files;
}

function collect_extensions(array $composer, string $lockPath): array
{
    $extensions = [];
    collect_extension_requirements((array) ($composer['require'] ?? []), $extensions);
    if (is_file($lockPath)) {
        $lock = json_decode((string) file_get_contents($lockPath), true, flags: JSON_THROW_ON_ERROR);
        foreach ((array) ($lock['packages'] ?? []) as $package) {
            collect_extension_requirements((array) ($package['require'] ?? []), $extensions);
        }
    }
    $extensions = array_keys($extensions);
    sort($extensions, SORT_STRING);
    return $extensions;
}

function collect_extension_requirements(array $requirements, array &$extensions): void
{
    foreach (array_keys($requirements) as $requirement) {
        if (str_starts_with(strtolower((string) $requirement), 'ext-')) {
            $extensions[substr(strtolower((string) $requirement), 4)] = true;
        }
    }
}

function normalize_name(string $name): string
{
    $name = strtolower((string) preg_replace('/^.*\//', '', trim($name)));
    $name = trim((string) preg_replace('/[^a-z0-9._-]+/', '-', $name), '-');
    return $name !== '' ? $name : 'vslim-app';
}

function normalize_target(string $target): string
{
    $target = strtolower(trim($target));
    $target = str_replace(['x86_64', 'aarch64'], ['amd64', 'arm64'], $target);
    if (!preg_match('/^[a-z0-9]+-[a-z0-9]+$/', $target)) {
        fail('Invalid target; expected OS-ARCH, for example linux-amd64.');
    }
    return $target;
}

function default_target(): string
{
    $os = match (PHP_OS_FAMILY) {
        'Darwin' => 'macos',
        'Windows' => 'windows',
        default => strtolower(PHP_OS_FAMILY),
    };
    $arch = match (strtolower(php_uname('m'))) {
        'x86_64', 'x64' => 'amd64',
        'aarch64' => 'arm64',
        default => strtolower(php_uname('m')),
    };
    return $os . '-' . $arch;
}

function absolute_path(string $root, string $path): string
{
    if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
        return $path;
    }
    return $root . DIRECTORY_SEPARATOR . $path;
}

function ensure_dir(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
        fail('Unable to create directory: ' . $path);
    }
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}
