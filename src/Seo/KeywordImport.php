<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/PageKeywords.php';

/** Stateless file preview. Return only the selected column, never persist the source file. */
final class KeywordImport
{
    public const BYTES=2000000;
    private const HEADERS=[
        'keyword','keywords','key phrase','keyphrase','query','queries','search query','search queries',
        'top queries','search term','search terms','phrase','keyword phrase','target keyword',
        'ключевое слово','ключевые слова','ключевая фраза','ключевые фразы','запрос','запросы',
        'поисковый запрос','поисковые запросы','популярные запросы','самые популярные запросы','фраза',
        'ключове слово','ключові слова','ключова фраза','ключові фрази','запит','запити',
        'пошуковий запит','пошукові запити','найпопулярніші запити','популярні запити'
    ];

    public static function upload(array $post,array $files,string $host):array
    {
        $file=$files['keyword_file']??null;
        if (($post['preview']??null)!=='1' || array_diff(array_keys($post),['csrf','preview','column','header'])
            || count($files)!==1 || !is_array($file)) throw new \InvalidArgumentException('INVALID');
        if (in_array($file['error']??null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))
            throw new \InvalidArgumentException('LIMIT');
        if (($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['name']??null)
            || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name']))
            throw new \InvalidArgumentException('INVALID');
        $column=$post['column']??null;
        $header=$post['header']??null;
        if (($column!==null && (!is_string($column)||!preg_match('/^(?:0|[1-9][0-9]?)$/D',$column))) ||
            !in_array($header,[null,'0','1'],true)) throw new \InvalidArgumentException('INVALID');
        return self::preview($file['tmp_name'],$file['name'],$column===null?null:(int)$column,
            $header===null?null:$header==='1',$host);
    }

    public static function preview(string $path,string $name,?int $column=null,?bool $header=null,string $host=''):array
    {
        if (!is_file($path)||!is_readable($path)||!filesize($path)) throw new \InvalidArgumentException('INVALID');
        if (filesize($path)>self::BYTES) throw new \InvalidArgumentException('LIMIT');
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if ($ext==='zip') {
            // A standard GSC archive contains project-wide queries. No URL association is implied.
            if ($host==='' || $column!==null || $header!==null) throw new \InvalidArgumentException('INVALID');
            require_once __DIR__.'/../Google/StandardExport.php';
            $report=\AIVisiory\Google\StandardExport::search($path,$host);
            $queries=$report['queries'];
            uasort($queries,static fn($a,$b)=>$b['impressions']<=>$a['impressions']);
            $rows=[['Query']];
            foreach ($queries as $query=>$_) $rows[]=[(string)$query];
        } elseif ($ext==='xlsx') {
            require_once __DIR__.'/KeywordWorkbook.php';
            $rows=KeywordWorkbook::rows($path);
        } elseif (in_array($ext,['txt','tsv','csv'],true)) {
            require_once __DIR__.'/KeywordTextFile.php';
            $rows=KeywordTextFile::rows($path,$ext);
        } else throw new \InvalidArgumentException('FORMAT');
        if (!$rows) throw new \InvalidArgumentException('INVALID');

        $width=0;
        foreach ($rows as $row) $width=max($width,count($row));
        if ($width<1 || $width>32) throw new \InvalidArgumentException('INVALID');
        $columns=[];
        $detected=null;
        for ($i=0;$i<$width;++$i) {
            $label=trim(preg_replace('/[\p{C}\p{Z}]+/u',' ',$rows[0][$i]??''));
            $key=mb_strtolower(str_replace('_',' ',$label),'UTF-8');
            if ($ext!=='txt' && $detected===null && in_array($key,self::HEADERS,true)) $detected=$i;
            $columns[]=preg_match('~[<>@]|://|^[=+\-]~u',$label)?'':mb_substr($label,0,60,'UTF-8');
        }
        $column??=$detected??0;
        $header??=$detected!==null;
        if (!$header) $columns=array_fill(0,$width,'');
        if ($column<0 || $column>=$width) throw new \InvalidArgumentException('INVALID');
        if (count($rows)-(int)$header>10000) throw new \InvalidArgumentException('LIMIT');
        $terms=$seen=[];
        $invalid=$duplicates=0;
        foreach ($rows as $i=>$row) {
            if ($i===0 && $header) continue;
            $cell=trim($row[$column]??'');
            // Never interpret a formula, a hyperlink or a cell containing several lines as a phrase.
            if ($cell==='' || preg_match('/^[\p{Z}\s]*[=+@-]/u',$cell) || str_contains($cell,'@')) {
                $invalid++;
                continue;
            }
            try {
                $term=PageKeywords::normalize([$cell])[0]??null;
            } catch (\InvalidArgumentException) { $term=null; }
            if ($term===null) { $invalid++;continue; }
            $key='k:'.PageKeywords::key($term);
            if (isset($seen[$key])) { $duplicates++;continue; }
            $seen[$key]=true;
            $terms[]=$term;
        }
        return compact('columns','column','header','terms','invalid','duplicates')+['project_queries'=>$ext==='zip'];
    }
}
