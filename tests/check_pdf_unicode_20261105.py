"""Independent fontTools glyph/metric oracle plus pypdf Unicode extraction."""
from pathlib import Path
from fontTools.ttLib import TTFont
from pypdf import PdfReader
import json,re,struct
root=Path(__file__).resolve().parents[1];folder=root/'verification/unicode-pdf-2026-11-05';unit=json.loads((folder/'unit.json').read_text());font=TTFont(root/'resources/fonts/DejaVuSans.ttf');cmap=font.getBestCmap();units=font['head'].unitsPerEm;rows=[]
for case in unit['files']:
 path=folder/'pdf'/case['file'];reader=PdfReader(path,strict=True);text='\n'.join(p.extract_text() for p in reader.pages);assert case['provider'] in text,(path.name,'provider lost');assert reader.metadata.title and '#501' in reader.metadata.title
 f=reader.pages[0]['/Resources']['/Font']['/F1'].get_object();desc=f['/DescendantFonts'][0].get_object();mapping=desc['/CIDToGIDMap'].get_data();unicode=f['/ToUnicode'].get_data().decode();widths=desc['/W'];expected_widths={int(widths[i]):int(widths[i+1][0]) for i in range(0,len(widths),2)};checked=0
 for block in re.findall(r'\d+ beginbfchar(.*?)endbfchar',unicode,re.S):
  for cid_hex,uni_hex in re.findall(r'<([A-F0-9]{4})>\s*<([A-F0-9]+)>',block):
   cid=int(cid_hex,16);character=bytes.fromhex(uni_hex).decode('utf-16-be');assert len(character)==1;cp=ord(character);name=cmap.get(cp,cmap[0xFFFD]);gid=font.getGlyphID(name);actual=struct.unpack_from('>H',mapping,2*cid)[0];assert actual==gid,(path.name,hex(cp),actual,gid)
   advance=font['hmtx'].metrics[name][0]*1000/units;assert abs(expected_widths[cid]-advance)<=.501,(path.name,cid);checked+=1
 if case['missing']:
  expected={'en':'Some characters are unavailable','ru':'Некоторые символы отсутствуют','uk':'Деякі символи відсутні'}[case['locale']];assert expected in text and 'U+1F680' in text and 'U+4E2D' in text
 else:assert 'U+1F680' not in text
 if path.name.startswith('wrapped'):assert text.count('😀')>=2000 and text.count('𝔸')>=2000
 rows.append({'file':path.name,'glyphs_and_widths_verified':checked,'unicode_provider_retained':True,'status':'PASS'})
(folder/'independent-font-extraction.json').write_text(json.dumps({'status':'PASS','files':rows,'scope':'Every declared CID checked against bundled font via independent fontTools, supplementary characters and unsupported originals retained in extracted text'},indent=2)+'\n');print('PASS',len(rows),'Unicode PDFs;',sum(x['glyphs_and_widths_verified'] for x in rows),'independent glyph/width checks')
