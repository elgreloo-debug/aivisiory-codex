#!/usr/bin/env python3
"""Run PHP test scripts without misreporting missing PHP extensions as code failures."""
import json, subprocess, pathlib, sys, datetime, os
root = pathlib.Path(__file__).resolve().parents[1]
php = subprocess.run(['php','-m'], capture_output=True, text=True)
if php.returncode != 0:
    raise SystemExit('PHP executable unavailable')
mods = {line.strip().lower() for line in php.stdout.splitlines()}
missing = sorted({'dom','mbstring'} - mods)
results = []
for file in sorted((root/'tests').glob('*.php')):
    run = subprocess.run(['php',str(file)], cwd=root, capture_output=True, text=True, timeout=45)
    out = (run.stdout + '\n' + run.stderr).strip()
    if run.returncode == 0:
        status = 'PASS'
    elif run.returncode == 77 or ('DOMDocument' in out and 'dom' in missing) or (('PHP_DOM_EXTENSION_REQUIRED' in out or 'DOM_EXTENSION_REQUIRED' in out) and 'dom' in missing) or ('mb_' in out and 'mbstring' in missing):
        status = 'BLOCKED_ENV'
    else:
        status = 'FAIL'
    results.append({'file':str(file.relative_to(root)), 'status':status, 'exit_code':run.returncode, 'output':out[-2500:]})
summary = {s:sum(r['status']==s for r in results) for s in ('PASS','FAIL','BLOCKED_ENV')}
report = {'php_extensions_missing':missing,'summary':summary,'results':results}
report_path = pathlib.Path(os.getenv('AIVISIORY_PHP_TEST_REPORT','verification/v287_php_test_report.json'))
if report_path.is_absolute() or '..' in report_path.parts or not report_path.parts or report_path.parts[0] != 'verification':
    raise SystemExit('AIVISIORY_PHP_TEST_REPORT must stay under verification/')
path = root/report_path
path.parent.mkdir(parents=True,exist_ok=True)
path.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'missing':missing,**summary,'report':str(path)},ensure_ascii=False))
sys.exit(1 if summary['FAIL'] else 0)
