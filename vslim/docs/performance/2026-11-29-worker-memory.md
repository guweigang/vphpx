# Worker 分发内存调查与修复

## 范围与方法

用户报告 VSlim 0.5.0 三层 PSR-15 中间件及 `dispatchEnvelopeWorker` 在长生命周期进程中增长。本次在当前工作区及 Ubuntu ARM64 虚拟机复现，PHP 8.5.4 NTS、OPcache JIT=1255、Boehm GC，扩展采用 GCC 15 `-O2` 构建。它不是用户原始的 Debian 12 x86_64 / PHP 8.5.13 测试环境。

同一 PHP 进程连续分发 10,000 次 GET `/ping/42`，动态路由返回 status 200 和 `ok`；三层场景对请求调用 `withAttribute` 并对响应调用 `withHeader`。每 1,000 次调用 `gc_collect_cycles()` 后记录 `memory_get_usage()`、Linux `/proc/self/status` 的当前 VmRSS、Boehm 堆、空闲空间和累计分配量。数据以第 1,000 次为预热后基线，第 10,000 次为结束点；RSS 是进程级而不是独立的 V 堆。每个场景使用新进程，未模拟完整网络服务器。

## 结果（字节）

| 场景 | 版本 | PHP 堆：1k → 10k | VmRSS：1k → 10k |
| --- | --- | ---: | ---: |
| Worker，0 层 | 修复前 | 769,832 → 3,772,872 | 49,758,208 → 126,197,760 |
| Worker，0 层 | 修复后 | 449,736 → 449,896 | 49,422,336 → 49,766,400 |
| Worker，3 层修改 | 修复前 | 770,920 → 3,773,960 | 59,428,864 → 135,602,176 |
| Worker，3 层修改 | 修复后 | 450,824 → 450,984 | 49,389,568 → 49,688,576 |
| 普通 dispatch，3 层修改 | 修复后 | 450,832 → 450,992 | 49,307,648 → 49,590,272 |

修复前三层 Worker 在 1k→10k 区间的 PHP 堆增加 3,003,040 字节，RSS 增加 76,173,312 字节；修复后分别增加 160 和 299,008 字节。无中间件 Worker 也出现同样的 PHP 对象残留，说明此处有独立于中间件层数的共同根因。简单普通三层场景在当前工作区未复现持续增长；这并不排除用户原始 0.5.0 构建或其他中间件/请求类型的泄漏。

修复后，三层 Worker 的 Boehm 堆从第 1,000 次开始维持 8,908,800 字节；第 10,000 次后的显式 Boehm 回收使空闲空间从 4,816,896 增加到 8,519,680 字节。但 `GC_get_total_bytes()` 累计仍约 5.61 GB，即分配/回收频率仍高；这不是同义的存活泄漏，也仍是性能优化方向。

## 根因和回归

Worker 路径将响应转为 `PhpObject` 以传播 trace 头，未释放该临时 owned 引用；每次请求因此保留响应包装和原生对象图。流式响应抑制以及 PSR-7 body 检查中的同类临时对象也已释放。另发现外部 PSR-7 URI 适配器在读取 URI 片段时遗留 owned 引用，已用弱引用验证并修复。

`tests/test_vslim_worker_dispatch_releases_responses.phpt` 覆盖无中间件、三层中间件和流式响应的弱引用及 PHP 堆；`tests/test_vslim_psr7_adapter.phpt` 保留外部 URI 对象释放断言；`tests/test_vslim_worker_memory_stability.phpt` 在真实 vhttpd PHP worker 中检查同 PID 和跨请求堆增长。复现脚本为 `scripts/bench_worker_memory.php`；Linux 的 GC 指标需要启用 FFI 并能加载 `libgc.so.1`，不可用时显示 0。应在用户原始 x86_64 环境及其实际中间件/响应类型下重复长时测试。
