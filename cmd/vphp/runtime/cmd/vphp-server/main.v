module main

import os
import serverx

fn main() {
	config_path := if os.args.len > 1 { os.args[1] } else { 'vphp.yaml' }
	serverx.start(config_path) or {
		eprintln('vphp runtime failed: ${err}')
		exit(1)
	}
}
