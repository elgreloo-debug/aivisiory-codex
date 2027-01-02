"""Offline reconciliation of the RU Google export batch. Pass a dedicated folder,
its project hostname and the reduced desktop Lighthouse JSON. Private data stays
in memory. Only counts and pass/fail messages are displayed.
"""
import sys, subprocess
import json, csv, io, zipfile, re, collections
from decimal import Decimal as D
from urllib.parse import urlsplit, quote
from pathlib import Path
if len(sys.argv) != 4:
    raise SystemExit('Usage: python3 tests/private_export_review.py BATCH_DIR HOST DESKTOP_JSON')
if not __debug__:
    raise SystemExit('Enable Python assertions')
folder, host, lab = sys.argv[1:]
files = [f.resolve() for f in Path(folder).rglob('*') if f.suffix in ('.csv', '.zip') and f.is_file() and (not f.is_symlink())]
assert len(files) == len({x.name for x in files}) == 8
assert all((f.stat().st_size <= 2097152 for f in files))
request = dict(files=list(map(str, files)), host=host, lab=str(Path(lab).resolve()))
run = subprocess.run(['php', str(Path(__file__).with_suffix('.php')), '--pipe'], input=json.dumps(request), capture_output=True, text=True)
if run.returncode:
    raise SystemExit('Export reader failed. Check scope, file formats and PHP extensions.')
reports = json.loads(run.stdout)

def parse(data):
    return [r for r in csv.reader(io.StringIO(data.decode('utf-8-sig'), newline=''), strict=True) if r]
assert collections.Counter((o.get('kind') for o in reports.values())) == {'ga4': 1, 'landing': 3, 'search': 2, None: 2}
links = [{}, {}]
total = 0
for f in files:
    if f.suffix not in ('.zip', '.csv'):
        continue
    if 'links-' in f.name:
        rows = parse(f.read_bytes())
        i = int('Latest' in f.name)
        assert len(rows[0]) == 1 + i and rows[0][0] == 'Страница со ссылками на ресурс'
        for row in rows[1:]:
            src = urlsplit(row[0].replace('\n', '%0A'))
            source_host = src.hostname.encode('idna').decode().lower().rstrip('.')
            suffix = quote((src.path or '/') + ('?' + src.query if src.query else ''), safe="!$&'()*+,/:;=?@%[]|~")
            suffix = re.sub('%([0-9A-Fa-f]{2})', lambda m: chr(int(m[1], 16)) if re.match('[a-zA-Z0-9._~-]', chr(int(m[1], 16))) else m[0].upper(), suffix)
            u = src.scheme + '://' + source_host + (':' + str(src.port) if src.port else '') + suffix
            links[i][u] = row[-1] if i else None
        total += len(rows) - 1
        continue
    o = reports[f.name]
    r = o['result']
    if f.suffix == '.zip':
        with zipfile.ZipFile(f) as z:
            assert z.testzip() is None
            for name, field in zip(('Диаграмма', 'Страницы', 'Запросы', 'Страны', 'Устройства', 'Вид в поиске'), ('days', 'pages', 'queries', 'countries', 'devices', 'appearance')):
                header, *rows = parse(z.read(name + '.csv'))
                assert header[1:] == ['Kлики', 'Показы', 'CTR', 'Позиция']
                assert len(rows) == len(r.get(field, {})), field
                for label, c, n, ctr, p in rows:
                    actual = r[field][label]
                    assert actual['clicks'] == int(c) and actual['impressions'] == int(n)
                    if int(n):
                        assert D(str(actual['position'])) == D(p)
                        assert abs(D(c) * 100 / D(n) - D(ctr.rstrip('%'))) <= D('.00501')
                    else:
                        assert actual['position'] is None
                if field == 'days':
                    days = sorted((row[0] for row in rows))
                    assert days[0] == r['start'] and days[-1] == r['end']
                    assert r['clicks'] == sum((int(x[1]) for x in rows)) and r['impressions'] == sum((int(x[2]) for x in rows))
                    assert abs(sum((D(x[2]) * D(x[4]) for x in rows if int(x[2]))) / D(r['impressions']) - D(str(r['position']))) < D('.00000001')
                total += len(rows)
            print('PASS GSC dimensions and daily totals')
        continue
    raw = parse(f.read_bytes())
    header, *rows = [x for x in raw if not x[0].startswith('#')]
    assert len(rows) == len(o['rows'])
    assert all((len(row) == len(header) for row in rows))
    for label, key in [('начала', 'start'), ('окончания', 'end')]:
        date = next((x[0].split(': ')[1] for x in raw if x[0].startswith('# Дата ' + label)))
        assert r[key].replace('-', '') == date
    total += len(rows)
    if not rows:
        assert r['empty'] and 'sessions' not in r
        print('PASS GA4 empty report')
        continue
    if o['kind'] == 'ga4':
        assert [header[x] for x in (1, 5, 6)] == ['Просмотры', 'Количество событий', 'Ключевые события']
        for a, b in zip(rows, o['rows'], strict=True):
            assert [a[0], int(a[1]), int(a[5]), D(a[6])] == b[:3] + [D(str(b[3]))]
        for i, key in [(1, 'views'), (5, 'events'), (6, 'keys')]:
            assert sum((D(x[i]) for x in rows)) == D(str(r[key]))
    else:
        assert [header[x] for x in (1, 5, 7)] == ['Сеансы', 'Ключевые события', 'Доля сеансов с ключевыми событиями']
        for a, b in zip(rows, o['rows'], strict=True):
            assert [a[0], int(a[1]), int(a[5])] == b[:3]
            converted = D(a[1]) * D(a[7])
            assert abs(converted - round(converted)) < D('0.00001')
            if converted.to_integral_value() > int(a[5]):
                assert b[3:] == [None, 'excess'] and r['converted'] is None
            else:
                assert b[3] == round(converted)
        assert r['sessions'] == sum((int(x[1]) for x in rows)) and r['events'] == sum((int(x[5]) for x in rows))
        assert r['unknown'] == sum((int(x[1]) for x in rows if x[0] == '(not set)'))
    print('PASS GA4', o['kind'], len(rows))
r = reports['links']['result']
assert len(links[0]) == len(links[1]) == r['overlap'] == r['dated'] > 0
assert r['rows'] == len(links[0]) + len(links[1])
assert links[0].keys() == links[1].keys()
assert links[1] == r['pages'], len(links[1].keys() ^ r['pages'].keys())
assert dict(collections.Counter((urlsplit(x).hostname for x in links[1]))) == r['hosts']
print('links', r['rows'], len(r['hosts']), 'total', total)
original = json.loads(Path(lab).read_text(encoding='utf-8'))
record = original['lighthouse']
assert record['device'] == 'desktop' and record['url'] == f'https://{host}/'
assert len(reports['lab']) == 3
for parsed, metrics in reports['lab'].values():
    assert parsed['device'] == 'desktop' and parsed['version'] == record['version']
    assert parsed['score_percent'] == round(original['lighthouse_performance'] * 100, 2)
    assert metrics['lighthouse_performance'] == original['lighthouse_performance']
    assert parsed['lcp']['desktop_lab_ms'] == record['metrics']['LCP']
    assert parsed['lcp']['desktop_field_p75_ms'] is None
    for key, field in [('FCP', 'fcp_ms'), ('TBT', 'tbt_ms'), ('CLS', 'cls'), ('response_ms', 'response_ms')]:
        assert parsed['lab_metrics'][field] == record['metrics'][key]
print('PASS desktop lab JSON, three locales, wrong page rejected')
