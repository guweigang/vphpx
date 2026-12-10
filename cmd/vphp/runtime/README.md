# VPHP embedded PHP runtime (Experimental)

VPHP owns this runtime: the V HTTP transport, ZTS libphp host, executable linking, application payload extraction and runtime audits. VSlim supplies the framework and PHP extension. VPHP owns both application image assembly and executable builds.

Build an application image with `vphp build /path/to/app` or `vphp build /path/to/app --runtime=image`. Build an executable with the downloaded VPHP binary:

```sh
vphp build /path/to/app --runtime=embedded \
  --embed-prefix=/usr/local/php-embed \
  --extension=/path/to/zts/application.so \
  --link-mode=shared --output=dist/my-app
```

The binary bundles the runtime sources and image assembler. A separate VPHP or VSlim source checkout is unnecessary. Builds still require V, a C compiler, PHP with ZipArchive, an embed-enabled ZTS PHP SDK, and a matching application extension. For VSlim, build that extension with `make -C vslim zts-extension VPHP_EMBED_PREFIX=/usr/local/php-embed`.

The first application adapter reads `composer.json`, `public/index.php` and `vslim.yaml`. It embeds the sorted application image and extension, then extracts them to a content-addressed cache on startup. Each request receives a fresh PHP request startup/shutdown lifecycle; the module remains loaded throughout the server lifetime. PHP lanes consume requests from a FIFO queue. Templates default to one lane pending extension multi-lane validation.

Link modes:

- `shared`: links the matching `libphp.so` or `libphp.dylib`, for local development.
- `mostly-static`: links `libphp.a`; dynamic application extensions still require compatible glibc and their native dependencies. The audit must contain no dynamic libphp dependency.

Fully static output requires built-in application module registration and is currently rejected. Runtime profiles under `runtime/` retain the verified SDK versions and planned distribution targets. No mode currently claims a fully self-contained distribution.

For runtime development and regression tests:

```sh
make -C cmd/vphp/runtime build
make -C cmd/vphp/runtime test
make -C cmd/vphp/runtime serve
```

`VPHP_EMBED_PREFIX` selects the SDK. `VPHP_EXTENSION_PATH` selects the extension for the development server. Production application binaries contain their extension. Static routing rejects PHP-like source extensions; canonical path checks prevent document-root and symlink traversal. Bind explicitly to a public host when remote access is required.

The existing CLI smoke entry also covers the downloaded binary's embedded assets. To run the SDK-backed runtime tests and executable HTTP regression there, set both variables:

```sh
VPHP_TEST_EMBED_PREFIX=/usr/local/php-embed \
VPHP_TEST_APP_EXTENSION="$PWD/vslim/build/zts/vslim.so" \
sh cmd/vphp/tests/smoke.sh
```

The executable regression hides the source application before testing GET, POST, static assets and a subsequent request, with a fresh extraction cache.
