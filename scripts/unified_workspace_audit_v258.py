#!/usr/bin/env python3
"""Offline structural checks for the authenticated unified analysis workspace."""
from pathlib import Path
import subprocess
root=Path(__file__).resolve().parents[1]
page=(root/'public/local_page_workspace.php').read_text()
api=(root/'public/api/local_analyze.php').read_text()
bundle=(root/'src/Services/LocalPageBundle.php').read_text()
checks={
 'locale strings present': all(x in page for x in ['Analyzing supplied HTML','Анализируем HTML','Аналізуємо HTML','Recommended action','Рекомендуемое действие','Рекомендована дія']),
 'summary and recommendations same page': all(x in page for x in ['id="summary"','id="metrics"','id="actions"','report.summary','report.recommendations']),
 'DOM text output instead of HTML injection': 'node.textContent=String(value)' in page and 'innerHTML' not in page,
 'loading state and reset': 'run.disabled=true' in page and 'finally{run.disabled=false;}' in page,
 'authenticated API': all(x in api for x in ['requireIdentity','requireCsrf','projectAccess']),
 'API nonbillable': "'charged_cents'=>0" in api,
 'bundle priorities': all(x in bundle for x in ["'P0'","'P1'","'P2'",'usort']),
 'no remote fetch in local bundle': 'curl_' not in bundle and 'file_get_contents' not in bundle,
}
for name,ok in checks.items(): print(('PASS' if ok else 'FAIL')+' '+name)
if not all(checks.values()): raise SystemExit(1)
print(f'PASS {len(checks)} checks')
