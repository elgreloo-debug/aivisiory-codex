"""Keep tests that need a disposable DB or isolated tmpfs out of the ordinary CLI phase."""
import json

MYSQL_CASES = {
    'service_p2_store_20261109.php': ['--local'],
    'groq_actions_acceptance_guard_20261111.php': [],
    'retention_inventory_20261109.php': [],
    'queue_sustained_20261109.php': [],
}
STORAGE_CASES = {
    'http_wall_deadline_guards_20261116.php': 23,
    'storage_alert_faults_20261116.php': 21,
}


def storage_results(raw):
    rows = [json.loads(line) for line in raw.splitlines()]
    if len(rows) != len(STORAGE_CASES):
        raise ValueError('Incomplete isolated storage checks')
    for row, (name, minimum) in zip(rows, STORAGE_CASES.items()):
        if row.get('status') != 'PASS' or row.get('checks', 0) < minimum:
            raise ValueError('Failed isolated check: ' + name)
    return dict(zip(STORAGE_CASES, rows))
