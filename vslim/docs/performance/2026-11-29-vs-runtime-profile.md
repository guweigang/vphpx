# VSlim 三层中间件与运行时成本剖析

## 结论和范围

这些实验不能证明 V 语言本身慢。它们测到的是当前 VSlim、VPHP/Zend 桥接、PHP VM 和 Boehm GC 组合的行为。最明确的异常是：即使调试关闭，桥接路径仍频繁读取调试环境变量，有的日志函数还会先格式化消息；环境越长，`getenv` 查找的成本越高。

测试基于 `b3cebe74ef` 加当前未提交的属性克隆及 V 原生中间件改动。macOS 为 ARM64、PHP 8.6.0 ZTS，扩展使用本机非 `-prod` 构建、`php -n`（不加载 JIT）。Linux 为 OrbStack Ubuntu ARM64、PHP 8.5.4 NTS，扩展用 GCC `-O2` 构建；除 HTTP 对照外开启 CLI OPcache JIT=1255。二者均不是最初的 Debian 12 x86_64 / PHP 8.5.13 环境，绝对值不可直接互相比。

进程内实验使用单条动态路由 `/ping/:id`，验证 `id=42` 和响应体；三层 PHP 中间件每层写请求属性、读取该属性并设置响应头。原生中间件执行对应的固定字符串属性及响应头操作。它们并非 50 条路由的 HTTP 压测。

## 高概率热点：调试路径和环境长度

macOS 对三层 PHP 场景采样 5 秒，主线程约 3,503 个采样点；采样叶子中出现 `__findenv_locked` 719 次、`vphp_find_loaded_class_no_autoload` 223 次、`vphp_find_autorelease_slot` 222 次，以及 `strx_printv` 160 次。调用栈中多处 `getenv` 来自 `vphp_bridge_debug_enabled`、`vphp_bridge_debug_log` 和释放 zval 的调试检查。这是采样统计而非精确耗时分解；不同函数的调用栈可重叠，不能将其相加。

临时 macOS `getenv` 拦截器只计数、不记录环境内容；单线程 PHP 基准含 100 次预热和 200 次计时请求。两项调试变量读取合计分别为：无中间件 210,738 次、三层 V 原生 588,764 次、三层 PHP 1,074,716 次，折合包含启动开销的粗略平均约 **702、1,963、3,582 次/请求**。拦截器替换了 `getenv` 实现，所以不使用其计时结果，也不适用于并发修改环境的程序。

| 合成的无关环境变量数 | macOS 三层 PHP，µs/次 | Linux 三层 PHP，µs/次 |
| --- | ---: | ---: |
| 0 | 1,197–1,240 | 823–943 |
| 200 | 3,657–4,419 | 2,132–2,231 |
| 1,000 | 13,303–13,448（2 批） | 7,496–7,643 |

每个数值在同一平台内对照；每个新进程只保留 PATH 和指定数量的合成变量。变量长度及位置、系统 `getenv` 实现也会影响结果。macOS 的临时诊断版只在独立副本中强制桥接调试检查返回关闭，并跳过 `vphp_bridge_debug_log_zval` 的格式化；同样 200 个变量时耗时从正常版 **3,646–3,739 µs** 降至 **1,424–1,482 µs**。它同时改变了检查和格式化两个因素，并非正式修复，也不能作为安全替代扩展发布。

相关实现：`vphp/bridge/debug.inc.c` 的 `vphp_bridge_debug_enabled` 每次读取两个环境变量；`vphp_bridge_debug_log_zval` 在调用日志函数前构造格式化字符串。`vphp/bridge/values.inc.c` 中 owned zval 释放阶段也调用调试检查。`vslim/src/loggerx/cli_debug.v` 还会从 V 侧检查同名变量。诊断版关闭的是 C 桥接调试路径，V 侧检查仍在；环境长度实验不能据此把全部剩余开销归给某一个函数。

## 桥接调用的量级

macOS PHP 8.6 ZTS、JIT 关闭、当前普通环境、每批 50 万次调用：相同整数加法的 PHP 用户函数约 **0.065–0.066 µs**，`vphptest` 导出的 `v_add(1, 2)` 约 **1.79–1.85 µs**。后者包括 PHP 函数分派、生成的桥接包装、参数与返回值转换、V 加法和生命周期管理，不是 V 加法本身耗时。精简环境下 `v_add` 约 **1.30–1.37 µs**。

Linux PHP 8.5 NTS、JIT=1255、每批 20 万次调用：PHP 简单 `getMethod()` 约 **0.023–0.026 µs**，VSlim 原生请求的 `getMethod()` 约 **0.460–0.512 µs**。关闭 JIT 后分别约 **0.022–0.023 µs** 和 **0.502–0.525 µs**。两者是完整方法调用、且实现和字符串处理不完全相同；差值不能被当作单独的跨边界成本，更不能证明 V 语言算术较慢。JIT 开关在这组短测试中没有形成可靠的 PHP getter 加速结论。

采样还显示类名转小写及 Zend 类表查询、zval owned/autorelease 查找、PHP 内存分配和复制进入热点。这些路径需要进一步计数或分阶段计时，才能判断各自的独立份额；本次没有获得可信的整条链条时间饼图。

## Boehm 分配与完整回收

Linux 上在同一 PHP 进程中连续调用 `dispatchEnvelopeWorker` 10,000 次，记录第 1,000 到 10,000 次；每 1,000 次执行一次 PHP `gc_collect_cycles()` 和状态读取。每种场景使用新进程。以下 Boehm 分配增量是累计分配流量，不是存活内存：

| Worker 场景 | Boehm 累计分配增量 / 请求 | GC 次数增量 | 完整 GC 时间增量 | 墙钟增量 | 完整 GC / 墙钟 |
| --- | ---: | ---: | ---: | ---: | ---: |
| 0 层 | 约 153 KB | 160 | 60 ms | 1,555 ms | 3.9% |
| 三层 PHP | 约 513 KB | 538 | 227 ms | 7,889 ms | 2.9% |
| 三层 V 原生 | 约 358 KB | 375 | 151 ms | 4,299 ms | 3.5% |

完整 GC 时间由 `GC_start_performance_measurement` 和 `GC_get_full_gc_total_time` 取得，单位为毫秒；只覆盖库报告的完整回收，不代表所有分配、写屏障或 GC 辅助开销。墙钟包含状态读取和 PHP GC 调用，也受调度影响。约 3–4% 的完整回收占比不支持“完整 GC 扫描已被证明是主要瓶颈”，但也不能证明 GC/分配无关紧要。各场景 Boehm 堆从 1k 后保持约 8.9 MB；PHP 堆基本稳定，RSS 在 1k→10k 期间增加约 0–0.4 MB。有限测试不足以证明所有请求类型都无泄漏。

## 建议的优化顺序

1. 先对关闭调试的高频路径避免重复环境查找和不必要的消息格式化，保留运行时启停、线程和请求生命周期语义；先写覆盖 `putenv` 动态切换及真实 worker 的回归。临时诊断版不能直接合并。
2. 对 `vphp_find_loaded_class_no_autoload`、owned/autorelease 查找与 zval 复制做计数和 A/B 分析；类缓存必须处理 PHP 请求生命周期、自动加载和异常，避免留下失效的 Zend 指针。
3. 减少请求/响应封送与持久对象克隆，优先比较 0 层、三层透传、三层修改和三层原生；同时记录 Boehm 累计分配与完整回收耗时。
4. 在目标 Debian x86_64 / PHP 8.5 NTS 上以相同构建、路由、JIT 和 worker 配置重复，报告多轮分布；与 Yaf 比较时分别列明 PSR 包装和业务工作量。

## 复现入口

```sh
# 三层动态路由，比较 PHP 和 V 原生（在同一平台、同一扩展构建下）
php -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_dispatch.php 3 5 1000 mutate dynamic
php -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_dispatch.php 3 5 1000 native dynamic

# 环境长度对照；Linux PHP 配置了 OPcache 时可加 --jit
python3 vslim/scripts/bench_environment.py --extension "$PWD/vslim/vslim.so" --counts 0 200 1000

# 完整 PHP 方法调用，不等于单独 V 执行时间
php -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_bridge_micro.php

# Linux：GC 指标需 PHP FFI 和 libgc.so.1；缺失时指标为 0
php -d ffi.enable=1 -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_worker_memory.php 3 worker native 10000

# macOS 专用计数器，仅用于单线程诊断，不用于生产或计时
clang -dynamiclib -O2 vslim/scripts/profile_getenv_macos.c -o /tmp/vslim-getenv.dylib
DYLD_INSERT_LIBRARIES=/tmp/vslim-getenv.dylib php -n -d extension="$PWD/vslim/vslim.so" vslim/scripts/bench_dispatch.php 3 1 200 mutate dynamic
```
