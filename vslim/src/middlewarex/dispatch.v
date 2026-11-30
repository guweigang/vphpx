module middlewarex

import vphp

pub fn is_phase_middleware_target(target vphp.PhpValue, explicit_method string) bool {
	object := target.require_object() or { return false }
	return accepts_process_method(explicit_method)
		&& (object.is_instance_of('Psr\\Http\\Server\\MiddlewareInterface')
			|| object.method_exists('process'))
}

pub fn accepts_process_method(explicit_method string) bool {
	method := explicit_method.trim_space()
	return method == '' || method == 'process'
}

pub fn dispatch_phase_process(target vphp.PhpValue, payload vphp.PhpObject, next_handler vphp.PhpObject) !vphp.PhpValue {
	if !is_phase_middleware_target(target, 'process') {
		return error('Phase middleware must implement Psr\\Http\\Server\\MiddlewareInterface')
	}
	return dispatch_phase_process_validated(target.require_object()!, payload, next_handler)
}

// The caller has already checked the target before preparing the request.
pub fn dispatch_phase_process_validated(target vphp.PhpObject, payload vphp.PhpObject, next_handler vphp.PhpObject) vphp.PhpValue {
	mut result := target.call_method_with_two_objects('process', payload, next_handler)
	return result.move_to_request_scope_by_value()
}
