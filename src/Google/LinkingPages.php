<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/StandardExport.php';

/** Source URLs only. No requests, link verification, target or first-seen dates. */
final class LinkingPages
{
    private static function check(bool $ok): void
    {
        if (!$ok) throw new \InvalidArgumentException('INVALID_LINKING_PAGES');
    }

    private static function host(string $value): string
    {
        self::check($value!=='' && !preg_match('/[\x00-\x20\x7f\/\\\\@#?]/',$value));
        if (str_ends_with($value,'.')) $value=substr($value,0,-1);
        if (preg_match('/[^\x00-\x7f]/',$value)) {
            self::check(function_exists('idn_to_ascii'));
            $value=idn_to_ascii($value,IDNA_USE_STD3_RULES|IDNA_NONTRANSITIONAL_TO_ASCII,INTL_IDNA_VARIANT_UTS46);
            self::check($value!==false);
        }
        self::check(str_contains($value,'.') && !str_ends_with($value,'.') &&
            (bool)filter_var($value,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME));
        return strtolower($value);
    }

    private static function source(string $url): string
    {
        // A quoted GSC path may contain a literal line break. Retain its byte instead of
        // allowing parse_url to silently replace it with an underscore.
        if (str_contains($url,"\n")) {
            self::check((bool)preg_match('~^https?://[^/?#\n]+/[^?#]*\n[^?#]+(?:[?#][^\n]*)?$~iD',$url));
            $url=str_replace("\n",'%0A',$url);
        }
        self::check(strlen($url)<=2048 && !preg_match('/[\x00-\x1f\x7f\\\\<>"]|%(?![a-fA-F0-9]{2})/',$url));
        $parts=parse_url($url);
        self::check(is_array($parts) && isset($parts['host'],$parts['scheme']) &&
            in_array(strtolower($parts['scheme']),['http','https'],true) &&
            !isset($parts['user']) && !isset($parts['pass']) && ($parts['port']??1)>0);
        $host=self::host($parts['host']);
        $suffix=($parts['path']??'/').(isset($parts['query'])?'?'.$parts['query']:'');
        // Encode only raw spaces and UTF-8. Preserve escaped delimiters and query order.
        $suffix=preg_replace_callback('/[ \x80-\xff]+/',static fn($m)=>rawurlencode($m[0]),$suffix);
        $suffix=preg_replace_callback('/%[a-fA-F0-9]{2}/',static function($m){
            $char=rawurldecode($m[0]);
            return preg_match('/^[a-zA-Z0-9._~-]$/D',$char)?$char:strtoupper($m[0]);
        },$suffix);
        return Input::url(strtolower($parts['scheme']).'://'.$host.(isset($parts['port'])?':'.$parts['port']:'').$suffix);
    }

    private static function header(array $row,bool $latest): void
    {
        $last=match($row[0]??null) {
            'Linking page'=>'Last crawled',
            'Страница со ссылками на ресурс'=>'Последнее сканирование',
            'Сторінка з посиланням','Сторінка з посиланнями','Сторінка з посиланням на ресурс',
            'Сторінка з посиланнями на ресурс'=>'Останнє сканування',
            default=>null
        };
        self::check($last!==null && count($row)===($latest?2:1) && (!$latest || $row[1]===$last));
    }

    /** @param list<array{name:string,text:string}> $files */
    public static function parse(array $files,string $host): array
    {
        self::check(array_is_list($files) && count($files)>=1 && count($files)<=2);
        $host=self::host($host);
        $pages=$hosts=$types=$presence=[];
        $rows=$overlap=$dated=0;
        foreach ($files as $file) {
            self::check(is_string($file['name']??null) && is_string($file['text']??null) &&
                (bool)preg_match('/^(.+)-(More sample links|Latest links)-(\d{4}-\d{2}-\d{2})\.csv$/iD',$file['name'],$m));
            self::check(self::host($m[1])===$host);
            $exported=Input::date($m[3]);
            $latest=strtolower($m[2])==='latest links';
            $mask=$latest?2:1;
            self::check(!isset($types[$mask]));
            $types[$mask]=true;
            $count=0;
            foreach (StandardExport::rows($file['text']) as $index=>$row) {
                if (!$index) {
                    self::header($row,$latest);
                    continue;
                }
                self::check(++$count<=10000 && count($row)===($latest?2:1));
                $url=self::source($row[0]);
                $date=$latest?Input::date($row[1]):null;
                self::check($date===null || $date<=$exported);
                $before=$presence[$url]??0;
                if (!$before) {
                    $name=parse_url($url,PHP_URL_HOST);
                    $hosts[$name]=($hosts[$name]??0)+1;
                    $pages[$url]=null;
                } elseif ($before!==3 && $before!==$mask) {
                    $overlap++;
                }
                $presence[$url]=$before|$mask;
                if ($date!==null && $pages[$url]===null) $dated++;
                if ($date!==null && ($pages[$url]===null || $date>$pages[$url])) $pages[$url]=$date;
            }
            self::check($count>0);
            $rows+=$count;
        }
        ksort($hosts,SORT_STRING);
        arsort($hosts,SORT_NUMERIC);
        ksort($pages,SORT_STRING);
        arsort($pages,SORT_STRING);
        ksort($presence,SORT_STRING);
        return compact('pages','hosts','rows','overlap','dated','presence')+['project_host'=>$host];
    }
}
