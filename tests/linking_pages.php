<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../src/Google/LinkingPages.php';
require_once __DIR__.'/../src/Google/LinkSummary.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\Google\{LinkingPages,LinkSummary};
use AIVisiory\ServiceWorkbench\Executor;

(static function():void {
    $check=static function(bool $ok):void {
        if (!$ok) throw new RuntimeException('Unexpected linking page evidence');
    };
    $parse=static fn(array $files)=>LinkingPages::parse($files,'large.example');
    $reject=static function(array $files)use($parse):void {
        try { $parse($files); } catch (InvalidArgumentException) { return; }
        throw new RuntimeException('Accepted invalid linking pages');
    };
    $sample='large.example-More sample links-2026-12-31.csv';
    $latest='large.example-Latest links-2026-12-31.csv';
    $make=static fn(string $name,string $text)=>compact('name','text');
    foreach ([
        ['Linking page','Last crawled'],
        ['Страница со ссылками на ресурс','Последнее сканирование'],
        ['Сторінка з посиланням','Останнє сканування']
    ] as [$page,$date]) {
        $one=$make($sample,"\xef\xbb\xbf$page\r\nhttps://A.EXAMPLE:443/а б#top\r\n".
            "https://a.example/%D0%B0%20%D0%B1\r\nhttp://b.example/dir/../only\r\n");
        $two=$make($latest,"$page,$date\nhttps://a.example/%d0%b0%20%d0%b1,2026-12-13\n".
            "https://A.example/а б,2026-12-25\nhttps://a.example/а б,2026-12-16\n".
            "https://a.example/other?q=1,2026-12-22\n");
        $result=$parse([$one,$two]);
        $check($result===$parse([$two,$one]));
        $check($result['pages']===['https://a.example/%D0%B0%20%D0%B1'=>'2026-12-25',
            'https://a.example/other?q=1'=>'2026-12-22','http://b.example/only'=>null]);
        $check($result['hosts']===['a.example'=>2,'b.example'=>1] && $result['rows']===7 &&
            $result['overlap']===1 && $result['dated']===2);
        $single=$parse([$one]);
        $check($single['dated']===0 && $single['overlap']===0 && count($single['pages'])===2);
        $check($parse([$two])['overlap']===0);
        $reject([$one,$one]);
        $reject([$two,$two]);
    }
    $input=LinkSummary::input($result);
    $check(!str_contains(json_encode($input),'other?q=1'));
    $saved=Executor::run('backlinks',$input,1,'en');
    $check($saved['status']==='PARTIAL' && $saved['billing_status']==='NOT_BILLABLE'
        && $saved['metrics']['source_pages']===3 && $saved['metrics']['source_hosts']===2
        && !isset($saved['detail']['dataset_factor_observations']['F05']));
    $bad=$input;
    $bad['linking_pages']['top_hosts'][0]['pages']=3;
    foreach ([
        ['backlinks',$input,['url'=>'https://large.example/']],
        ['backlinks',['linking_pages'=>$input['linking_pages']],[]],
        ['gsc',$input,[]],['backlinks',$bad,[]],['backlinks',$input+['rows'=>[]],[]]
    ] as [$service,$data,$scope]) {
        try { Executor::run($service,$data,1,'en',$scope); }
        catch (InvalidArgumentException) { continue; }
        throw new RuntimeException('Expected rejection outside project link summary contract');
    }
    $prefix="Linking page\n";
    $row=$prefix."https://a.example/x\n";
    $file=$make($sample,$row);
    $reject([]);
    $reject([$one,$two,$file]);
    $reject([$make($latest,$row)]);
    $reject([$make($sample,"Linking page,Last crawled\nhttps://a.example/,2026-12-29\n")]);
    $reject([$make($sample,$prefix)]);
    $reject([$make($sample,"Wrong name\nhttps://a.example/\n")]);
    foreach (['sub.'.$sample,'x'.$sample,'../'.$sample,str_replace('large.example','large.example.invalid',$sample),
        $sample.'.txt',str_replace('12-31','02-30',$sample),'large.example.csv'] as $name) {
        $reject([$make($name,$row)]);
    }
    foreach (['file:///x','https://a.example@b.example/','https://a.example/invalid%ex',
        'https://bad host/path','https://a.example/x,extra',"https://a.example/x\0y",
        '"https://a.'."\n".'example/path"'] as $bad) {
        $reject([$make($sample,$prefix.$bad."\n")]);
    }
    foreach (['','2026-02-29','2027-01-01','2026-01'] as $bad)
        $reject([$make($latest,"Linking page,Last crawled\nhttps://a.example/,$bad\n")]);
    $international=$parse([$make($sample,$prefix."https://bücher.example/путь\n".
        "https://xn--bcher-kva.example/путь\n\"https://c.example/a \nb\"\n")]);
    $check($international['hosts']===['c.example'=>1,'xn--bcher-kva.example'=>1]
        && array_key_exists('https://c.example/a%20%0Ab',$international['pages']));
    $max=$prefix.str_repeat("https://a.example/\n",10000);
    $check($parse([$make($sample,$max)])['rows']===10000);
    $reject([$make($sample,$max."https://a.example/\n")]);
    echo "PASS linking pages RU/UK/EN, filename scope, IDN, dates, overlap, malformed and row limits\n";
})();
