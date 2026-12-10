<?php
declare(strict_types=1);

// VPHP assembles application images and links the embedded runtime.
define('VPHP_APPLICATION_IMAGE_LIBRARY', true);
require __DIR__ . '/image-builder.php';

vphp_build_application($_SERVER['argv'] ?? []);

function vphp_build_application(array $argv): void
{
    $options = parse_options($argv);
    $root = realpath((string) ($options['root'] ?? getcwd())) ?: '';
    if ($root === '' || !is_file($root . '/composer.json') || !is_file($root . '/public/index.php')) {
        fail('Not a supported PHP application root (expected composer.json and public/index.php).');
    }
    $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $name = normalize_name((string) ($composer['name'] ?? basename($root)));
    $target = normalize_target((string) ($options['target'] ?? default_target()));
    $linkMode = (string) ($options['link-mode'] ?? 'auto');
    if (!in_array($linkMode, ['auto', 'shared', 'mostly-static'], true)) {
        fail('Unsupported --link-mode; expected auto, shared, or mostly-static. Fully static linking needs static application module registration and is not implemented yet.');
    }
    $output = absolute_path($root, (string) ($options['output'] ?? ('dist/' . $name . '-' . $target)));
    $image = $output . '.vslim-app';
    $imageArgs = [$argv[0], '--root=' . $root, '--target=' . $target, '--output=' . $image];
    if (isset($options['allow-missing-vendor'])) {
        $imageArgs[] = '--allow-missing-vendor';
    }
    build_application_image($imageArgs);
    $manifest = json_decode((string) file_get_contents($output . '.manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    link_embedded_runtime($root, $image, $output, $target, $manifest['php']['extensions'], $options);
}

function link_embedded_runtime(string $root, string $image, string $output, string $target, array $applicationExtensions, array $options): void
{
    $requestedLinkMode = (string) ($options['link-mode'] ?? 'auto');
    $defaultServerRoot = realpath(__DIR__ . '/server') ?: '';
    $serverRoot = realpath((string) ($options['server-root'] ?? getenv('VPHP_SERVER_ROOT') ?: getenv('VSLIM_SERVER_ROOT') ?: $defaultServerRoot)) ?: '';
    if ($serverRoot === '' || !is_file($serverRoot . '/build.v')) {
        fail('VPHP runtime source not found; set --server-root or VPHP_SERVER_ROOT.');
    }
    $profilePath = $serverRoot . '/runtime/' . $target . '.json';
    if (!is_file($profilePath)) {
        fail('VPHP runtime profile not found for target ' . $target . ': ' . $profilePath);
    }
    $profile = json_decode((string) file_get_contents($profilePath), true, flags: JSON_THROW_ON_ERROR);
    if (($profile['target'] ?? null) !== $target) {
        fail('Runtime profile target mismatch: ' . $profilePath);
    }
    $requiredExtensions = array_values(array_unique(array_merge(
        (array) ($profile['php']['extensions'] ?? []),
        $applicationExtensions
    )));
    sort($requiredExtensions, SORT_STRING);
    $extension = realpath((string) ($options['extension'] ?? getenv('VPHP_APP_EXTENSION') ?: getenv('VSLIM_APP_EXTENSION') ?: '')) ?: '';
    if ($extension === '' || !is_file($extension)) {
        fail('Matching ZTS application extension not found; set --extension (for VSlim, build with make -C vslim zts-extension).');
    }
    $embedPrefix = (string) ($options['embed-prefix'] ?? getenv('VPHP_EMBED_PREFIX') ?: '/usr/local/php-embed');
    $resolvedLinkMode = resolve_link_mode($embedPrefix, $requestedLinkMode);

    $previous = [];
    foreach ([
        'VPHP_EMBED_PREFIX' => $embedPrefix,
        'VPHP_APP_IMAGE' => $image,
        'VPHP_APP_EXTENSION' => $extension,
        'VPHP_APP_OUTPUT' => $output,
        'VPHP_RUNTIME_LINK' => $requestedLinkMode,
        'VPHP_RUNTIME_CC' => (string) ($options['cc'] ?? getenv('VPHP_RUNTIME_CC') ?: getenv('CC') ?: 'clang'),
    ] as $name => $value) {
        $previous[$name] = getenv($name);
        putenv($name . '=' . $value);
    }
    $command = escapeshellarg(getenv('VPHP_V') ?: 'v') . ' run ' . escapeshellarg($serverRoot . '/build.v') . ' app';
    passthru($command, $status);
    foreach ($previous as $name => $value) {
        putenv($value === false ? $name : ($name . '=' . $value));
    }
    if ($status !== 0 || !is_file($output)) {
        fail('Unable to link the embedded PHP application runtime.');
    }
    @chmod($output, 0755);
    $runtimeManifest = build_runtime_manifest($output, $embedPrefix, $resolvedLinkMode, $profile, $requiredExtensions);
    if ($resolvedLinkMode === 'mostly-static') {
        foreach ($runtimeManifest['dependencies'] as $dependency) {
            if (str_contains(strtolower($dependency), 'libphp')) {
                fail('Mostly-static verification failed: the executable still depends on ' . $dependency);
            }
        }
    }
    file_put_contents($output . '.runtime.json', json_encode($runtimeManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo "Created application executable: {$output}\n";
    echo "Created runtime audit: {$output}.runtime.json\n";
    if ($resolvedLinkMode === 'shared') {
        echo "Runtime note: this preview still requires the matching libphp shared library.\n";
    }
}

function resolve_link_mode(string $prefix, string $requested): string
{
    $sharedName = PHP_OS_FAMILY === 'Darwin' ? 'libphp.dylib' : 'libphp.so';
    $shared = $prefix . '/lib/' . $sharedName;
    $static = $prefix . '/lib/libphp.a';
    $resolved = $requested === 'auto' ? (is_file($static) ? 'mostly-static' : 'shared') : $requested;
    $required = $resolved === 'shared' ? $shared : $static;
    if (!is_file($required)) {
        fail("{$resolved} PHP embed library not found: {$required}");
    }
    return $resolved;
}

function build_runtime_manifest(string $binary, string $prefix, string $linkMode, array $profile, array $requiredExtensions): array
{
    $phpConfig = $prefix . '/bin/php-config';
    $phpVersion = is_executable($phpConfig) ? trim((string) shell_exec(escapeshellarg($phpConfig) . ' --version')) : null;
    $profileVersion = (string) ($profile['php']['version'] ?? '');
    if ($phpVersion !== null && $profileVersion !== '' && !version_matches_profile($phpVersion, $profileVersion)) {
        fail("PHP SDK version {$phpVersion} does not match runtime profile {$profileVersion}.");
    }
    $extensionValidation = inspect_runtime_extensions($prefix, $requiredExtensions);
    if ($extensionValidation['missing'] !== []) {
        fail('PHP SDK is missing runtime profile extensions: ' . implode(', ', $extensionValidation['missing']));
    }
    $dependencies = inspect_binary_dependencies($binary);
    return [
        'format' => 'vslim-runtime-audit-v1',
        'target' => $profile['target'] ?? null,
        'profile_status' => $profile['status'] ?? null,
        'link_mode' => $linkMode,
        'php_version' => $phpVersion,
        'zts' => true,
        'required_extensions' => $requiredExtensions,
        'extension_validation' => $extensionValidation,
        'binary_sha256' => hash_file('sha256', $binary),
        'dependencies' => $dependencies,
        'libphp_embedded' => $linkMode === 'mostly-static',
        'distribution_profile' => $linkMode === 'mostly-static' ? 'portable-glibc' : 'host-linked',
        'self_contained' => false,
    ];
}

function version_matches_profile(string $actual, string $profile): bool
{
    $expectedParts = explode('.', $profile);
    $actualParts = explode('.', $actual);
    return array_slice($actualParts, 0, count($expectedParts)) === $expectedParts;
}

function inspect_runtime_extensions(string $prefix, array $required): array
{
    $php = $prefix . '/bin/php';
    if (!is_executable($php)) {
        return ['status' => 'not-checked-no-cli', 'available' => [], 'missing' => []];
    }
    $command = escapeshellarg($php) . ' -n -r ' . escapeshellarg('echo json_encode(get_loaded_extensions());');
    $json = shell_exec($command);
    $available = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($available)) {
        return ['status' => 'not-checked-cli-failed', 'available' => [], 'missing' => []];
    }
    $available = array_map('strtolower', $available);
    $missing = array_values(array_diff(array_map('strtolower', $required), $available));
    return ['status' => 'checked', 'available' => $available, 'missing' => $missing];
}

function inspect_binary_dependencies(string $binary): array
{
    if (PHP_OS_FAMILY === 'Darwin') {
        exec('otool -L ' . escapeshellarg($binary), $lines, $status);
        if ($status !== 0) {
            return [];
        }
        return array_values(array_map(
            static fn(string $line): string => preg_replace('/\s+\(compatibility.*$/', '', trim($line)),
            array_slice($lines, 1)
        ));
    }
    if (PHP_OS_FAMILY === 'Linux') {
        exec('ldd ' . escapeshellarg($binary) . ' 2>&1', $lines, $status);
        $output = implode("\n", $lines);
        if (str_contains($output, 'not a dynamic executable') || str_contains($output, 'statically linked')) {
            return [];
        }
        return array_values(array_filter(array_map('trim', $lines)));
    }
    return [];
}
