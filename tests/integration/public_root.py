"""Run against loopback Apache with infra/apache-public-root.conf and empty disposable MySQL."""
import http.client, json, os, secrets, subprocess
from urllib.parse import urlsplit, urljoin
from xml.etree import ElementTree as ET
from pathlib import Path
from lxml import html

if not __debug__ or os.environ.get('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database and assertions required')
origin = 'https://aivisiory.com'
port = int(os.environ['PUBLIC_TEST_PORT'])
php = os.environ['PHP_BIN']
tag = 'root-' + secrets.token_hex(6)
fixture = r"""
require 'src/Db.php';
$db=AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
if(isset($argv[2])){
 $db->prepare('DELETE FROM blog_posts WHERE source_version=?')->execute([$argv[1]]);exit;
}
if($db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn())throw new RuntimeException('Empty blog required');
$db->beginTransaction();
$s=$db->prepare('INSERT INTO blog_posts (translation_group,locale,slug,title,meta_description,body_html,hero_image_path,hero_alt,published_at,source_version,editorial_status) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
foreach(json_decode(file_get_contents('content/blog/seed_18_drafts.json'),true,512,JSON_THROW_ON_ERROR) as $r){
 $s->execute([$r['translation_group'],$r['locale'],$r['slug'],$r['title'],$r['meta_description'],$r['body_html'],$r['hero_image_path'],$r['hero_alt'],'2020-01-01',$argv[1],'approved']);
}
foreach(['draft','future'] as $name)$s->execute([$name,'en',$name,$name,'x','x',null,null,$name==='future'?'2099-01-01':'2020-01-01',$argv[1],$name==='future'?'approved':'draft']);
$db->commit();
"""
def request(path, method='GET'):
    conn=http.client.HTTPConnection('127.0.0.1',port,timeout=8)
    try:
        conn.request(method,path,headers={'Host':'local.test'})
        r=conn.getresponse()
        return r.status, r.getheader('Content-Type',''), r.read()
    finally:
        conn.close()

def sitemap(path):
    status, media, data=request(path)
    assert status==200 and media.startswith('application/xml'), (path,status)
    items=[n.text for n in ET.fromstring(data).findall('{*}url/{*}loc')]
    assert len(set(items))==len(items) and all(x.startswith(origin+'/') for x in items)
    return set(items)

def browser_check(url):
    from playwright.sync_api import sync_playwright, expect
    base=f'http://127.0.0.1:{port}'
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=browser.new_page(viewport={'width':390,'height':844})
        p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        for path in ('/','/features',urlsplit(url).path):
            p.goto(base+path)
            for lang,code in [('ru','ru'),('ua','uk-UA'),('en','en')]:
                target=p.locator(f'link[hreflang="{code}"]').get_attribute('href')
                p.locator('#lang').select_option(lang,timeout=3000)
                expect(p).to_have_url(base+urlsplit(target).path)
                expect(p.locator('html')).to_have_attribute('lang','uk' if lang=='ua' else lang)
                menu=p.locator('#hamb')
                feature=p.locator('#featureBtn')
                menu.press('Enter')
                expect(menu).to_have_attribute('aria-expanded','true')
                feature.press('Enter')
                expect(feature).to_have_attribute('aria-expanded','true')
                p.keyboard.press('Escape')
                expect(feature).to_be_focused(timeout=1000)
                expect(feature).to_be_visible(timeout=1000)
                expect(menu).to_have_attribute('aria-expanded','true',timeout=1000)
                p.keyboard.press('Escape')
                expect(menu).to_be_focused()
                expect(menu).to_have_attribute('aria-expanded','false')
            assert urlsplit(p.url).path==path
        browser.close()

def verify():
    status,media,data=request('/robots.txt')
    assert status==200 and media.startswith('text/plain')
    for path in ['/sitemap.xml','/blog-sitemap.xml']:
        assert 'Sitemap: '+origin+path in data.decode()
    for path in ['/robots.txt','/sitemap.xml']:
        assert request(path,'POST')[0]==405 and request(path,'HEAD')[0]==200
    routes=json.loads(Path('config/routes.json').read_text())
    pages={origin+r['path'].replace('/{lang}',lang) for r in routes if r['zone']=='public' and r.get('seo')
           and r['id'] not in ('registration','blog_article','blog_sitemap') for lang in ('','/ru','/ua')}
    assert sitemap('/sitemap.xml')==pages, sitemap('/sitemap.xml')^pages
    rows=json.loads(Path('content/blog/seed_18_drafts.json').read_text())
    posts={origin+{'en':'','uk':'/ua','ru':'/ru'}[r['locale']]+'/blog/'+r['slug'] for r in rows}
    assert sitemap('/blog-sitemap.xml')==posts
    for path in ['/blog/draft','/blog/future','/features/no-such-tool','/private.xml','/aivisiory/private.xml','/aivisiory/site_sitemap.php']:
        assert request(path)[0] in (403,404),path
    alternates={}; links=set(); titles=set(); fragments=[]; ids={}
    for url in sorted(pages|posts):
        path=urlsplit(url).path
        status,media,data=request(path)
        assert status==200 and media.startswith('text/html'),(path,status)
        doc=html.fromstring(data.decode())
        assert doc.xpath('//link[@rel="canonical"]/@href')==[url],path
        assert len(doc.xpath('//h1'))==1 and doc.xpath('//meta[@name="description"]/@content')[0].strip(),path
        assert not doc.xpath('//meta[@name="robots" and contains(@content,"noindex")]'),path
        title=doc.xpath('//title/text()')[0].strip()
        assert title and (doc.get("lang"),title) not in titles,(path,title)
        if doc.get("lang")!='en':
            assert not doc.xpath('//*[@aria-label="Back to top" or @aria-label="Breadcrumb"]'),path
        titles.add((doc.get("lang"),title))
        alt={a.get('hreflang'):a.get('href') for a in doc.xpath('//link[@rel="alternate" and @hreflang]')}
        language={'uk':'uk-UA','ru':'ru','en':'en'}[doc.get('lang')]
        assert set(alt)=={'uk-UA','en','ru'} and alt[language]==url,(path,alt)
        alternates[url]=alt
        ids[path]=set(doc.xpath('//*[@id]/@id'))
        assert len(ids[path])==len(doc.xpath('//*[@id]')),path
        assert not doc.xpath('//img[not(@alt)]'),path
        for target in doc.xpath('//a/@href|//script/@src|//img/@src|//link[@rel="stylesheet"]/@href'):
            ref=urlsplit(urljoin(url,target))
            if ref.netloc!='aivisiory.com':continue
            link=ref.path+('?' + ref.query if ref.query else '')
            links.add(link)
            if ref.fragment:fragments.append((ref.path,ref.fragment))
    for url,alt in alternates.items():
        assert all(alternates.get(v)==alt for v in alt.values()),url
    broken=[(path,fragment) for path,fragment in set(fragments) if fragment not in ids.get(path,set())]
    assert not broken,broken[:8]
    errors={}
    for path in sorted(links):
        if origin+path in alternates:continue
        status,_,_=request(path)
        if status not in (200,303):errors[path]=status
    assert not errors,errors
    browser_check(sorted(post for post in posts if post.startswith(origin+"/blog/"))[0])
    print(json.dumps(dict(static_pages=len(pages),article_fixtures=len(posts),local_links=len(links),
                          fragment_targets=len(set(fragments)),reciprocal_alternates=len(alternates))))
subprocess.run([php,'-r',fixture,tag],check=True)
try:
    verify()
finally:
    subprocess.run([php,'-r',fixture,tag,'clean'],check=True)
