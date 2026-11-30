module httpx

import net.http
import vphp

@[vphp.PhpExportClass(name: 'VSlim\\VHttpd\\Request')]
@[heap]
pub struct VSlimRequest {
pub mut:
	method           string
	raw_path         string @[vphp.PhpProperty(name: 'rawPath')]
	body             string
	scheme           string
	host             string
	port             string
	protocol_version string @[vphp.PhpProperty(name: 'protocolVersion')]
	remote_addr      string @[vphp.PhpProperty(name: 'remoteAddr')]
	path             string @[vphp.PhpIgnoreField]
	query_string     string @[vphp.PhpIgnoreField]
	query            map[string]string
	headers          map[string]string
	cookies          map[string]string
	attributes       map[string]string
	server           map[string]string
	uploaded_files   []string @[vphp.PhpProperty(name: 'uploadedFiles')]
	params           map[string]string
}

pub fn (req &VSlimRequest) free() {
	_ = req
}

@[vphp.PhpArgName(v_name: 'raw_path', php_name: 'rawPath')]
@[vphp.PhpExportMethod(name: '')]
pub fn (mut r VSlimRequest) construct(method string, raw_path string, body string) &VSlimRequest {
	r.apply_defaults()
	r.set_method(method)
	r.set_target(raw_path)
	r.set_body(body)
	return r
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) str() string {
	return '${r.method} ${r.raw_path}'
}

@[vphp.PhpExportMethod(name: 'setQuery')]
pub fn (mut r VSlimRequest) set_query(query vphp.PhpArray) &VSlimRequest {
	r.query = snapshot_string_map(query.to_string_map())
	r.query_string = r.raw_query_string()
	return r
}

@[vphp.PhpExportMethod(name: 'setMethod')]
pub fn (mut r VSlimRequest) set_method(method string) &VSlimRequest {
	r.method = method.clone()
	return r
}

@[vphp.PhpArgName(v_name: 'raw_path', php_name: 'rawPath')]
@[vphp.PhpExportMethod(name: 'setTarget')]
pub fn (mut r VSlimRequest) set_target(raw_path string) &VSlimRequest {
	r.raw_path = raw_path.clone()
	r.path, r.query_string = Path.normalize_target(raw_path)
	r.query = Query.parse(r.query_string)
	return r
}

@[vphp.PhpExportMethod(name: 'path')]
pub fn (r &VSlimRequest) path_value() string {
	path, _ := Path.normalize_target(r.raw_path)
	return path
}

pub fn (r &VSlimRequest) normalized_path() string {
	if r.raw_path.starts_with('/') && !r.raw_path.contains('?') {
		return r.raw_path
	}
	return r.path_value()
}

@[vphp.PhpExportMethod(name: 'queryString')]
pub fn (r &VSlimRequest) query_string_value() string {
	return r.effective_query_string()
}

@[vphp.PhpExportMethod(name: 'setBody')]
pub fn (mut r VSlimRequest) set_body(body string) &VSlimRequest {
	r.body = body.clone()
	return r
}

@[vphp.PhpExportMethod(name: 'setScheme')]
pub fn (mut r VSlimRequest) set_scheme(scheme string) &VSlimRequest {
	r.scheme = scheme.clone()
	return r
}

@[vphp.PhpExportMethod(name: 'setHost')]
pub fn (mut r VSlimRequest) set_host(host string) &VSlimRequest {
	r.host = host.clone()
	return r
}

@[vphp.PhpExportMethod(name: 'setPort')]
pub fn (mut r VSlimRequest) set_port(port string) &VSlimRequest {
	r.port = port.clone()
	return r
}

@[vphp.PhpArgName(v_name: 'protocol_version', php_name: 'protocolVersion')]
@[vphp.PhpExportMethod(name: 'setProtocolVersion')]
pub fn (mut r VSlimRequest) set_protocol_version(protocol_version string) &VSlimRequest {
	r.protocol_version = protocol_version.clone()
	return r
}

@[vphp.PhpArgName(v_name: 'remote_addr', php_name: 'remoteAddr')]
@[vphp.PhpExportMethod(name: 'setRemoteAddr')]
pub fn (mut r VSlimRequest) set_remote_addr(remote_addr string) &VSlimRequest {
	r.remote_addr = remote_addr.clone()
	return r
}

@[vphp.PhpExportMethod(name: 'setHeaders')]
pub fn (mut r VSlimRequest) set_headers(headers vphp.PhpArray) &VSlimRequest {
	r.headers = snapshot_string_map(normalize_header_map(headers.to_string_map()))
	return r
}

@[vphp.PhpExportMethod(name: 'setCookies')]
pub fn (mut r VSlimRequest) set_cookies(cookies vphp.PhpArray) &VSlimRequest {
	r.cookies = snapshot_string_map(cookies.to_string_map())
	return r
}

@[vphp.PhpExportMethod(name: 'setAttributes')]
pub fn (mut r VSlimRequest) set_attributes(attributes vphp.PhpArray) &VSlimRequest {
	r.attributes = snapshot_string_map(attributes.to_scalar_string_map())
	return r
}

@[vphp.PhpExportMethod(name: 'setServer')]
pub fn (mut r VSlimRequest) set_server(server vphp.PhpArray) &VSlimRequest {
	r.server = snapshot_string_map(server.to_string_map())
	return r
}

@[vphp.PhpArgName(v_name: 'uploaded_files', php_name: 'uploadedFiles')]
@[vphp.PhpExportMethod(name: 'setUploadedFiles')]
pub fn (mut r VSlimRequest) set_uploaded_files(uploaded_files vphp.PhpArray) &VSlimRequest {
	r.uploaded_files = snapshot_string_list(uploaded_files.to_string_list())
	return r
}

@[vphp.PhpExportMethod(name: 'setParams')]
pub fn (mut r VSlimRequest) set_params(params vphp.PhpArray) &VSlimRequest {
	r.params = snapshot_string_map(params.to_string_map())
	return r
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) query(key string) string {
	return r.query_values()[key] or { '' }
}

@[vphp.PhpExportMethod(name: 'queryParams')]
pub fn (r &VSlimRequest) query_params() map[string]string {
	return r.query_values()
}

@[vphp.PhpExportMethod(name: 'hasQuery')]
pub fn (r &VSlimRequest) has_query(key string) bool {
	return key in r.query_values()
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) input(key string) string {
	inputs := r.input_values()
	return inputs[key] or { '' }
}

@[vphp.PhpStringParam('default_value', php_name: 'defaultValue', default_value: '', optional: true)]
@[vphp.PhpExportMethod(name: 'inputOr')]
pub fn (r &VSlimRequest) input_or(key string, default_value string) string {
	inputs := r.input_values()
	return inputs[key] or { default_value }
}

@[vphp.PhpExportMethod(name: 'hasInput')]
pub fn (r &VSlimRequest) has_input(key string) bool {
	inputs := r.input_values()
	return key in inputs
}

@[vphp.PhpExportMethod(name: 'allInputs')]
pub fn (r &VSlimRequest) all_inputs() map[string]string {
	return r.input_values()
}

@[vphp.PhpExportMethod(name: 'parsedBody')]
pub fn (r &VSlimRequest) parsed_body() map[string]string {
	return r.parsed_body_values()
}

@[vphp.PhpExportMethod(name: 'bodyFormat')]
pub fn (r &VSlimRequest) body_format() string {
	raw_content_type := r.content_type()
	content_type := raw_content_type.to_lower()
	body := r.body.trim_space()
	if content_type.contains('multipart/form-data') {
		return 'multipart'
	}
	if content_type.contains('application/x-www-form-urlencoded') {
		return 'form'
	}
	if content_type.contains('application/json') {
		return 'json'
	}
	if body.starts_with('{') || body.starts_with('[') {
		return 'json'
	}
	if body.contains('=') {
		return 'form'
	}
	return 'none'
}

@[vphp.PhpExportMethod(name: 'isJsonBody')]
pub fn (r &VSlimRequest) is_json_body() bool {
	return r.body_format() == 'json'
}

@[vphp.PhpExportMethod(name: 'isFormBody')]
pub fn (r &VSlimRequest) is_form_body() bool {
	return r.body_format() == 'form'
}

@[vphp.PhpExportMethod(name: 'isMultipartBody')]
pub fn (r &VSlimRequest) is_multipart_body() bool {
	return r.body_format() == 'multipart'
}

@[vphp.PhpExportMethod(name: 'jsonBody')]
pub fn (r &VSlimRequest) json_body() map[string]string {
	if !r.is_json_body() {
		return map[string]string{}
	}
	return r.parsed_body_values()
}

@[vphp.PhpExportMethod(name: 'formBody')]
pub fn (r &VSlimRequest) form_body() map[string]string {
	if !r.is_form_body() {
		return map[string]string{}
	}
	return r.parsed_body_values()
}

@[vphp.PhpExportMethod(name: 'multipartBody')]
pub fn (r &VSlimRequest) multipart_body() map[string]string {
	if !r.is_multipart_body() {
		return map[string]string{}
	}
	return r.parsed_body_values()
}

@[vphp.PhpExportMethod(name: 'parseError')]
pub fn (r &VSlimRequest) parse_error() string {
	if r.body == '' || !r.is_json_body() {
		return ''
	}
	body := r.body.trim_space()
	if body == '' {
		return ''
	}
	_ = vphp.PhpJson.decode_assoc(body)
	err_code := vphp.PhpJson.last_error_code()
	if err_code == 0 {
		return ''
	}
	err_msg := vphp.PhpJson.last_error_message()
	if err_msg == '' {
		return 'invalid JSON body'
	}
	return err_msg
}

@[vphp.PhpExportMethod(name: 'queryAll')]
pub fn (r &VSlimRequest) query_all() map[string]string {
	return r.query_params()
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) header(name string) string {
	headers := r.header_values()
	return headers[Header.normalize_name(name)] or { '' }
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) headers() map[string]string {
	return r.header_values()
}

@[vphp.PhpExportMethod(name: 'hasHeader')]
pub fn (r &VSlimRequest) has_header(name string) bool {
	headers := r.header_values()
	return Header.normalize_name(name) in headers
}

@[vphp.PhpExportMethod(name: 'contentType')]
pub fn (r &VSlimRequest) content_type() string {
	return r.header('content-type')
}

@[vphp.PhpExportMethod(name: 'requestId')]
pub fn (r &VSlimRequest) request_id() string {
	request_id := r.request_id_from_fields()
	if request_id != '' {
		return request_id
	}
	return r.trace_query_values()['request_id'] or { '' }
}

fn (r &VSlimRequest) request_id_from_fields() string {
	header_id := r.headers['x-request-id'] or { '' }
	if header_id != '' {
		return header_id
	}
	return r.attributes['request_id'] or { '' }
}

@[vphp.PhpExportMethod(name: 'traceId')]
pub fn (r &VSlimRequest) trace_id() string {
	_, trace := r.trace_ids()
	return trace
}

fn (r &VSlimRequest) trace_id_from_headers() string {
	trace := r.headers['x-vhttpd-trace-id'] or { '' }
	if trace != '' {
		return trace
	}
	return r.headers['x-trace-id'] or { '' }
}

fn (r &VSlimRequest) trace_query_values() map[string]string {
	raw_query := r.raw_query_string()
	if r.has_stored_query(raw_query) {
		return r.query
	}
	return Query.parse(raw_query)
}

pub fn (r &VSlimRequest) trace_ids() (string, string) {
	if r.headers.len == 0 && r.attributes.len == 0 && r.query.len == 0
		&& !r.raw_path.contains('?') {
		return '', ''
	}
	mut request_id := r.request_id_from_fields()
	mut trace_id := r.trace_id_from_headers()
	if request_id == '' || trace_id == '' {
		query := r.trace_query_values()
		if request_id == '' {
			request_id = query['request_id'] or { '' }
		}
		if trace_id == '' {
			trace_id = query['trace_id'] or { '' }
		}
	}
	if trace_id == '' {
		trace_id = r.attributes['trace_id'] or { '' }
	}
	return request_id, if trace_id == '' { request_id } else { trace_id }
}

pub fn (r &VSlimRequest) effective_method() string {
	if r.method == 'GET' || r.method == 'HEAD' {
		return r.method
	}
	method := r.method.to_upper()
	if method != 'POST' {
		return method
	}
	mut override := r.header('x-http-method-override').trim_space().to_upper()
	if override == '' {
		override = r.query('_method').trim_space().to_upper()
	}
	if override == '' {
		override = VSlimRequest.body_method_override(r.body)
	}
	allowed := ['PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS']
	if override in allowed {
		return override
	}
	return method
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) cookie(name string) string {
	cookies := r.cookie_values()
	return cookies[name] or { '' }
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) cookies() map[string]string {
	return r.cookie_values()
}

@[vphp.PhpExportMethod(name: 'hasCookie')]
pub fn (r &VSlimRequest) has_cookie(name string) bool {
	cookies := r.cookie_values()
	return name in cookies
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) param(name string) string {
	params := r.route_param_values()
	return params[name] or { '' }
}

@[vphp.PhpExportMethod(name: 'routeParams')]
pub fn (r &VSlimRequest) route_params() map[string]string {
	return r.route_param_values()
}

@[vphp.PhpExportMethod(name: 'hasParam')]
pub fn (r &VSlimRequest) has_param(name string) bool {
	params := r.route_param_values()
	return name in params
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) attribute(name string) string {
	attrs := r.attribute_values()
	return attrs[name] or { '' }
}

@[vphp.PhpExportMethod(name: '')]
pub fn (r &VSlimRequest) attributes() map[string]string {
	return r.attribute_values()
}

@[vphp.PhpExportMethod(name: 'hasAttribute')]
pub fn (r &VSlimRequest) has_attribute(name string) bool {
	attrs := r.attribute_values()
	return name in attrs
}

@[vphp.PhpExportMethod(name: 'serverValue')]
pub fn (r &VSlimRequest) server_value(name string) string {
	values := r.server_param_values()
	return values[name] or { '' }
}

@[vphp.PhpExportMethod(name: 'serverParams')]
pub fn (r &VSlimRequest) server_params() map[string]string {
	return r.server_param_values()
}

@[vphp.PhpExportMethod(name: 'hasServer')]
pub fn (r &VSlimRequest) has_server(name string) bool {
	values := r.server_param_values()
	return name in values
}

@[vphp.PhpExportMethod(name: 'uploadedFileCount')]
pub fn (r &VSlimRequest) uploaded_file_count() int {
	return r.uploaded_file_values().len
}

@[vphp.PhpExportMethod(name: 'uploadedFiles')]
pub fn (r &VSlimRequest) uploaded_files() []string {
	return r.uploaded_file_values()
}

@[vphp.PhpExportMethod(name: 'hasUploadedFiles')]
pub fn (r &VSlimRequest) has_uploaded_files() bool {
	return r.uploaded_file_values().len > 0
}

@[vphp.PhpExportMethod(name: 'isSecure')]
pub fn (r &VSlimRequest) is_secure() bool {
	return r.scheme.to_lower() == 'https'
}

@[vphp.PhpExportMethod(name: 'headersAll')]
pub fn (r &VSlimRequest) headers_all() map[string]string {
	return r.headers()
}

@[vphp.PhpExportMethod(name: 'cookiesAll')]
pub fn (r &VSlimRequest) cookies_all() map[string]string {
	return r.cookies()
}

@[vphp.PhpExportMethod(name: 'paramsAll')]
pub fn (r &VSlimRequest) params_all() map[string]string {
	return r.route_params()
}

@[vphp.PhpExportMethod(name: 'attributesAll')]
pub fn (r &VSlimRequest) attributes_all() map[string]string {
	return r.attributes()
}

@[vphp.PhpExportMethod(name: 'serverAll')]
pub fn (r &VSlimRequest) server_all() map[string]string {
	return r.server_params()
}

@[vphp.PhpExportMethod(name: 'uploadedFilesAll')]
pub fn (r &VSlimRequest) uploaded_files_all() []string {
	return r.uploaded_files()
}

fn (r &VSlimRequest) header_values() map[string]string {
	return snapshot_string_map(r.headers)
}

fn (r &VSlimRequest) query_values() map[string]string {
	raw_query := r.raw_query_string()
	if r.has_stored_query(raw_query) {
		return snapshot_string_map(r.query)
	}
	return Query.parse(raw_query)
}

fn (r &VSlimRequest) has_stored_query(raw_query string) bool {
	return raw_query == r.query_string && r.query.len > 0
}

fn (r &VSlimRequest) input_values() map[string]string {
	mut out := r.query_values()
	body := r.parsed_body_values()
	for key, value in body {
		out[key] = value
	}
	return out
}

fn (r &VSlimRequest) parsed_body_values() map[string]string {
	mut out := map[string]string{}
	body := r.body.trim_space()
	if body == '' {
		return out
	}
	raw_content_type := r.content_type()
	content_type := raw_content_type.to_lower()
	is_json := content_type.contains('application/json') || body.starts_with('{')
		|| body.starts_with('[')
	if is_json {
		decoded := vphp.PhpJson.decode_assoc(body)
		if decoded.is_array() {
			return decoded.to_string_map()
		}
		return out
	}
	if content_type.contains('multipart/form-data') {
		boundary := multipart_boundary_from_content_type(raw_content_type)
		if boundary != '' {
			form, _ := http.parse_multipart_form(r.body, boundary)
			return form
		}
		return out
	}
	if content_type.contains('application/x-www-form-urlencoded') {
		return http.parse_form(r.body)
	}
	// Backward-compatible fallback for missing Content-Type in demo/tests.
	if body.contains('=') {
		return http.parse_form(r.body)
	}
	return out
}

fn (r &VSlimRequest) cookie_values() map[string]string {
	return snapshot_string_map(r.cookies)
}

fn (r &VSlimRequest) attribute_values() map[string]string {
	return snapshot_string_map(r.attributes)
}

fn (r &VSlimRequest) route_param_values() map[string]string {
	return snapshot_string_map(r.params)
}

fn (r &VSlimRequest) server_param_values() map[string]string {
	return snapshot_string_map(r.server)
}

fn (r &VSlimRequest) uploaded_file_values() []string {
	mut out := snapshot_string_list(r.uploaded_files)
	raw_content_type := r.content_type()
	content_type := raw_content_type.to_lower()
	if !content_type.contains('multipart/form-data') {
		return out
	}
	boundary := multipart_boundary_from_content_type(raw_content_type)
	if boundary == '' {
		return out
	}
	_, files := http.parse_multipart_form(r.body, boundary)
	for _, items in files {
		for item in items {
			if item.filename == '' {
				continue
			}
			if item.filename !in out {
				out << item.filename
			}
		}
	}
	return out
}

pub fn (req &VSlimRequest) snapshot() VSlimRequest {
	return VSlimRequest{
		method:           req.method.clone()
		raw_path:         req.raw_path.clone()
		path:             req.path_value()
		query_string:     req.query_string_value()
		scheme:           req.scheme.clone()
		host:             req.host.clone()
		port:             req.port.clone()
		protocol_version: req.protocol_version.clone()
		remote_addr:      req.remote_addr.clone()
		params:           snapshot_string_map(req.params)
		query:            snapshot_string_map(req.query)
		body:             req.body.clone()
		headers:          snapshot_string_map(req.headers)
		cookies:          snapshot_string_map(req.cookies)
		attributes:       snapshot_string_map(req.attributes)
		server:           snapshot_string_map(req.server)
		uploaded_files:   snapshot_string_list(req.uploaded_files)
	}
}

pub fn (r &VSlimRequest) to_vslim_request() VSlimRequest {
	return r.snapshot()
}

pub fn (req &VSlimRequest) with_method_snapshot(method string) VSlimRequest {
	mut out := req.snapshot()
	out.method = method.clone()
	return out
}

pub fn (req &VSlimRequest) snapshot_with_params(params map[string]string) VSlimRequest {
	mut out := req.snapshot()
	out.params = snapshot_string_map(params)
	return out
}

pub fn (req &VSlimRequest) boxed_snapshot() &VSlimRequest {
	snapshot := req.snapshot()
	return &snapshot
}

pub fn (req &VSlimRequest) boxed_snapshot_with_params(params map[string]string) &VSlimRequest {
	snapshot := req.snapshot_with_params(params)
	return &snapshot
}

pub fn (mut target VSlimRequest) sync_from_snapshot(snapshot VSlimRequest) {
	target.method = snapshot.method.clone()
	target.raw_path = if snapshot.raw_path.trim_space() == '' {
		if snapshot.path == '/' && snapshot.query_string == '' {
			'/'
		} else if snapshot.query_string == '' {
			snapshot.path.clone()
		} else {
			'${snapshot.path}?${snapshot.query_string}'
		}
	} else {
		snapshot.raw_path.clone()
	}
	target.path = snapshot.path.clone()
	target.body = snapshot.body.clone()
	target.query_string = snapshot.query_string.clone()
	target.scheme = snapshot.scheme.clone()
	target.host = snapshot.host.clone()
	target.port = snapshot.port.clone()
	target.protocol_version = snapshot.protocol_version.clone()
	target.remote_addr = snapshot.remote_addr.clone()
	target.query = snapshot_string_map(snapshot.query)
	target.headers = snapshot_string_map(snapshot.headers)
	target.cookies = snapshot_string_map(snapshot.cookies)
	target.attributes = snapshot_string_map(snapshot.attributes)
	target.server = snapshot_string_map(snapshot.server)
	target.uploaded_files = snapshot_string_list(snapshot.uploaded_files)
	target.params = snapshot_string_map(snapshot.params)
}

pub fn VSlimRequest.new(method string, raw_path string, body string) &VSlimRequest {
	target := raw_path.clone()
	path, query_string := if target.starts_with('/') && !target.contains('?') {
		target, ''
	} else {
		Path.normalize_target(target)
	}
	return &VSlimRequest{
		method:           method.clone()
		raw_path:         target
		path:             path
		query_string:     query_string
		body:             body.clone()
		scheme:           'http'
		protocol_version: '1.1'
		query:            Query.parse(query_string)
	}
}

pub fn VSlimRequest.from_value(envelope vphp.PhpValue) &VSlimRequest {
	method := envelope.string_at('method', 'GET')
	raw_path := envelope.string_at('path', '/')
	body := envelope.string_at('body', '')
	path, query_string := Path.normalize_target(raw_path)
	mut req := &VSlimRequest{
		method:       method.clone()
		raw_path:     raw_path.clone()
		path:         path.clone()
		query_string: query_string.clone()
		body:         body.clone()
	}
	req.apply_defaults()
	req.scheme = envelope.string_at('scheme', req.scheme)
	req.host = envelope.string_at('host', req.host)
	req.port = envelope.string_at('port', req.port)
	req.protocol_version = envelope.string_at('protocol_version', req.protocol_version)
	req.remote_addr = envelope.string_at('remote_addr', req.remote_addr)
	req.query = if part := envelope.value('query') {
		snapshot_string_map(part.to_string_map())
	} else {
		Query.parse(query_string)
	}
	req.headers = if part := envelope.value('headers') {
		snapshot_string_map(normalize_header_map(part.to_string_map()))
	} else {
		map[string]string{}
	}
	req.cookies = if part := envelope.value('cookies') {
		snapshot_string_map(part.to_string_map())
	} else {
		map[string]string{}
	}
	req.attributes = if part := envelope.value('attributes') {
		snapshot_string_map(php_value_scalar_string_map(part))
	} else {
		map[string]string{}
	}
	req.server = if part := envelope.value('server') {
		snapshot_string_map(part.to_string_map())
	} else {
		map[string]string{}
	}
	req.uploaded_files = if part := envelope.value('uploaded_files') {
		snapshot_string_list(part.to_string_list())
	} else {
		[]string{}
	}
	req.params = if part := envelope.value('params') {
		snapshot_string_map(part.to_string_map())
	} else {
		map[string]string{}
	}
	return req
}

fn (r &VSlimRequest) effective_query_string() string {
	return r.effective_query_string_for_raw(r.raw_query_string())
}

fn (r &VSlimRequest) effective_query_string_for_raw(raw_query_string string) string {
	if r.has_stored_query(raw_query_string) {
		return encode_query_map(r.query)
	}
	return raw_query_string
}

fn (r &VSlimRequest) raw_query_string() string {
	return raw_query_string(r.raw_path)
}

fn (mut r VSlimRequest) apply_defaults() {
	r.scheme = 'http'
	r.host = ''
	r.port = ''
	r.protocol_version = '1.1'
	r.remote_addr = ''
	r.query = map[string]string{}
	r.headers = map[string]string{}
	r.cookies = map[string]string{}
	r.attributes = map[string]string{}
	r.server = map[string]string{}
	r.uploaded_files = []string{}
	r.params = map[string]string{}
}

pub fn VSlimRequest.body_method_override(body string) string {
	if body == '' {
		return ''
	}
	for pair in body.split('&') {
		if !pair.starts_with('_method=') {
			continue
		}
		return pair.all_after('_method=').trim_space().to_upper()
	}
	return ''
}

fn php_value_scalar_string_map(value vphp.PhpValue) map[string]string {
	arr := value.as_array() or { return map[string]string{} }
	mut out := map[string]string{}
	for key in arr.assoc_keys() {
		item := arr.value_at(key)
		if !item.is_valid() || item.is_undef() || item.is_null() || item.is_array()
			|| item.is_object() {
			continue
		}
		out[key] = item.to_string()
	}
	return out
}
