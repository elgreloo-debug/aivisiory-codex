#!/usr/bin/env python3
"""Unauthenticated HTTP boundary for the new dynamic table route; no DB is required."""
from __future__ import annotations
import json, pathlib, socket, subprocess, time, urllib.error, urllib.request

ROOT=pathlib.Path(__file__).resolve().parents[1]
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0)); PORT=sock.getsockname()[1]
proc=subprocess.Popen(['php','-S',f'127.0.0.1:{PORT}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
checks=[]
try:
    for _ in range(60):
        if proc.poll() is not None: raise RuntimeError('PHP_SERVER_EXITED')
        try:
            with socket.create_connection(('127.0.0.1',PORT),timeout=.2): break
        except OSError: time.sleep(.1)
    else: raise RuntimeError('PHP_SERVER_DID_NOT_START')
    def request(path,method='GET'):
        req=urllib.request.Request(f'http://127.0.0.1:{PORT}{path}',method=method)
        try:
            with urllib.request.urlopen(req,timeout=5) as response: return response.status,response.headers,response.read()
        except urllib.error.HTTPError as e: return e.code,e.headers,e.read()
    status,headers,body=request('/aivisiory/api/tables/projects?page=1&size=20')
    payload=json.loads(body)
    if status!=401 or payload.get('error')!='UNAUTHENTICATED': raise AssertionError(f'DYNAMIC_ROUTE_OR_AUTH_BOUNDARY_FAILED: {status} {payload}')
    if headers.get('Content-Type','').split(';')[0]!='application/json': raise AssertionError('JSON_CONTENT_TYPE_MISSING')
    if headers.get('X-Content-Type-Options')!='nosniff': raise AssertionError('SECURITY_HEADER_MISSING')
    checks.append('dynamic route dispatches to authenticated JSON handler')
    status,headers,body=request('/aivisiory/api/tables/projects','POST')
    if status!=405 or headers.get('Allow')!='GET': raise AssertionError(f'METHOD_GUARD_FAILED: {status}')
    checks.append('unsupported method rejected before database access')
    status,_,_=request('/aivisiory/api/tables/projects/extra')
    if status!=404: raise AssertionError(f'INVALID_PATH_NOT_REJECTED: {status}')
    checks.append('malformed dynamic route does not fall through to table handler')
finally:
    proc.terminate()
    try: proc.wait(timeout=3)
    except subprocess.TimeoutExpired: proc.kill(); proc.wait()
print(f'PASS api tables unauthenticated HTTP checks={len(checks)}')
