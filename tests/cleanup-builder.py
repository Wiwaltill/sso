"""Validate tracked-source inventories and silent HTTP scheduling in an isolated tree."""
import base64
import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time

SOURCE = Path(__file__).resolve().parents[1] / 'src/portal-updater'
PHP = os.environ.get('PHP', 'php')
PREFIX = b'<?php\nhttp_response_code(404);\nexit;\n/* portal-program-v1\n'


def build(root, check=False, stale=False):
    args = [PHP, str(root / 'app/portal-updater/build-manifest.php')]
    if check:
        args.append('--check')
    result = subprocess.run(args, cwd=root, capture_output=True, text=True)
    failed = result.returncode != 0 or 'Fatal error' in result.stdout
    if stale:
        assert failed, 'Stale inventory accepted'
    else:
        assert not failed and 'program files' in result.stdout, result.stdout + result.stderr


def inventory(root):
    raw = (root / 'app/portal-updater/program-files.php').read_bytes()
    return json.loads(base64.b64decode(raw[len(PREFIX):-4]))


with tempfile.TemporaryDirectory(prefix='cleanup-builder-') as folder:
    root = Path(folder)
    module = root / 'app/portal-updater'
    module.mkdir(parents=True)
    (root / 'public/uploads').mkdir(parents=True)
    (root / 'private-state').mkdir()
    for name in ['cleanup.php', 'build-manifest.php']:
        shutil.copyfile(SOURCE / name, module / name)
    (module / 'cleanup-policy.php').write_text("<?php if(PHP_SAPI!=='cli'){http_response_code(404);exit;} return ['root_levels'=>2,'repository'=>'Wiwaltill/fixture','scope'=>['app/','public/'],'protected'=>['public/uploads/']];")
    owned = root / 'app/old.php'
    owned.write_text('old-program-a')
    (root / 'public/uploads/user.txt').write_text('private-user-data')
    (root / 'app/config.local.php').write_text('private-configuration')
    subprocess.run(['git', 'init', '-q'], cwd=root, check=True)
    subprocess.run(['git', 'add', '--', 'app', 'public'], cwd=root, check=True)
    (root / 'app/untracked.txt').write_text('operator-extension')
    build(root)
    first = inventory(root)
    assert 'app/untracked.txt' not in first['files']
    assert 'app/config.local.php' not in first['files']
    assert 'public/uploads/user.txt' not in first['files']
    assert 'app/portal-updater/program-files.php' not in first['files']
    build(root, check=True)
    owned.write_text('old-program-b')
    build(root, check=True, stale=True)
    build(root)
    owned.unlink()
    build(root)
    final = inventory(root)
    assert first['generation'] != final['generation']
    assert 'app/old.php' not in final['files'] and len(final['retired']['app/old.php']) == 2
    for name in ['program-files.php', 'build-manifest.php', 'cleanup-policy.php']:
        shutil.copyfile(module / name, root / 'public' / name)
    (root / 'public/index.php').write_text("<?php require __DIR__.'/../app/portal-updater/cleanup.php'; PortalSuiteMaintenance\\Cleanup::register(['root'=>dirname(__DIR__),'webroot'=>__DIR__,'state'=>dirname(__DIR__).'/private-state']);echo 'ordinary-response';")
    (root / 'public/ping.php').write_text("<?php echo 'ping';")
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    with (root / 'server.log').open('w+') as log:
        server = subprocess.Popen([PHP, '-S', f'127.0.0.1:{port}', '-t', str(root / 'public')], stdout=log, stderr=log)
        try:
            for attempt in range(60):
                try:
                    probe = http.client.HTTPConnection('127.0.0.1', port, timeout=1)
                    probe.request('GET', '/ping.php')
                    answer = probe.getresponse()
                    ready = answer.status == 200 and answer.read() == b'ping'
                    probe.close()
                    if ready:
                        break
                except (OSError, http.client.HTTPException):
                    if server.poll() is not None or attempt == 59:
                        raise
                    time.sleep(.1)
            for path, status, body in [('/index.php', 200, b'ordinary-response'), ('/program-files.php', 404, b''), ('/build-manifest.php', 404, b''), ('/cleanup-policy.php', 404, b'')]:
                for attempt in range(8):
                    connection = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
                    try:
                        connection.request('GET', path)
                        response = connection.getresponse()
                        received = response.read()
                        assert response.status == status and received == body, (path, response.status, received)
                        break
                    except (OSError, http.client.HTTPException):
                        if attempt == 7:
                            log.seek(0)
                            raise AssertionError(log.read()[-3000:])
                        time.sleep(.1)
                    finally:
                        connection.close()
            assert (root / 'private-state/cleanup/progress.json').is_file(), 'Silent worker was not scheduled'
            log.seek(0)
            assert 'Fatal error' not in log.read()
        finally:
            server.terminate()
            server.wait(timeout=10)
print('PASS tracked-only build, stale detection, skipped-version ownership history, protected data and silent HTTP scheduling; inventories and builders are not public')
