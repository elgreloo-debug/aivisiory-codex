"""Compare trusted JSON outputs of two stream_backup.php verify runs."""
import argparse
import json
from pathlib import Path
import re


def manifest(data):
    if (not isinstance(data, dict) or data.get('authenticated') is not True
            or data.get('format') != 'aivisiory-stream-v1'):
        raise ValueError('invalid verification report')
    tables = data.get('table_digests')
    if (not isinstance(tables, dict) or not tables
            or type(data.get('tables')) is not int or data['tables'] != len(tables)):
        raise ValueError('invalid table inventory')
    rows = 0
    for name, entry in tables.items():
        if (not isinstance(name, str) or not re.fullmatch(r"[a-zA-Z0-9_]{1,64}", name)
                or not isinstance(entry, dict) or type(entry.get('rows')) is not int
                or entry['rows'] < 0 or not isinstance(entry.get('digest'), str)
                or not re.fullmatch('[0-9a-f]{64}', entry['digest'])):
            raise ValueError('invalid table summary')
        rows += entry['rows']
    if type(data.get('rows')) is not int or data['rows'] != rows:
        raise ValueError('invalid row count')
    return tables


def compare(before, after):
    if manifest(before) != manifest(after):
        raise ValueError('restore content differs')


def unique_fields(pairs):
    fields = {}
    for key, value in pairs:
        if key in fields:
            raise ValueError('duplicate JSON field')
        fields[key] = value
    return fields


def read_reports(before, after):
    if not before.is_file() or not after.is_file():
        raise ValueError('two regular verification files required')
    if before.samefile(after):
        raise ValueError('two distinct verification files required')
    return [json.loads(p.read_text(encoding='utf-8'), object_pairs_hook=unique_fields)
            for p in (before, after)]


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('reports', nargs=2, type=Path)
    try:
        original, restored = read_reports(*parser.parse_args().reports)
        compare(original, restored)
    except (OSError, ValueError) as error:
        raise SystemExit(f'RESTORE_CHECK_FAILED {error}') from None
    print("RESTORE_MATCH tables={} rows={}".format(original['tables'], original['rows']))
