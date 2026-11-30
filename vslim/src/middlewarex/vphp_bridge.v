module middlewarex

import vphp
import vphp.object

import httpx

#include "php_bridge.h"

__global C.vslim__middleware__attributeheader_ce &C.zend_class_entry
__global C.vslim__psr15__nexthandler_ce &C.zend_class_entry
__global C.vslim__psr15__continuehandler_ce &C.zend_class_entry

@[export: 'native_attribute_header_new_raw']
pub fn native_attribute_header_new_raw() voidptr {
    return vphp.generic_new_raw[NativeAttributeHeader]()
}
@[export: 'native_attribute_header_free_raw']
pub fn native_attribute_header_free_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
    vphp.generic_free_raw[NativeAttributeHeader](ptr)
}
@[export: 'native_attribute_header_cleanup_raw']
pub fn native_attribute_header_cleanup_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
}
@[export: 'native_attribute_header_get_prop']
pub fn native_attribute_header_get_prop(ptr voidptr, name_ptr &char, name_len int, rv &C.zval) {
    ret := vphp.PhpObjectPropertyHandler.return_from_ptr(rv)
    unsafe {
        name := vphp.PhpObjectPropertyHandler.name_from_ptr(name_ptr, name_len)
        obj := &NativeAttributeHeader(ptr)
        if name == 'attribute_name' {
            ret.v[string](obj.attribute_name)
            return
        }
        if name == 'attribute_value' {
            ret.v[string](obj.attribute_value)
            return
        }
        if name == 'header_name' {
            ret.v[string](obj.header_name)
            return
        }
        if name == 'header_value' {
            ret.v[string](obj.header_value)
            return
        }
    }
}
@[export: 'native_attribute_header_set_prop']
pub fn native_attribute_header_set_prop(ptr voidptr, name_ptr &char, name_len int, value &C.zval) {
    arg := vphp.PhpObjectPropertyHandler.value_from_ptr(value)
    unsafe {
        name := vphp.PhpObjectPropertyHandler.name_from_ptr(name_ptr, name_len)
        mut obj := &NativeAttributeHeader(ptr)
        if name == 'attribute_name' {
            obj.attribute_name = arg.get_string()
            return
        }
        if name == 'attribute_value' {
            obj.attribute_value = arg.get_string()
            return
        }
        if name == 'header_name' {
            obj.header_name = arg.get_string()
            return
        }
        if name == 'header_value' {
            obj.header_value = arg.get_string()
            return
        }
    }
}
@[export: 'native_attribute_header_sync_props']
pub fn native_attribute_header_sync_props(ptr voidptr, zv &C.zval) {
    out := vphp.PhpObjectPropertyHandler.value_from_ptr(zv)
    unsafe {
        obj := &NativeAttributeHeader(ptr)
        vphp.PhpObjectPropertyHandler.sync_property(out, 'attribute_name', obj.attribute_name)
        vphp.PhpObjectPropertyHandler.sync_property(out, 'attribute_value', obj.attribute_value)
        vphp.PhpObjectPropertyHandler.sync_property(out, 'header_name', obj.header_name)
        vphp.PhpObjectPropertyHandler.sync_property(out, 'header_value', obj.header_value)
    }
}
@[export: 'vphp_wrap_native_attribute_header_construct']
pub fn vphp_wrap_native_attribute_header_construct(ptr voidptr, ctx vphp.Context)  {
    mut recv := unsafe { &NativeAttributeHeader(ptr) }
    mut vphp_scope := vphp.PhpScope.once()
    defer { vphp_scope.close() }
    arg_0 := ctx.ex.v_arg[string](0)
    arg_1 := ctx.ex.v_arg[string](1)
    arg_2 := ctx.ex.v_arg[string](2)
    arg_3 := ctx.ex.v_arg[string](3)
    res := recv.construct(arg_0, arg_1, arg_2, arg_3)
    ctx.return().return_v_object[NativeAttributeHeader](res, .borrowed)
}
@[export: 'vphp_wrap_native_attribute_header_process']
pub fn vphp_wrap_native_attribute_header_process(ptr voidptr, ctx vphp.Context) voidptr {
    mut recv := unsafe { &NativeAttributeHeader(ptr) }
    mut vphp_scope := vphp.PhpScope.once()
    defer { vphp_scope.close() }
    php_args := ctx.args_with_meta([
        vphp.PhpArgMeta{ index: 0, name: 'request' },
        vphp.PhpArgMeta{ index: 1, name: 'handler' },
    ])
    arg_0 := php_args.at(0).zval().to_v[httpx.PsrServerRequest]() or {
        vphp.PhpException.raise_class('TypeError', err.msg(), 0)
        return unsafe { nil }
    }
    arg_1 := php_args.at(1).zval().to_v[PsrRequestHandler]() or {
        vphp.PhpException.raise_class('TypeError', err.msg(), 0)
        return unsafe { nil }
    }
    res := recv.process(arg_0, arg_1)
    return voidptr(res)
}
const native_attribute_header_class_handlers = vphp.ZendClassHandlers.new_typed(
    prop_handler: native_attribute_header_get_prop,
    write_handler: native_attribute_header_set_prop,
    sync_handler: native_attribute_header_sync_props,
    new_raw: native_attribute_header_new_raw,
    cleanup_raw: native_attribute_header_cleanup_raw,
    free_raw: native_attribute_header_free_raw
)

@[export: 'native_attribute_header_handlers']
pub fn native_attribute_header_handlers() voidptr {
    return native_attribute_header_class_handlers
}
pub fn NativeAttributeHeader.php_class_entry() vphp.ZendClassEntry {
    return vphp.ZendClassEntry.from_ptr(C.vslim__middleware__attributeheader_ce)
}

pub fn NativeAttributeHeader.php_object_handlers() object.ObjectHandlers {
    return object.ObjectHandlers.from_ptr(native_attribute_header_handlers())
}

pub fn NativeAttributeHeader.php_object_zval(v_ptr voidptr, ownership vphp.OwnershipKind) vphp.ZVal {
    return vphp.bind_object_zval[NativeAttributeHeader](v_ptr, ownership)
}

pub fn (obj &NativeAttributeHeader) bind_php_object() vphp.ZVal {
    return vphp.bind_borrowed_object_zval[NativeAttributeHeader](obj)
}

pub fn (obj &NativeAttributeHeader) bind_php_object_value() vphp.PhpValue {
    return vphp.bind_borrowed_object_value[NativeAttributeHeader](obj)
}

pub fn (obj &NativeAttributeHeader) bind_owned_php_object() vphp.ZVal {
    return vphp.bind_owned_object_zval[NativeAttributeHeader](obj)
}

pub fn (obj &NativeAttributeHeader) bind_owned_php_object_value() vphp.PhpValue {
    return vphp.bind_owned_object_value[NativeAttributeHeader](obj)
}

pub fn (val NativeAttributeHeader) php_class_name() string {
    return 'VSlim\\Middleware\\AttributeHeader'
}

@[export: 'vslim_psr15_next_handler_new_raw']
pub fn vslim_psr15_next_handler_new_raw() voidptr {
    return vphp.generic_new_raw[VSlimPsr15NextHandler]()
}
@[export: 'vslim_psr15_next_handler_free_raw']
pub fn vslim_psr15_next_handler_free_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
    vphp.generic_free_raw[VSlimPsr15NextHandler](ptr)
}
@[export: 'vslim_psr15_next_handler_cleanup_raw']
pub fn vslim_psr15_next_handler_cleanup_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
}
@[export: 'vslim_psr15_next_handler_get_prop']
pub fn vslim_psr15_next_handler_get_prop(ptr voidptr, name_ptr &char, name_len int, rv &C.zval) {
    _ = ptr
    _ = name_ptr
    _ = name_len
    _ = rv
}
@[export: 'vslim_psr15_next_handler_set_prop']
pub fn vslim_psr15_next_handler_set_prop(ptr voidptr, name_ptr &char, name_len int, value &C.zval) {
    _ = ptr
    _ = name_ptr
    _ = name_len
    _ = value
}
@[export: 'vslim_psr15_next_handler_sync_props']
pub fn vslim_psr15_next_handler_sync_props(ptr voidptr, zv &C.zval) {
    _ = ptr
    _ = zv
}
@[export: 'vphp_wrap_vslim_psr15_next_handler_handle']
pub fn vphp_wrap_vslim_psr15_next_handler_handle(ptr voidptr, ctx vphp.Context) voidptr {
    mut recv := unsafe { &VSlimPsr15NextHandler(ptr) }
    mut vphp_scope := vphp.PhpScope.once()
    defer { vphp_scope.close() }
    php_args := ctx.args_with_meta([
        vphp.PhpArgMeta{ index: 0, name: 'request' },
    ])
    arg_0 := php_args.at(0).zval().to_v[httpx.PsrServerRequest]() or {
        vphp.PhpException.raise_class('TypeError', err.msg(), 0)
        return unsafe { nil }
    }
    res := recv.handle(arg_0)
    return voidptr(res)
}
const vslim_psr15_next_handler_class_handlers = vphp.ZendClassHandlers.new_typed(
    prop_handler: vslim_psr15_next_handler_get_prop,
    write_handler: vslim_psr15_next_handler_set_prop,
    sync_handler: vslim_psr15_next_handler_sync_props,
    new_raw: vslim_psr15_next_handler_new_raw,
    cleanup_raw: vslim_psr15_next_handler_cleanup_raw,
    free_raw: vslim_psr15_next_handler_free_raw
)

@[export: 'vslim_psr15_next_handler_handlers']
pub fn vslim_psr15_next_handler_handlers() voidptr {
    return vslim_psr15_next_handler_class_handlers
}
pub fn VSlimPsr15NextHandler.php_class_entry() vphp.ZendClassEntry {
    return vphp.ZendClassEntry.from_ptr(C.vslim__psr15__nexthandler_ce)
}

pub fn VSlimPsr15NextHandler.php_object_handlers() object.ObjectHandlers {
    return object.ObjectHandlers.from_ptr(vslim_psr15_next_handler_handlers())
}

pub fn VSlimPsr15NextHandler.php_object_zval(v_ptr voidptr, ownership vphp.OwnershipKind) vphp.ZVal {
    return vphp.bind_object_zval[VSlimPsr15NextHandler](v_ptr, ownership)
}

pub fn (obj &VSlimPsr15NextHandler) bind_php_object() vphp.ZVal {
    return vphp.bind_borrowed_object_zval[VSlimPsr15NextHandler](obj)
}

pub fn (obj &VSlimPsr15NextHandler) bind_php_object_value() vphp.PhpValue {
    return vphp.bind_borrowed_object_value[VSlimPsr15NextHandler](obj)
}

pub fn (obj &VSlimPsr15NextHandler) bind_owned_php_object() vphp.ZVal {
    return vphp.bind_owned_object_zval[VSlimPsr15NextHandler](obj)
}

pub fn (obj &VSlimPsr15NextHandler) bind_owned_php_object_value() vphp.PhpValue {
    return vphp.bind_owned_object_value[VSlimPsr15NextHandler](obj)
}

pub fn (val VSlimPsr15NextHandler) php_class_name() string {
    return 'VSlim\\Psr15\\NextHandler'
}

@[export: 'vslim_psr15_continue_handler_new_raw']
pub fn vslim_psr15_continue_handler_new_raw() voidptr {
    return vphp.generic_new_raw[VSlimPsr15ContinueHandler]()
}
@[export: 'vslim_psr15_continue_handler_free_raw']
pub fn vslim_psr15_continue_handler_free_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
    vphp.generic_free_raw[VSlimPsr15ContinueHandler](ptr)
}
@[export: 'vslim_psr15_continue_handler_cleanup_raw']
pub fn vslim_psr15_continue_handler_cleanup_raw(ptr voidptr) {
    if ptr == 0 {
        return
    }
    unsafe {
        mut obj := &VSlimPsr15ContinueHandler(ptr)
        obj.cleanup()
    }
}
@[export: 'vslim_psr15_continue_handler_get_prop']
pub fn vslim_psr15_continue_handler_get_prop(ptr voidptr, name_ptr &char, name_len int, rv &C.zval) {
    _ = ptr
    _ = name_ptr
    _ = name_len
    _ = rv
}
@[export: 'vslim_psr15_continue_handler_set_prop']
pub fn vslim_psr15_continue_handler_set_prop(ptr voidptr, name_ptr &char, name_len int, value &C.zval) {
    _ = ptr
    _ = name_ptr
    _ = name_len
    _ = value
}
@[export: 'vslim_psr15_continue_handler_sync_props']
pub fn vslim_psr15_continue_handler_sync_props(ptr voidptr, zv &C.zval) {
    _ = ptr
    _ = zv
}
@[export: 'vphp_wrap_vslim_psr15_continue_handler_handle']
pub fn vphp_wrap_vslim_psr15_continue_handler_handle(ptr voidptr, ctx vphp.Context) voidptr {
    mut recv := unsafe { &VSlimPsr15ContinueHandler(ptr) }
    mut vphp_scope := vphp.PhpScope.once()
    defer { vphp_scope.close() }
    php_args := ctx.args_with_meta([
        vphp.PhpArgMeta{ index: 0, name: 'request' },
    ])
    arg_0 := php_args.at(0).zval().to_v[httpx.PsrServerRequest]() or {
        vphp.PhpException.raise_class('TypeError', err.msg(), 0)
        return unsafe { nil }
    }
    res := recv.handle(arg_0)
    return voidptr(res)
}
const vslim_psr15_continue_handler_class_handlers = vphp.ZendClassHandlers.new_typed(
    prop_handler: vslim_psr15_continue_handler_get_prop,
    write_handler: vslim_psr15_continue_handler_set_prop,
    sync_handler: vslim_psr15_continue_handler_sync_props,
    new_raw: vslim_psr15_continue_handler_new_raw,
    cleanup_raw: vslim_psr15_continue_handler_cleanup_raw,
    free_raw: vslim_psr15_continue_handler_free_raw
)

@[export: 'vslim_psr15_continue_handler_handlers']
pub fn vslim_psr15_continue_handler_handlers() voidptr {
    return vslim_psr15_continue_handler_class_handlers
}
pub fn VSlimPsr15ContinueHandler.php_class_entry() vphp.ZendClassEntry {
    return vphp.ZendClassEntry.from_ptr(C.vslim__psr15__continuehandler_ce)
}

pub fn VSlimPsr15ContinueHandler.php_object_handlers() object.ObjectHandlers {
    return object.ObjectHandlers.from_ptr(vslim_psr15_continue_handler_handlers())
}

pub fn VSlimPsr15ContinueHandler.php_object_zval(v_ptr voidptr, ownership vphp.OwnershipKind) vphp.ZVal {
    return vphp.bind_object_zval[VSlimPsr15ContinueHandler](v_ptr, ownership)
}

pub fn (obj &VSlimPsr15ContinueHandler) bind_php_object() vphp.ZVal {
    return vphp.bind_borrowed_object_zval[VSlimPsr15ContinueHandler](obj)
}

pub fn (obj &VSlimPsr15ContinueHandler) bind_php_object_value() vphp.PhpValue {
    return vphp.bind_borrowed_object_value[VSlimPsr15ContinueHandler](obj)
}

pub fn (obj &VSlimPsr15ContinueHandler) bind_owned_php_object() vphp.ZVal {
    return vphp.bind_owned_object_zval[VSlimPsr15ContinueHandler](obj)
}

pub fn (obj &VSlimPsr15ContinueHandler) bind_owned_php_object_value() vphp.PhpValue {
    return vphp.bind_owned_object_value[VSlimPsr15ContinueHandler](obj)
}

pub fn (val VSlimPsr15ContinueHandler) php_class_name() string {
    return 'VSlim\\Psr15\\ContinueHandler'
}

pub fn (val MiddlewareRegistrationKind) php_class_name() string {
    return 'VSlim\\MiddlewarePhase'
}

