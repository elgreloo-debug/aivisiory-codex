"""Offline structural checks for service copy, links and the approved home locale patch."""
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
def read(path):
    return (ROOT / path).read_text(encoding="utf-8")
def data(path):
    return json.loads(read(path))

services = data("config/services.json")
catalog = {v["id"]: v for row in services for v in [row, *row.get("features", [])]}
copy = data("config/service_page_copy.json")
assert len(services)==35 and len(catalog)==39 and set(copy)==set(catalog)
allowed = {"local", "gsc", "ga4", "dataforseo", "ai", "pagespeed", "php_mail"}
for lang in ("en","ru","uk"):
    assert len({row[lang]["about"] for row in copy.values()})==39
    for id, row in copy.items():
        assert catalog[id]["title_"+lang]
        assert len(row["related"])>=2 and len(set(row["related"]))==len(row["related"])
        assert id not in row["related"] and set(row["related"])<=set(catalog)
        assert row["sources"] and set(row["sources"])<=allowed
        assert set(row[lang])=={"about","purpose","input","next"}
        for field, v in row[lang].items():
            assert len(v)>=20, (id,lang,field)
            for regex in {"en":[r"[А-Яа-яІіЇїЄєҐґ]"],"ru":[r"[ІіЇїЄєҐґ]"],"uk":[r"[ЫыЭэЪъЁё]"]}[lang]:
                assert not re.search(regex,v),(id,lang,field,v)
raw=data("content/public/approved_home_v813.json")["fragments"]
source=read("src/ApprovedHome.php")
original=re.findall(r'<div class="process-outcome">.*?<span>(.*?)</span></div>',raw["ru"])
assert len(original)==6 and all(x in raw["en"] and x in raw["ua"] for x in original)
for item in original: assert item in source
match=re.search(r"if\(\$lang!=='ru'\)\$body=str_replace\((\[.*?\]),\s*\$lang==='ua'\?(\[.*?\]):\s*(\[.*?\]),\$body\);",source,re.S)
assert match
# These lists contain only single-quoted fixed phrases (no interpolation).
old,uk,en=[re.findall(r"'([^']*)'",x) for x in match.groups()]
assert old==original and len(uk)==len(en)==6
for lang,replacement in (("ua",uk),("en",en)):
    html=raw[lang]
    for before,after in zip(old,replacement): html=html.replace(before,after)
    assert all(x not in html for x in old)
    assert all(x in html for x in replacement)
for row in data("config/service_report_limit_copy.json"):
    assert set(row)=={"en","ru","uk"}
    assert all(v in read("src/ServiceWorkbench/Executor.php") for v in row.values())
groups=re.search(r"private const GROUPS=\[(.*?)\];",read("src/ServiceWorkbench/ServiceJourney.php"),re.S).group(1)
ids=[i for _,lst in re.findall(r"'([^']+)'=>'([^']+)'",groups) for i in lst.split()]
assert set(ids)==set(catalog) and len(ids)==39
public = data("content/public/pages.json")
public_map=dict(re.findall(r"'([^']+)'=>'([^']+)'", re.search(r"\$servicePages=\[(.*?)\];",read("src/PublicPage.php"),re.S).group(1)))
assert set(public_map)=={k for k in public if k=="competitor" or k.startswith("feature_")}
published=set(public_map.values())
for id in published:
    candidates=copy[id]["related"]+[other for related in copy[id]["related"] for other in copy[related]["related"]]
    assert len(set(candidates)&(published-{id}))>=2,id
assert "url_id" in read("public/analysis_workspace.php") and "tenant_id=? AND project_id=? LIMIT 1" in read("public/analysis_workspace.php")
for path in ("src/ServiceWorkbench/View.php","src/ServiceWorkbench/Pdf.php"):
    assert "ReportLocale::result" in read(path)
print("PASS 117 localized briefs, 39 journey mappings, 12 translated homepage outcomes, 18 related landing maps and report projection wiring (static)")
