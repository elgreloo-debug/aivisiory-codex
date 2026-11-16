"""Frozen pilot PDF/text/raster regression;explicit capture never overwrites a reference."""
from pathlib import Path
import argparse,hashlib,json,os,shutil,subprocess,tempfile,secrets
ROOT=Path(__file__).resolve().parents[1]
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def compare(expected,actual):
    if expected['toolchain']!=actual['toolchain']:raise ValueError('TOOLCHAIN_CHANGED_REVIEW_REQUIRED')
    for locale in ['en','ru','ua']:
        if expected['profiles'][locale]!=actual['profiles'][locale]:raise ValueError('PDF_TEXT_OR_LAYOUT_CHANGED:'+locale)

def render(folder):
    private=ROOT/'.local'/('pilot-pdf-regression-'+secrets.token_hex(8));private.mkdir(mode=0o700)
    D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1'
    try:
        r=subprocess.run(D+['exec','--user',str(os.getuid())+':'+str(os.getgid()),'-w','/var/www/html',C,'php','tests/support/render_pilot_pdf_regression_20261116.php','/var/www/html/.local/'+private.name],capture_output=True,text=True,timeout=30)
        if r.returncode:raise RuntimeError('PDF_FIXTURE_RENDER_FAILED')
        image=json.loads(subprocess.check_output(D+['inspect',C]))[0]['Image']
        version=subprocess.run(['pdftoppm','-v'],capture_output=True,text=True,check=True);toolchain={'image':image,'raster':(version.stderr or version.stdout).splitlines()[0],'dpi':96}
        profiles={}
        for locale in ['en','ru','ua']:
            pdf=private/(locale+'.pdf');shutil.copyfile(pdf,folder/(locale+'.pdf'))
            text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-']).decode('utf-8');normal=' '.join(text.split())
            disclaimer={'en':'authenticity is unverified','ru':'подлинность не проверена','ua':'справжність не перевірено'}[locale]
            for literal in ['https://example.com/pdf-regression','2026-01-01','2026-01-02','UTC',disclaimer]:
                if literal not in normal:raise ValueError('SEMANTIC_PDF_TEXT_MISSING:'+locale)
            subprocess.run(['pdftoppm','-r','96','-png',str(pdf),str(folder/locale)],check=True,capture_output=True,timeout=30)
            pages=sorted(folder.glob(locale+'-*.png'),key=lambda p:int(p.stem.rsplit('-',1)[1]));assert pages
            (folder/(locale+'.txt')).write_text(text)
            profiles[locale]={'pdf_sha256':digest(pdf),'text_sha256':hashlib.sha256(text.encode()).hexdigest(),'page_sha256':[digest(p) for p in pages],'pages':len(pages)}
        return {'toolchain':toolchain,'profiles':profiles,'scope':'Frozen synthetic one-signal daily-count pilot report EN/RU/UA;all raster pages,text and PDF bytes;not manualPDFUA/fullservice acceptance'}
    finally:
        for p in private.glob('*.pdf'):p.unlink()
        private.rmdir()

def main():
    parser=argparse.ArgumentParser();parser.add_argument('--capture');parser.add_argument('--baseline',default='verification/pilot-pdf-regression-2026-11-16/reference-v2/baseline.json');args=parser.parse_args()
    if args.capture:
        from proof_output_guard import output_directory
        out=output_directory(ROOT,args.capture)
        if any(out.iterdir()):raise ValueError('NEW_REFERENCE_REQUIRED')
        actual=render(out);(out/'baseline.json').write_text(json.dumps(actual,ensure_ascii=False,indent=2)+'\n');print(json.dumps({'status':'CAPTURED_PENDING_REVIEW','pages':{k:v['pages'] for k,v in actual['profiles'].items()}}));return
    expected=json.loads((ROOT/args.baseline).read_text())
    with tempfile.TemporaryDirectory(prefix='pilot-pdf-check-') as temp:
        actual=render(Path(temp));compare(expected,actual)
    print(json.dumps({'status':'PASS','scope':'Frozen text/PDF/all-page raster match;not manual accessibility acceptance'}))
if __name__=='__main__':main()
