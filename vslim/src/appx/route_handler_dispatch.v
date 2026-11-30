module appx

import httpx
import loggerx
import liveviewx
import middlewarex
import routex
import supportx
import vphp

fn (app &VSlimApp) resolve_middleware_target(handler vphp.PhpValue) !(vphp.PhpValue, string) {
	if !handler.is_valid() {
		return error('Middleware is not valid')
	}
	if handler.is_string() {
		if !app.has_container() {
			return error('Middleware container is not configured')
		}
		return app.resolve_container_service(handler.to_string())!, ''
	}
	if handler.is_array() {
		if !app.has_container() {
			return error('Middleware container is not configured')
		}
		parts := handler.to_string_list()
		if parts.len == 0 || parts[0] == '' {
			return error('Invalid middleware container array handler')
		}
		service := app.resolve_container_service(parts[0])!
		method := if parts.len >= 2 { parts[1] } else { '' }
		return service, method
	}
	return handler.borrowed(), ''
}

fn (app &VSlimApp) resolve_phase_middleware_target(handler vphp.PhpValue) !vphp.PhpValue {
	mut target, explicit_method := app.resolve_middleware_target(handler)!
	if !middlewarex.is_phase_middleware_target(target, explicit_method) {
		target.release()
		return error('Phase middleware must implement Psr\\Http\\Server\\MiddlewareInterface')
	}
	return target
}

fn (app &VSlimApp) resolve_route_target(handler vphp.PhpValue) !(vphp.PhpValue, string) {
	if !handler.is_valid() {
		return error('Invalid route handler')
	}
	if handler.is_string() {
		if !app.has_container() {
			return error('Route handler container is not configured')
		}
		mut target_value := app.resolve_container_service(handler.to_string())!
		if !target_value.is_object() {
			target_value.release()
			return error('Route handler service "${handler.to_string()}" must be an object')
		}
		if target_value.is_instance_of('Psr\\Http\\Server\\RequestHandlerInterface') {
			return target_value, 'handle'
		}
		target_value.release()
		return error('Route handler service "${handler.to_string()}" must implement Psr\\Http\\Server\\RequestHandlerInterface')
	}
	if handler.is_array() {
		if !app.has_container() {
			return error('Route handler container is not configured')
		}
		parts := handler.to_string_list()
		if parts.len != 2 || parts[0] == '' || parts[1].trim_space() == '' {
			return error('Route handler array must be ["service", "method"]')
		}
		mut target_value := app.resolve_container_service(parts[0])!
		routex.validate_route_service_method(target_value, parts[0], parts[1]) or {
			target_value.release()
			return err
		}
		return target_value, parts[1]
	}
	return handler, ''
}

fn (app &VSlimApp) bind_route_target_if_supported(target vphp.PhpValue) {
	target_obj := target.require_object() or { return }
	if target_obj.is_instance_of('Psr\\Http\\Server\\MiddlewareInterface') {
		// Cached middleware instances should be bound once at registration or
		// first construction, not rebound on every dispatch.
		return
	}
	mut app_value := app.self_value()
	defer {
		app_value.release()
	}
	supportx.bind_to_app(target, app_value)
}

fn (app &VSlimApp) dispatch_native_route_closure(req &httpx.VSlimRequest, method string, path string, matched routex.RouteDispatchMatch) ?httpx.VSlimResponse {
	registered := app.route_registration(matched.index, matched.route.handler_ref)
	if !registered.to_zval().is_closure() || vphp.PhpException.has_current() {
		return none
	}
	_, invalid_request := app.request_validation_terminal_meta(req)
	if invalid_request {
		return none
	}
	mut handler := registered.owned()
	callback := vphp.PhpCallable.borrowed_zbox(handler.to_borrowed_zbox())
	mut argument := if req.method == method && req.query.len == 0 {
		httpx.VSlimPsr7ServerRequest.from_vslim_request_value(req, matched.route_params,
			defer_route_attributes: true, owned_route_params: true)
	} else {
		mut dispatch_req := *req
		dispatch_req.method = method
		// Keep the query normalization of the native request snapshot without copying its maps.
		if req.query.len > 0 {
			dispatch_req.query_string = req.query_string_value()
		}
		httpx.VSlimPsr7ServerRequest.from_vslim_request_value(&dispatch_req, matched.route_params,
			defer_route_attributes: true, owned_route_params: true)
	}
	mut result := callback.invoke_one(argument)
	raw := routex.route_handler_response(mut result)
	argument.release()
	handler.release()
	result_type := raw.type_id()
	if result_type == .null || result_type == .undef {
		return app.finalize_native_route_closure(req, method, path, matched.route_params, none,
			false)
	}
	response, imported := httpx.VSlimResponse.from_route_result(raw)
	// Check after middleware here because user code can register it during dispatch.
	if imported && app.after_middlewares.len == 0 && !app.group_after_middle.has_matching(path) {
		return response.normalize_owned_facade()
	}
	return app.finalize_native_route_closure(req, method, path, matched.route_params, response,
		imported)
}

fn (app &VSlimApp) finalize_native_route_closure(req &httpx.VSlimRequest, method string, path string, route_params map[string]string, response ?httpx.VSlimResponse, imported bool) httpx.VSlimResponse {
	mut dispatch_req := *req
	dispatch_req.method = method
	mut payload := httpx.vslim_request_build_value(&dispatch_req, route_params)
	defer { payload.release() }
	ctx := middlewarex.PipelineRequestContext.from_value(path, payload, route_params)
	initial := if response_value := response {
		if imported {
			response_value
		} else {
			app.error_response_from_context(ctx, 500, 'Invalid route response', 'invalid_response')
		}
	} else {
		app.run_not_found_core_with_context(ctx)
	}
	return app.finalize_with_after_middlewares(ctx, initial)
}

fn (app &VSlimApp) dispatch_route_handler(handler vphp.PhpValue, payload vphp.PhpValue, route_params map[string]string) !vphp.PhpValue {
	if !handler.is_valid() {
		return error('Invalid route handler')
	}
	if handler.is_string() || handler.is_array() {
		mut target, method := app.resolve_route_target(handler)!
		defer {
			target.release()
		}
		app.bind_route_target_if_supported(target)
		mut psr_payload := httpx.normalize_psr15_server_request(payload, route_params)
		defer {
			psr_payload.release()
		}
		mut route_args := []vphp.PhpArgInput{}
		route_args << psr_payload
		mut result := routex.call_route_target_method(target, method, route_args)
		return routex.route_handler_response(mut result)
	}
	if httpx.is_psr15_request_handler(handler) {
		mut psr_payload := httpx.normalize_psr15_server_request(payload, route_params)
		defer {
			psr_payload.release()
		}
		return routex.call_psr_request_handler(handler, psr_payload)!
	}
	mut psr_payload := httpx.normalize_psr15_server_request(payload, route_params)
	defer {
		psr_payload.release()
	}
	if callable := vphp.PhpCallable.from_zval(handler.to_zval()) {
		mut result := callable.invoke(psr_payload)
		return routex.route_handler_response(mut result)
	}
	if handler_obj := vphp.PhpObject.from_zval(handler.to_zval()) {
		if httpx.is_psr15_request_handler_like_object(handler_obj) {
			return error('Route handler object must implement Psr\\Http\\Server\\RequestHandlerInterface')
		}
		if liveviewx.is_live_route_handler_object(handler_obj) {
			mut effective_payload := if httpx.is_psr_server_request_payload(payload) {
				httpx.legacy_middleware_payload(payload, route_params)
			} else {
				payload.owned()
			}
			defer {
				effective_payload.release()
			}
			return liveviewx.dispatch_live_route_handler(handler_obj, effective_payload)!
		}
	}
	return error('Route handler is not callable')
}
