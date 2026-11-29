<?php
// Run under Linux with -d ffi.enable=1; FFI GC metrics are optional.
// Arguments: layers, dispatch|worker, passthrough|mutate, iterations.
require __DIR__ . '/../tests/fixtures/vslim_envelope_map_fixture.php';
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
$layers=(int)($argv[1]??3); $kind=$argv[2]??'dispatch'; $mode=$argv[3]??'mutate'; $limit=(int)($argv[4]??10000);
$app=new VSlim\App();
for($i=0;$i<$layers;$i++) $app->middleware(new class($i,$mode) implements MiddlewareInterface {
    public function __construct(private int $slot, private string $mode) {}
    public function process(ServerRequestInterface $request,RequestHandlerInterface $handler):ResponseInterface {
        if($this->mode==='mutate') return $handler->handle($request->withAttribute('attr'.$this->slot, $this->slot))->withHeader('x-test-'.$this->slot,(string)$this->slot);
        return $handler->handle($request);
    }
});
$app->get('/ping/:id',static fn()=>new VSlim\VHttpd\Response(200,'ok','text/plain'));
$env=['method'=>'GET','path'=>'/ping/42','query'=>[],'headers'=>[],'cookies'=>[],'attributes'=>[],'body'=>'','scheme'=>'http','host'=>'localhost','port'=>'80','protocol_version'=>'1.1','remote_addr'=>'127.0.0.1','server'=>[],'uploaded_files'=>[]];
$ffi=null; try { $ffi=FFI::cdef('size_t GC_get_heap_size(void); size_t GC_get_free_bytes(void); size_t GC_get_total_bytes(void); unsigned long GC_get_gc_no(void); void GC_gcollect(void);','libgc.so.1'); } catch(Throwable $e) {}
function statline($i,$ffi) { gc_collect_cycles(); $rss=0; if (is_readable('/proc/self/status') && preg_match('/^VmRSS:\s+(\d+)/m',file_get_contents('/proc/self/status'),$m)) $rss=(int)$m[1]*1024; printf("n=%d php=%d rss=%d gc_heap=%d gc_free=%d gc_total=%d gc_no=%d\n",$i,memory_get_usage(),$rss,$ffi?$ffi->GC_get_heap_size():0,$ffi?$ffi->GC_get_free_bytes():0,$ffi?$ffi->GC_get_total_bytes():0,$ffi?$ffi->GC_get_gc_no():0); }
for($i=0;$i<=$limit;$i++) {
    if($i===0 || $i%1000===0) statline($i,$ffi);
    if ($i===$limit) break;
    $res=$kind==='worker'?$app->dispatchEnvelopeWorker($env):$app->dispatch('GET','/ping/42');
    if (!$res instanceof VSlim\VHttpd\Response || $res->status !== 200 || $res->body !== 'ok') {
        throw new RuntimeException('Unexpected dispatch response');
    }
    unset($res);
}
if ($ffi) { $ffi->GC_gcollect(); statline($limit+1,$ffi); }
