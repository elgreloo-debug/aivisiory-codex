#!/usr/bin/env python3
"""Run PHP test scripts without misreporting missing PHP extensions as code failures."""
import json, subprocess, pathlib, sys, os, secrets, shutil, tempfile
root = pathlib.Path(__file__).resolve().parents[1]
try:
    php = subprocess.run(['php','-m'], capture_output=True, text=True, timeout=15)
    blocked = 'PHP_MODULE_PROBE_FAILED' if php.returncode else None
except subprocess.TimeoutExpired:
    blocked = 'PHP_MODULE_PROBE_TIMEOUT'
except (OSError, UnicodeError):
    blocked = 'PHP_EXECUTABLE_UNAVAILABLE'
if blocked:
    print(json.dumps({'status':'BLOCKED_ENV','reason':blocked,'tests_run':0,
                      'discovered':len(list((root/'tests').glob('*.php')))}))
    raise SystemExit(2)
mods = {line.strip().lower() for line in php.stdout.splitlines()}
missing = sorted({'dom','mbstring'} - mods)
from regression_stages import MYSQL_CASES, STORAGE_CASES
results = []

# A review packet adds files to its catalog, so it must be built last.
catalogs = ('pdf_catalog_order.php', 'pdf_other_modes.php')
consumers = ('pdf_visible_words.php', 'pdf_technical_values.php', 'pdf_review_packet.php')
def pdf_batch(directory):
    for index, producer in enumerate(catalogs):
        folder = directory / producer[:-4]
        folder.mkdir()
        for name in (producer, *consumers):
            command = ['php', str(root/'tests'/name), str(folder)]
            if index and name != producer:
                command.append('--extra')
            try:
                run = subprocess.run(command, cwd=root, capture_output=True, text=True, timeout=180)
            except subprocess.TimeoutExpired as error:
                run = subprocess.CompletedProcess(command, 124, "", str(error))
            yield name, run

def execute(file, directory):
    command = ['php', str(file)]
    data = None
    if file.name in catalogs + consumers:
        if file.name not in batches:
            for name, run in pdf_batch(directory):
                batches.setdefault(name, []).append(run)
        runs = batches[file.name]
        return next((run for run in runs if run.returncode not in (0, 77)), next((run for run in runs if run.returncode), runs[-1]))
    if file.name in ('backlink_pdf_order.php','decline_pdf_order.php','pdf_ua_specimens.php'):
        folder = directory / file.stem
        folder.mkdir()
        command.append(str(folder))
    elif file.name == 'decline_percent_presentation_20261122.php':
        (root/'.local').mkdir(mode=0o700,exist_ok=True)
        with tempfile.TemporaryDirectory(prefix='percent-presentation-',dir=root/'.local') as temp:
            command.append(str(pathlib.Path(temp).relative_to(root)))
            return subprocess.run(command,cwd=root,capture_output=True,text=True,timeout=90)
    elif file.name == 'google_control.php':
        command.append('--example')
    elif file.name == 'decline_numeric_probe_20261117.php':
        # The independent oracle supplies stdin and verifies the returned rows.
        command = [sys.executable, 'tests/decline_numeric_oracle_20261117.py']
    elif file.name in ('decline_pdf_visual_fixture_20261117.php','modified_date_factor_20261110.php'):
        target = root / "verification" / ("unit-" + secrets.token_hex(16))
        target.mkdir(mode=0o700)
        try:
            if file.name == 'modified_date_factor_20261110.php':
                env = dict(os.environ, AIVISIORY_MODIFIED_DATE_OUT=str(target.relative_to(root)))
                return subprocess.run(command, cwd=root, env=env, capture_output=True, text=True, timeout=90)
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


batches = {}
with tempfile.TemporaryDirectory() as directory:
    for file in sorted((root/'tests').glob('*.php')):
        if file.name in STORAGE_CASES and '--separate-storage' in sys.argv:
            print('Scheduled separately on private tmpfs:',file.name)
            continue
        if file.name in MYSQL_CASES and '--separate-mysql' in sys.argv:
            print('Scheduled separately with disposable MySQL:', file.name)
            continue
        try:
            run = execute(file, pathlib.Path(directory))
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
