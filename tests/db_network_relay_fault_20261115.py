"""Sever only a private TCP relay to a separately labelled disposable fault DB."""
import json, os, pathlib, re, select, socket, subprocess, threading, time
root=pathlib.Path(__file__).resolve().parents[1]
if os.environ.get('AIVISIORY_ISOLATED_FAULT_DB')!='YES':raise SystemExit(77)
dsn=os.environ['AIVISIORY_DSN'];host=re.search(r'host=([^;]+)',dsn).group(1)
assert host.startswith('aivisiory-fault-db-20261115')
proof=root/'verification/db-network-soak-2026-11-15/network';assert not (proof/'ready.json').exists()
listener=socket.socket();listener.bind(('127.0.0.1',0));listener.listen(4);listener.settimeout(.2);port=listener.getsockname()[1];stop=threading.Event();connections=[]
def pipe(client):
 try:
  server=socket.create_connection((host,3306),timeout=3);connections.extend([client,server])
  while not stop.is_set():
   ready,_,_=select.select([client,server],[],[],.2)
   for source in ready:
    chunk=source.recv(65536)
    if not chunk:return
    (server if source is client else client).sendall(chunk)
 except OSError:pass
 finally:
  client.close()
  if 'server' in locals():server.close()
def accept():
 while not stop.is_set():
  try:client,_=listener.accept()
  except socket.timeout:continue
  except OSError:return
  threading.Thread(target=pipe,args=(client,),daemon=True).start()
thread=threading.Thread(target=accept,daemon=True);thread.start()
env=dict(os.environ);env['AIVISIORY_FAULT_ORIGINAL_DSN']=dsn;env['AIVISIORY_DSN']=re.sub(r'host=[^;]+','host=127.0.0.1',dsn);env['AIVISIORY_DSN']=re.sub(r'port=\d+','port='+str(port),env['AIVISIORY_DSN'])
proc=subprocess.Popen(['php','-d','zend.exception_ignore_args=1','tests/integration/db_fault_wallet_20261115.php','network','verification/db-network-soak-2026-11-15/network'],cwd=root,env=env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
try:
 deadline=time.monotonic()+30
 while time.monotonic()<deadline and proc.poll() is None and not (proof/'ready.json').exists():time.sleep(.1)
 assert (proof/'ready.json').exists(),'NETWORK_FIXTURE_NOT_READY'
 stop.set();listener.close()
 for conn in connections:
  try:conn.shutdown(socket.SHUT_RDWR)
  except OSError:pass
  conn.close()
 thread.join(2)
 failed=subprocess.run(['php','scripts/db_ready.php'],cwd=root,env=env,capture_output=True,text=True,timeout=12)
 assert failed.returncode==1 and failed.stderr.strip()=='DB_NOT_READY','OUTAGE_NOT_OBSERVED'
 (proof/'continue').write_text('Restore via fresh direct PDO; old connection must not replay COMMIT\n')
 stdout,stderr=proc.communicate(timeout=25);assert proc.returncode==0 and not stderr,'NETWORK_WALLET_FAILED'
 (proof/'relay.json').write_text(json.dumps({'status':'PASS','private_tcp_sessions_severed':len(connections)//2,'outage_db_not_ready':True,'original_mysql_not_interrupted':True},indent=2)+'\n');print(stdout.strip())
finally:
 stop.set();listener.close()
 if proc.poll() is None:proc.terminate();proc.wait(timeout=5)
