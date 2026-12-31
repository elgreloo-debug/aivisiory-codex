<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Seo\{HtmlEvidenceInput,HtmlTextEvidence};
require_once __DIR__.'/../Seo/HtmlEvidenceInput.php';
require_once __DIR__.'/../Seo/HtmlTextEvidence.php';
require_once __DIR__.'/Analytics.php';
require_once __DIR__.'/HtmlServiceInput.php';

/** Candidate wording from a static page. Never a measurement of search volume. */
final class HeadingPhrases
{
    public const VERSION='heading-phrases-v1';
    private const MAX_PHRASES=50;

    public static function analyze(array $data,string $url):array
    {
        HtmlEvidenceInput::validate($data['html'],$url);
        HtmlServiceInput::bindUrl('keyword_recommendations',$data,$url);
        HtmlServiceInput::validate(['html'=>$data['html']]);
        $doc=new \DOMDocument();
        $prior=libxml_use_internal_errors(true);
        try{
            $doc->loadHTML('<?xml encoding="UTF-8">'.$data['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        }finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
        $nodes=(new \DOMXPath($doc))->query('//head/title | //body//h1 | //body//h2 | //body//h3');
        if($nodes->length>2000)throw new \InvalidArgumentException('CONTENT_LIMIT_EXCEEDED');
        $rows=[];$sources=[];$clipped=false;
        foreach($nodes as $node){
            $tag=strtoupper($node->tagName);
            $text=$tag==='TITLE'?$node->textContent:HtmlTextEvidence::headingText($node,true);
            if(strlen($text)>4096){$clipped=true;continue;}
            foreach(preg_split('/[|;!?•·]+|\s+[—–-]\s+|,\s+/u',$text) as $part){
                $phrase=trim(preg_replace('/[\p{Z}\s]+/u',' ',$part)," .:!?");
                if(!preg_match('/\p{L}/u',$phrase)||preg_match('~@|://|[<>]|\d{7}~u',$phrase))continue;
                if(mb_strlen($phrase,'UTF-8')>100){$clipped=true;continue;}
                $key=Input::key($phrase);
                if(!isset($rows[$key])&&count($rows)>=self::MAX_PHRASES){$clipped=true;continue;}
                $rows[$key]??=['keyword'=>$phrase,'target_url'=>$url];
                $sources[$key][$tag]=true;
            }
        }
        $grouped=Analytics::clusterKeywords(array_values($rows));
        foreach($grouped['keywords'] as &$row)$row['headings']=array_keys($sources[Input::key($row['keyword'])]);
        unset($row);
        return $grouped+['method'=>self::VERSION,'truncated'=>$clipped];
    }

    public static function section(array $detail,string $lang):array
    {
        [$title,$limit,$guide,$none,$partial,$group]=match($lang){
            'ru'=>['Фразы из заголовков страницы','Источник — заголовок вкладки и видимые в HTML заголовки H1–H3. Частотность и конкуренция неизвестны.',
                'Проверьте, какие группы отвечают на один вопрос. Выберите точную формулировку для заголовка и сравните её с запросами в Search Console.',
                'Подходящих фраз в заголовках не найдено.','Часть текста пропущена из-за ограничения длины или количества фраз.','Группа'],
            'uk','ua'=>['Фрази із заголовків сторінки','Джерело — заголовок вкладки й видимі в HTML заголовки H1–H3. Частотність і конкуренція невідомі.',
                'Перевірте, які групи відповідають на одне запитання. Виберіть точне формулювання для заголовка й порівняйте його із запитами в Search Console.',
                'Придатних фраз у заголовках не знайдено.','Частину тексту пропущено через обмеження довжини або кількості фраз.','Група'],
            default=>['Page heading phrases','Based on the page title and H1–H3 headings visible in static HTML. Search volume and competition are unknown.',
                'Review which groups address the same question. Choose a precise heading and compare it with queries in Search Console.',
                'No eligible phrases found in the headings.','Some text exceeded the length or phrase count limit.','Group']
        };
        $lines=[$limit,empty($detail['keywords'])?$none:$guide];
        if($detail['truncated']??false)$lines[]=$partial;
        foreach($detail['keywords'] as $item){
            $lines[]=$group.' '.($item['cluster']+1).' · '.implode(', ',$item['headings']).' · '.$item['keyword'];
        }
        return compact('title','lines');
    }
}
