#!/usr/bin/env python3
"""Create a private, allowlisted source snapshot; never copy .env or business files."""
import json, os, shutil, subprocess, sys
from pathlib import Path
source = Path(__file__).resolve().parents[2]
runtime = Path('/private/tmp') / f'weconnect-web-{os.getuid()}'
if runtime.is_symlink() or (runtime.exists() and runtime.stat().st_uid != os.getuid()):
    raise SystemExit('Unsafe local runtime directory')
refresh = sys.argv[1:] == ['--refresh']
if sys.argv[1:] and not refresh: raise SystemExit('Usage: prepare-web-copy.py [--refresh]')
if (runtime / 'site').exists() and not refresh:
    raise SystemExit('Local copy already exists; use --refresh to copy code without resetting test data.')
if refresh and (not (runtime/'instance-marker').is_file() or (runtime/'instance-marker').read_text().strip() != 'weconnect-local-web-synthetic-only-v1'):
    raise SystemExit('Refusing refresh without local instance marker')
os.umask(0o077)
runtime.mkdir(mode=0o700, exist_ok=True)
site = runtime / 'site'
site.mkdir(mode=0o700, exist_ok=True)
previous = json.loads((runtime/'source.json').read_text()) if (runtime/'source.json').exists() else {}
copied_paths = []
tracked = subprocess.check_output(['git','ls-files','--cached','--others','--exclude-standard','-z'], cwd=source).decode().split('\0')
count = 0
for name in tracked:
    if not name: continue
    p = Path(name)
    allowed = name.startswith('app/') or name == 'public/index.php' or name.startswith(('public/admin/', 'public/assets/', 'public/vendor/', '_error/', 'storage/fonts/')) or name in ('composer.json','composer.lock')
    if not allowed or any(part.startswith('.') for part in p.parts): continue
    original = source / p
    if original.is_symlink() or not original.is_file(): continue
    # PHP wrappers and static source only; no unknown runtime files from public/admin.
    if name.startswith('public/admin/') and p.suffix != '.php': continue
    dest = site / p
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(original,dest)
    copied_paths.append(str(p))
    count += 1
# Composer dependencies are installed locally, independent of repository tracking.
for original in (source/'vendor').rglob('*'):
    if original.is_file() and not original.is_symlink() and '.git' not in original.parts:
        dest = site / original.relative_to(source)
        dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(original,dest)
        copied_paths.append(str(original.relative_to(source)))
for directory in ('sessions','tmp','logs'):
    (runtime/directory).mkdir(exist_ok=True)
(site/'storage').mkdir(exist_ok=True)
(site/'storage/branding/logos').mkdir(parents=True,exist_ok=True)
shutil.copyfile(source/'tools/local-test/logo.svg',site/'storage/branding/logos/wenzel-logo.svg')
for name in ('web-router.php','web-sandbox.sb'):
    shutil.copyfile(source/'tools/local-test'/name,runtime/name)
(runtime/'instance-marker').write_text('weconnect-local-web-synthetic-only-v1\n')
for old in set(previous.get('copied_paths', [])) - set(copied_paths):
    stale = site / old
    if stale.is_file() and not stale.is_symlink() and stale.resolve().is_relative_to(site.resolve()):
        stale.unlink()
(runtime/'source.json').write_text(json.dumps({'repository':str(source),'git_head':subprocess.check_output(['git','rev-parse','HEAD'],cwd=source,text=True).strip(),'copied_source_files':count,'copied_paths':copied_paths,'note':'Allowlisted working-copy content; no .env, business storage, imports, backup or git metadata'},indent=2)+'\n')
print(runtime)
