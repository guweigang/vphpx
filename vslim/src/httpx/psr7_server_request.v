module httpx

import vphp

@[vphp.PhpExportMethod(name: '')]
pub fn (mut r VSlimPsr7ServerRequest) construct() &VSlimPsr7ServerRequest {
	r.method = 'GET'
	r.request_target = ''
	r.protocol_version = '1.1'
	if r.headers.len == 0 {
		r.headers = map[string][]string{}
	}
	if r.header_names.len == 0 {
		r.header_names = map[string]string{}
	}
	if r.body_reference() == unsafe { nil } {
		r.body_ref = VSlimPsr7Stream.from_content('')
	}
	if r.uri_ref == unsafe { nil } {
		_ = r.get_uri()
	}
	if !r.server_params_ref.is_valid() {
		r.server_params_ref = empty_persistent_array()
	}
	if !r.cookie_params_ref.is_valid() {
		r.cookie_params_ref = empty_persistent_array()
	}
	if !r.query_params_ref.is_valid() {
		r.query_params_ref = empty_persistent_array()
	}
	if !r.uploaded_files_ref.is_valid() {
		r.uploaded_files_ref = empty_persistent_array()
	}
	attrs := r.attributes_payload()
	if !attrs.is_valid() || attrs.is_null() || attrs.is_undef() {
		r.attributes_ref = empty_persistent_array_value()
	}
	if !r.parsed_body_ref.is_valid() {
		r.parsed_body_ref = persistent_null_value()
	}
	return &r
}

@[vphp.PhpExportMethod(name: 'getProtocolVersion')]
pub fn (r &VSlimPsr7ServerRequest) get_protocol_version() string {
	return normalize_protocol_version(r.protocol_version)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withProtocolVersion')]
pub fn (r &VSlimPsr7ServerRequest) with_protocol_version(version vphp.PhpValue) &VSlimPsr7ServerRequest {
	return r.clone_with(r.method, r.request_target,
		normalize_protocol_version(version.to_string()), r.headers, r.header_names, r.body_reference(),
		r.uri_or_default(), r.server_params_ref, r.cookie_params_ref,
		r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref, r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getHeaders')]
pub fn (r &VSlimPsr7ServerRequest) get_headers() map[string][]string {
	return materialize_psr7_headers(r.headers, r.header_names)
}

@[vphp.PhpExportMethod(name: 'hasHeader')]
pub fn (r &VSlimPsr7ServerRequest) has_header(name vphp.PhpValue) bool {
	return normalize_header_name(name.to_string()) in r.headers
}

@[vphp.PhpExportMethod(name: 'getHeader')]
pub fn (r &VSlimPsr7ServerRequest) get_header(name vphp.PhpValue) []string {
	key := normalize_header_name(name.to_string())
	return clone_header_list(r.headers[key] or { []string{} })
}

@[vphp.PhpExportMethod(name: 'getHeaderLine')]
pub fn (r &VSlimPsr7ServerRequest) get_header_line(name vphp.PhpValue) string {
	return r.get_header(name).join(', ')
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withHeader')]
pub fn (r &VSlimPsr7ServerRequest) with_header(name vphp.PhpValue, value vphp.PhpValue) &VSlimPsr7ServerRequest {
	raw_name := name.to_string()
	original_name := raw_name.trim_space()
	key := validate_header_name_or_throw(raw_name) or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	values := value_subject(value).header_values() or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	mut headers := clone_header_values(r.headers)
	mut header_names := clone_header_names(r.header_names)
	headers[key] = values
	header_names[key] = original_name
	return r.clone_with(r.method, r.request_target, r.protocol_version, headers,
		header_names, r.body_reference(), r.uri_or_default(),
		r.server_params_ref, r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref,
		r.parsed_body_ref, r.attributes_payload())
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withAddedHeader')]
pub fn (r &VSlimPsr7ServerRequest) with_added_header(name vphp.PhpValue, value vphp.PhpValue) &VSlimPsr7ServerRequest {
	raw_name := name.to_string()
	original_name := raw_name.trim_space()
	key := validate_header_name_or_throw(raw_name) or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	values := value_subject(value).header_values() or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	mut headers := clone_header_values(r.headers)
	mut header_names := clone_header_names(r.header_names)
	mut existing := headers[key] or { []string{} }
	existing << values
	headers[key] = existing
	if key !in header_names {
		header_names[key] = original_name
	}
	return r.clone_with(r.method, r.request_target, r.protocol_version, headers,
		header_names, r.body_reference(), r.uri_or_default(),
		r.server_params_ref, r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref,
		r.parsed_body_ref, r.attributes_payload())
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withoutHeader')]
pub fn (r &VSlimPsr7ServerRequest) without_header(name vphp.PhpValue) &VSlimPsr7ServerRequest {
	mut headers := clone_header_values(r.headers)
	mut header_names := clone_header_names(r.header_names)
	key := normalize_header_name(name.to_string())
	headers.delete(key)
	header_names.delete(key)
	return r.clone_with(r.method, r.request_target, r.protocol_version, headers,
		header_names, r.body_reference(), r.uri_or_default(),
		r.server_params_ref, r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref,
		r.parsed_body_ref, r.attributes_payload())
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\StreamInterface')]
@[vphp.PhpExportMethod(name: 'getBody')]
pub fn (mut r VSlimPsr7ServerRequest) get_body() vphp.PhpValue {
	return psr7_body_value(r, r.body_reference(), r.body_pending)
}

pub fn (mut r VSlimPsr7ServerRequest) init_php_state() {
	install_psr7_body(r, mut r.body_pending)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withBody')]
pub fn (r &VSlimPsr7ServerRequest) with_body(body PsrStream) &VSlimPsr7ServerRequest {
	mut out := r.clone_with(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
	out.body_pending.release()
	out.body_pending = body.to_value().owned()
	out.body_ref = unsafe { nil }
	return out
}

pub fn (mut r VSlimPsr7ServerRequest) cleanup() {
	r.body_ref = unsafe { nil }
	r.deferred_body = none
	if r.uri_ref != unsafe { nil } {
		// `getUri()` is exported as a borrowed return for server requests.
		r.uri_ref = unsafe { nil }
	}
	// Note: other fields are semantic PHP wrappers or native V values;
	// generic_free_raw handles the wrappers automatically.
}

@[vphp.PhpExportMethod(name: 'getRequestTarget')]
pub fn (r &VSlimPsr7ServerRequest) get_request_target() string {
	target := r.request_target.trim_space()
	if target != '' {
		return target
	}
	return build_psr7_request_target(r.uri_or_default())
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpArgName(v_name: 'request_target', php_name: 'requestTarget')]
@[vphp.PhpExportMethod(name: 'withRequestTarget')]
pub fn (r &VSlimPsr7ServerRequest) with_request_target(request_target vphp.PhpValue) &VSlimPsr7ServerRequest {
	target := validate_request_target_or_throw(request_target.to_string()) or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	return r.clone_with(r.method, target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getMethod')]
pub fn (r &VSlimPsr7ServerRequest) get_method() string {
	return normalize_method(r.method)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withMethod')]
pub fn (r &VSlimPsr7ServerRequest) with_method(method vphp.PhpValue) &VSlimPsr7ServerRequest {
	next_method := validate_method_or_throw(method.to_string()) or {
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	return r.clone_with(next_method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\UriInterface')]
@[vphp.PhpExportMethod(name: 'getUri')]
@[vphp.PhpBorrowedReturn]
pub fn (r &VSlimPsr7ServerRequest) get_uri() &VSlimPsr7Uri {
	if r.uri_ref == unsafe { nil } {
		unsafe {
			mut writable := &VSlimPsr7ServerRequest(r)
			source := if r.uri_source == '' { '/' } else { r.uri_source }
			writable.uri_ref = VSlimPsr7Uri.from_string(source)
			writable.uri_source = ''
		}
	}
	return r.uri_ref
}

@[vphp.PhpReturnType('Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpBoolParam('preserve_host', php_name: 'preserveHost', default_value: false, optional: true)]
@[vphp.PhpExportMethod(name: 'withUri')]
pub fn (r &VSlimPsr7ServerRequest) with_uri(uri PsrUri, preserve_host bool) &VSlimPsr7ServerRequest {
	next_uri := VSlimPsr7Uri.from_value(uri.to_value())
	mut headers := clone_header_values(r.headers)
	mut header_names := clone_header_names(r.header_names)
	current_host := headers[normalize_header_name('Host')] or { []string{} }
	if !preserve_host || current_host.len == 0 || current_host[0].trim_space() == '' {
		apply_psr7_host_header(mut headers, mut header_names, next_uri)
	}
	return r.clone_with(r.method, r.request_target, r.protocol_version, headers,
		header_names, r.body_reference(), next_uri, r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getServerParams')]
@[vphp.PhpReturnType(php_type: 'array')]
pub fn (r &VSlimPsr7ServerRequest) get_server_params() vphp.PhpArray {
	return psr7_persistent_array(r.server_params_ref)
}

@[vphp.PhpExportMethod(name: 'getCookieParams')]
@[vphp.PhpReturnType(php_type: 'array')]
pub fn (r &VSlimPsr7ServerRequest) get_cookie_params() vphp.PhpArray {
	return psr7_persistent_array(r.cookie_params_ref)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withCookieParams')]
pub fn (r &VSlimPsr7ServerRequest) with_cookie_params(cookies vphp.PhpArray) &VSlimPsr7ServerRequest {
	return r.clone_with(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		cookies.retain(), r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getQueryParams')]
@[vphp.PhpReturnType(php_type: 'array')]
pub fn (r &VSlimPsr7ServerRequest) get_query_params() vphp.PhpArray {
	return psr7_persistent_array(r.query_params_ref)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withQueryParams')]
pub fn (r &VSlimPsr7ServerRequest) with_query_params(query vphp.PhpArray) &VSlimPsr7ServerRequest {
	return r.clone_with(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, query.retain(), r.uploaded_files_ref, r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getUploadedFiles')]
@[vphp.PhpReturnType(php_type: 'array')]
pub fn (r &VSlimPsr7ServerRequest) get_uploaded_files() vphp.PhpArray {
	return psr7_persistent_array(r.uploaded_files_ref)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpArgName(v_name: 'uploaded_files', php_name: 'uploadedFiles')]
@[vphp.PhpExportMethod(name: 'withUploadedFiles')]
pub fn (r &VSlimPsr7ServerRequest) with_uploaded_files(uploaded_files vphp.PhpArray) &VSlimPsr7ServerRequest {
	return r.clone_with(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref,
		normalize_uploaded_files_tree_array(uploaded_files), r.parsed_body_ref,
		r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getParsedBody')]
pub fn (r &VSlimPsr7ServerRequest) get_parsed_body() vphp.PhpValue {
	if !r.parsed_body_ref.is_valid() {
		return vphp.PhpValue.null()
	}
	return r.parsed_body_ref.to_request_owned()
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpArgName(v_name: 'parsed_body', php_name: 'parsedBody')]
@[vphp.PhpExportMethod(name: 'withParsedBody')]
pub fn (r &VSlimPsr7ServerRequest) with_parsed_body(parsed_body vphp.PhpValue) &VSlimPsr7ServerRequest {
	if !is_valid_psr7_parsed_body_value(parsed_body) {
		vphp.PhpException.raise_class('InvalidArgumentException',
			'parsed body must be null, an array, or an object', 0)
		return r.clone_with(r.method, r.request_target, r.protocol_version,
			r.headers, r.header_names,
			r.body_reference(), r.uri_or_default(), r.server_params_ref,
			r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
			r.attributes_payload())
	}
	return r.clone_with(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref,
		parsed_body, r.attributes_payload())
}

@[vphp.PhpExportMethod(name: 'getAttributes')]
@[vphp.PhpReturnType(php_type: 'array')]
pub fn (r &VSlimPsr7ServerRequest) get_attributes() vphp.PhpArray {
	return psr7_persistent_array_value(r.attributes_payload())
}

pub fn (r &VSlimPsr7ServerRequest) attributes_payload() vphp.PhpValue {
	if values := r.deferred_attributes {
		unsafe {
			mut writable := &VSlimPsr7ServerRequest(r)
			writable.attributes_ref = vphp.PhpValue.persistent_string_array(values)
			writable.deferred_attributes = none
		}
	}
	return r.attributes_ref
}

pub fn (r &VSlimPsr7ServerRequest) get_attribute(name vphp.PhpValue, default_value ?vphp.PhpValue) vphp.PhpValue {
	result := r.get_attribute_php(name, default_value)
	return match result {
		string { vphp.PhpValue.string(result) }
		vphp.PhpValue { result }
	}
}

pub type Psr7AttributeResult = string | vphp.PhpValue

@[vphp.PhpArgName(v_name: 'default_value', php_name: 'defaultValue')]
@[vphp.PhpReturnType(php_type: 'mixed')]
@[vphp.PhpExportMethod(name: 'getAttribute')]
pub fn (r &VSlimPsr7ServerRequest) get_attribute_php(name vphp.PhpValue, default_value ?vphp.PhpValue) Psr7AttributeResult {
	key := if r.deferred_attributes != none {
		// The caller retains name through the lookup.
		unsafe { name.to_zval().borrowed_string() } or { name.to_string() }
	} else {
		name.to_string()
	}
	if key == '' {
		return psr7_default_value_or_null(default_value)
	}
	if values := r.deferred_attributes {
		value := values[key] or { return psr7_default_value_or_null(default_value) }
		return value
	}
	if scalar := r.attributes_ref.try_detached_scalar_get(key) {
		return scalar
	}
	mut request_value := r.attributes_ref.to_request_owned()
	defer { request_value.release() }
	mut arr := request_value.as_array() or { return psr7_default_value_or_null(default_value) }
	defer { arr.release() }
	value := arr.find(key) or { return psr7_default_value_or_null(default_value) }
	return value.owned()
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withAttribute')]
pub fn (r &VSlimPsr7ServerRequest) with_attribute(name vphp.PhpValue, value vphp.PhpValue) &VSlimPsr7ServerRequest {
	key := name.to_string()
	current := r.attributes_payload()
	attrs := current.try_detached_scalar_assoc(key, value) or {
		persistent_value_assoc_with_value(current, key, value)
	}
	return r.clone_with_owned_attrs(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		attrs, true)
}

@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ServerRequestInterface')]
@[vphp.PhpExportMethod(name: 'withoutAttribute')]
pub fn (r &VSlimPsr7ServerRequest) without_attribute(name vphp.PhpValue) &VSlimPsr7ServerRequest {
	key := name.to_string()
	return r.clone_with_owned_attrs(r.method, r.request_target, r.protocol_version,
		r.headers, r.header_names,
		r.body_reference(), r.uri_or_default(), r.server_params_ref,
		r.cookie_params_ref, r.query_params_ref, r.uploaded_files_ref, r.parsed_body_ref,
		persistent_value_assoc_without_key(r.attributes_payload(), key), true)
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimPsr7ServerRequest) str() string {
	return 'VSlim\\Psr7\\ServerRequest(method=${r.get_method()}, target=${r.get_request_target()})'
}
