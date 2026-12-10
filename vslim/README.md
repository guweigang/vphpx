# VSlim

Documentation entry:

- overview: [docs/OVERVIEW.md](docs/OVERVIEW.md)
- capability map: [docs/capabilities.md](docs/capabilities.md)
- maturity roadmap: [docs/maturity-roadmap.md](docs/maturity-roadmap.md)

`VSlim` 是一个运行在 `vphp` 之上的 PHP 微框架扩展，核心目标是给 PHP 用户提供熟悉的 runtime builder 体验，并探索把完整 PHP 应用交付成独立可执行文件：

```bash
bin/vslim serve
vphp build --runtime=image --target=linux-arm64
```

`bin/vslim serve` 使用开发者当前的 PHP，继承已有的 `php.ini` 和扩展。`vphp build` 收集应用代码、Composer 依赖、静态资源及 `ext-*` 需求，生成供目标 Runtime 使用的应用镜像。`--runtime=embedded` 可以把镜像和 VSlim ZTS 扩展编进可执行文件，shared 模式依赖匹配的 `libphp`。

当前 Runtime profile 分开记录实际验证结果和平台目标：`server/runtime/macos-arm64.json` 是已跑通的 host-linked 基线；`server/runtime/linux-arm64.json` 已在本机 OrbStack 验证 PHP 8.5.10 ZTS embed SDK 与匹配的 VSlim 扩展加载，但单文件 HTTP smoke 和扩展外部库收敛仍未完成；`server/runtime/linux-amd64.json` 留给后续 CI。

- `VSlim\App` 负责路由注册、分发、middleware、phase middleware
- `VSlim\Cli\App` 负责共享 app service graph 上的 command bootstrap / discovery / execution
- `VSlim\VHttpd\Request` / `VSlim\VHttpd\Response` 提供轻量 request/response facade
- `VSlim\Stream\Response` 提供扩展原生流式响应类型
- `VSlim\WebSocket\App` 提供扩展原生 WebSocket handler
- `VSlim\Mcp\App` 提供扩展原生 MCP handler
- `VSlim\View` / `VSlim\Controller` 提供轻量 MVC 能力；View 现在按“指令 + 表达式 + 变量路径”三层组织
- `VSlim\Container` / `VSlim\Config` 提供基础依赖注入与 TOML 配置
- `VSlim\Database\Config` / `VSlim\Database\Manager` / `VSlim\Database\Query` 提供 mysql-first 的连接池、事务与轻量 query builder
- `VSlim\Validate\Validator`、`VSlim\Session\StartMiddleware`、`VSlim\Auth\RequireAuthMiddleware` 提供轻量 validation、cookie session、auth/guest middleware
- `app()->testing()` 提供轻量测试 harness，支持 service/config override、quick dispatch、cookie jar、session/auth helper 和 response 断言
- `dispatchEnvelope(...)` / `dispatchRequest(...)` 提供和 worker / `vhttpd` 的集成边界

## 开发、应用构建与 Runtime 的边界

默认的新应用开发入口是 `vslim serve`，调用当前 PHP 的内置开发服务器。应用镜像与可执行文件统一由 `vphp build` 负责，收集代码、Composer 依赖、静态资源和 PHP 扩展需求。VSlim 只负责框架与扩展本身。VSlim 扩展自身由 `make -C vslim build` 构建。

Embedded PHP Runtime 的源码、编译、链接与可执行文件生成归 VPHP 所有，源码位于 `cmd/vphp/runtime`，入口是 `vphp build --runtime=embedded`。VSlim 发布包不再附带 embedded server。

`vhttpd` 仍是可选的独立 transport/runtime 集成，适合已有 vhttpd 部署、worker envelope、独立数据库 upstream 等场景。这条边界可以理解成：

- `vhttpd` 负责“怎么跑”
- `VSlim` 负责“怎么写”

更展开一点：

- `vhttpd`
  - 是 transport / runtime / worker 层
  - 可以通过 PHP package 承载现有 PHP 应用
  - 包括 `wordpress`、`laravel`、`symfony`、普通 PHP app
  - 并把 stream、websocket、mcp 这类运行时能力带给它们
- `VSlim`
  - 是原生框架层
  - 不是为了兼容现有框架而存在
  - 而是把这些能力直接内建成一等应用模型
  - 开箱即用，不需要再靠外部 PHP package 拼 runtime 能力

所以：

- 如果你已经有现成 PHP 项目
  - 优先看 `vhttpd + php package`
- 如果你要新写一个原生利用 stream / websocket / mcp / worker 的应用
  - 优先看 `VSlim`

## 它和上游 Web Server 的关系

`VSlim` 不绑死某一种开发或部署方式。

更准确地说：

- `VSlim`
  - 负责应用层：route / middleware / controller / PSR bridge / response normalization
- 上游 web server / runtime
  - 负责 transport：socket / keep-alive / TLS / process model / static files / reverse proxy

当前推荐把接入方式分成 4 类看：

- `vslim serve`
  - 新应用的默认本地入口
  - 使用当前 PHP 的内置服务器，继承本机 PHP 扩展生态

- `vphp build` / `vphp build --runtime=image`
  - 生成 `.vslim-app` 应用镜像和 `.manifest.json` 依赖清单
  - 从 `composer.json` / `composer.lock` 收集生产 `ext-*` 需求

- `vphp build --runtime=embedded`
  - 由 VPHP 装配镜像并编译、链接 Embedded PHP Runtime
  - 属于实验功能；shared 模式仍依赖匹配的 `libphp`

- PHP 内置 server
  - 适合本地开发和最小 demo
  - 通常是 `php -S ... demo_app.php`
  - 入口一般是 `VSlim\VHttpd\Request -> $app->dispatchRequest(...) -> VSlim\VHttpd\Response`
- `vhttpd` + php-worker
  - 适合当前主线 worker/runtime 集成
  - transport 边界可以是 envelope，也可以是 `Psr7Adapter`
  - 这条链路里 `VSlim\VHttpd\Request/Response` 更像 worker facade，框架内核正在继续收成 PSR-7 / PSR-15 主通道
- nginx / Apache / Caddy + PHP-FPM
  - 适合传统部署
  - nginx 只做 reverse proxy / static / process boundary
  - PHP 侧可以自己把全局变量组装成 `VSlim\VHttpd\Request`，也可以直接走 PSR-7 request adapter

一句话：

- `VSlim\VHttpd\Request/Response` 是 transport-friendly facade
- `Psr\Http\Message\ServerRequestInterface` / `ResponseInterface` 是框架内部更标准的 HTTP 契约
- `vhttpd`、PHP 内置 server、nginx 只是不同的上游接入方式，不改变 `VSlim` 作为框架层的定位
- `vhttpd` 是最重要的原生 runtime 集成对象，但不是 `VSlim` 的唯一宿主

这份 README 只做两件事：

1. 给一个最简单、能跑通的 tutorial
2. 作为整个 `docs/` 的索引页

注意：本文档以代码和测试为准，旧文档只作为历史参考。

## 从哪里开始

如果你的目标是“起一个新项目，同时带 HTTP 和 CLI 入口”，推荐按这个顺序读：

1. 项目模板入口：
   [`templates/app/README.md`](templates/app/README.md)
2. 更接近真实目录布局的骨架示例：
   [`examples/skeleton/README.md`](examples/skeleton/README.md)
3. 骨架分层和 `bootstrapDir()` 设计说明：
   [`docs/app/skeleton.md`](docs/app/skeleton.md)
4. 数据库与测试：
   [`docs/database/README.md`](docs/database/README.md)
   [`docs/testing/README.md`](docs/testing/README.md)
5. 从初始化到上线的操作清单：
   [`docs/operations/README.md`](docs/operations/README.md)
6. 当前能力总表：
   [`docs/capabilities.md`](docs/capabilities.md)

如果你只是想先理解 API 和 builder，再继续往下读这份 README 即可。

## 推荐业务栈

如果你想按一套“简单但成熟”的方式开始写业务，当前推荐主路径是：

1. 用 `config/*.toml` 管理配置
2. 用 `app()->database()` / `app()->migrator()` 管数据库
3. 用 `app()->validate(...)` 做输入校验
4. 用 `app()->startSessionMiddleware()` + `app()->authMiddleware()` 管会话和登录态
5. 用 `app()->testing()` 写集成测试

对应文档：

- [`docs/config/config.md`](docs/config/config.md)
- [`docs/database/README.md`](docs/database/README.md)
- [`docs/testing/README.md`](docs/testing/README.md)
- [`docs/operations/README.md`](docs/operations/README.md)

## 数据库 transport 怎么选

`VSlim` 现在有两条数据库主路径：

- `database.transport = "direct"`
  - `VSlim` 进程内直接连 MySQL
  - 适合本地开发、单机服务、最短链路
  - 优点是路径短、调试简单
  - 代价是扩展本体会直接依赖 MySQL/MariaDB 原生客户端运行库
- `database.transport = "vhttpd_upstream"`
  - `VSlim` 通过 unix socket 请求 `vhttpd` 访问数据库
  - 适合 worker/runtime 主部署路径
  - 优点是连接池、事务会话和原生依赖都收敛到 `vhttpd`
  - 更适合多 worker、多进程和跨平台发布

当前推荐策略很简单：

- 本地开发、最薄 demo
  - 先用 `direct`
- 生产 worker/runtime、尤其是你已经在用 `vhttpd`
  - 优先用 `vhttpd_upstream`

如果你要直接走 `vhttpd` 托管数据库，继续看：

- [`docs/database/vhttpd-upstream.md`](docs/database/vhttpd-upstream.md)

## 测试分层

VSlim 的 runtime 集成测试需要 `vhttpd` checkout。默认目录布局是：

```text
<workspace>/
  vphpx/
  vhttpd/
```

如果你的 `vhttpd` 不在 `vphpx` 同级，给命令显式传 `VHTTPD_ROOT=/path/to/vhttpd`。

日常开发默认跑：

```bash
make test
```

默认回归使用 PATH 中的 V 运行架构边界扫描，并执行轻量 PHPT。要同时运行全部 PHPT，可在准备好运行时依赖后执行 `VSLIM_INCLUDE_RUNTIME_TESTS=1 make test`。

涉及 VSlim 或 VPHP 的 PR 和 `main` 分支推送会在 VSlim CI 矩阵中运行边界扫描和 PHPT 冒烟测试。

需要跑完整 runtime 集成回归时，使用：

```bash
make runtime-check
```

这条命令会先构建预编译的 [vhttpd](../vhttpd/vhttpd)，再运行 `httpd` / `vhttpd` / `worker` 相关测试。

## IDE Stubs

如果你希望 IDE 对 `vslim` 扩展类和全局函数做自动补全，可以直接生成一份只给 IDE / 静态分析器读取的 stub 文件：

```bash
make stubs
```

默认会把结果写到 [stubs/vslim.php](stubs/vslim.php)。生成器读取扩展的 Reflection 信息和构建时生成的 `*.stub-expressions.json`，把 attribute 引用和参数默认值中的 PHP 表达式保留在 stub 源码里。用 `--extension` 指定其他位置时，把同次构建的 JSON 文件放在扩展旁边。导出 API 有改动后可以重新运行 `make stubs`。

如果你想指定输出路径，也可以直接执行：

```bash
php scripts/generate_stubs.php --output=/absolute/path/to/vslim.php
```

这份 stub 只用于 IDE / 静态分析，不应该在生产环境里 `require`。

## Release Bundles

`vslim` 现在有一套统一的 release 打包入口：

```bash
make dist
```

这会先构建当前平台扩展，再打出一个 release bundle，里面至少包含：

- `extension/vslim/`
  当前平台的预编译扩展目录，里面包含 `vslim.so`/`php_vslim.dll`
- `extension/vslim/runtime/`
  扩展依赖的原生运行库，例如 mysql / mariadb client
- `extension/vslim/runtime/plugin/`
  Linux 下随 bundle 一起携带的 mysql / mariadb client auth plugins（如果检测到）
- `template/`
  可直接起项目的 app 模板
- `docs/`
  上游 README 和模板说明

如果只想打模板 + bridge source 包，用：

```bash
make dist-source
```

当前 GitHub workflow 的发布策略是：

- Linux amd64：发布二进制 bundle
- macOS amd64：发布 Intel 二进制 bundle
- macOS arm64：发布 Apple Silicon 二进制 bundle
- Windows amd64：发布 x64 二进制 bundle

Windows bundle 的原生 DLL 通过 PHP 官方 devel pack + `nmake` 构建，目标是与 PHP `8.5`、`NTS`、`x64` 的 MSVC toolchain 保持一致。V 侧在 Windows job 中只负责 `emit-only` 生成桥接 C，最终 `php_vslim.dll` 由 MSVC 编译链产出。

如果你选择 `database.transport = "direct"`，运行时还需要让 PHP 能找到 bundle 里的数据库客户端库：

- macOS
  - `DYLD_LIBRARY_PATH=./extension/vslim/runtime`
- Linux
  - `LD_LIBRARY_PATH=./extension/vslim/runtime`
- Windows
  - 把 `extension\\vslim` 或 `extension\\vslim\\runtime` 加到 `PATH`

如果你把 bundle 安装到 PHP 的 `extension_dir`，推荐目录结构是：

- `extension_dir/vslim/vslim.so`
- `extension_dir/vslim/runtime/...`

然后在 `php.ini` 里写：

```ini
extension=vslim/vslim.so
```

如果你不想处理这层原生库发现，优先改用 `database.transport = "vhttpd_upstream"`。

## PSR 进展

当前主线已经不再以 legacy 兼容为目标；除了和 `vhttpd` 对接的 request / response 边界需要继续兼容生态，其余有 PSR 规范的位置都按 PSR 语义收口。

当前已经落地并稳定回归的部分：

- `PSR-7`
  原生提供 `VSlim\Psr7\Stream` / `Request` / `ServerRequest` / `Response` / `Uri` / `UploadedFile`
  `Uri` 支持 PHP 的 `clone` 和 `serialize()` / `unserialize()`。往返保留各 URI 组件和显式端口。
  `Request`、`ServerRequest` 和 `Response` 支持 PHP 的 `clone`。克隆独立保存消息元数据，并共享原消息体流及其读取位置。
- `PSR-15`
  `VSlim\App`、route / group / global middleware、`before()` / `after()` phase middleware 都走 PSR-15 request/handler 语义
  中间件可用 `$app->requestState()[$request]` 保存请求对象附带的数据。每个应用有一张原生
  `WeakMap`，以对象身份区分请求，请求对象被回收时对应条目自动释放。
  PHP 8.6 起，`$app->bindRequestState($request, $state)` 可让条目和调用方的变量共享同一个引用。
- `PSR-17`
  原生提供 `VSlim\Psr17\*Factory`
- `PSR-14`
  原生提供 `VSlim\Psr14\EventDispatcher` / `ListenerProvider`，支持 exact / parent / interface / wildcard listener 解析与 stoppable event
  `listenWeak(eventClass, listener)` 接受闭包和可调用对象。调用方持有对象时监听器才会执行，`'*'` 可用于注册通配监听器。
  `count($provider)` 与 `listenerCount()` 都统计仍有效的注册，同一个监听器的重复注册分别计数。
- `PSR-11`
  PHP 8.4 起可用 `Container::lazyProxy(id, className, initializer)` 注册原生惰性服务。
  容器返回同一个代理。首次读取代理的属性时，PHP 调用初始化器取得实际服务对象。
  `VSlim\Container`、`ContainerException`、`NotFoundException` 已支持接口绑定与 first-touch metadata 查询
- `PSR-3`
  `VSlim\Log\PsrLogger` 已对齐 `LoggerInterface`，非法 level 会抛 `InvalidArgumentException`；`VSlim\App::psrLogger()` 会稳定复用同一个 PSR-3 wrapper，并始终绑定当前 native logger；`VSlim\App` 还会把 `logger` 与 `Psr\Log\LoggerInterface` 同步进 container
- `PSR-16`
  原生提供 `VSlim\Psr16\Cache` / `CacheException` / `InvalidArgumentException`；当前实现是 worker-local in-memory cache，已覆盖 first-touch 接口绑定、mixed value、iterable key/value、TTL 与异常语义，并支持注入 `Psr\Clock\ClockInterface`
- `PSR-6`
  原生提供 `VSlim\Psr6\CacheItemPool` / `CacheItem` / `CacheException` / `InvalidArgumentException`；当前实现与 `PSR-16` 一样是 worker-local in-memory cache，已覆盖 deferred write、expiration、first-touch 接口绑定与异常语义，并支持注入 `Psr\Clock\ClockInterface`
- `PSR-18`
  原生提供 `VSlim\Psr18\Client` / `ClientException` / `RequestException` / `NetworkException`；已覆盖 first-touch 接口绑定、异常 `getRequest()` 契约和 invalid-request 失败路径
- `PSR-20`
  时钟返回原生 `DateTimeImmutable`。PSR-6 和 PSR-16 用同一个时钟快照处理
  `DateInterval`，保留 PHP 的时区和日历计算行为。
  原生提供 `VSlim\Psr20\Clock`；`now()` 直接返回 `DateTimeImmutable`，并已覆盖 first-touch 接口绑定与返回类型契约；`VSlim\App`、`PSR-16`、`PSR-6` 已能接入注入的 `ClockInterface`，其中 `VSlim\App` 还会把 `clock` 同步进内置 container

这轮收进来的关键点：

- `PSR-7 / 17` 不只是“行为像”，现在连 PHP 层接口签名也进一步对齐了更完整的 PSR contract
- `PSR-7` 这轮继续补齐了几个容易被忽略但很关键的 contract：
  `getHeaders()` 现在保留原始 header 大小写；
  `withMethod()` / `createRequest()` / `createServerRequest()` 不再默默吞掉空 method；
  `withRequestTarget()` 现在会拒绝带空白的非法 target；
  `ServerRequest` 的 `serverParams` / `cookieParams` / `queryParams` 会保留数组结构，不再先被压平成字符串 map
- `PSR-14` 使用 `@[vphp.PhpReturnType(php_type: 'object')]` 和 `@[vphp.PhpReturnType(php_type: 'iterable')]`，按官方签名导出 `dispatch(object): object` 和 `getListenersForEvent(object): iterable`
- `PSR-16` 现在已经有一版可回归的 simple cache：`null|int|DateInterval` TTL、`iterable` keys / values、invalid key / invalid iterable key 异常路径都已按 contract 收口；当前边界明确是“单实例 / 单 worker 内存缓存”，还不是跨 worker 共享存储
- `PSR-6` 现在也已经接上了完整的 cache item / item pool contract：`CacheItemInterface` / `CacheItemPoolInterface` 的 first-touch 绑定、`static` fluent return、`iterable getItems()`、`saveDeferred()` / `commit()` 和绝对/相对过期时间都已回归；当前边界同样明确是“单实例 / 单 worker 内存缓存”
- `PSR-18` 已经不只是 first-touch `instanceof` 绿了；异常对象现在也有稳定的 request identity contract，可直接回归 `attachRequest()` / `getRequest()` 和 `sendRequest()` 的签名元数据
- `PSR-20` 不再只是独立 class；`VSlim\Psr20\Clock::now()` 按标准直接吐出 `DateTimeImmutable`，`PSR-16 / PSR-6` 的 TTL / expiration 路径已经可以统一走注入的 `ClockInterface`，`VSlim\App` 的 runtime trace 时间戳也已经能走 app-level clock，并且 `container()->get('clock')` / `container()->get(Psr\Clock\ClockInterface::class)` 都会同步拿到同一个 clock 对象
- `Stream::seek/read/write`、`Response::withStatus`、`Request/ServerRequest::withUri`、多组 `Psr17` factory 参数已经放宽到更接近官方接口的 mixed / optional 语义
- `PSR-7 / 15 / 17` 与 `PSR-11` 都补了 first-touch / autoload binding 用例，避免只有“先 require 接口再 instanceof”这条路径是绿的
- `vhttpd -> VSlim` 的 `PSR-7 / PSR-15` worker 对接链路保持可用

当前 README 对应的高价值回归覆盖包括：

- `tests/test_vslim_logger_psr3.phpt`
- `tests/test_vslim_logger_psr3_first_touch.phpt`
- `tests/test_vslim_app_logger_container_integration.phpt`
- `tests/test_vslim_app_psr_logger_integration.phpt`
- `tests/test_vslim_psr14_first_touch.phpt`
- `tests/test_vslim_psr14_contracts.phpt`
- `tests/test_vslim_psr16_first_touch.phpt`
- `tests/test_vslim_psr16_cache_behaviour.phpt`
- `tests/test_vslim_psr16_clock_integration.phpt`
- `tests/test_vslim_psr6_first_touch.phpt`
- `tests/test_vslim_psr6_cache_behaviour.phpt`
- `tests/test_vslim_psr6_clock_integration.phpt`
- `tests/test_vslim_psr18_first_touch.phpt`
- `tests/test_vslim_psr18_contracts.phpt`
- `tests/test_vslim_app_clock_integration.phpt`
- `tests/test_vslim_app_clock_container_integration.phpt`
- `tests/test_vslim_borrowed_framework_getters.phpt`
- `tests/test_vslim_psr20_first_touch.phpt`
- `tests/test_vslim_psr20_contracts.phpt`
- `tests/test_vslim_psr7_stream_semantics.phpt`
- `tests/test_vslim_psr7_validation_semantics.phpt`
- `tests/test_vslim_psr7_psr17_interface_contracts.phpt`
- `tests/test_vslim_psr7_psr15_first_touch.phpt`
- `tests/test_vslim_psr15_app_handle.phpt`
- `tests/test_vslim_psr15_container_middleware.phpt`
- `tests/test_vslim_psr15_mixed_middleware.phpt`
- `tests/test_vslim_container_psr11_ext.phpt`
- `tests/test_vslim_container_psr11_instanceof_first_touch.phpt`
- `tests/test_vslim_container_psr11_catch_first_touch.phpt`
- `tests/test_vslim_container_psr11_class_string_first_touch.phpt`
- `tests/test_psr7_bridge.phpt`
- `tests/test_psr7_bridge_laminas.phpt`
- `tests/test_psr7_worker_app.phpt`
- `tests/test_psr15_worker_app.phpt`
- `tests/test_psr15_worker_stack.phpt`

如果你想看长期目标、推进顺序和哪些能力应该先升级 `vphp` 再下放，继续看 [`docs/psr-roadmap.md`](docs/psr-roadmap.md)。

## 1 分钟认识 VSlim

最小可用对象是 `VSlim\App`。你注册路由，然后直接 dispatch：

```php
<?php

use Psr\Http\Message\ServerRequestInterface;

$app = new VSlim\App();

$app->get('/hello/:name', function (ServerRequestInterface $req) {
    return new VSlim\VHttpd\Response(
        200,
        'Hello, ' . $req->getAttribute('name'),
        'text/plain; charset=utf-8'
    );
});

$res = $app->dispatch('GET', '/hello/codex');

echo $res->status . PHP_EOL;
echo $res->body . PHP_EOL;
```

输出：

```text
200
Hello, codex
```

## CLI Quickstart

`VSlim\Cli\App` 现在已经能和 `VSlim\App` 共用 bootstrap、container 和配置图，所以一个项目可以同时暴露 HTTP 入口和 CLI 入口，而不需要维护两套装配逻辑。

最小示例：

```php
<?php

$cli = new VSlim\Cli\App();
$cli->bootstrapDir(__DIR__);

$exitCode = $cli->runArgv([
    'bin/vslim',
    'about',
    '--format=json',
]);
```

如果 command 对象实现了 `definition(): array`，runtime 会自动完成几件事：

- 在 `run()` / `runArgv()` 之前先解析 arguments / options
- 通过 `argument()` / `option()` / `warnings()` 暴露解析结果
- 为 `--help` / `commandHelp()` 自动生成 usage、options、examples、notes
- 在解析失败时输出错误信息并附带对应 command usage

参数和选项的 `type` 可以使用字符串，也可以使用
`VSlim\Cli\InputValueType`。例如，`['name' => 'count', 'type' => VSlim\Cli\InputValueType::Int]`
会把命令行输入解析为整数。枚举的 case 是 `String`、`Bool`、`Int` 和 `Float`，backing 值分别是 `string`、`bool`、`int` 和 `float`。原有带下划线的名称仍返回原 case 对象，在 PHP 8.4 及以上访问这些别名会发出弃用通知。

`multiple` 参数和选项的 `default` 可以提供数组或生成器。默认值按迭代顺序读取，重复的键也会保留对应的值。命令的 `definition()` 可能在注册和执行时分别读取，因此应在方法内创建新的生成器。

模板里自带的 [`AboutCommand.php`](templates/app/app/Commands/AboutCommand.php) 就是最小参考；更具体的模板说明见 [`templates/app/README.md`](templates/app/README.md)。

如果你想直接看“HTTP 入口 + CLI 入口 + provider/module/middleware/controller”怎样一起落到一个项目目录里，继续按这个顺序看最顺手：

1. [`templates/app/README.md`](templates/app/README.md)
2. [`examples/skeleton/README.md`](examples/skeleton/README.md)
3. [`examples/README.md`](examples/README.md)

## 性能
在MacBook Air M2 + 4 个 PHP 进程的条件下，用 K6 压测，详情如下

### 核心指标
| 指标         | 数值            | 评价     |
| ------------ | --------------- | -------- |
| 吞吐量       | **5,019 req/s** | 优秀     |
| 平均响应时间 | **3.1ms**       | 非常快   |
| P95 响应时间 | **5.65ms**      | 很稳定   |
| 最大响应时间 | 29.1ms          | 无尖刺   |
| 错误率       | **0%**          | 完美     |
| 并发用户     | 30 VUs          | 中等压力 |

### 总体评价
这个成绩在 MacBook Air M2 + 4 个 PHP 进程的条件下非常亮眼：

- 5000+ req/s 对于 PHP 来说属于高性能范畴，说明你的框架/服务本身开销很低
- 3ms 平均延迟极低，结合 0 错误率，说明系统完全没有过载
- P95 仅 5.65ms，延迟分布非常集中，没有长尾问题
- 627,497 次 checks 全部通过，业务逻辑正确性 100%


```bash
k6 run k6_demo.js

         /\      Grafana   /‾‾/  
    /\  /  \     |\  __   /  /   
   /  \/    \    | |/ /  /   ‾‾\ 
  /          \   |   (  |  (‾)  |
 / __________ \  |_|\_\  \_____/ 


     execution: local
        script: k6_demo.js
        output: -

     scenarios: (100.00%) 1 scenario, 30 max VUs, 55s max duration (incl. graceful stop):
              * mixed_routes: Up to 30 looping VUs for 50s over 3 stages (gracefulRampDown: 5s, gracefulStop: 30s)



  █ THRESHOLDS 

    checks
    ✓ 'rate>0.99' rate=100.00%

    http_req_duration
    ✓ 'p(95)<800' p(95)=5.65ms
    ✓ 'p(99)<1500' p(99)=8.61ms

    http_req_failed
    ✓ 'rate<0.01' rate=0.00%

    server_error_rate
    ✓ 'rate<0.005' rate=0.00%


  █ TOTAL RESULTS 

    checks_total.......: 627497  12549.903605/s
    checks_succeeded...: 100.00% 627497 out of 627497
    checks_failed......: 0.00%   0 out of 627497

    ✓ api users no 5xx
    ✓ api users status 200
    ✓ api users json
    ✓ unauthorized status 401
    ✓ hello status 200
    ✓ hello has body
    ✓ hello request-id header
    ✓ health status 200
    ✓ health body ok
    ✓ forms status 200
    ✓ forms json ok

    CUSTOM
    server_error_rate..............: 0.00%  0 out of 250976

    HTTP
    http_req_duration..............: avg=3.1ms  min=130µs    med=3.05ms max=29.1ms  p(90)=5.15ms p(95)=5.65ms
      { expected_response:true }...: avg=3.1ms  min=130µs    med=3.05ms max=29.1ms  p(90)=5.15ms p(95)=5.65ms
    http_req_failed................: 0.00%  0 out of 250976
    http_reqs......................: 250976 5019.505443/s

    EXECUTION
    iteration_duration.............: avg=3.12ms min=145.12µs med=3.08ms max=29.13ms p(90)=5.17ms p(95)=5.67ms
    iterations.....................: 250976 5019.505443/s
    vus............................: 1      min=0           max=29
    vus_max........................: 30     min=30          max=30

    NETWORK
    data_received..................: 52 MB  1.0 MB/s
    data_sent......................: 24 MB  479 kB/s




running (50.0s), 00/30 VUs, 250976 complete and 0 interrupted iterations
mixed_routes ✓ [======================================] 00/30 VUs  50s
```

## Tutorials

### Tutorial 1：最简单的路由

```php
<?php

$app = new VSlim\App();

$app->get('/ping', function () {
    return 'pong';
});

$res = $app->dispatch('GET', '/ping');
echo $res->status . PHP_EOL; // 200
echo $res->body . PHP_EOL;   // pong
```

这里可以先记住 3 个事实：

- handler 可以返回 `string`
- `string` 会被自动归一化成 `200 text/plain`
- `dispatch()` 直接返回 `VSlim\VHttpd\Response`

### Tutorial 2：读取路径参数、query 和 body

```php
<?php

use Psr\Http\Message\ServerRequestInterface;

$app = new VSlim\App();

$app->post('/users/:id', function (ServerRequestInterface $req) {
    $query = $req->getQueryParams();
    parse_str((string) $req->getBody(), $body);
    return [
        'status' => 200,
        'content_type' => 'application/json; charset=utf-8',
        'body' => json_encode([
            'id' => $req->getAttribute('id'),
            'trace' => $query['trace_id'] ?? null,
            'name' => $body['name'] ?? null,
        ], JSON_UNESCAPED_UNICODE),
    ];
});

$res = $app->dispatchBody(
    'POST',
    '/users/7?trace_id=demo',
    'name=neo'
);

echo $res->body . PHP_EOL;
```

这里用到了：

- `getAttribute()` 读取路由参数
- `getQueryParams()` 读取 query string
- `getBody()` 读取原始 body
- handler 也可以返回数组或实现 `ArrayAccess` 的对象，VSlim 会读取 `status`、`body`、`content_type` 和 `headers` 并归一化成 `Response`。
- handler 返回 `Stringable` 对象时，VSlim 可将其转换为文本响应。响应对象和 `ArrayAccess` 字段优先处理。
- handler 也可直接返回 `JsonSerializable` 对象生成 JSON 响应。响应对象、`ArrayAccess` 字段和 `Stringable` 转换优先处理。

### Tutorial 3：middleware、before、after

```php
<?php

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

$app = new VSlim\App();

$app->middleware(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $query = $request->getQueryParams();
        if (($query['token'] ?? '') !== 'demo') {
            return (new VSlim\Psr7\Response(403, ''))->withBody(new VSlim\Psr7\Stream('forbidden'));
        }
        return $handler->handle($request);
    }
});

$app->before(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getUri()->getPath() === '/healthz') {
            return (new VSlim\Psr7\Response(200, ''))->withBody(new VSlim\Psr7\Stream('ok-from-before'));
        }
        return $handler->handle($request);
    }
});

$app->after(new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('x-demo', 'yes');
    }
});

$app->get('/hello/:name', function (ServerRequestInterface $req) {
    return 'hello:' . $req->getAttribute('name');
});

$res = $app->dispatch('GET', '/hello/codex?token=demo');
echo $res->status . PHP_EOL;
echo $res->body . PHP_EOL;
echo $res->header('x-demo') . PHP_EOL;
```

行为规则：

- `before()` / `after()` 是独立的 phase middleware 通道，使用 PSR-15 `process()` 签名
- `before()` 可以短路返回响应，也可以 `return $handler->handle($request);`
- `before()` 在继续链路里对内建 PSR request 做的修改会继续传给后续 route / middleware；当前已验证 `withAttribute()` 的 `string/int/bool/array`，以及 `withMethod()` / `withUri()` / `withHeader()` / `withQueryParams()` / `withParsedBody()` / `withBody()`
- `middleware()` 默认注册到标准 PSR-15 通道，必须实现 `process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface`。`middleware()` 和 `groupMiddleware()` 都接受可选的 `phase`，可传 `VSlim\MiddlewarePhase::before` 或 `VSlim\MiddlewarePhase::after` 注册到对应阶段。 需要抽象注册入口时，可用 `VSlim\MiddlewareRegistrar` 作为类型，接口的 `middleware()` 也以 `MiddlewarePhase::standard` 为默认值。
- 固定字符串请求属性和响应头可以使用内置的 `VSlim\Middleware\AttributeHeader`：

  ```php
  $app->middleware(new VSlim\Middleware\AttributeHeader('trace.source', 'api', 'X-Source', 'api'));
  ```

  该类实现 PSR-15，可与 PHP 中间件按注册顺序混用；在 VSlim 标准中间件链中，属性和响应头操作由 V 实现，避免逐层调用 PHP 用户态。`before` / `after` 阶段及其他 PSR-15 处理器仍通过公开的 `process()` 方法执行。它处理的是固定字符串，不会替代动态鉴权、CORS 等业务逻辑。
- `after()` 包裹最终响应，可以返回一个新的 `Response`

### Tutorial 4：group 和命名路由

```php
<?php

use Psr\Http\Message\ServerRequestInterface;

$app = new VSlim\App();
$app->set_base_path('/demo');

$api = $app->group('/api');

$api->get_named('users.show', '/users/:id', function (ServerRequestInterface $req) {
    return 'user:' . $req->getAttribute('id');
});

echo $app->url_for('users.show', ['id' => '42']) . PHP_EOL;
echo $app->url_for_abs('users.show', ['id' => '42'], 'https', 'example.local') . PHP_EOL;

$redirect = $app->redirect_to('users.show', ['id' => '42']);
echo $redirect->status . PHP_EOL;
echo $redirect->header('location') . PHP_EOL;
```

输出类似：

```text
/demo/api/users/42
https://example.local/demo/api/users/42
302
/demo/api/users/42
```

说明：

- `set_base_path()` 会影响 `url_for*()` 生成的 URL
- `redirect_to()` 使用路由名生成 `location`
- `group('/api')` 会把该组下的路由统一加前缀

### Tutorial 5：resource / singleton

如果你想快速得到 REST 风格路由，可以直接注册 controller：

```php
<?php

use Psr\Http\Message\ServerRequestInterface;

final class UserController
{
    public function index(ServerRequestInterface $req): string { return 'index'; }
    public function show(ServerRequestInterface $req): string { return 'show:' . $req->getAttribute('id'); }
    public function store(ServerRequestInterface $req): string { return 'store'; }
    public function update(ServerRequestInterface $req): string { return 'update:' . $req->getAttribute('id'); }
    public function destroy(ServerRequestInterface $req): string { return 'destroy:' . $req->getAttribute('id'); }
    public function create(ServerRequestInterface $req): string { return 'create'; }
    public function edit(ServerRequestInterface $req): string { return 'edit:' . $req->getAttribute('id'); }
}

$app = new VSlim\App();
$app->container()->set(UserController::class, new UserController());
$app->resource('/users', UserController::class);
```

这会注册：

- `GET /users` -> `index`
- `GET /users/create` -> `create`
- `POST /users` -> `store`
- `GET /users/:id` -> `show`
- `GET /users/:id/edit` -> `edit`
- `PUT/PATCH /users/:id` -> `update`
- `DELETE /users/:id` -> `destroy`

如果你不需要 `create/edit` 这种页面路由，使用 `api_resource()`。resource/singleton controller 现在也建议直接用 PSR `ServerRequestInterface`。

### Tutorial 6：最简单的 View

```php
<?php

$app = new VSlim\App();
$app->set_view_base_path(__DIR__ . '/views');
$app->set_assets_prefix('/assets');

$res = $app->view('home.html', [
    'title' => 'VSlim Demo',
    'name' => 'neo',
]);

echo $res->contentType . PHP_EOL;
echo $res->body . PHP_EOL;
```

模板里可以直接用：

```html
<h1>{{ title | trim }}</h1>
<p>{{ name | trim }}</p>
<p>{{ trace | default("n/a") }}</p>
<script src="{{asset:app.js}}"></script>
```

也就是说，当前 `View` 不只是简单 token 替换，还支持轻量表达式，例如：

- `{{ title | trim }}`
- `{{ missing_title | default("Anonymous") }}`
- `{{ user.display_name() }}`

### Tutorial 7：worker / envelope 集成

当 VSlim 运行在 PHP worker 后面时，可以直接消费 envelope：

```php
<?php

$app = new VSlim\App();
$app->get('/hello/:name', function (Psr\Http\Message\ServerRequestInterface $req) {
    return 'hello:' . $req->getAttribute('name');
});

$res = $app->dispatchEnvelope([
    'method' => 'GET',
    'path' => '/hello/codex?trace_id=demo',
    'body' => '',
    'scheme' => 'https',
    'host' => 'example.local',
    'headers' => [
        'x-request-id' => 'req-1',
    ],
]);

echo $res->status . PHP_EOL;
echo $res->body . PHP_EOL;
echo $res->header('x-request-id') . PHP_EOL;
```

如果你更想要简单 map，可以使用：

```php
$map = $app->dispatch_envelope_map($envelope);
```

### Tutorial 8：最简单的流式响应

`VSlim\Stream\OllamaClient::fromConfig()` 的 `config` 参数类型是 `VSlim\Config`。

`VSlim\Stream\Response` 和 `VSlim\Stream\Factory` 都实现原生 PHP 接口
`VSlim\Stream\ResponseFactory`。两者的静态 `text(chunks: ...)` 和
`sse(events: ...)` 都返回 `VSlim\Stream\Response`。
`text(chunks: ...)` 和 `textWith(chunks: ...)` 接受 PHP stream resource，从当前读位置开始分块发送。
`Response::textFrom(factory: ...)` 和 `Response::sseFrom(factory: ...)`
在第一次迭代响应时调用工厂，工厂可以返回数组或 `Traversable`。
`textFrom()` 的工厂也可以返回 PHP stream resource，响应从该资源的当前读位置分块发送。
可用 `args: [...]` 传入工厂参数。整数键按位置传递，字符串键按参数名传递。
响应会在开始迭代返回值前释放自己持有的工厂和参数。

在 `VSlim\Task` 内迭代 `chunks()` 时，非阻塞 stream 暂时没有数据会让出当前任务，
同组任务可以继续生产数据。读取会在流可读时恢复，写端关闭后读完即结束。
`TaskHandle::cancel()` 也可以中断正在等待读取的任务。

`Task::waitAny([$first, $second])` 返回率先结束的原始任务句柄，支持 PHP 回调和 V 原生任务。
调用句柄的 `wait()` 可取得结果，或抛出原异常及取消原因。多个任务已经结束时，按传入顺序选第一个。
其余 PHP 任务可在之后继续等待或取消。已经挂起的任务继续使用原来的 Fiber、依赖和超时。
`Task::waitAny($tasks, timeoutMs: 1000)` 超时返回 `null`，任务仍可继续等待。
默认的 `-1` 表示无限期等待。传 `0` 只检查已经结束的任务，排队的任务保持原状。
等待上限适用于 Fiber 让出执行权后的调度。
`Task::waitAll($tasks, timeoutMs: 1000)` 给整批任务一个共同的等待上限。
批次完成后按传入顺序返回结果，或抛出原任务异常。超时返回 `null`，已有结果和异常可在后续等待时读取。
传 `0` 只检查整批任务是否已经结束。
`Task::waitAllSettled($tasks, timeoutMs: 1000)` 按传入顺序汇总每项结果。成功项是
`['status' => 'fulfilled', 'value' => $value]`，异常或取消项是
`['status' => 'rejected', 'reason' => $throwable]`。`reason` 保留原来的异常对象，成功的 `null` 也会保留。
超时返回 `null`，之后可以用原句柄继续等待。
`$handle->status()` 返回 `TaskStatus::Pending`、`TaskStatus::Fulfilled` 或 `TaskStatus::Rejected`。
`$handle->outcome()` 返回与汇总接口相同的单项结果。任务尚未结束时返回 `null`。
两项查询都只读取现有状态。已启动的任务收到取消请求后仍为 `Pending`，直到任务结束。
`$handle->wait(timeoutMs: 1000)` 等待单个任务，超时时抛出 `VSlim\TaskTimeoutException`。
任务可以正常返回 `null`，超时后也可以用原句柄继续等待。默认 `-1` 表示无限等待，`0` 只检查任务是否已经结束。

worker 直接发送非阻塞资源时，可用 `Response::textStream($stream, waitTimeoutMs: 1000)`
或 `Response::textFrom(factory: $open, waitTimeoutMs: 1000)` 为每次读取指定等待上限。
`Task::awaitReadable($stream, timeoutMs: 1000)` 和 `Task::awaitWritable($stream, timeoutMs: 1000)`
也支持在请求主线程使用有限超时，传 `0` 只检查当前就绪状态。
如果 PHP 流包装器在检查描述符时抛出异常，发起等待的任务可以在调用处捕获原异常。
`Task::waitStreams(read: $read, write: $write, timeoutMs: 1000)` 同时等待多个流可读或可写。
返回的 `readable` 和 `writable` 数组保留各自的输入键，超时返回两个空数组。
传 `0` 只检查当前就绪状态，PHP 主线程支持有限超时，受调度的 Fiber 支持无限等待。

`Task::channel(capacity: 8)` 创建请求内的有界 FIFO，供 PHP Fiber 传值。
`send($value, timeoutMs: 1000)` 返回 `TaskChannelStatus` 的 `Ready`、`Closed` 或 `TimedOut`。
`receive(timeoutMs: 1000)` 返回含 `status` 的数组，收到消息时另有 `value` 键，消息可以是 `null`。
`close()` 阻止后续发送，已入队的消息仍可读完。超时为 `0` 时立即返回，需要阻塞的发送和接收在调度中的 Fiber 里等待。
`foreach ($channel as $value)` 从同一队列逐条接收消息，包含显式发送的 `null`。
队列暂时为空时，迭代会在调度中的 Fiber 里等待。关闭且读完后，迭代结束。提前退出循环会留下尚未读取的消息。

`Task::writeAll($stream, $data, timeoutMs: 1000)` 向非阻塞流写入完整字节串，并返回写入字节数。
发送缓冲区满时，受调度的 Fiber 会让同组任务继续执行。
超时针对整次写入，超时异常会报告已写入的字节数。流由调用方管理。

`Task::readExactly($stream, $length, timeoutMs: 1000)` 从非阻塞流读取指定字节数，多余的数据留在流中。
超时和提前 EOF 会报告已读取的字节数。传 `0` 时只读取当前可用的数据。

`Task::readLine($stream, maxBytes: 8192, timeoutMs: 1000)` 从非阻塞流读取一行，返回值和字节上限都包含结尾的 LF。
一行分段到达时，受调度的 Fiber 会在等待期间让出执行权，下一行留在流中。

`Task::copyStream($source, $destination, length: -1, timeoutMs: 1000)` 在两个非阻塞流之间分块复制。
`length: -1` 表示复制到源流 EOF。读取和写入共用一个超时，返回值是写入目标流的字节数。
读、写或复制在等待结束后会重新检查流模式。流切回阻塞模式时，任务会报错，并保留已经完成的读写。

`Task::connect('tcp://127.0.0.1:9000', timeoutMs: 1000, context: $context)`
返回已连接的非阻塞资源，也接受 `unix://` 地址。在受调度的 Fiber 中等待连接时，同组任务可以继续运行。
连接失败或取消等待时会释放该连接，成功后由调用方关闭资源。

`Task::listen('tcp://127.0.0.1:9000', context: $context)` 创建非阻塞监听资源，也支持 `unix://`。
`Task::accept($listener, timeoutMs: 1000)` 接收连接。PHP 原生创建的监听资源需要设为非阻塞，并保留原始 TCP 或 Unix URI。
返回的流是非阻塞的，并继承监听资源的 stream context。超时或取消时，监听资源仍可继续使用。
关闭监听资源会唤醒所有等待接收连接的任务并报告错误。等待期间应保持监听资源处于非阻塞模式。

在受调度的 PHP 任务里等待已注册的 V 原生任务时，同组 PHP 任务仍可运行。
多个调用方可以等待同一个句柄。取消某个 PHP 等待方后，其他调用方仍可取得原生任务的结果。
生成器在下一段数据到达后继续迭代，先到达的数据可以立即发送给客户端。

```php
<?php

$app = new VSlim\App();

$app->get('/stream/text', function () {
    return VSlim\Stream\Response::text((function (): iterable {
        yield "hello\n";
        yield "stream\n";
    })());
});

$app->get('/stream/sse', function () {
    return VSlim\Stream\Response::sse((function (): iterable {
        yield ['event' => 'token', 'data' => '{"token":"hello"}'];
        yield ['event' => 'done', 'data' => '{"done":true}'];
    })());
});
```

如果你要接 Ollama，则直接：

```php
<?php

$app->map(['GET', 'POST'], '/ollama/text', function (VSlim\VHttpd\Request $req) {
    return VSlim\Stream\Factory::ollama_text($req);
});

$app->map(['GET', 'POST'], '/ollama/sse', function (VSlim\VHttpd\Request $req) {
    return VSlim\Stream\Factory::ollama_sse($req);
});
```

这里保留 `VSlim\VHttpd\Request`，因为当前 `VSlim\Stream\Factory::ollama_*()` 仍然直接接收它。

### Tutorial 9：原生 MCP handler

```php
<?php

$app = new VSlim\App();
$app->get('/', static fn () => ['name' => 'vslim-native-mcp-demo']);

$app->mcp()
    ->server_info(['name' => 'vslim-native-mcp-demo', 'version' => '0.1.0'])
    ->capabilities([
        'logging' => [],
        'sampling' => [],
    ])
    ->tool(
        'echo',
        'Echo text',
        [
            'type' => 'object',
            'properties' => [
                'text' => ['type' => 'string'],
            ],
            'required' => ['text'],
        ],
        static function (array $arguments): array {
            return [
                'content' => [
                    ['type' => 'text', 'text' => (string) ($arguments['text'] ?? '')],
                ],
                'isError' => false,
            ];
        }
    );

return $app;
```

这里的关键点是：

- `MCP` 不强绑进 `VSlim\App`
- 但 `vslim.so` 已经提供了原生 `VSlim\Mcp\App`
- 直接用 `$app->mcp()` 就能把 MCP handler 挂到 `VSlim\App`
- bootstrap 现在直接返回一个 `$app` 即可

## 文档索引

### 核心组件

- [`docs/app/README.md`](docs/app/README.md)
  `VSlim\App`：路由注册、dispatch、named routes、resource routes、phase middleware、错误处理、route metadata
- [`docs/app/route-group.md`](docs/app/route-group.md)
  `VSlim\RouteGroup`：分组、嵌套 group、组级 middleware / before / after
- [`docs/http/request.md`](docs/http/request.md)
  `VSlim\VHttpd\Request`：query、input、JSON/form/multipart、header/cookie/attribute/server、trace/request id
- [`docs/http/response.md`](docs/http/response.md)
  `VSlim\VHttpd\Response`：headers、cookie、content type、redirect、trace/request id 透传
- [`docs/http/psr-http.md`](docs/http/psr-http.md)
  `VSlim\\Psr7\\Stream`、`VSlim\\Psr7\\Response`、`VSlim\\Psr7\\Uri` 与 `VSlim\\Psr17\\*Factory`：当前原生 PSR HTTP 面
- [`docs/stream/README.md`](docs/stream/README.md)
  `VSlim\Stream\Response`、`VSlim\Stream\Factory` 以及 VSlim + Ollama 的流式集成示例
- [`docs/stream/factory.md`](docs/stream/factory.md)
  `VSlim\Stream\Factory`：text、sse、ollama 快捷入口
- [`docs/stream/ollama.md`](docs/stream/ollama.md)
  `/ollama/text`、`/ollama/sse`、`vhttpd -> VSlim -> Ollama` 链路说明
- [`docs/websocket/README.md`](docs/websocket/README.md)
  `VSlim\WebSocket\App`：on_open / on_message / on_close 与 vhttpd worker websocket 集成
- [`docs/mcp/README.md`](docs/mcp/README.md)
  `VSlim\Mcp\App`：原生 MCP handler、builtin tools/resources/prompts、queue helper
- [`docs/view/view.md`](docs/view/view.md)
  `VSlim\View`：模板路径、layout、include、if/for、helper、轻量表达式、对象方法调用
- [`docs/view/controller.md`](docs/view/controller.md)
  `VSlim\Controller`：render、layout、redirect_to、和 `App` / `View` 的协作
- [`docs/container/container.md`](docs/container/container.md)
  `VSlim\Container`：PSR-11、`set()`、`factory()`、handler 自动解析
- [`docs/config/config.md`](docs/config/config.md)
  `VSlim\Config`：TOML 加载、typed getter、JSON bridge、和 `App` 的整合
- [`docs/logger/logger.md`](docs/logger/logger.md)
- [`docs/database/README.md`](docs/database/README.md)
  `VSlim\\Log\\Logger` 与 `VSlim\\Log\\PsrLogger`：原生日志与 PSR-3 包装层

### 集成与运行时

- [`docs/integration/worker.md`](docs/integration/worker.md)
  envelope、`dispatchEnvelope()`、`dispatch_envelope_map()`、worker 返回值归一化
- [`docs/integration/psr7.md`](docs/integration/psr7.md)
  `VPhp\\VSlim\\Psr7Adapter`、扩展内建的 PSR-7 request -> `VSlim\VHttpd\Request` 适配器
- [`docs/psr-roadmap.md`](docs/psr-roadmap.md)
  `vslim` 的长期 PSR 路线图：全 PSR 目标、推进顺序、以及何时先升级 `vphp`

## 框架骨架

- `VSlim\App` 现在会默认托管并同步一组标准服务到 container：
  `config`、`clock`、`logger`、`events`、`events.provider`、`cache`、`cache.pool`、`http_client`、`database`
- 这些服务同时暴露常用 contract key：
  `Psr\\Clock\\ClockInterface`、`Psr\\Log\\LoggerInterface`、`Psr\\EventDispatcher\\EventDispatcherInterface`、`Psr\\EventDispatcher\\ListenerProviderInterface`、`Psr\\SimpleCache\\CacheInterface`、`Psr\\Cache\\CacheItemPoolInterface`、`Psr\\Http\\Client\\ClientInterface`
- `VSlim\App` 还内建了 provider / module 两层 bootstrap：
  `register()` / `registerMany()` / `boot()` 负责 service provider 生命周期，
  `module()` / `moduleMany()` 则可以继续把 providers、routes、middleware 按语义收进模块
- 现在还补了一层实例级 `bootstrap([...])` 入口，可以把 `config/container/providers/modules/routes/boot`
  这些装配动作一次性收进 bootstrap spec；`before` / `middleware` / `after` 可以直接装 pipeline，
  `middleware_setup` / `routes` 支持 callable 列表，`not_found` / `error` / `helpers` / `mcp`
  也能直接在这层装配，已经可以作为项目级 app skeleton
- 同时还补了 `bootstrapFile($path)`，支持把项目入口继续收进单独 PHP 文件；该文件可以返回
  spec、closure 或 `VSlim\App`
- 现在还补了 `bootstrapDir($path)`，把“项目根目录 -> bootstrap/app.php”固化成约定入口；
  demo app 已经按这套 skeleton 拆成 `bootstrap/ + routes/ + provider + views`
- `VSlim\Cli\App` 也复用这套 shared skeleton，并额外约定 `bootstrap/cli.php` 与
  `app/Commands/*.php`；命令可以直接复用同一个 `container/config/provider/module` 图
- `bootstrapDir($path)` 现在还有第二层 convention fallback：如果没有 `bootstrap/app.php`，
  会继续按 `config/app.toml`、`bootstrap/runtime.php`、`bootstrap/services.php`、
  `bootstrap/errors.php`、
  `bootstrap/providers.php`、`bootstrap/modules.php`、`bootstrap/middleware.php`、
  `routes/*.php`、`views/` 自动装配
- 现在还补了一层 app 目录约定：`app/Providers/*.php`、`app/Modules/*.php`、
  `app/Http/controllers.php`、`app/Http/errors.php`、`app/Http/routes/*.php`、
  `app/Http/middleware.php`、`app/Http/Controllers/*.php`、
  `app/Http/Middleware/*.php`、`resources/views`
  也能直接被 `bootstrapDir()` 收进应用骨架
- 这一层的推荐分工是：简单 `VSlim\Controller` 子类交给
  `app/Http/Controllers/*.php` 自动绑定；需要业务构造参数的 controller 收到
  `app/Http/controllers.php`；应用级错误处理收在 `app/Http/errors.php`；
  middleware 挂载继续留在 `app/Http/middleware.php`
- 目标是让 `VSlim\App` 直接成为上层框架的默认 kernel / service graph，而不是只做一个路由器壳

### 现成示例

- [`examples/demo_app.php`](examples/demo_app.php)
  综合示例：现在按 `bootstrapDir()` skeleton 启动，覆盖路由、provider、resource、view、error handler、worker 兼容
- [`examples/skeleton_app.php`](examples/skeleton_app.php)
  更贴近真实项目目录的 app skeleton：`app/Providers`、`app/Modules`、`app/Http/controllers.php`、
  `app/Http/Controllers`、`app/Http/middleware.php`、`resources/views`
- [`templates/app/README.md`](templates/app/README.md)
  最小可复制的项目模板，现已同时带 `VSlim\App` 和 `VSlim\Cli\App` 入口约定
- [`docs/app/skeleton.md`](docs/app/skeleton.md)
  `VSlim\App` 作为项目骨架入口时的推荐目录、职责边界和分工
- [`examples/config_usage.php`](examples/config_usage.php)
  `Config` 示例
- [`tests/test_php_route_builder.phpt`](tests/test_php_route_builder.phpt)
  最完整的 builder 行为样例

## 组件总览

```mermaid
flowchart LR
    A["VSlim\\App"] --> B["VSlim\\VHttpd\\Request"]
    A --> C["VSlim\\VHttpd\\Response"]
    A --> D["VSlim\\RouteGroup"]
    A --> E["VSlim\\Container"]
    A --> F["VSlim\\Config"]
    A --> G["PSR Services"]
    A --> H["VSlim\\View"]
    I["VSlim\\Controller"] --> A
    I --> H
    J["Worker / vhttpd / PSR-7"] --> A
```

## 真理之源

如果文档和实现不一致，以这些文件为准：

- [`src/php_app.v`](src/php_app.v)
- [`src/request.v`](src/request.v)
- [`src/response.v`](src/response.v)
- [`src/mvc.v`](src/mvc.v)
- [`src/container.v`](src/container.v)
- [`src/config_runtime.v`](src/config_runtime.v)
- [`tests/`](tests)
