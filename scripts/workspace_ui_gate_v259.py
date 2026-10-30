#!/usr/bin/env python3
"""Static syntax and localization gate for the authenticated local-analysis workspace."""
from pathlib import Path
import re, subprocess, tempfile
root=Path(__file__).resolve().parents[1]
s=(root/'public/local_page_workspace.php').read_text(encoding='utf-8')
assert 'id="copy-plan"' in s and 'navigator.clipboard.writeText(currentPlan)' in s
assert 'node.textContent=String(value)' in s
assert "actionLabels={en:" in s and ',ru:{' in s and ',uk:{' in s
assert 'copyPlan.hidden=!currentPlan' in s
js=s.split('<script nonce="<?=$esc($nonce)?>">',1)[1].split('</script>',1)[0]
js=re.sub(r'<\?=.+?\?>','null',js)
with tempfile.TemporaryDirectory() as d:
 p=Path(d)/'workspace.js';p.write_text(js,encoding='utf-8')
 r=subprocess.run(['node','--check',str(p)],capture_output=True,text=True)
 assert r.returncode==0,r.stderr
print('PASS workspace UI: localization, safe rendering, copy action, JS syntax')
