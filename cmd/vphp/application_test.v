module main

import os

fn test_application_build_routing_and_paths() {
	extension := parse_command(['build']) or { panic(err) }
	assert extension.runtime == ''
	for args in [
		['build', '.', '--runtime=embedded', '--output=dist/app with spaces'],
		['build', '--runtime', 'embedded', '.', '--output', 'dist/app with spaces'],
	] {
		command := parse_command(args) or { panic(err) }
		assert command.runtime == 'embedded'
		assert command.project == os.getwd()
		assert command.app_options == ['--output=${os.abs_path('dist/app with spaces')}']
	}
}

fn test_application_build_rejects_invalid_options() {
	for args in [
		['build', '--runtime=unknown'],
		['build', '--runtime=image', '--link-mode=shared'],
		['build', '--target=linux-amd64'],
		['build', '--runtime'],
		['build', '--runtime=embedded', '--runtime=embedded'],
		['build', '--runtime=embedded', '--output'],
		['build', '--runtime=embedded', '--unknown=x'],
		['build', '--runtime=embedded', '.', '.'],
	] {
		if command := parse_command(args) { panic('accepted invalid args: ${command}') }
	}
}

fn test_php_applications_default_to_images() {
	app := os.real_path(os.join_path(os.dir(@FILE), '..', '..', 'vslim', 'templates', 'app'))
	for args in [
		['build', app],
		['build', '--runtime=image', app],
		['build', '--target=linux-amd64', app],
	] {
		command := parse_command(args) or { panic(err) }
		assert command.runtime == 'image'
		assert command.project == app
	}
	extension := parse_command(['build', '.', '--output', 'build/extension.so']) or { panic(err) }
	assert extension.runtime == ''
	assert extension.output == os.abs_path('build/extension.so')
}
