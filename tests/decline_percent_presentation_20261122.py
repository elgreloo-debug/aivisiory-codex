"""Two regression cases through actual PHP advice/HTML/PDF and pdftotext; not visual/PDF-UA."""
import json
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
pdf_labels = {
    'en': ('Metric decline', 'Needs review', 'Current value:', 'Change: -20%'),
    'ru': ('Снижение показателя', 'Требует проверки', 'Текущее значение:', 'Изменение: -20%'),
    'uk': ('Зниження показника', 'Потребує перевірки', 'Поточне значення:', 'Зміна: -20%'),
    'ua': ('Зниження показника', 'Потребує перевірки', 'Поточне значення:', 'Зміна: -20%'),
}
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
        for label in pdf_labels[row['lang']]:
            assert label in normalized, (row['branch'], row['lang'], label)
        pages = [' '.join(page.split()) for page in text.split('\f')]
        assert any(all(label in page for label in pdf_labels[row['lang']]) for page in pages), (
            row['branch'], row['lang'], 'finding heading separated from its opening evidence')
        assert 'SERVICE_OPPORTUNITY' not in normalized, (row['branch'], row['lang'], 'internal finding code')
        structure = subprocess.run(['pdfinfo', '-struct-text', str(pdf)], capture_output=True,
                                   text=True, check=True, timeout=10).stdout
        assert structure.startswith('Document\n  H1 (block)\n'), (row['branch'], row['lang'], 'missing title heading')
        heading = '  H3 (block)\n    "1. 2026-01-01 → 2026-01-02"'
        assert heading in structure, (row['branch'], row['lang'], 'missing dated finding heading')
        assert structure.index(heading) < structure.index(pdf_labels[row['lang']][3]), (
            row['branch'], row['lang'], 'incorrect finding reading order')
    print(json.dumps({'status': 'PASS', 'php_checks': result['checks'], 'pdf_text_checks': 64,
                      'pdf_structure_checks': 24, 'pdfs': 8, 'locales': ['en', 'ru', 'uk', 'ua'],
                      'scope': 'two literal percent regressions through advice/HTML/real PDF text, immutable rendering and reanalysis; not visual/PDF-UA/full service acceptance'}))
