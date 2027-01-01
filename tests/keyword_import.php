<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
use AIVisiory\Seo\KeywordImport;
require_once __DIR__.'/../src/Seo/KeywordImport.php';

(static function():void {
    $path=tempnam(sys_get_temp_dir(),'keyword-preview-');
    if ($path===false) throw new RuntimeException('Cannot create import fixture');
    $check=static function(bool $ok,string $case):void {
        if (!$ok) throw new RuntimeException($case);
    };
    $write=static function(string $body)use($path,$check):void {
        $check(file_put_contents($path,$body)===strlen($body),'write fixture');
        clearstatcache(true,$path);
    };
    $archive=static function(array $entries)use($path,$check):void {
        $zip=new ZipArchive();
        $check($zip->open($path,ZipArchive::OVERWRITE)===true,'open fixture archive');
        foreach ($entries as $name=>$text) $check($zip->addFromString($name,$text),'add fixture entry');
        $check($zip->close(),'close fixture archive');
        clearstatcache(true,$path);
    };
    $read=static fn(string $ext='csv',?int $column=null,?bool $header=null,string $host='large.example')=>
        KeywordImport::preview($path,'keywords.'.$ext,$column,$header,$host);
    $reject=static function(callable $call,?string $code=null)use($check):void {
        try { $call(); } catch (InvalidArgumentException $e) {
            $check($code===null || $e->getMessage()===$code,'expected '.$code.', got '.$e->getMessage());
            return;
        }
        throw new RuntimeException('Accepted invalid keyword preview');
    };
    try {
        foreach (['Ключевые слова','Пошуковий запит','SEARCH_QUERY'] as $heading) {
            $write("\xef\xbb\xbfSource;".$heading.";Rank\nsource-only;Чай  зелений;12\nother;ЧАЙ зелений;6\n".
                "other;пам’ять;5\nother;ПАМ'ЯТЬ;4\nother;007;2\nother;7;1\n");
            $auto=$read('CSV');
            $check($auto['column']===1 && $auto['header']===true && $auto['project_queries']===false,'automatic header');
            $check($auto['terms']===['Чай зелений','пам’ять','007','7'] && $auto['duplicates']===2
                && $auto['invalid']===0 && !str_contains(json_encode($auto),'source-only'),'stable Unicode and numeric terms');
            $manual=$read('csv',2,true);
            $check($manual['terms']===['12','6','5','4','2','1'] && $manual['column']===2,'manual column');
            $check($read('csv',1,false)['terms'][0]===$heading,'keep first row on request');
            foreach ([-1,3] as $index) $reject(fn()=>$read('csv',$index),'INVALID');
        }
        $write("Title\tCustom\np1\tBlack tea\np2\t\"Green, tea\"\n");
        $check($read('tsv')['columns']===['',''],'non-header row must not be echoed as labels');
        $check(!$read('tsv')['header'] && $read('tsv',1,true)['terms']===['Black tea','Green, tea'],'custom header and tab');
        $write("Keyword\nAir filter\nAir filter\n");
        $check($read('txt')['terms']===['Keyword','Air filter'] && !$read('txt')['header'],'literal text first line');
        $write("\xff\xfe".mb_convert_encoding("Volume,Query\n50,Підбір за VIN\n",'UTF-16LE','UTF-8'));
        $check($read()['terms']===['Підбір за VIN'],'UTF-16 CSV');
        $write("Query,=formula,user@example.org,<img>,https://example.org\n".
            "C++,1,2,3,4\n=1+2,1,2,3,4\n+123,1,2,3,4\n-1,1,2,3,4\nx@y.com,1,2,3,4\n".
            "https://example.org,1,2,3,4\n<b>tea</b>,1,2,3,4\n\"two\nlines\",1,2,3,4\n,1,2,3,4\n".
            str_repeat('ї',121).",1,2,3,4\n".str_repeat('ї',120).",1,2,3,4\n");
        $preview=$read();
        $check($preview['terms']===['C++',str_repeat('ї',120)] && $preview['invalid']===9
            && $preview['duplicates']===0 && $preview['columns']===['Query','','','',''],'skip unsafe cells and header content');
        $write("keyword,clicks\n\"unclosed,1\n");
        $reject(fn()=>$read(),'INVALID');
        $write("query\n\xff");
        $reject(fn()=>$read(),'ENCODING');
        $write('');
        $reject(fn()=>$read(),'INVALID');
        $write("query\n".str_repeat("tea\n",10000));
        $preview=$read();
        $check($preview['terms']===['tea'] && $preview['duplicates']===9999,'header plus exactly 10,000 entries');
        $reject(fn()=>$read('csv',0,false),'LIMIT');
        $reject(fn()=>$read('txt'),'LIMIT');
        $reject(fn()=>$read('xls'),'FORMAT');
        $write(str_repeat("tea\n",intdiv(KeywordImport::BYTES,4)+1));
        $reject(fn()=>$read('txt'),'LIMIT');
        $archive(['xl/worksheets/sheet1.xml'=>'<worksheet><sheetData>'.
            '<row><c r="B1" t="inlineStr"><is><t>Запити</t></is></c></row>'.
            '<row><c r="A2"><v>12</v></c><c r="B2" t="inlineStr"><is><t>Мастило</t></is></c></row>'.
            '<row><c r="A3"><v>7</v></c><c r="B3"><f>2+3</f><v>5</v></c></row>'.
            '</sheetData></worksheet>']);
        $sheet=$read('xlsx');
        $check($sheet['terms']===['Мастило'] && $sheet['column']===1 && $sheet['invalid']===1,'sparse Excel sheet and formula');
        $reject(fn()=>$read('zip'));
        $metrics=',Clicks,Impressions,CTR,Position';
        $tables=[
            'Dates.csv'=>"Date$metrics\n2026-12-01,10,100,10%,5\n",
            'Pages.csv'=>"Top pages$metrics\nhttps://large.example/confidential,10,100,10%,5\n",
            'Queries.csv'=>"Top queries$metrics\ncar parts,1,10,10%,4\n007,1,100,1%,7\n".
                "CAR PARTS,4,200,2%,3\n=SUM(A1),2,400,0.5%,5\n"
        ];
        $archive($tables);
        $search=$read('zip');
        $check($search['terms']===['CAR PARTS','007'] && $search['project_queries']===true
            && $search['duplicates']===1 && $search['invalid']===1 && $search['column']===0
            && $search['header']===true && !str_contains(json_encode($search),'confidential'),
            'ZIP ranking by impressions, no association with disclosed pages');
        foreach (['','other.example','arge.example','large.example.invalid'] as $host)
            $reject(fn()=>$read('zip',null,null,$host));
        $reject(fn()=>$read('zip',0),'INVALID');
        $reject(fn()=>$read('zip',null,false),'INVALID');
        $archive(['Queries.csv'=>$tables['Queries.csv']]);
        $reject(fn()=>$read('zip'));
        $write('not an archive');
        $reject(fn()=>$read('zip'));
        echo "PASS keyword previews, localized columns, duplicates, invalid cells, upload limits, Excel and GSC scope\n";
    } finally {
        unlink($path);
    }
})();
