from pathlib import Path
root=Path(__file__).resolve().parents[1];test=root/'tests/browser_series_acceptance.py';source=test.read_text()
changes={'verification/series-acceptance-2026-11-04':'verification/series-acceptance-2026-11-04/metric-style',"for k in ['decline_boundary','growth_normalized','action_priority','postfix_fractional']":"for k in ['postfix_fractional']","for lang in ['en','ru','uk']:":"for lang in ['ru']:"}
for old,new in changes.items():
 assert source.count(old)==1,old
 source=source.replace(old,new)
# Check the layout property that motivated the change in both JS and persisted SSR.
needle="   check(name+' dynamic metric rows '+lang,"
source=source.replace(needle,"   check(name+' provenance starts new line '+lang,driver.execute_script(\"const n=document.querySelector('#service-content .metrics small');return !!n&&getComputedStyle(n).display==='block';\"))\n"+needle)
exec(compile(source,str(test),'exec'),{'__name__':'__main__','__file__':str(test)})
