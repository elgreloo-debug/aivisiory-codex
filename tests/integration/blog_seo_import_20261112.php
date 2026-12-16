<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/BlogSeo.php';require_once __DIR__.'/../../src/BlogDraftImporter.php';
use AIVisiory\Blog\{BlogRepository as R,BlogDraftImporter as I};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);$f=new LargeDatasetFixture();$db=$f->db;$tag='seo-'.bin2hex(random_bytes(8));$n=0;
function importCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$a=['translation_group'=>$tag,'locale'=>'en','slug'=>$tag.'-en','title'=>'First title','meta_description'=>'A useful description','body_html'=>'<p>Original draft</p>','source_version'=>$tag,'status'=>'draft'];
try{
 $first=I::import($db,[$a]);$q=$db->prepare('SELECT * FROM blog_posts WHERE source_version=? ORDER BY id');$q->execute([$tag]);$before=$q->fetchAll(PDO::FETCH_ASSOC);$id=(int)$before[0]['id'];
 importCheck($first['inserted']===1&&$before[0]['published_at']===null&&$before[0]['editorial_status']==='draft','never publishes');
 $again=I::import($db,[$a]);$q->execute([$tag]);importCheck($q->fetchAll(PDO::FETCH_ASSOC)===$before&&$again['updated']===1,'identical import retains exact row and ID');
 $changed=$a;$changed['title']='Changed draft';I::import($db,[$changed]);importCheck((new R($db))->article('en',$a['slug'])===null,'draft stays private');
 // A valid change followed by an identity conflict must roll back the valid change too.
 $conflict=$a;$conflict['translation_group']=$tag.'-other';try{I::import($db,[$a,$conflict]);throw new LogicException('duplicate batch identity accepted');}catch(InvalidArgumentException $e){importCheck($e->getMessage()==='DUPLICATE_BLOG_DRAFT','same-file duplicates rejected before writes');}
 $other=$a;$other['translation_group']=$tag.'-second';$other['slug']=$tag.'-second';I::import($db,[$other]);$collision=$other;$collision['translation_group']=$tag.'-wrong';
 try{I::import($db,[$a,$collision]);throw new LogicException('identity collision accepted');}catch(DomainException $e){importCheck($e->getMessage()==='BLOG_IMPORT_IDENTITY_CONFLICT','cross-file identity collision rejected');}
 $q->execute([$tag]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);importCheck($rows[0]['title']==='Changed draft','earlier change rolled back on later conflict');
 $db->prepare("UPDATE blog_posts SET editorial_status='approved',published_at='2020-01-01 00:00:00' WHERE id=?")->execute([$id]);$q->execute([$tag]);$approved=$q->fetchAll(PDO::FETCH_ASSOC);$result=I::import($db,[$a]);$q->execute([$tag]);importCheck($q->fetchAll(PDO::FETCH_ASSOC)===$approved&&$result['preserved']===1,'approved row immutable to draft import');
 $r=new R($db);$langs=[['locale'=>'ru','slug'=>$tag.'-ru'],['locale'=>'uk','slug'=>$tag.'-ua']];foreach($langs as $t){$row=array_replace($a,$t);I::import($db,[$row]);}
 importCheck(count($r->translations($tag))===1,'unpublished translations excluded');
 $db->prepare("UPDATE blog_posts SET editorial_status='approved',published_at='2020-01-01 00:00:00' WHERE translation_group=? AND locale='ru'")->execute([$tag]);$db->prepare("UPDATE blog_posts SET editorial_status='approved',published_at='2099-01-01 00:00:00' WHERE translation_group=? AND locale='uk'")->execute([$tag]);
 importCheck(array_column($r->translations($tag),'locale')===['en','ru'],'future translation excluded');
 importCheck(($r->article('en',$tag.'-en')['slug']??null)===$tag.'-en','valid published article remains visible');
 $visible=array_values(array_filter($r->sitemapPage(1),fn($v)=>str_starts_with($v['slug'],$tag)));importCheck(count($visible)===2,'sitemap contains only two published translations');
 $db->prepare("UPDATE blog_posts SET editorial_status='reviewed' WHERE translation_group=? AND locale='ru'")->execute([$tag]);$ru=array_replace($a,$langs[0]);importCheck(I::import($db,[$ru])['preserved']===1,'reviewed translation preserved');
 $db->prepare("UPDATE blog_posts SET slug=? WHERE id=?")->execute(['Uppercase-'.$tag,$id]);importCheck(array_filter($r->sitemapPage(1),fn($v)=>str_starts_with($v['slug'],'Uppercase-'.$tag))===[],'unroutable approved slug excluded');
 importCheck($r->article('en','uppercase-'.$tag)===null,'case-insensitive lookup must not expose an unroutable slug');
 importCheck($r->translations($tag)===[],'invalid slug excluded from locale navigation');
}finally{$db->prepare('DELETE FROM blog_posts WHERE source_version=?')->execute([$tag]);$f->cleanup();}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Disposable MySQL atomic draft import/identity conflicts and published translation/sitemap filtering; own fixtures removed']).PHP_EOL;
