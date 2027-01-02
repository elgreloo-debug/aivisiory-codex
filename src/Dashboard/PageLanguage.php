<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

/** Supplemental review hints for the displayed URLs only. No effect on audit scores. */
final class PageLanguage
{
    private const ROUTE='~^/(ru|uk|ua|en)(?:-[a-z]{2})?(?=/|$)~i';

    private const PREFIXES=[
        '', '/ru', '/uk', '/ua', '/en',
        '/ru-UA', '/uk-UA', '/ru-RU', '/ru-ua', '/uk-ua', '/ru-ru',
        '/en-GB', '/en-US', '/en-UA', '/en-gb', '/en-us', '/en-ua'
    ];

    private static function language(string $sample):?string
    {
        // Require distinct words, not repeated letters, names or a short navigation label.
        $sample=mb_strtolower($sample,'UTF-8');
        $cyrillic=preg_match_all('/\p{Cyrillic}+/u',$sample,$matches);
        $latin=preg_match_all('/\b[a-z]+\b/u',$sample,$english);
        // A product list written in Latin script is not evidence of English prose.
        if($latin>=16 && $latin>=4*$cyrillic){
            $common=['the','and','with','for','are','this','that','you','your','our','from',
                'can','will','have','has','was','which','not','when','where','they','their','how'];
            if(count(array_intersect($common,$english[0]))>=6)return 'en';
        }
        if($cyrillic<10 || $cyrillic<2*$latin)return null;
        // The language selector is often the only translated part of a page.
        $words=array_diff(array_unique($matches[0]),['українська','русский']);
        // Common instructions can contain very few language-specific letters.
        // Count each distinctive word once, even if both rules match it.
        $uk=count(preg_grep('/[іїєґ]|^(?:щоб|якщо|або|також|його|отримати|замовити|замовлення|звернутися|послуги|умови|допомогу|можна)$/u',$words));
        $ru=count(preg_grep('/[ыэёъ]|^(?:если|когда|или|также|нет|его|получить|заказать|заказаться|услуги|условия|помощь|нужно|можно|сейчас|после|связаться|поддержки|укажите)$/u',$words));
        // Allow one opposing menu word only when the prose gives stronger evidence.
        if(($uk>=4 && $ru===0)||($uk>=7 && $ru===1))return 'uk';
        if(($ru>=4 && $uk===0)||($ru>=7 && $uk===1))return 'ru';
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
            // Compare language routes with either trailing-slash convention. Keep
            // the query literal so different product filters do not become peers.
            $boundary=strcspn($parts[2],'?#');
            $path=substr($parts[2],0,$boundary);
            $query=substr($parts[2],$boundary);
            $suffix=preg_replace(self::ROUTE,'',$path);
            $suffixes=[$suffix];
            if(!str_ends_with($suffix,'//')){
                $suffixes[]=str_ends_with($suffix,'/')?substr($suffix,0,-1):$suffix.'/';
            }
            foreach($suffixes as $tail){
                foreach(self::PREFIXES as $prefix){
                    if($prefix==='' && $tail==='')continue;
                    $variant=$parts[1].$prefix.$tail.$query;
                    $paths[$variant]=true;
                    if($variant!==$url)$variants[$url][]=$variant;
                }
            }
            $paths[$url]=true;
        }
        if(!$paths)return;
        // Indexed lookups include counterparts outside the current search, filter or page.
        $marks=implode(',',array_fill(0,count($paths),'UNHEX(SHA2(?,256))'));
        $ids=implode(',',array_map('intval',array_column($rows,'id')));
        // Snapshot writes can complete after a newer check or share its timestamp.
        // Only use matching text, including for peers outside the displayed page.
        $sql="SELECT pu.id,pu.url,c.id check_id,
            IF(s.url_id IS NULL,NULL,c.report_json->>'$.html_signals.content.text_sha256') digest,
            IF(pu.id IN ($ids),LEFT(s.visible_text,12000),NULL) sample,
            IF(pu.id IN ($ids),c.report_json->>'$.canonical_factor_report.factors.N11.evidence.html_lang',NULL) declared_lang
            FROM project_urls pu JOIN seo_page_checks c ON c.tenant_id=pu.tenant_id
                AND c.project_id=pu.project_id AND c.url_id=pu.id
                AND c.id=(SELECT last_check.id FROM seo_page_checks last_check FORCE INDEX (idx_seo_history_scope)
                    WHERE last_check.tenant_id=pu.tenant_id AND last_check.project_id=pu.project_id AND last_check.url_id=pu.id
                    ORDER BY last_check.id DESC LIMIT 1)
            LEFT JOIN seo_page_text_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id
                AND s.captured_at>=c.checked_at AND CHAR_LENGTH(s.visible_text)>=40
                AND BINARY SHA2(s.visible_text,256)=BINARY (c.report_json->>'$.html_signals.content.text_sha256')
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
            if(in_array($expected,['ru','uk','en'],true)){
                $detected=self::language($item['sample']);
                if($detected && $detected!==$expected){
                    $row['text_language']=$detected;
                    $row['expected_language']=$expected;
                }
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
