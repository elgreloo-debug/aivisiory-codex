"""Two regression cases through actual PHP advice/HTML/PDF and pdftotext; not visual/PDF-UA."""
import json
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
(root / '.local').mkdir(exist_ok=True)
with tempfile.TemporaryDirectory(prefix='percent-presentation-', dir=root / '.local') as directory:
    relative = Path(directory).relative_to(root)
    run = subprocess.run(['php', 'tests/decline_percent_presentation_20261122.php', str(relative)],
                         cwd=root, capture_output=True, text=True, check=True, timeout=60)
    result = json.loads(run.stdout)
    assert result['status'] == 'PASS' and result['checks'] == 56
    assert len(result['files']) == 8
    for row in result['files']:
        pdf = Path(directory) / row['filename']
        assert pdf.parent == Path(directory) and pdf.is_file()
        text = subprocess.run(['pdftotext', '-layout', str(pdf), '-'], capture_output=True,
                              text=True, check=True, timeout=10).stdout
        normalized = ' '.join(text.split())
        assert row['literal'] in normalized, (row['branch'], row['lang'], 'PDF literal missing')
        assert '-20.01' not in normalized, (row['branch'], row['lang'], 'old incorrect percent')
    print(json.dumps({'status': 'PASS', 'php_checks': result['checks'], 'pdf_text_checks': 16,
                      'pdfs': 8, 'locales': ['en', 'ru', 'uk', 'ua'],
                      'scope': 'two literal percent regressions through advice/HTML/real PDF text, immutable rendering and reanalysis; not visual/PDF-UA/full service acceptance'}))
