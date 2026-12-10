module main

import os
import rand

fn parse_application_command(args []string) !Command {
	mut project := ''
	mut runtime := ''
	mut options := []string{}
	mut seen := map[string]bool{}
	mut i := 1
	for i < args.len {
		arg := args[i]
		if arg in ['-h', '--help'] { return Command{ action: 'help' } }
		if arg == '--allow-missing-vendor' {
			if seen[arg] { return error('duplicate option ${arg}') }
			seen[arg] = true
			options << arg
		} else if arg.starts_with('--') {
			key := arg.all_before('=')
			if key !in ['--runtime', '--output', '--target', '--link-mode', '--extension',
				'--embed-prefix', '--server-root', '--cc'] {
				return error('unknown application build option ${key}')
			}
			if seen[key] { return error('duplicate option ${key}') }
			seen[key] = true
			mut value := ''
			if arg.contains('=') {
				value = arg.all_after('=')
			} else {
				i++
				if i < args.len { value = args[i] }
			}
			if value == '' || value.starts_with('-') { return error('${key} requires a value') }
			if key == '--runtime' {
				runtime = value
			} else {
				if key in ['--output', '--extension', '--embed-prefix', '--server-root'] {
					value = os.abs_path(value)
				}
				options << '${key}=${value}'
			}
		} else if !arg.starts_with('-') && project == '' {
			project = os.real_path(arg)
		} else {
			return error('unexpected argument ${arg}')
		}
		i++
	}
	if runtime !in ['', 'image', 'embedded'] {
		return error('--runtime expects image or embedded; omit it for PHP extension builds')
	}
	if project == '' { project = os.getwd() }
	if !os.is_dir(project) { return error('project directory does not exist: ${project}') }
	if runtime == '' && os.is_file(os.join_path(project, 'composer.json'))
		&& os.is_file(os.join_path(project, 'public', 'index.php')) {
		runtime = 'image'
	}
	if runtime == '' {
		if options.any(!it.starts_with('--output=')) {
			return error('application build options require a PHP application or --runtime=image|embedded')
		}
		output := if options.len > 0 { options[0].all_after('=') } else { '' }
		return Command{ action: 'build', project: project, output: output }
	}
	if runtime == 'image' && options.any(!it.starts_with('--output=') && !it.starts_with('--target=')
		&& it != '--allow-missing-vendor') {
		return error('runtime compiler options require --runtime=embedded')
	}
	return Command{ action: 'build', project: project, runtime: runtime, app_options: options }
}

fn prepare_application_assets(scratch string) !string {
	$if vphp_bundled ? {
		return os.join_path(prepare_sdk(scratch)!, 'app-build')
	} $else {
		repo := os.dir(os.dir(os.dir(os.real_path(@FILE))))
		assets := os.join_path(scratch, 'app-build')
		os.mkdir_all(os.join_path(assets, 'server'))!
		os.cp(os.join_path(repo, 'cmd', 'vphp', 'assets', 'embedded-build.php'), os.join_path(assets, 'embedded-build.php'))!
		os.cp(os.join_path(repo, 'cmd', 'vphp', 'assets', 'image-builder.php'), os.join_path(assets, 'image-builder.php'))!
		server := os.join_path(repo, 'cmd', 'vphp', 'runtime')
		for entry in ['build.v', 'v.mod'] {
			os.cp(os.join_path(server, entry), os.join_path(assets, 'server', entry))!
		}
		for entry in ['src', 'runtime'] {
			os.cp_all(os.join_path(server, entry), os.join_path(assets, 'server', entry), true)!
		}
		return assets
	}
}

fn build_application(command Command) ! {
	if command.runtime == 'embedded' && os.user_os() !in ['macos', 'linux'] {
		return error('embedded application builds currently target macOS and Linux')
	}
	parent := os.real_path(os.getenv_opt('VPHP_CLI_SCRATCH') or { os.temp_dir() })
	scratch := os.join_path(parent, 'vphp-app-${rand.uuid_v4()}')
	os.mkdir(scratch)!
	defer { os.rmdir_all(scratch) or {} }
	assets := prepare_application_assets(scratch)!
	mut options := command.app_options.clone()
	if command.runtime == 'embedded' && !options.any(it.starts_with('--cc=')) {
		options << '--cc=${selected_cc()}'
	}
	previous_v := os.getenv_opt('VPHP_V')
	os.setenv('VPHP_V', selected_v(), true)
	defer {
		if previous := previous_v {
			os.setenv('VPHP_V', previous, true)
		} else {
			os.unsetenv('VPHP_V')
		}
	}
	builder := if command.runtime == 'image' { 'image-builder.php' } else { 'embedded-build.php' }
	args := [selected_php(), os.join_path(assets, builder), '--root=${command.project}', ...options]
	if os.system_args(args) != 0 { return error('${command.runtime} application build failed') }
}
