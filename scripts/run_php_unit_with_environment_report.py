#!/usr/bin/env python3
"""Run PHP test scripts without misreporting missing PHP extensions as code failures."""
import json, subprocess, pathlib, sys, os, secrets, shutil
root = pathlib.Path(__file__).resolve().parents[1]
php = subprocess.run(['php','-m'], capture_output=True, text=True)
if php.returncode != 0:
    raise SystemExit('PHP executable unavailable')
mods = {line.strip().lower() for line in php.stdout.splitlines()}
missing = sorted({'dom','mbstring'} - mods)
results = []
def execute(file):
    command = ['php', str(file)]
    data = None
    if file.name == 'google_control.php':
        command.append('--example')
    elif file.name == 'decline_numeric_probe_20261117.php':
        # The independent oracle supplies stdin and verifies the returned rows.
        command = [sys.executable, 'tests/decline_numeric_oracle_20261117.py']
    elif file.name == 'decline_pdf_visual_fixture_20261117.php':
        target = root / "verification" / ("unit-" + secrets.token_hex(16))
        target.mkdir(mode=0o700)
        try:
            command.append(str(target.relative_to(root)))
            return subprocess.run(command, cwd=root, capture_output=True, text=True, timeout=90)
        finally:
            shutil.rmtree(target)
    elif file.name == 'launch_report_consistency.php':
        kpi = subprocess.run([sys.executable, 'scripts/acceptance_kpi.py'],
                             cwd=root, capture_output=True, text=True, timeout=90)
        if kpi.returncode:
            return kpi
        data = kpi.stdout
    return subprocess.run(command, cwd=root, input=data, capture_output=True, text=True, timeout=90)


for file in sorted((root/'tests').glob('*.php')):
    try:
        run = execute(file)
    except subprocess.TimeoutExpired as error:
        results.append({'file':str(file.relative_to(root)), 'status':'FAIL',
                        'exit_code':124, 'output':str(error)})
        continue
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
sys.exit(1 if summary['FAIL'] else 2 if summary['BLOCKED_ENV'] else 0)
