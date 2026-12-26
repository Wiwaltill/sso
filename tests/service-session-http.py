"""Disposable API fixture: signed-in devices, actual services API and portal revocation."""
import json, os, shutil, socket, subprocess, tempfile, time, urllib.request, urllib.error, urllib.parse
from pathlib import Path
source=Path(__file__).resolve().parent.parent
with tempfile.TemporaryDirectory(prefix='portal-session-http-') as name:
    root=Path(name)
    for folder in ['src','public']: shutil.copytree(source/folder,root/folder)
    fixture=root/'fixture.php'
    fixture.write_text('''<?php
    foreach(['local','auth','sessions','settings','profile','email','connected-services','connected-api'] as $name)require __DIR__.'/src/'.$name.'.php';
    if(($argv[1]??'')==='revoke'){$db=ProductionPortal\\portalDb(__DIR__);$data=json_decode(file_get_contents(__DIR__.'/tickets.json'),true);ProductionPortal\\revokePortalSessions($db,1,$data['session']);exit;}
    ProductionPortal\\initializePortal(__DIR__,'fixture',password_hash('test-only-password',PASSWORD_DEFAULT));
    file_put_contents(__DIR__.'/config.local.php',"<?php return ['portal_url'=>'https://portal.example.org/index.php','apps'=>[]];");
    $db=ProductionPortal\\portalDb(__DIR__);ProductionPortal\\initializeConnectedServices($db);ProductionPortal\\initializeRememberedLogins($db);ProductionPortal\\initializeSessions($db);
    $client=str_repeat('a',64);$key=str_repeat('b',64);$hash=hash('sha256',$key);
    $db->prepare("INSERT INTO portal_clients(id,secret_hash,name,description,url,callback,icon) VALUES(?,?,'Tool','','https://tool.example.org/','https://tool.example.org/portal-login','cloud')")->execute([$client,$hash]);
    $db->prepare('INSERT INTO portal_client_users VALUES(?,1)')->execute([$client]);
    $account=ProductionPortal\\portalUser($db,1);$_SESSION=['expires'=>time()+1800];ProductionPortal\\registerPortalSession($db,$account);$session=$_SESSION['portal_session'];
    $code=ProductionPortal\\issueConnectedGrant($db,[$client,'',hash('sha256',str_repeat('c',64)),'','https://tool.example.org/portal-login'],1);
    $one=ProductionPortal\\issueServiceTicket($db,$client,$hash,$account,$session,time()+3600);
    ProductionPortal\\registerPortalSession($db,$account);$two=ProductionPortal\\issueServiceTicket($db,$client,$hash,$account,$_SESSION['portal_session'],time()+3600);
    file_put_contents(__DIR__.'/tickets.json',json_encode(compact('session','one','two','code')));
    ''')
    result=subprocess.run([os.environ.get('PHP','php'),str(fixture)],capture_output=True,text=True)
    assert result.returncode==0 and 'Fatal error' not in result.stdout,result.stdout+result.stderr
    tickets=json.loads((root/'tickets.json').read_text())
    router=root/'router.php';router.write_text("<?php $_SERVER['HTTPS']='on';require __DIR__.'/public/index.php';")
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    with (root/'server.log').open('w') as log:
        server=subprocess.Popen([os.environ.get('PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(router)],stdout=log,stderr=log)
        try:
            url=f'http://127.0.0.1:{port}/index.php?api=v1/services'
            def request(ticket,key='b'*64,sub='1'):
                req=urllib.request.Request(url,data=urllib.parse.urlencode({'client_id':'a'*64,'sub':sub,'ticket':ticket}).encode(),headers={'X-Portal-Key':key})
                try:
                    with urllib.request.urlopen(req,timeout=10) as response:return response.status,json.load(response)
                except urllib.error.HTTPError as error:return error.code,json.load(error)
            for attempt in range(60):
                try:status,reply=request(tickets['one']);break
                except OSError:
                    if attempt==59:raise
                    time.sleep(.1)
            assert status==200,reply
            def exchange(code):
                req=urllib.request.Request(url.replace('v1/services','v1/exchange'),data=urllib.parse.urlencode({'client_id':'a'*64,'code':code,'verifier':'c'*64}).encode(),headers={'X-Portal-Key':'b'*64})
                try:
                    with urllib.request.urlopen(req,timeout=10) as response:return response.status,json.load(response)
                except urllib.error.HTTPError as error:return error.code,json.load(error)
            exchanged,identity=exchange(tickets['code']);assert exchanged==200,identity
            assert request(identity['services_ticket'])[0]==200
            assert exchange(tickets['code'])[0]==400

            assert request(tickets['one'],'c'*64)[0]==401
            assert request(tickets['one'],sub='2')[0]==403
            assert request(tickets['one'][:-1]+('0' if tickets['one'][-1]!='0' else '1'))[0]==403
            subprocess.run([os.environ.get('PHP','php'),str(fixture),'revoke'],check=True,capture_output=True)
            assert request(tickets['one'])[0]==403
            assert request(identity['services_ticket'])[0]==403
            assert request(tickets['two'])[0]==200
            print('PASS actual services API rejects revoked/tampered/wrong-key tickets and preserves other devices')
        finally:server.terminate();server.wait(timeout=10)
