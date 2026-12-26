"""HTTP regression: lazy work, skipped heartbeats and a constant-cost idle fast path."""
from pathlib import Path
import base64,hashlib,http.client,json,os,shutil,socket,subprocess,tempfile,time
SOURCE=Path(__file__).resolve().parents[1]/'src/portal-updater/cleanup.php'
with tempfile.TemporaryDirectory(prefix='cleanup-scheduling-') as name:
 root=Path(name);module=root/'app/portal-updater';module.mkdir(parents=True);(root/'public').mkdir()
 source=SOURCE.read_text();needle='    private static function stamp(string $file): string\n    {'
 assert needle in source
 source=source.replace(needle,needle+"\n        file_put_contents(FIXTURE_PROBES, 'probe\\n', FILE_APPEND);")
 (module/'cleanup.php').write_text(source)
 (root/'public/index.php').write_text("<?php define('FIXTURE_PROBES',dirname(__DIR__).'/probes');require __DIR__.'/../app/portal-updater/cleanup.php';PortalSuiteMaintenance\\Cleanup::register(['root'=>dirname(__DIR__),'webroot'=>__DIR__,'state'=>dirname(__DIR__).'/private']);echo 'ordinary-response';")
 def manifest(text):
  (root/'app/current.php').write_text(text);raw=text.encode();entry={'size':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),'chunks':[hashlib.sha256(raw).hexdigest()]}
  value={'schema':1,'repository':'Wiwaltill/fixture','scope':['app/','public/'],'protected':[],'files':{'app/current.php':entry},'retired':[]}
  value['generation']=hashlib.sha256(json.dumps(value,separators=(',',':')).encode()).hexdigest()
  (module/'program-files.php').write_bytes(b'<?php\nhttp_response_code(404);\nexit;\n/* portal-program-v1\n'+base64.b64encode(json.dumps(value).encode())+b'\n*/\n');return value['generation']
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 def request(headers=None):
  connection=http.client.HTTPConnection('127.0.0.1',port,timeout=10);connection.request('GET','/index.php',headers=headers or {})
  response=connection.getresponse();body=response.read();assert response.status==200 and body==b'ordinary-response',(response.status,body);connection.close()
 with (root/'server.log').open('w+') as log:
  server=subprocess.Popen([os.environ.get('PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(root/'public')],stdout=log,stderr=log)
  try:
   for _ in range(100):
    try:request();break
    except OSError:time.sleep(.1)
   assert not (root/'private').exists(),'Missing inventory created state'
   generation=manifest('first')
   request({'X-Portal-Session-Check':'1'});request({'Accept':'application/json'});request({'X-Requested-With':'XMLHttpRequest'});request({'X-Directory-Refresh':'focus'});request({'X-Rider-Session':'1'})
   assert not (root/'private').exists(),'Background/API requests scheduled cleanup'
   request();progress=root/'private/cleanup/progress.json';assert progress.is_file()
   os.utime(root/'private/cleanup/probe-after',(time.time()+600,time.time()+600))
   before=progress.read_bytes();probes=(root/'probes').read_bytes();modified=progress.stat().st_mtime_ns
   for _ in range(100):request()
   assert progress.read_bytes()==before and progress.stat().st_mtime_ns==modified,'Idle requests rewrote progress'
   assert (root/'probes').read_bytes()==probes,'Idle requests reopened the program inventory'
   generation=manifest('next');os.utime(root/'private/cleanup/probe-after',(0,0));os.utime(root/'private/cleanup/last-run',(0,0));request()
   assert json.loads(progress.read_text())['generation']==generation,'A changed uploaded inventory did not resume work'
   print('PASS no state without inventory, no work on heartbeats/JSON/AJAX, 100 idle GETs without manifest reads/progress writes, changed uploads resume')
  finally:server.terminate();server.wait(timeout=10)
