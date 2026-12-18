<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,Store};
use AIVisiory\Seo\FactorPresentation;
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
function compactText(string $text):string{return preg_replace('/\s+/u','',$text);}
function snapshotAssert(bool $ok,string $context):void{if(!$ok)throw new RuntimeException($context);}
$url='https://large.example/new';
$f=null;
if(in_array('--mysql',$argv,true)){
    if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
    require_once __DIR__.'/support/LargeDatasetFixture.php';
    require_once __DIR__.'/../src/Security.php';
    $f=new LargeDatasetFixture();
}
try{
    if($f){
        $db=$f->db;
        $project=$f->projects[0];
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
        $urlId=(int)$db->lastInsertId();
    }
    foreach(['en','ru','ua'] as $lang)foreach([0,1] as $n){
        $head=$n?'<meta name="author" content="Jane">':'';
        $body=$n?'<p>One</p><ol><li><em>E</em></li></ol><blockquote>Q</blockquote><a href="/p">More details</a><a href="/p" rel="nofollow">click here</a><a href="https://other.example/">Other</a>':'<img src="img123.jpg"><img src="lamp.jpg" alt="">';
        $data=['html'=>"<html><head>$head<title>T</title></head><body><h1>X</h1>$body</body></html>"];
        if($f){
            $new=Store::save($db,$f->tenant,$f->user,$project,'page_seo',$data,bin2hex(random_bytes(16)),$lang,$urlId);
            $s=Store::get($db,$f->tenant,$f->user,$project,$new['report_id']);
        }else{
            $s=['id'=>7,'result'=>Executor::run('page_seo',$data,7,$lang,['url'=>$url]),'created_at'=>'2026-12-18 00:00:00'];
        }
        $checks=array_column($s['result']['checks'],null,'code');
        $html=compactText(html_entity_decode(strip_tags(View::render($s,$lang)),ENT_QUOTES,'UTF-8'));
        $tmp=tempnam(sys_get_temp_dir(),'snapshot');
        try{
            file_put_contents($tmp,Pdf::render($s,$lang));
            $pdf=compactText((string)shell_exec('pdftotext -raw '.escapeshellarg($tmp).' -'));
        }finally{unlink($tmp);}
        foreach([
            'A27'=>['supplied_page_internal_links'=>2*$n,'targets_fetched'=>false],
            'A28'=>['images_missing_alt_attribute'=>1-$n,'automated_issue_count'=>1-$n],
            'B18'=>['paragraphs'=>$n,'lists'=>$n,'list_items'=>$n,'tables'=>0,'emphasis_nodes'=>$n,'blockquote_nodes'=>$n],
            'D05'=>['declared_author_count'=>$n],
            'E01'=>['internal_links'=>2*$n,'unique_internal_targets'=>$n,'internal_nofollow'=>$n,'generic_internal_anchors'=>$n,'empty_internal_anchors'=>0],
        ] as $id=>$expected){
            $c=FactorPresentation::check($checks[$id],$lang);
            $context="$lang $n $id";
            $review=in_array($id,$n?['E01']:['A28','D05'],true);
            snapshotAssert($c['source']==='HTML_ONLY'&&$c['status']===($review?'NEEDS_REVIEW':'OBSERVED'),$context.' status');
            foreach($expected as $key=>$value)snapshotAssert(($c['evidence'][$key]??null)===$value,"$context $key");
            foreach(['recommendation','limitation'] as $key){
                $text=compactText($c[$key]);
                snapshotAssert($text!==''&&($lang==='en'||preg_match('/\p{Cyrillic}/u',$text)),"$context $key translation");
                snapshotAssert(str_contains($html,$text),"$context $key HTML");
                snapshotAssert(str_contains($pdf,$text),"$context $key PDF");
            }
        }
        echo "PASS snapshot $lang case $n A27 A28 B18 D05 E01 HTML PDF\n";
    }
}finally{
    if($f){
        foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
        $f->cleanup();
    }
}
