<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Input;

/** One excerpt per external page, at the snapshot time. No provider calls. */
final class PublicationEvidence {
    public static function measure(mixed $input,array $snapshot,callable $add):void {
        if(!is_array($input)||array_diff(array_keys($input),['brand','competitor_url','pages']))throw new \InvalidArgumentException('INVALID_PUBLICATIONS');
        $brand=Input::text($input['brand']??null,120);
        if(!preg_match('/[\pL\pN]/u',$brand))throw new \InvalidArgumentException('INVALID_BRAND');
        $pattern='~(?<![\pL\pM\pN_])'.preg_quote(Input::key($brand),'~').'(?![\pL\pM\pN_])~u';
        $host=static fn(string $url)=>rtrim(strtolower((string)parse_url($url,PHP_URL_HOST)),'.');
        $target=$snapshot['target_url'];
        $competitor=isset($input['competitor_url'])?Input::url($input['competitor_url']):null;
        if($competitor&&$host($competitor)===$host($target))throw new \InvalidArgumentException('INVALID_COMPETITOR');
        $links=array_fill_keys(array_column($snapshot['links'],'source_url'),true);
        $sources=$mentions=$editorial=$rivals=$opportunities=$citations=$hosts=[];
        $knownPR=$knownRival=$knownLink=$unknown=$linked=0;
        foreach(Input::rows($input['pages']??null,100) as $page){
            if(array_diff(array_keys($page),['source_url','excerpt','editorial','author','target_link','competitor_link']))throw new \InvalidArgumentException('INVALID_PUBLICATION_FIELD');
            $url=Input::url($page['source_url']??null);
            $domain=$host($url);
            if($domain===$host($target)||($competitor&&$domain===$host($competitor))||isset($sources[$url]))throw new \InvalidArgumentException('INVALID_PUBLICATION_SOURCE');
            $excerpt=Input::text($page['excerpt']??null,1000);
            foreach(['editorial','target_link','competitor_link'] as $flag){
                if(isset($page[$flag])&&!is_bool($page[$flag]))throw new \InvalidArgumentException('INVALID_PUBLICATION_FLAG');
            }
            $author=isset($page['author'])?Input::text($page['author'],120):null;
            $own=$page['target_link']??null;
            if(isset($links[$url])&&$own===false)throw new \InvalidArgumentException('CONFLICTING_LINK');
            if(isset($links[$url]))$own=true;
            $pr=$page['editorial']??null;
            $rival=$page['competitor_link']??null;
            if($rival!==null&&!$competitor)throw new \InvalidArgumentException('MISSING_COMPETITOR');
            $sources[$url]=['excerpt'=>$excerpt,'editorial'=>$pr,'author'=>$author,'target_link'=>$own,'competitor_link'=>$rival];
            if($rival!==null)$knownRival++;
            if($rival)$rivals[]=$url;
            if(!preg_match($pattern,Input::key($excerpt)))continue;
            $mentions[]=$url;
            if($pr!==null)$knownPR++;
            if($pr)$editorial[]=$url;
            if($own===null)$unknown++;
            else{
                $knownLink++;
                if($own)$linked++;
                else $opportunities[]=$url;
            }
            if($pr&&$own&&$author!==null){
                $hosts[$domain]=true;
                $citations[]=$url;
            }
        }
        $scope=['target_url'=>$target,'observed_at'=>$snapshot['observed_at'],'brand'=>$brand];
        $limit='Imported excerpts and declarations only. No live verification, brand identity, endorsement, authority score or site-wide coverage inferred.';
        $add('F10',$scope+['publication_pages'=>count($sources),'brand_pages'=>count($mentions),
            'linked_mentions'=>$linked,'unknown_mentions'=>$unknown,'sources'=>$sources],(bool)$sources,$limit);
        $add('F11',$scope+['classified_mentions'=>$knownPR,'editorial_mentions'=>$knownPR?count($editorial):null,'urls'=>$editorial],$knownPR>0,$limit);
        $add('F12',$scope+['competitor_url'=>$competitor,'competitor_checked'=>$knownRival,'competitor_links'=>$knownRival?count($rivals):null,'urls'=>$rivals],$knownRival>0,$limit);
        $add('F13',$scope+['checked_mentions'=>$knownLink,'unlinked_mentions'=>$knownLink?count($opportunities):null,'urls'=>$opportunities],
            $knownLink>0,$limit,(bool)$opportunities);
        $add('F14',$scope+['attributed_pages'=>count($citations)?:null,'attributed_hosts'=>$hosts?count($hosts):null,'urls'=>$citations],
            (bool)$hosts,$limit.' Only declared editorial pages with a byline, brand match and target link. Distinct hostnames, not independent publishers.');
    }
}
