from pathlib import Path
root=Path(__file__).resolve().parents[1]
api=(root/'public/project_effectiveness.php').read_text()
ui=(root/'public/seo_action_workspace.php').read_text()
assert 'Security::requireIdentity' in api
assert 'Security::projectAccess' in api
assert 'Security::urlAccess' in api
assert 'WHERE tenant_id=:t AND project_id=:p' in api
assert 'LIMIT 25' in api and 'recentSnapshots' in api and ',20)' in api
assert 'Cache-Control: no-store' in api
assert "'REQUEST_METHOD'" in api and "'GET'" in api
assert 'ProjectEffectiveness::summarize' in api
assert 'project_effectiveness.php' in ui
assert 'textContent' in ui and 'replaceChildren' in ui
assert all(x in ui for x in ["'en'","'ru'","'uk'"])
print('PASS effectiveness boundary static audit v221 (not a substitute for DB security testing)')
