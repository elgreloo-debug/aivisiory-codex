<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Crawl/HttpInspector.php';
require_once __DIR__.'/../src/Audit/DiagnosticReport.php';
use AIVisiory\Crawl\{RobotsPolicy as R,SitemapPolicy as S,UrlReference as U,HttpInspector,HttpTransport};
use AIVisiory\Audit\{CrawlEvidence as C,DiagnosticReport as D};
$n=0;
function ok(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;}
function rejects(callable $f,string $label):void{try{$f();}catch(Throwable $e){ok(true,$label);return;}ok(false,$label);}
$url='https://example.org/private/a';
foreach([
 ["User-agent: *\nDisallow: /private",$url,'DISALLOWED'],
 ["User-agent: *\nDisallow: /private\nAllow: /private",$url,'ALLOWED'],
 ["User-agent: *\nDisallow: /\nUser-agent: Googlebot\nDisallow:",$url,'ALLOWED'],
 ["User-agent: Googlebot\nDisallow: /private\nUser-agent: Googlebot\nAllow: /private/a",$url,'ALLOWED'],
 ["User-agent: googlebot\nDisallow: /Private",$url,'ALLOWED'],
 ["User-agent: *\nDisallow: /*?q=",'https://example.org/search?q=x','DISALLOWED'],
 ["User-agent: *\nDisallow: /a$",'https://example.org/ab','ALLOWED'],
 ["User-agent: *\nDisallow: /a$",'https://example.org/a','DISALLOWED'],
 ["User-agent: *\nDisallow: /%61",'https://example.org/a','DISALLOWED'],
 ["User-agent: *\nDisallow: /a%2fb",'https://example.org/a/b','ALLOWED'],
 ["User-agent: *\nDisallow: /a%2fb",'https://example.org/a%2Fb','DISALLOWED'],
 ["User-agent: *\nDisallow: /",'https://example.org/robots.txt','ALLOWED'],
] as [$body,$target,$want])ok(R::evaluate($body,$target)['decision']===$want,'REP '.$want.' '.$target);
ok(R::evaluate('',$url,'Googlebot',404)['decision']==='NO_RULES_HTTP_4XX','404 explicit');
ok(R::evaluate('',$url,'Googlebot',503)['decision']==='UNREACHABLE','503 not allowed');
ok(R::evaluate('<html>not robots</html>',$url)['warnings']===1,'HTML warns');
rejects(fn()=>R::evaluate(str_repeat('x',524289),$url),'robots bounded');
rejects(fn()=>R::evaluate("User-agent: *\nDisallow: /".str_repeat('*',33),$url),'wildcard bounded');
ok(U::resolve('https://example.org/a/b?q=old','../c?x=1#f')==='https://example.org/c?x=1','relative resolution');
ok(U::resolve('https://example.org/a?x=1','?x=2')==='https://example.org/a?x=2','query resolution');
rejects(fn()=>U::absolute('https://user:secret@example.org/'),'credentials');
$ns='http://www.sitemaps.org/schemas/sitemap/0.9';
$xml='<urlset xmlns="'.$ns.'"><url><loc>'.$url.'</loc><lastmod>2026-02-30</lastmod></url><url><loc>'.$url.'</loc></url><url><loc>https://other.org/</loc></url></urlset>';
$x=S::inspect($xml,$url);ok($x['listed']===true&&$x['duplicates']===1&&$x['foreign_hosts']===1&&$x['invalid_lastmod']===1,'XML counts');
ok(S::inspect('<urlset/>',$url)['status']==='INVALID','namespace required');
ok(S::inspect('<broken',$url)['status']==='INVALID','malformed XML');
ok(S::inspect('<sitemapindex xmlns="'.$ns.'"><sitemap><loc>https://example.org/child.xml</loc></sitemap></sitemapindex>',$url)['listed']===null,'index not recursively measured');
rejects(fn()=>S::inspect('<!DOCTYPE x [<!ENTITY x SYSTEM "file:///etc/passwd">]><urlset/>',$url),'XXE rejected');
$date='2026-10-23T10:00:00Z';$input=['robots'=>['status'=>200,'observed_at'=>$date,'body'=>"# PRIVATE_MARKER\nUser-agent: *\nDisallow: /private"],'sitemap'=>['status'=>200,'observed_at'=>$date,'body'=>$xml],'redirects'=>['observed_at'=>$date,'hops'=>[['url'=>$url,'status'=>302,'location'=>$url]]]];
$a=C::analyze($input,$url);ok(count($a['checks'])===7,'seven supplemental checks');
$by=array_column($a['checks'],null,'code');ok($by['ROBOTS_ACCESS']['status']==='ISSUE'&&$by['REDIRECT_LOOP']['status']==='ISSUE','blocking and loop issues');
ok(!str_contains(json_encode($a),'PRIVATE_MARKER'),'raw bodies absent');
$bad=$input;$bad['robots']['url']='https://other.org/robots.txt';rejects(fn()=>C::normalize($bad,$url),'origin validation');
$bad=$input;$bad['redirects']['hops'][]=['url'=>'https://example.org/unrelated','status'=>200];rejects(fn()=>C::normalize($bad,$url),'chain continuity');
foreach(['en','ru','ua'] as $lang){$r=D::build('<html><head><title>Test</title></head><body><h1>Test</h1></body></html>',$url,7,$lang,[], $input);ok(count($r['checks'])===46,'new report checks '.$lang);ok(!str_contains(json_encode($r),'PRIVATE_MARKER'),'report privacy '.$lang);}
final class CaptureFixture273 implements HttpTransport {
 public array $calls=[];public string $mode='redirect';
 public function get(string $url,int $maxBytes,int $timeoutMs):array{$this->calls[]=$url;$p=parse_url($url,PHP_URL_PATH);return ['url'=>$url,'status'=>$this->mode==='bad'?999:($p==='/start'?302:200),'headers'=>$p==='/start'?['location'=>[$this->mode==='private'?'http://127.0.0.1/admin':'/end']]:[],'body'=>'ok'];}
}
$t=new CaptureFixture273();$i=new HttpInspector($t);$r=$i->chain('https://example.org/start');ok($r['state']==='COMPLETE'&&count($t->calls)===2,'manual redirect');
$t=new CaptureFixture273();$t->mode='private';rejects(fn()=>(new HttpInspector($t))->chain('https://example.org/start'),'private hop blocked');ok(count($t->calls)===1,'private destination never transported');
$t=new CaptureFixture273();$t->mode='bad';rejects(fn()=>(new HttpInspector($t))->chain('https://example.org/end'),'invalid response status');
echo "PASS crawl policies v273: $n assertions (controlled component tests, no live HTTP)\n";
