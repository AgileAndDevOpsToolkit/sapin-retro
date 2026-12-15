"""Run against a temporary local PHP server, with an isolated data directory."""
import concurrent.futures
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

url = 'http://127.0.0.1:18746/api.php'

def post(status=200, **values):
    req = urllib.request.Request(url, json.dumps(values).encode(),
                                 {'Content-Type': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=5) as res:
            assert res.status == status
            return json.load(res)
    except urllib.error.HTTPError as error:
        assert error.code == status, error.read()

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / 'public'
    shutil.copytree(Path(__file__).resolve().parents[1] / 'public', root)
    with subprocess.Popen([os.getenv('PHP_BIN', 'php'), '-S', '127.0.0.1:18746', '-t', str(root)],
                          stderr=subprocess.DEVNULL) as proc:
        try:
            time.sleep(.5)
            assert proc.poll() is None
            post(403, action='create', password='wrong')
            create = dict(action='create', password=os.environ['ADMIN_TEST_PASSWORD'])
            a, b = post(**create)['code'], post(**create)['code']
            def add(i):
                return post(action='add', code=a, type='boule', x=300, y=400, text=str(i))
            with concurrent.futures.ThreadPoolExecutor(8) as pool:
                list(pool.map(add, range(30)))
            data = json.loads((root.parent / 'data/boards.json').read_text())
            assert len(data[a]['items']) == 30 and data[b]['items'] == []
            it = data[a]['items'][0]
            args = dict(code=a, id=it['id'], previous=it['text'], action='edit', text='bonjour')
            post(**args)
            post(409, **args)
            post(409, **dict(args, code=b))
            moved = post(action='move', code=a, id=it['id'], x=420, y=100)
            assert moved['items'][0]['text'] == 'bonjour'
            assert len(post(action='delete', code=a, id=it['id'], previous='bonjour')['items']) == 29
            print('OK')
        finally:
            proc.terminate()
