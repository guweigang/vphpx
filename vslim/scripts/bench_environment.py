#!/usr/bin/env python3
"""Compare dispatch with controlled environment sizes; run on an otherwise idle machine."""
import argparse
import os
import subprocess
from pathlib import Path

parser = argparse.ArgumentParser()
parser.add_argument('--extension', required=True)
parser.add_argument('--php', default='php')
parser.add_argument('--iterations', type=int, default=500)
parser.add_argument('--batches', type=int, default=3)
parser.add_argument('--counts', type=int, nargs='+', default=[0, 200, 1000])
parser.add_argument('--jit', action='store_true')
args = parser.parse_args()
if args.iterations < 1 or args.batches < 1 or any(n < 0 for n in args.counts):
    parser.error('iterations and batches must be positive and counts non-negative')
php = os.path.abspath(args.php) if os.path.sep in args.php else args.php
script = Path(__file__).resolve().parent / 'bench_dispatch.php'
extension = str(Path(args.extension).resolve())
for count in args.counts:
    env = {'PATH': os.environ.get('PATH', '/usr/bin:/bin')}
    env.update({f'VSLIM_BENCH_FILL_{i:04}': 'x' * 32 for i in range(count)})
    options = ['-d', 'opcache.enable_cli=1', '-d', 'opcache.jit_buffer_size=64M', '-d', 'opcache.jit=1255'] if args.jit else []
    print(f'synthetic_environment_variables={count}', flush=True)
    subprocess.run([php, *options, '-d', 'extension=' + extension, str(script),
                    '3', str(args.batches), str(args.iterations), 'mutate', 'dynamic'],
                   env=env, check=True)
