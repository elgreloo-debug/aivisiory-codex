"""Disposable database and private PHP mail sink, no external delivery."""
import os
from pathlib import Path
import subprocess
import tempfile
from disposable_pitr import DB, server, sql, php, environment

with tempfile.TemporaryDirectory() as directory:
    root=Path(directory)
    with server(root/'source',132) as sock:
        sql(sock,'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(sock,'scripts/migrate.php','--apply')
        env=environment(sock)
        env['AIVISIORY_AUDIT_DIR']=str(root/'audit')
        subprocess.run(['python3','-B','tests/integration/account_http_v269.py'],env=env,check=True)
