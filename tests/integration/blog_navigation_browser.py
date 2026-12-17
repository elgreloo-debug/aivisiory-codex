"""From repo root, use empty migrated disposable MySQL, PHP_BIN, CHROME_BIN and Playwright."""
import os
import secrets
import socket
import subprocess
import time
from xml.etree import ElementTree

from playwright.sync_api import sync_playwright, expect

FIXTURE = r"""
require 'src/Db.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')throw new RuntimeException('Disposable DB required');
$db=AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new RuntimeException('Unexpected database');
$tag=$argv[1];
if(isset($argv[2])){
 $db->prepare('DELETE FROM blog_posts WHERE source_version=?')->execute([$tag]);
 exit;
}
if($db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn()!=0)throw new RuntimeException('Empty blog required');
$db->beginTransaction();
$stmt=$db->prepare("INSERT INTO blog_posts (translation_group,locale,slug,title,meta_description,body_html,published_at,source_version,editorial_status)
 VALUES(?,?,?,?,?,'<p>Text</p>',?,?,?)");
foreach(['en','ru','uk'] as $locale)for($i=1;$i<=17;$i++){
 $status=$i===16||($i===13&&$locale!=='en')?'draft':'approved';
 $stmt->execute(["case$i",$locale,"post-$locale-$i","Article $locale ".sprintf('%02d',$i),"Summary $i",
  $i===17?'2099-01-01':"2020-01-".sprintf('%02d',$i),$tag,$status]);
}
$db->commit();
"""


def check_navigation(base):
    langs={'en':'','ru':'/ru','uk':'/ua'}
    with sync_playwright() as pw:
        b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        errors=[]
        for js in [True,False]:
            p=b.new_page(java_script_enabled=js)
            p.set_default_timeout(3800)
            p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            p.on('pageerror',lambda e:errors.append(str(e)))
            def visit(path):
                resp=p.goto(base+path)
                assert resp.status==200,(path,resp.status)
            if js:
                xml=p.request.get(base+'/blog-sitemap.xml')
                assert xml.status==200,xml.status
                locs=[x.text for x in ElementTree.fromstring(xml.body()).findall('.//{*}loc')]
                assert len(locs)==43 and set(locs)=={'https://aivisiory.com'+prefix+'/blog/post-'+lang+'-'+str(i) for lang,prefix in langs.items() for i in range(1,16) if i!=13 or lang=='en'}
                for loc in locs:
                    visit(loc.removeprefix('https://aivisiory.com'))
                    sequence=loc.rsplit('-',1)[1]
                    expected={
                        ('uk-UA' if lang=='uk' else lang):
                        f'https://aivisiory.com{prefix}/blog/post-{lang}-{sequence}'
                        for lang,prefix in langs.items() if sequence!='13' or lang=='en'
                    }
                    links=p.locator('head link[hreflang]').evaluate_all(
                        'nodes => nodes.map(n => [n.hreflang,n.href])')
                    assert len(links)==len(expected) and dict(links)==expected,loc
                    assert p.locator('link[rel=canonical]').get_attribute('href')==loc
                print('43 published URLs verified',flush=True)
                for a,src in langs.items():
                    for z,target in langs.items():
                        if a==z:continue
                        visit(src+'/blog/post-'+a+'-1')
                        with p.expect_navigation() as r:p.locator('#lang').select_option('ua' if z=='uk' else z)
                        assert r.value.status==200 and p.url==base+target+'/blog/post-'+z+'-1',p.url
                visit('/blog/post-en-13')
                with p.expect_navigation() as r:p.locator('#lang').select_option('ru')
                assert r.value.status==200 and p.url==base+'/ru/blog'
                print('translation PASS',flush=True)
            for lang,prefix in langs.items():
                root=prefix+'/blog'
                p.set_viewport_size({'width':390,'height':844})
                visit(root+'?page=2')
                assert p.locator('a[rel=prev]').is_visible()
                assert p.locator('#blog-filters').evaluate('e=>e.scrollWidth<=e.clientWidth+1')
                assert p.locator('#blog-sort').evaluate('e=>!!e.labels[0].textContent')
                assert p.locator('#blog-query').evaluate('e=>!!e.labels[0].textContent')
                p.fill('#blog-query','Article '+lang+' 01')
                p.select_option('#blog-sort','oldest')
                p.click('#blog-filters button')
                cards=p.locator('#blog-list h2 a')
                expect(cards).to_have_count(1)
                assert 'page=' not in p.url and 'sort=oldest' in p.url
                assert p.locator('meta[name=robots]').get_attribute('content')=='noindex,follow'
                p.fill('#blog-query','')
                p.click('#blog-filters button')
                expect(cards).to_have_count(6)
                assert cards.first.inner_text().endswith('01')
                if js:
                    p.click('#blog-more')
                    expect(cards).to_have_count(12)
                    p.click('#blog-more')
                    expect(cards).to_have_count(15 if lang=='en' else 14)
                    assert len(set(cards.all_text_contents()))==cards.count()
                    p.fill('#blog-query','unmatched')
                    p.click('#blog-filters button')
                    expect(cards).to_have_count(0)
                    assert p.locator('#blog-error').inner_text()
                    p.fill('#blog-query','')
                    p.select_option('#blog-sort','newest')
                    p.click('#blog-filters button')
                    expect(cards).to_have_count(6)
                    assert p.locator('meta[name=robots]').count()==0
                    assert cards.first.inner_text().endswith('15')
                    p.route('**/api/blog/more?*',lambda route:route.fulfill(status=503),times=1)
                    p.click('#blog-more')
                    expect(p.locator('#blog-error')).to_have_attribute('role','alert')
                    expect(p.locator('#blog-error')).to_be_focused()
                    expect(cards).to_have_count(6)
                    p.click('#blog-more')
                    expect(cards).to_have_count(12)
                else:
                    p.click('a[rel=next]')
                    assert 'page=2' in p.url and 'sort=oldest' in p.url
                print(lang,js,'PASS',flush=True)
            p.close()
        assert not errors,errors


def main():
    if not __debug__:
        raise RuntimeError('Browser checks require Python assertions')
    php = os.getenv('PHP_BIN', 'php')
    fixture = [php, '-r', FIXTURE, 'blog-test-' + secrets.token_hex(10)]
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        addr = sock.getsockname()
    host = '127.0.0.1:' + str(addr[1])
    subprocess.run(fixture, check=True)
    try:
        with subprocess.Popen([php, '-S', host, '-t', 'public', 'scripts/dev_router.php']) as server:
            try:
                for _ in range(100):
                    if server.poll() is not None:
                        raise RuntimeError('Server exited')
                    try:
                        with socket.create_connection(addr, timeout=.1):
                            break
                    except OSError:
                        time.sleep(.05)
                else:
                    raise RuntimeError('Server startup timed out')
                check_navigation('http://' + host + '/aivisiory')
            finally:
                server.terminate()
    finally:
        subprocess.run(fixture + ['clean'], check=True)


if __name__ == '__main__':
    main()
