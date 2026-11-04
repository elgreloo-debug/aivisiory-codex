"""Run the legacy batch test with its sole receipt redirected, preserving historical bytes."""
from pathlib import Path
import subprocess,json
root=Path(__file__).resolve().parents[1]
source=(root/'tests/native_batch_v520.php').read_text()
old="__DIR__.'/../verification/v520/native-unit.json'"
new="__DIR__.'/../verification/analytics-imports-2026-11-04/native-batch.json'"
assert source.count(old)==1
# PHP stdin resolves __DIR__ against cwd; keep cwd at tests for unchanged requires.
result=subprocess.run(['php'],input=source.replace(old,new),text=True,cwd=root/'tests',capture_output=True)
receipt={'command':'php < tests/native_batch_v520.php (in-memory receipt path redirect only)','exit_code':result.returncode,'stdout':result.stdout,'stderr':result.stderr,'historical_output_modified':False}
(root/'verification/analytics-imports-2026-11-04/native-batch-run.json').write_text(json.dumps(receipt,ensure_ascii=False,indent=2)+'\n')
print(result.stdout,end='')
if result.stderr:print(result.stderr,end='')
raise SystemExit(result.returncode)
