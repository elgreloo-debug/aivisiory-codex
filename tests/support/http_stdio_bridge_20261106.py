"""Test-only HTTP bridge over docker exec stdio. Fixed loopback target; never logs bodies."""
import base64,json,sys,http.client
for line in sys.stdin:
 try:
  r=json.loads(line)
  if not r['path'].startswith('/') or r['method'] not in ('GET','POST'):raise ValueError()
  conn=http.client.HTTPConnection('127.0.0.1',8080,timeout=60)
  conn.request(r['method'],r['path'],body=base64.b64decode(r['body']),headers=r['headers'])
  response=conn.getresponse();body=response.read()
  result={'id':r['id'],'status':response.status,'headers':response.getheaders(),'body':base64.b64encode(body).decode()};conn.close()
 except Exception:
  result={'id':r.get('id'),'status':502,'headers':[],'body':''}
 print(json.dumps(result),flush=True)
