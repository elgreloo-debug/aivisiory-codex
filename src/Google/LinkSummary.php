<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/../ServiceWorkbench/Input.php';

/** GSC source inventory is independent of observed source-target pairs. */
final class LinkSummary
{
    public static function input(array $links):array
    {
        $top=[];
        foreach (array_slice($links['hosts'],0,10,true) as $host=>$count) $top[]=['host'=>$host,'pages'=>$count];
        return ['linking_pages'=>[
            'source_pages'=>count($links['pages']),'source_hosts'=>count($links['hosts']),
            'shared_sources'=>$links['overlap'],'dated_sources'=>$links['dated'],
            'source_rows'=>$links['rows'],'top_hosts'=>$top
        ],'_input_origin'=>'USER_IMPORTED'];
    }

    public static function analyze(string $service,array $data,?string $url):array
    {
        $summary=$data['linking_pages']??null;
        if ($service!=='backlinks' || $url!==null || count($data)!==1 || !is_array($summary) || count($summary)!==6)
            throw new \InvalidArgumentException('INVALID_LINK_SUMMARY');
        $pages=Input::integer($summary['source_pages']??null,1,20000);
        $hosts=Input::integer($summary['source_hosts']??null,1,$pages);
        $rows=Input::integer($summary['source_rows']??null,$pages,20000);
        $dated=Input::integer($summary['dated_sources']??null,0,min(10000,$pages));
        Input::integer($summary['shared_sources']??null,0,min($dated,$rows-$pages,10000-($pages-$dated)));
        $top=Input::rows($summary['top_hosts']??null,10);
        $seen=[];$total=0;$previous=$pages;
        foreach($top as $row) {
            $host=$row['host']??null;
            if (!is_string($host) || count($row)!==2 || $host!==strtolower($host) ||
                !str_contains($host,'.') || !filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) || isset($seen[$host]))
                throw new \InvalidArgumentException('INVALID_SOURCE_HOST');
            $seen[$host]=true;
            $previous=Input::integer($row['pages']??null,1,$previous);
            $total+=$previous;
        }
        $other=$hosts-count($top);
        if (count($top)!==min(10,$hosts) || $total+$other>$pages || $total+$other*$previous<$pages)
            throw new \InvalidArgumentException('INVALID_HOST_TOTALS');
        unset($summary['top_hosts']);
        return ['metrics'=>$summary,'top_hosts'=>$top,'method'=>'GSC_LINKING_PAGES','sampled'=>true];
    }

    public static function note(string $lang):string
    {
        return match ($lang) {
            'ru'=>'Search Console показывает выборку страниц со ссылками на сайт. Целевые адреса и текст ссылок неизвестны. Дата сканирования не показывает, когда появилась ссылка.',
            'uk','ua'=>'Search Console показує вибірку сторінок із посиланнями на сайт. Цільові адреси й текст посилань невідомі. Дата сканування не показує, коли з’явилося посилання.',
            default=>'Search Console lists a sample of pages linking to the site. Link targets and anchor text are unknown. A crawl date does not tell you when a link appeared.'
        };
    }
}
