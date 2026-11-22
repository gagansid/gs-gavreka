"""Install the current user's macOS LaunchAgent; no root or credentials required."""
import os
import pathlib
import plistlib
import shutil
import subprocess
import sys

if sys.platform != 'darwin':
    raise SystemExit('macOS is required')
root = pathlib.Path(__file__).resolve().parent.parent
php = shutil.which('php')
if not php:
    raise SystemExit('PHP not found')
label = 'id.gavreka.local-operations'
folder = pathlib.Path.home() / 'Library/LaunchAgents'
folder.mkdir(parents=True, exist_ok=True)
path = folder / (label + '.plist')
config = {
    'Label': label,
    'ProgramArguments': [php, str(root / 'artisan'), 'gavreka:local-operations'],
    'WorkingDirectory': str(root),
    'RunAtLoad': True,
    'StartInterval': 60,
    'ProcessType': 'Background',
    'Umask': 0o077,
    'EnvironmentVariables': {'PATH': str(pathlib.Path(php).parent) + ':/usr/bin:/bin'},
}
if path.exists():
    old = plistlib.loads(path.read_bytes())
    if old.get('ProgramArguments', [None, None])[1] != str(root / 'artisan'):
        raise SystemExit('Existing agent belongs to another installation; not overwritten')
path.write_bytes(plistlib.dumps(config))
path.chmod(0o600)
domain = f'gui/{os.getuid()}'
subprocess.run(['launchctl', 'bootout', domain + '/' + label], capture_output=True)
subprocess.run(['launchctl', 'bootstrap', domain, str(path)], check=True)
print('Installed:', path)
print('Service:', domain + '/' + label)
