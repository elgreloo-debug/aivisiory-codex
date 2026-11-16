"""Test-only opaque MySQL packet relay: drop one committed OK after an own request key.
No SQL/credentials/packet bodies are ever logged. No provider/network discovery.
"""
import json,os,re,socket,threading
if os.getenv('AIVISIORY_COMMIT_ACK_DRILL')!='YES':raise SystemExit(77)
host=os.getenv('UPSTREAM_HOST','');target=os.getenv('TARGET_REQUEST_KEY','')
if not re.fullmatch(r'[A-Za-z0-9_.-]{1,128}',host) or not re.fullmatch(r'[a-f0-9]{32}',target):raise SystemExit(2)
mode=os.getenv('OWN_PROXY_FAULT_MODE','commit_ack_loss')
if mode not in ['commit_ack_loss','disconnect_before_commit','disconnect_before_write']:raise SystemExit(2)
target=target.encode();guard=threading.Lock();dropped=False

def packet(stream):
 def exact(size):
  result=bytearray()
  while len(result)<size:
   chunk=stream.recv(size-len(result))
   if not chunk:raise EOFError()
   result.extend(chunk)
  return bytes(result)
 header=exact(4);size=int.from_bytes(header[:3],'little')
 if size>8388608:raise ValueError('OWN_PACKET_LIMIT')
 return header,exact(size)

def connection(client):
 global dropped
 upstream=None
 try:
  upstream=socket.create_connection((host,3306),timeout=3);upstream.settimeout(60);client.settimeout(60)
  # Preserve native MySQL low-latency packet behavior;avoid artificial Nagle/delayed-ACK stalls.
  upstream.setsockopt(socket.IPPROTO_TCP,socket.TCP_NODELAY,1);client.setsockopt(socket.IPPROTO_TCP,socket.TCP_NODELAY,1)
  state={'armed':False,'commit':False};state_lock=threading.Lock()
  def relay_server():
   global dropped
   try:
    while True:
     header,payload=packet(upstream);drop=False
     with state_lock:
      if state['commit']:
       state['commit']=False
       if payload[:1]==b'\x00':
        with guard:
         if not dropped and mode=='commit_ack_loss':dropped=True;drop=True
     if drop:print(json.dumps({'event':'COMMIT_OK_ACK_DROPPED','count':1}),flush=True)
     else:client.sendall(header+payload)
   except (OSError,EOFError,ValueError):
    try:client.shutdown(socket.SHUT_RDWR)
    except OSError:pass
  thread=threading.Thread(target=relay_server,daemon=True);thread.start()
  try:
   while True:
    header,payload=packet(client)
    with state_lock:
     if target in payload:
      state['armed']=True
      if mode=='disconnect_before_write':
       with guard:
        if not dropped:
         dropped=True;print(json.dumps({'event':'OWN_DISCONNECT_BEFORE_WRITE','count':1}),flush=True);break
     if state['armed'] and payload[:1]==b'\x03' and payload[1:].strip().upper()==b'COMMIT':
      if mode=='disconnect_before_commit':
       with guard:
        if not dropped:
         dropped=True;print(json.dumps({'event':'OWN_DISCONNECT_BEFORE_COMMIT','count':1}),flush=True);break
      state['commit']=True
    upstream.sendall(header+payload)
  finally:
   try:upstream.shutdown(socket.SHUT_RDWR)
   except OSError:pass
   thread.join(timeout=2)
 except (OSError,EOFError,ValueError):pass
 finally:
  client.close()
  if upstream is not None:upstream.close()

with socket.socket() as listener:
 listener.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1);listener.bind(('0.0.0.0',3306));listener.listen(16)
 print(json.dumps({'event':'OWN_PROXY_READY'}),flush=True)
 while True:
  client,_=listener.accept();threading.Thread(target=connection,args=(client,),daemon=True).start()
