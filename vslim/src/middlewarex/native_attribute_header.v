module middlewarex

import httpx
import vphp

// A built-in middleware for a fixed request attribute and response header.
@[vphp.PhpImplements(names: 'Psr\\Http\\Server\\MiddlewareInterface')]
@[vphp.PhpExportClass(name: 'VSlim\\Middleware\\AttributeHeader')]
@[heap]
pub struct NativeAttributeHeader {
pub mut:
	attribute_name  string
	attribute_value string
	header_name     string
	header_value    string
}

@[vphp.PhpExportMethod(name: '')]
pub fn (mut middleware NativeAttributeHeader) construct(attribute_name string, attribute_value string, header_name string, header_value string) &NativeAttributeHeader {
	middleware.attribute_name = attribute_name
	middleware.attribute_value = attribute_value
	middleware.header_name = header_name
	middleware.header_value = header_value
	return &middleware
}

// The public PSR-15 method also works with other request handlers; VSlim's own
// standard pipeline has a direct V implementation for this exact class.
@[vphp.PhpReturnType(php_type: 'Psr\\Http\\Message\\ResponseInterface')]
@[vphp.PhpExportMethod(name: 'process')]
pub fn (middleware &NativeAttributeHeader) process(request httpx.PsrServerRequest, handler PsrRequestHandler) &httpx.VSlimPsr7Response {
	mut value := vphp.PhpValue.string(middleware.attribute_value)
	defer {
		value.release()
	}
	mut updated := request.to_object().with_attribute(middleware.attribute_name, value)
	defer { updated.release() }
	mut raw := handler.to_object().call_method('handle', updated)
	defer { raw.release() }
	response := httpx.VSlimPsr7Response.from_value(raw)
	mut name := vphp.PhpValue.string(middleware.header_name)
	mut header := vphp.PhpValue.string(middleware.header_value)
	defer {
		name.release()
		header.release()
	}
	return response.with_header(name, header)
}
