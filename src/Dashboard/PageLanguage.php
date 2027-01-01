<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Ui\CheckScore;
require_once __DIR__.'/../Ui/CheckScore.php';

/** Supplemental review hints for the displayed URLs only. No effect on audit scores. */
final class PageLanguage
{
    private const ROUTE='~^/(ru|uk|ua|en)(?:-[a-z]{2})?(?=/|$)~i';

    private static function language(string $sample):?string
    {
        // Require distinct words, not repeated letters, names or a short navigation label.
        preg_match_all('/\p{Cyrillic}+/u',mb_strtolower($sample,'UTF-8'),$matches);
        if(count($matches[0])<10)return null;
        $words=array_unique($matches[0]);
        $uk=count(preg_grep('/[іїєґ]/u',$words));
        $ru=count(preg_grep('/[ыэёъ]/u',$words));
        if($uk>=4 && $ru===0)return 'uk';
        if($ru>=4 && $uk===0)return 'ru';
        return null;
    }

    public static function annotate(\PDO $db,int $tenant,int $project,array &$rows):void
    {
        $paths=[];
        $variants=[];
        foreach($rows as $row){
            if(!$row['check_id'])continue;
            $url=$row['url'];
            if(!preg_match('~^(https?://[^/]+)(/.*)$~D',$url,$parts))continue;
            $suffix=preg_replace(self::ROUTE,'',$parts[2]);
            foreach(['','/ru','/uk','/ua','/en','/ru-UA','/uk-UA','/ru-RU','/ru-ua','/uk-ua','/ru-ru'] as $prefix){
                $variant=$parts[1].$prefix.($suffix===''?'/':$suffix);
                $paths[$variant]=true;
                if($variant!==$url)$variants[$url][]=$variant;
            }
            $paths[$url]=true;
        }
        if(!$paths)return;
        // Indexed lookups include counterparts outside the current search, filter or page.
        $marks=implode(',',array_fill(0,count($paths),'UNHEX(SHA2(?,256))'));
        $ids=implode(',',array_map('intval',array_column($rows,'id')));
        $sql="SELECT pu.id,pu.url,c.id check_id,SHA2(s.visible_text,256) digest,
            IF(pu.id IN ($ids),LEFT(s.visible_text,12000),NULL) sample,
            IF(pu.id IN ($ids),c.report_json->>'$.canonical_factor_report.factors.N11.evidence.html_lang',NULL) declared_lang
            FROM project_urls pu ".CheckScore::LATEST."
            LEFT JOIN seo_page_text_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id
                AND s.captured_at>=c.checked_at AND CHAR_LENGTH(s.visible_text)>=40
            WHERE pu.tenant_id=? AND pu.project_id=? AND pu.url_hash IN ($marks)
            AND c.http_status BETWEEN 200 AND 299
            AND c.report_json->>'$.source'='LIVE_HTML' AND BINARY (c.report_json->>'$.url')=BINARY pu.url";
        $q=$db->prepare($sql);
        $q->execute([$tenant,$project,...array_keys($paths)]);
        $found=[];
        while($item=$q->fetch(\PDO::FETCH_ASSOC)){
            if(isset($paths[$item['url']]))$found[$item['url']]=$item;
        }
        foreach($rows as &$row){
            $item=$found[$row['url']]??null;
            if(!$item || (int)$item['check_id']!==(int)$row['check_id'])continue;
            // A copied page can still carry the old HTML tag. Prefer an explicit locale route.
            $path=parse_url($row['url'],PHP_URL_PATH);
            $tag=trim((string)$item['declared_lang']);
            $declared=preg_match('/^(ru|uk|en)(?:-[a-z0-9]{2,8})*$/iD',$tag,$language)?strtolower($language[1]):null;
            $expected=$declared;
            if(preg_match(self::ROUTE,$path,$match)){
                $expected=strtolower($match[1]);
                if($expected==='ua')$expected='uk';
                if($declared && $declared!==$expected){
                    $row['language_conflict']=['prefix'=>$match[0].'/','tag'=>$tag];
                }
            }
            // The declared language belongs to this check even when the text is short or unavailable.
            if($item['digest']===null)continue;
            if(in_array($expected,['ru','uk'],true)){
                $detected=self::language($item['sample']);
                if($detected && $detected!==$expected)$row['text_language']=$detected;
            }
            foreach($variants[$row['url']]??[] as $candidate){
                $peer=$found[$candidate]??null;
                if($peer && $item['digest']===$peer['digest']){
                    $row['duplicate']=['id'=>(int)$peer['id'],'url'=>$peer['url'],'check_id'=>(int)$peer['check_id']];
                    break;
                }
            }
        }
    }
}
