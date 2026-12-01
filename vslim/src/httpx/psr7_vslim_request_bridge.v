module httpx

import vphp

@[params]
pub struct Psr7NativeRequestOptions {
pub:
	defer_route_attributes bool
	// The route matcher produced a map for this dispatch. Its callers only read it.
	owned_route_params     bool
}

pub fn VSlimPsr7ServerRequest.from_vslim_request_value(req &VSlimRequest, route_params map[string]string, options Psr7NativeRequestOptions) vphp.PhpValue {
	mut headers := map[string][]string{}
	mut header_names := map[string]string{}
	for key, value in req.headers {
		headers[key] = [value]
		header_names[normalize_header_name(key)] = key
	}
	if req.host != '' && 'host' !in headers {
		host_line := if req.port != '' { '${req.host}:${req.port}' } else { req.host }
		headers['host'] = [host_line]
		header_names['host'] = 'Host'
	}
	path, raw_query := if req.raw_path.starts_with('/') && !req.raw_path.contains('?') {
		req.raw_path, ''
	} else {
		Path.normalize_target(req.raw_path)
	}
	has_stored_query := req.has_stored_query(raw_query)
	query_ref := if has_stored_query {
		request_params_ref(req.query)
	} else if raw_query != '' {
		request_params_ref(Query.parse(raw_query))
	} else {
		vphp.PhpArray{}
	}
	defer_attributes := options.defer_route_attributes && req.attributes.len == 0
	uri_source := if req.host == '' && raw_query == '' && !has_stored_query {
		path
	} else {
		req.uri_string(path, raw_query)
	}
	// This request and its payloads are freshly owned, so bind them directly.
	// The PSR-7 accessors supply the empty defaults when they are first needed.
	bound := &VSlimPsr7ServerRequest{
		method:            normalize_method(req.method)
		request_target:    req.raw_path
		protocol_version:  normalize_protocol_version(req.protocol_version)
		headers:           headers
		header_names:      header_names
		deferred_body:     req.body
		uri_source:        uri_source
		server_params_ref: request_params_ref(req.server)
		cookie_params_ref: request_params_ref(req.cookies)
		query_params_ref:  query_ref
		attributes_ref:    if defer_attributes { vphp.PhpValue{} } else { req.persistent_attrs(route_params) }
		deferred_attributes: if defer_attributes {
			if options.owned_route_params { route_params } else { route_params.clone() }
		} else {
			none
		}
	}
	return vphp.bind_owned_object_value[VSlimPsr7ServerRequest](bound)
}

fn request_params_ref(values map[string]string) vphp.PhpArray {
	return if values.len == 0 { vphp.PhpArray{} } else { string_map_to_persistent_array(values) }
}

@[params]
pub struct PsrRequestProjectionOptions {
pub:
	include_body bool = true
}

// The caller only uses this snapshot to resolve the outgoing trace headers.
pub fn trace_request_snapshot(payload vphp.PhpValue, route_params map[string]string) ?&VSlimRequest {
	request := payload.to_zval().to_exact_object[VSlimPsr7ServerRequest]() or { return none }
	// Full projection may read a stream, invoke an uploaded-file callback, or
	// stringify cookie and server values supplied by PHP.
	if request.uploaded_files_ref.is_valid()
		|| !trace_projection_can_skip(request.cookie_params_ref)
		|| !trace_projection_can_skip(request.server_params_ref)
		|| (request.body_ref != unsafe { nil } && request.body_ref.native_backed) {
		return none
	}
	if _ := psr7_body_object(request, request.body_pending) {
		return none
	}
	attributes := request.attributes_payload()
	if route_params.len > 0 && !attributes.detached_contains_string_pairs(route_params) {
		return none
	}
	if request.uri_ref == unsafe { nil } && request.uri_source.contains_any(' \n\t\v\f\r') {
		return none
	}
	uri := if request.uri_ref != unsafe { nil } {
		request.uri_ref.clone_or_default()
	} else {
		VSlimPsr7Uri.from_string(if request.uri_source == '' { '/' } else { request.uri_source })
	}
	query_string := uri.get_query()
	if query_string.trim_space() == '' && request.query_params_ref.is_valid() {
		return none
	}
	return &VSlimRequest{
		raw_path:     projected_request_target(request, uri)
		query_string: query_string
		query:        Query.parse(query_string)
		headers:      flatten_psr7_header_map(request.headers)
		attributes:   persistent_value_to_scalar_string_map(attributes)
	}
}

fn trace_projection_can_skip(values vphp.PhpArray) bool {
	return !values.is_valid() || values.is_detached_string_array()
}

fn projected_request_target(request &VSlimPsr7ServerRequest, uri &VSlimPsr7Uri) string {
	target := build_psr7_request_target(uri)
	if target.trim_space() != '' && target != '*' {
		return target
	}
	raw_path := request.get_request_target()
	return if raw_path.trim_space() == '' { target } else { raw_path }
}

pub fn VSlimRequest.from_psr_server_request_object(payload vphp.PhpObject, route_params map[string]string, options PsrRequestProjectionOptions) &VSlimRequest {
	if payload.is_instance_of('VSlim\\VHttpd\\Request') || payload.is_instance_of('VSlimRequest') {
		if req := payload.to_v_object[VSlimRequest]() {
			mut cloned := req.to_vslim_request()
			cloned.params = snapshot_string_map(route_params)
			return &cloned
		}
	}
	if internal := payload.to_v_object[VSlimPsr7ServerRequest]() {
		uri := internal.uri_or_default()
		raw_path := projected_request_target(internal, uri)
		uri_query_params := Query.parse(uri.get_query())
		query_params := if uri.get_query().trim_space() != '' {
			uri_query_params
		} else {
			persistent_array_to_string_map(internal.query_params_ref)
		}
		mut uploaded_files := internal.get_uploaded_files()
		defer { uploaded_files.release() }
		mut out := &VSlimRequest{
			method:           internal.get_method()
			raw_path:         raw_path
			path:             Path.normalize(uri.get_path())
			body:             if options.include_body {
				psr7_stream_string(internal.body_or_empty())
			} else {
				''
			}
			query_string:     uri.get_query()
			scheme:           uri.get_scheme()
			host:             uri.get_host()
			port:             if port := uri.get_port() { '${port}' } else { '' }
			protocol_version: internal.get_protocol_version()
			remote_addr:      persistent_array_to_string_map(internal.server_params_ref)['REMOTE_ADDR'] or {
				''
			}
			query:            snapshot_string_map(query_params)
			headers:          snapshot_string_map(flatten_psr7_header_map(internal.headers))
			cookies:          snapshot_string_map(persistent_array_to_string_map(internal.cookie_params_ref))
			attributes:       snapshot_string_map(persistent_value_to_scalar_string_map(internal.attributes_payload()))
			server:           snapshot_string_map(persistent_array_to_string_map(internal.server_params_ref))
			uploaded_files:   snapshot_string_list(uploaded_files_to_filenames_array(uploaded_files))
			params:           snapshot_string_map(route_params)
		}
		for key, value in route_params {
			if key !in out.attributes {
				out.attributes[key] = value
			}
		}
		return out
	}
	return VSlimRequest.new('GET', '/', '')
}

pub fn VSlimRequest.from_psr_server_request_value(payload vphp.PhpValue, route_params map[string]string) &VSlimRequest {
	mut request_value := payload.to_request_owned()
	defer { request_value.release() }
	if mut object := request_value.as_object() {
		defer { object.release() }
		return VSlimRequest.from_psr_server_request_object(object, route_params)
	}
	return VSlimRequest.new('GET', '/', '')
}

pub fn psr7_stream_string(stream &VSlimPsr7Stream) string {
	if stream == unsafe { nil } {
		return ''
	}
	return stream.stream_string()
}

fn (req &VSlimRequest) persistent_attrs(route_params map[string]string) vphp.PhpValue {
	if req.attributes.len == 0 {
		return vphp.PhpValue.persistent_string_array(route_params)
	}
	mut attrs := empty_persistent_array_value()
	for key, value in req.attributes {
		mut value_arg := vphp.PhpString.of(value)
		mut next_attrs := persistent_value_assoc_with_value(attrs, key, value_arg)
		value_arg.release()
		attrs.release()
		attrs = next_attrs
	}
	next_attrs := persistent_value_assoc_with_strings(attrs, route_params)
	attrs.release()
	return next_attrs
}

fn (req &VSlimRequest) uri_string(request_path string, raw_query string) string {
	mut path := request_path.trim_space()
	if path == '' {
		path = '/'
	}
	query := req.effective_query_string_for_raw(raw_query).trim_space()
	if query != '' {
		path += '?${query}'
	}
	host := req.host.trim_space()
	if host == '' {
		return path
	}
	scheme := req.scheme.trim_space()
	port := req.port.trim_space()
	authority := if port == '' { host } else { '${host}:${port}' }
	return '${if scheme == '' { 'http' } else { scheme }}://${authority}${path}'
}

pub fn persistent_value_assoc_with_strings(value vphp.PhpValue, extras map[string]string) vphp.PhpValue {
	mut out := vphp.PhpArray.new()
	mut request_value := value.to_request_owned()
	defer { request_value.release() }
	if mut arr := request_value.as_array() {
		defer { arr.release() }
		for name in arr.assoc_keys() {
			out.set_value(name, arr[name])
		}
	}
	for key, item in extras {
		out.string(key, item)
	}
	persistent := out.retain().to_value()
	out.release()
	return persistent
}

fn persistent_value_to_scalar_string_map(value vphp.PhpValue) map[string]string {
	if !value.is_valid() || value.is_null() || value.is_undef() {
		return map[string]string{}
	}
	return value.with_array(fn (arr vphp.PhpArray) map[string]string {
		return arr.to_scalar_string_map()
	}) or {
		map[string]string{}
	}
}

fn uploaded_files_to_filenames_array(files vphp.PhpArray) []string {
	mut out := []string{}
	for item in files.value_items() {
		object := item.as_object() or { continue }
		filename := if object.method_exists('getClientFilename') {
			object.with_method_result[vphp.PhpString, string]('getClientFilename', fn (result vphp.PhpString) string {
				return result.value()
			}) or { '' }
		} else {
			''
		}
		if filename != '' && filename !in out {
			out << filename
		}
	}
	return out
}
