# 回归用例

保留历次为 VPHP、VSlim 和 vhttpd worker 集成补充的回归用例。临时脚本可以用来定位问题，验证过的场景和断言要落到仓库现有的测试入口。可以合并重复的准备代码，合并后仍须覆盖原有场景和断言。

- VPHP 编译器测试使用 `v -path "$PWD:@vlib" test vphp/compiler`，扩展 PHPT 使用 `make -C vphptest test`。
- VPHP CLI 的外部扩展、PHP 版本差异、Reflection 和 stub 用例由 `sh cmd/vphp/tests/smoke.sh` 运行。验证真实 worker 时，设置 `VHTTPD_ROOT` 指向本机的 vhttpd 源码目录。该入口会额外运行 HTTP、流式响应和 SSE 用例，包括客户端断开、分层捕获和重抛，以及同一 worker PID 的后续请求。
- VSlim 使用 `make -C vslim test` 运行架构边界扫描和 PHPT。验证全量 worker 集成时设置 `VSLIM_INCLUDE_RUNTIME_TESTS=1`，并准备对应的本地测试依赖。

# 性能优化与代码可读性

- 先用分段计时定位开销，再做可单独验证的改动。最终收益以未插桩的完整链路为准。涉及 Boehm GC 时，记录回收次数和耗时，区分分配减少与回收触发位置移动。
- 优先删除重复的转换、分配、复制和查找，复用已有类型和操作。让调用点直接表达意图。比如 Zend 整数键用 `state.set_index_value(index, handler)` 写入，配合 `state.index_value(index)` 读取。快路径应明确适用条件，复用原有回退逻辑，保住对象所有权、异常处理和 PHP 可观察行为。
- 比较前后版本时固定输入、输出校验、路由规模、构建参数和 JIT 设置，多轮交错运行。跨框架对比记录各自执行的工作、运行模型和同批结果。进程内分发、每请求重建的 HTTP 和常驻 Worker 分别测量。需要在 Mac 开发、Linux 对照时，先在 Mac 验证行为，再在 Linux 用同一场景复测。
- 在现有测试入口保留快路径、回退和生命周期回归。性能报告记录原始样本、收益和波动，覆盖实测未见稳定收益的改动。参考 [VSlim 分发优化复盘](vslim/docs/performance/2026-11-29-debug-hot-path.md#优化复盘)和[前后代码示例](vslim/docs/performance/2026-11-29-debug-hot-path.md#优化前后代码)。
