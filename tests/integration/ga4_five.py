"""Run on a migrated disposable MySQL with Chromium, Poppler and veraPDF."""
import json, os, re, subprocess, tempfile
from pathlib import Path
from gsc_k08 import verify

def check_pdf(root, data):
    for file in root.glob('*.pdf'):
        phase = file.stem.split('-')[0]
        text = subprocess.check_output(['pdftotext', '-raw', file, '-'], text=True)
        for code, (_, key, value) in data[phase].items():
            block = re.split(r'(?m)^[A-P]\d\d — ', text.split(code+' — ', 1)[1])[0]
            if code == 'O11':
                value = value['https://large.example/a']['revenue_cents']
            if value is not None:
                assert re.search(r': '+re.escape(str(value))+r'(?=\s|$)', block), (file,code,value)

if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    with tempfile.TemporaryDirectory() as folder:
        data = json.loads(subprocess.check_output([os.getenv('PHP_BIN','php'),
                          Path(__file__).with_suffix('.php'), folder]))
        assert set(data) == {'before','after','zero','partial'}
        assert all(set(snapshot)=={'H25','H27','H31','O11','O13'} for snapshot in data.values())
        verify(Path(folder), data)
        check_pdf(Path(folder), data)
        print(json.dumps(dict(snapshots=data, view_widths=[390,1366], languages=['en','ru','uk'],
                              pdf_ua1_machine_pass=12, replay_and_revocation='PASS'),indent=2))
