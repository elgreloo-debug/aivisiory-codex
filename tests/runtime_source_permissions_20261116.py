from pathlib import Path
from unittest.mock import patch
import importlib.util,tempfile
ROOT=Path(__file__).resolve().parents[1];s=importlib.util.spec_from_file_location('runtime_permissions',ROOT/'scripts/check_runtime_source_permissions.py');m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
with tempfile.TemporaryDirectory(prefix='aivisiory-source-mode-test-') as tmp:
    root=Path(tmp);root.chmod(0o755);folder=root/'src';folder.mkdir(mode=0o755);folder.chmod(0o755);p=folder/'file.php';p.write_text('<?php echo 1;');p.chmod(0o600)
    assert m.check(root,['src/file.php'])['status']=='FAIL' and p.stat().st_mode&0o777==0o600
    p.chmod(0o644);assert m.check(root,['src/file.php'])['status']=='PASS'
    with patch.object(m.os, 'access', side_effect=lambda path, mode: path != p):
        result = m.check(root, ['src/file.php'], current_user=True)
        assert result['status'] == 'FAIL' and not result['mode_only']
        assert result['issues'] == [dict(path='src/file.php', reason='RUNTIME_ACCOUNT_DENIED')]
    folder.chmod(0o700);assert m.check(root,['src/file.php'])['status']=='FAIL';folder.chmod(0o755)
    (folder/'link.php').symlink_to(p);assert m.check(root,['src/link.php'])['status']=='FAIL'
    root.chmod(0o700);assert m.check(root,['src/file.php'])['status']=='FAIL';root.chmod(0o755)
    r=m.check(root,['.local/secret.php','config/credentials.json','../private.php','/src/file.php','src/missing.php']);assert r['checked_sources']==0 and len(r['issues'])==1
print('PASS readonly source mode/missing/directory/symlink/private-path guards')
