<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Analytics;
require_once __DIR__.'/../ServiceWorkbench/Analytics.php';

/** Literal phrase suggestions and coverage for one page, without inferred demand or rank. */
final class PageKeywords
{
    public const MAX_TERMS=50;
    public const MAX_LENGTH=120;
    private const MAX_SUGGESTIONS=16;
    private const NAVIGATION=[
        'home','menu','search','login','log in','sign in','contact us','read more','learn more',
        'главная','меню','поиск','вход','войти','контакты','подробнее','читать далее',
        'головна','пошук','вхід','увійти','контакти','докладніше','читати далі',
    ];

    private static function clean(string $text):string
    {
        if(class_exists(\Normalizer::class))$text=\Normalizer::normalize($text,\Normalizer::FORM_C)?:$text;
        return trim(preg_replace('/[\p{Z}\s]+/u',' ',$text));
    }

    public static function key(string $text):string
    {
        return mb_convert_case(strtr($text,['’'=>"'",'ʼ'=>"'",'‘'=>"'",'‐'=>'-','‑'=>'-']),MB_CASE_FOLD,'UTF-8');
    }

    private static function valid(string $term):bool
    {
        return mb_strlen($term,'UTF-8')<=self::MAX_LENGTH && preg_match('/[\p{L}\p{N}]/u',$term)
            && !preg_match('~[<>\p{C}]|://|(?:javascript|data|vbscript)\s*:~iu',$term);
    }

    /** @return list<string> First spelling wins. Empty lines from textareas are ignored. */
    public static function normalize(array $terms):array
    {
        if(!array_is_list($terms)||count($terms)>self::MAX_TERMS)throw new \InvalidArgumentException('INVALID_KEYWORD_LIST');
        $unique=[];
        foreach($terms as $term){
            if(!is_string($term)||strlen($term)>1024||!mb_check_encoding($term,'UTF-8')||preg_match('/[\r\n]/',$term))
                throw new \InvalidArgumentException('INVALID_KEYWORD');
            $term=self::clean($term);
            if($term==='')continue;
            if(!self::valid($term))throw new \InvalidArgumentException('INVALID_KEYWORD');
            $unique['k:'.self::key($term)]??=$term;
        }
        return array_values($unique);
    }

    private static function field(mixed $text):?string
    {
        if(!is_string($text)||strlen($text)>65536||!mb_check_encoding($text,'UTF-8')||strpbrk($text,"<>\0")!==false)return null;
        $text=self::clean($text);
        return $text===''?null:$text;
    }

    /** Refresh the checks without rebuilding suggestions and lexical clusters on every keystroke. */
    public static function coverage(array $keywords,array $fields):array
    {
        return self::review(self::normalize($keywords),$fields);
    }

    /** Match contiguous phrases at word boundaries, so e.g. "car" does not match "carpet". */
    private static function review(array $terms,array $fields):array
    {
        $texts=[];
        foreach(['title','h1','description'] as $name){
            $value=self::field($fields[$name]??null);
            $texts[$name]=$value===null?null:self::key($value);
        }
        $rows=[];
        foreach($terms as $term){
            $pattern='~(?<![\p{L}\p{M}\p{N}])'.preg_quote(self::key($term),'~').'(?![\p{L}\p{M}\p{N}])~u';
            $row=['term'=>$term];
            foreach($texts as $name=>$value)$row[$name]=$value===null?null:preg_match($pattern,$value)===1;
            $rows[]=$row;
        }
        return $rows;
    }

    private static function add(array &$found,array &$seen,string $term,string $source):void
    {
        if(count($found)>=self::MAX_SUGGESTIONS||!self::valid($term)||!preg_match('/\p{L}/u',$term)
            ||preg_match('~@|www\.|\d{7}|(?:\d[\s()-]*){9}~iu',$term))return;
        $key=self::key($term);
        if(isset($seen['k:'.$key])||($source!=='query'&&in_array($key,self::NAVIGATION,true)))return;
        $seen['k:'.$key]=true;
        $found[]=['term'=>$term,'source'=>$source];
    }

    private static function phrases(array &$found,array &$seen,mixed $value,string $source):void
    {
        $text=self::field($value);
        if($text===null||strlen($text)>4096||str_contains($text,'://'))return;
        // Keep connected clauses together. Drop site-wide blog suffixes and introductory sales copy.
        $split='/[|;!?•·]+|\s+[—–-]\s+(?!(?:and|or|та|або|и|или) )|[.,:]\s+/iu';
        foreach(preg_split($split,$text) as $part){
            $term=trim($part," .:!?");
            if(preg_match('~^(?:статті на блозі|статьи в блоге|articles on|blog posts on) \S+\.\S+$~iu',$term))continue;
            if($source==='heading'&&preg_match('~^(?:\(.+\)|(?:з яких|из которых|of which|на|из|from|on|and|or|та|або|и|или) .+)$~iuD',$term))continue;
            if($source==='description'){
                $term=preg_replace('/^.{1,65} (?:пропонує|предлагает|offers|sells) (?=\S+ \S+)/iu','',$term);
                if(!str_contains($term,' ')&&str_contains($text,','))continue;
            }
            // Prefer whole wording from the source. Do not cut a sentence mid-phrase.
            if(mb_strlen($term,'UTF-8')>90||substr_count($term,' ')>($source==='description'?5:8))continue;
            self::add($found,$seen,$term,$source);
            if(count($found)>=self::MAX_SUGGESTIONS)break;
        }
    }

    /** @param list<string> $queries Only queries already attributed to this exact URL. */
    public static function analyze(string $url,array $fields,array $keywords,array $queries=[]):array
    {
        $terms=self::normalize($keywords);
        $seen=$found=[];
        foreach($terms as $term)$seen['k:'.self::key($term)]=true;
        foreach(array_slice($queries,0,1000) as $query){
            $term=self::field($query);
            if($term!==null)self::add($found,$seen,$term,'query');
            if(count($found)>=8)break;
        }
        foreach(['h1','title','description'] as $source)self::phrases($found,$seen,$fields[$source]??null,$source);
        $headings=$fields['headings']??[];
        if(is_array($headings))foreach(array_slice($headings,0,100) as $heading){
            if(count($found)>=self::MAX_SUGGESTIONS)break;
            self::phrases($found,$seen,$heading,'heading');
        }
        if(!$found){
            // Only a readable public slug. Hostnames, query parameters and fragments are never terms.
            $path=parse_url($url,PHP_URL_PATH);
            if(is_string($path)){
                $slug=rawurldecode(basename(rtrim($path,'/')));
                $slug=preg_replace('/\.(?:x?html?|php|aspx?)$/iD','',$slug);
                if(preg_match('/^[\p{L}\p{M}\p{N}]+(?:[ _-]+[\p{L}\p{M}\p{N}]+){0,7}$/uD',$slug)
                    && !in_array(strtolower($slug),['index','default','ru','ua','uk','en'],true)
                    && !preg_match('/(?:[a-f0-9]{8,}|[a-z0-9]{24,})/i',$slug))
                    self::add($found,$seen,self::clean(str_replace(['-','_'],' ',$slug)),'path');
            }
        }
        $rows=array_map(static fn($term)=>['keyword'=>$term],$terms);
        $groups=[];
        if (count($rows)>1) {
            foreach (Analytics::clusterKeywords($rows)['clusters'] as $cluster)
                if (count($cluster['keywords'])>1) $groups[]=$cluster['keywords'];
        }
        return ['suggestions'=>$found,'keywords'=>self::review($terms,$fields),'groups'=>$groups];
    }
}
