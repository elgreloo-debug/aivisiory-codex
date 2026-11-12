"""Read sealed HTML/PDF artifacts; check fixed independent values without rerendering."""
from pathlib import Path
from html.parser import HTMLParser
import argparse
import hashlib
import json
import re
from pypdf import PdfReader

ROOT = Path(__file__).resolve().parents[1]
if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED: do not run this verifier with Python -O')


def norm(text):
    return ' '.join(text.split())


class HtmlText(HTMLParser):
    def __init__(self, content):
        super().__init__(convert_charrefs=True)
        self.parts = []
        self.feed(content)

    def handle_data(self, data):
        self.parts.append(data)

    def text(self):
        return norm(' '.join(self.parts))


LABELS = {
    'en': ['Distinct supplied keywords', 'First supplied value', 'Last supplied value', 'Change', 'Change, %', 'Not measured', 'Channel', 'Allocated revenue', 'Revenue'],
    'ru': ['Уникальные предоставленные фразы', 'Первое предоставленное значение', 'Последнее предоставленное значение', 'Изменение', 'Изменение, %', 'Не измерено', 'Канал', 'Распределённая выручка', 'Выручка'],
    'uk': ['Унікальні надані фрази', 'Перше надане значення', 'Останнє надане значення', 'Зміна', 'Зміна, %', 'Не виміряно', 'Канал', 'Розподілений дохід', 'Дохід'],
}


def contains_value(text, label, value):
    # A boundary prevents 25 from silently matching 250 or 25.9.
    assert re.search(re.escape(label) + r'\s*:?\s*' + re.escape(str(value)) + r'(?![\w.,%])', text), (label, value)


def growth(text, lang, variant):
    labels = LABELS[lang]
    values = [2, 100, 125, 25, '25 %'] if variant == 'input' else [0, 0, 10, 10, labels[5]]
    for label, value in zip(labels[:5], values):
        contains_value(text, label, value)
    assert '2026-10-01 - 2026-10-02' in text
    return 6


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--proof', default='verification/local-integration-closeout-2026-11-12')
    args = parser.parse_args()
    folder = (ROOT / args.proof).resolve()
    assert folder.is_relative_to(ROOT / 'verification')
    receipt = json.loads((folder / 'receipt.json').read_text())
    checked = 0
    for path, digest in receipt['sha256'].items():
        file = (ROOT / path).resolve()
        if file.is_relative_to(folder):
            assert hashlib.sha256(file.read_bytes()).hexdigest() == digest, path
            checked += 1
    rows = []
    for section in ['opportunities', 'attribution']:
        chain = json.loads((folder / section / 'chain.json').read_text())
        for item in chain['artifacts']:
            texts = {}
            for kind in ['html', 'pdf']:
                file = (folder / section / item[kind]).resolve()
                assert file.is_relative_to(folder / section)
                assert str(file.relative_to(ROOT)) in receipt['sha256'], 'UNPINNED_ARTIFACT'
                texts[kind] = (HtmlText(file.read_text()).text() if kind == 'html' else
                               norm(' '.join(page.extract_text() or '' for page in PdfReader(file).pages)))
            n = 0
            if section == 'attribution':
                mode = item['mode'].split('/')[-1]
                assert mode in ['canonical_feature', 'first_touch', 'last_touch']
                expected = {'a': -34, 'b': -34, 'c': -33} if mode == 'canonical_feature' else {('a' if mode == 'first_touch' else 'c'): -101}
                labels = LABELS[item['locale']]
                for text in texts.values():
                    contains_value(text, labels[8], -101)
                    assert 'USD' in text
                    n += 2
                for channel, amount in expected.items():
                    url = 'https://example.org/' + channel
                    assert re.search(re.escape(url) + r'\s+' + re.escape(channel) + r'\s+' + str(amount) + r'(?![\w.,%])', texts['html'])
                    assert re.search(re.escape(url) + r'\s+' + re.escape(labels[6]) + r':\s*' + channel + r'\s+' + re.escape(labels[7]) + r':\s*' + str(amount) + r'(?![\w.,%])', texts['pdf'])
                    n += 2
            elif item['service'] == 'growth_opportunities':
                n = sum(growth(text, item['locale'], item['variant']) for text in texts.values())
            else:
                for text in texts.values():
                    for expected in item['pdf_expected_text']:
                        assert norm(expected) in text, expected
                        n += 1
            rows.append({'section': section, 'file': item['pdf'], 'checks': n, 'status': 'PASS'})
    assert len(rows) == 21
    # Wrong zero-baseline percent and wrong numeric precision must fail the oracle.
    for value in ['250', '25.9']:
        try:
            contains_value('Change: ' + value, 'Change', 25)
        except AssertionError:
            pass
        else:
            raise AssertionError('ORACLE_ACCEPTED_WRONG_NUMBER')
    zero = 'Distinct supplied keywords: 0 First supplied value: 0 Last supplied value: 10 Change: 10 Change, %: 0 2026-10-01 - 2026-10-02'
    try:
        growth(zero, 'en', 'counterexample_input')
    except AssertionError:
        pass
    else:
        raise AssertionError('ORACLE_ACCEPTED_ZERO_PERCENT_FOR_ZERO_BASELINE')
    print(json.dumps({'status': 'PASS', 'sealed_artifacts_verified': checked, 'pairs': rows, 'oracle_negative_checks': 3,
                      'scope': 'Fixed HTML/PDF numeric and warning text only; no visual, PDF-UA or full service acceptance'}, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
