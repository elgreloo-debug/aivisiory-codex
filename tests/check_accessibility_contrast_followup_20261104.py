"""Resolve flat native-control colors numerically; retain axe incomplete results and sampling limits."""
from pathlib import Path
import json,re,math,argparse
root=Path(__file__).resolve().parents[1];parser=argparse.ArgumentParser();parser.add_argument('--folder',default='verification/accessibility-forms-2026-11-04');args=parser.parse_args();folder=root/args.folder;report=json.loads((folder/'axe-report.json').read_text());rows=[];unresolved=[]
def rgba(value):
 if not value.startswith(('rgb(','rgba(')):raise ValueError('unsupported color')
 nums=[float(x) for x in re.findall(r'[0-9.]+',value)];return nums[:3]+[nums[3] if len(nums)>3 else 1.0]
def ratio(a,b):
 def lum(c):
  values=[x/255 for x in c[:3]];values=[x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4 for x in values];return sum(a*b for a,b in zip(values,[.2126,.7152,.0722]))
 x,y=lum(a),lum(b);return (max(x,y)+.05)/(min(x,y)+.05)
for audit in report['audits']:
 for issue in audit['incomplete']:
  for node in issue['nodes']:
   try:
    if issue['id']!='color-contrast':raise ValueError('different rule requires review')
    if not node.get('visibleHitSamples') or not all(node['visibleHitSamples']):raise ValueError('visibility sampling unresolved')
    if any(float(bg['opacity'])!=1 for bg in node['backgrounds']):raise ValueError('group opacity requires review')
    background=None
    for layer in node['backgrounds']:
     if layer['image']!='none':raise ValueError('image background requires review')
     color=rgba(layer['color'])
     if color[3]==1:background=color;break
     if color[3]!=0:raise ValueError('translucent background requires review')
    if background is None:raise ValueError('no opaque background')
    colors=[('text',node['foreground'],1.0)]
    if node['hasPlaceholder']:colors.append(('placeholder',node['placeholder'],float(node['placeholderOpacity'])))
    contrasts=[]
    for name,color,opacity in colors:
     fg=rgba(color);alpha=fg[3]*opacity;composite=[alpha*x+(1-alpha)*y for x,y in zip(fg[:3],background[:3])];value=ratio(composite,background)
     if value<4.5:raise ValueError(name+' contrast below4.5')
     contrasts.append({'kind':name,'contrast':round(value,3)})
    rows.append({'state':audit['state'],'target':node['target'],'colors':contrasts,'visibility':'5 hit samples clear'})
   except (KeyError,ValueError) as error:unresolved.append({'state':audit['state'],'target':node['target'],'reason':str(error)})
result={'scope':'Computed flat native-control foreground/background contrast >=4.5 plus5 unobstructed hit samples after scrolling; not pixel-perfect/full WCAG/screen-reader certification','checked_nodes':len(rows),'unresolved':unresolved,'minimum_contrast':min((c['contrast'] for row in rows for c in row['colors']),default=None),'results':rows}
(folder/'contrast-followup.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n');print(json.dumps({k:result[k] for k in ['checked_nodes','minimum_contrast']}));print('unresolved',len(unresolved))
raise SystemExit(bool(unresolved))
