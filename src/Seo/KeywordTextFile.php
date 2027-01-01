<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use InvalidArgumentException;

/** Local, bounded text reader. Column meaning and phrase validation belong to the importer. */
final class KeywordTextFile
{
    private const BYTES=2000000;
    private const COLUMNS=32;
    private const ROWS=10001;
    private const CELLS=100000;

    private static function decode(string $path):string
    {
        if ($path==='' || str_contains($path,"\0") || str_contains($path,'://') || !is_file($path))
            throw new InvalidArgumentException('INVALID');
        $text=@file_get_contents($path,false,null,0,self::BYTES+1);
        if ($text===false) throw new InvalidArgumentException('INVALID');
        if (strlen($text)>self::BYTES) throw new InvalidArgumentException('LIMIT');
        if (str_starts_with($text,"\xEF\xBB\xBF")) {
            $text=substr($text,3);
        } elseif (str_starts_with($text,"\xFF\xFE") || str_starts_with($text,"\xFE\xFF")) {
            $encoding=$text[0]==="\xFF"?'UTF-16LE':'UTF-16BE';
            $text=substr($text,2);
            if (!mb_check_encoding($text,$encoding)) throw new InvalidArgumentException('ENCODING');
            $text=mb_convert_encoding($text,'UTF-8',$encoding);
        }
        if (str_contains($text,"\0") || !mb_check_encoding($text,'UTF-8'))
            throw new InvalidArgumentException('ENCODING');
        return $text;
    }

    /** Guess only the CSV separator, from unquoted separators in the first nonblank record. */
    private static function delimiter(string $text):string
    {
        $quoted=false;
        $counts=["\t"=>0,';'=>0,','=>0];
        $first=0;
        for ($i=0,$end=strlen($text); $i<$end; $i++) {
            $char=$text[$i];
            // A doubled quote toggles twice and leaves the enclosure unchanged.
            if ($char==='"') $quoted=!$quoted;
            elseif (!$quoted && isset($counts[$char])) $counts[$char]++;
            elseif (!$quoted && ($char==="\n" || $char==="\r")) {
                if (strspn($text," \t",$first,$i-$first)<$i-$first) break;
                $first=$i+1;
                $counts["\t"]=0;
            }
        }
        $max=max($counts);
        return !$max?',':array_search($max,$counts,true);
    }

    /** @return list<list<string>> */
    public static function rows(string $path,string $extension):array
    {
        $extension=strtolower($extension);
        if (!in_array($extension,['txt','csv','tsv'],true)) throw new InvalidArgumentException('INVALID');
        $text=self::decode($path);
        $delimiter=match($extension){'txt'=>null,'tsv'=>"\t",'csv'=>self::delimiter($text)};
        $breaks=$delimiter===null?"\r\n":"\r\n\"".$delimiter;
        $rows=[];
        $cells=0;
        $length=strlen($text);
        for ($i=0; $i<$length;) {
            if ($text[$i]==="\r" || $text[$i]==="\n") {
                $i+=strspn($text,"\r\n",$i);
                continue;
            }
            $row=[];
            $nonempty=false;
            do {
                if (count($row)>=self::COLUMNS) throw new InvalidArgumentException('LIMIT');
                if ($delimiter!==null && ($text[$i]??null)==='"') {
                    $start=++$i;
                    do {
                        $close=strpos($text,'"',$i);
                        if ($close===false) throw new InvalidArgumentException('INVALID');
                        $i=$close+1;
                        if (($text[$i]??null)!=='"') break;
                        $i++;
                    } while (true);
                    $value=str_replace('""','"',substr($text,$start,$close-$start));
                } else {
                    $size=strcspn($text,$breaks,$i);
                    $value=substr($text,$i,$size);
                    $i+=$size;
                }
                $row[]=$value;
                if (trim($value)!=='') $nonempty=true;
                $next=$text[$i]??null;
                if ($next===null || $next==="\r" || $next==="\n") break;
                if ($next!==$delimiter) throw new InvalidArgumentException('INVALID');
                $i++;
            } while (true);
            if (!$nonempty) continue;
            $cells+=count($row);
            if ($cells>self::CELLS || count($rows)>=self::ROWS) throw new InvalidArgumentException('LIMIT');
            if ($rows && count($row)!==count($rows[0])) throw new InvalidArgumentException('INVALID');
            $rows[]=$row;
        }
        if (!$rows) throw new InvalidArgumentException('INVALID');
        return $rows;
    }
}
