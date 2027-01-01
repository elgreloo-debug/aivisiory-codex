<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Seo/PageKeywords.php';
use AIVisiory\Seo\PageKeywords;

function keywordCheck(bool $ok,string $message):void
{
    if(!$ok)throw new RuntimeException($message);
}

function rejectKeywords(array $terms):void
{
    try {PageKeywords::normalize($terms);} catch(InvalidArgumentException){return;}
    throw new RuntimeException('Invalid keyword list accepted');
}

$terms=["  Підбір\u{00A0}за VIN ","підбір за vin",'ПАМ’ЯТЬ',"пам'ять",'','   ','Oil filter','C++','007'];
keywordCheck(PageKeywords::normalize($terms)===['Підбір за VIN','ПАМ’ЯТЬ','Oil filter','C++','007'],'Unicode spelling');
foreach([[null],[1],[[]],['one'=>'a'],["x\0y"],["x\ny"],["\xff"],['<img src=x>'],['javascript:alert(1)'],
    ["abc\u{202E}def"],['!!!'],[str_repeat('а',121)],array_fill(0,51,'a')] as $bad)rejectKeywords($bad);
keywordCheck(count(PageKeywords::normalize(array_map('strval',range(1,50))))===50,'Term count limit');
keywordCheck(PageKeywords::normalize([str_repeat('Ї',120)])===[str_repeat('Ї',120)],'Length counts characters');

$url='https://large.example/parts/motor-oil?secret=private#private';
$fields=[
    'title'=>'Oil filter | Автозапчастини оптом — Підбір за VIN',
    'h1'=>'Підбір за VIN',
    'description'=>"Моторні оливи. Пам'ять автомобіля. Купить запчасти",
    'headings'=>['Каталог товарів','Моторні оливи','Вхід','<script>alert(1)</script>','+1 234 567 890','mail@address.example']
];
$review=PageKeywords::analyze($url,$fields,$terms,['oil filter','запчастини для BMW','запчастини ДЛЯ bmw','<svg>','https://other.example/']);
keywordCheck($review['suggestions']===[
    ['term'=>'запчастини для BMW','source'=>'query'],
    ['term'=>'Автозапчастини оптом','source'=>'title'],
    ['term'=>'Моторні оливи','source'=>'description'],
    ['term'=>"Пам'ять автомобіля",'source'=>'description'],
    ['term'=>'Купить запчасти','source'=>'description'],
    ['term'=>'Каталог товарів','source'=>'heading']
],'Page-specific phrase evidence');
keywordCheck($review['keywords'][0]===['term'=>'Підбір за VIN','title'=>true,'h1'=>true,'description'=>false],'Phrase match');
keywordCheck($review['keywords'][1]['description']===true,'Ukrainian apostrophe');
keywordCheck($review['keywords'][2]['title']===true,'Case-insensitive literal match');
$review=PageKeywords::analyze($url,[
    'h1'=>'Товари — та послуги',
    'title'=>'Статті на блозі large.example',
    'description'=>'Магазин пропонує фільтри для авто, вантажівок. Shop offers air filters. Компания предлагает масляные фильтры.'
],[],['вход']);
keywordCheck(array_column($review['suggestions'],'term')===['вход','Товари — та послуги','фільтри для авто','air filters','масляные фильтры'],
    'Avoid template suffixes and sentence fragments, preserve real queries');
$review=PageKeywords::analyze($url,['title'=>'Carpet C++ метафора','h1'=>'   '],['car','C++','мета']);
keywordCheck(array_column($review['keywords'],'title')===[false,true,false],'Word boundaries and special symbols');
keywordCheck($review['keywords'][0]['description']===null&&$review['keywords'][0]['h1']===null,'Unavailable fields');
$review=PageKeywords::analyze($url,[],['engine']);
keywordCheck($review['suggestions']===[['term'=>'motor oil','source'=>'path']],'Fallback excludes private URL parts');
foreach(['','/index.html','/ru/','/12345678','/<script>','/abcdef0123456789','/foo%2Fsecret'] as $path)
    keywordCheck(PageKeywords::analyze('https://example.com'.$path,[],[])['suggestions']===[],'No invented phrases');
$review=PageKeywords::analyze($url,['h1'=>'Tea','headings'=>array_map(fn($i)=>"topic $i",range(0,200))],[],
    array_map(fn($i)=>"query $i",range(0,1500)));
keywordCheck(count($review['suggestions'])===16&&$review['suggestions'][8]===['term'=>'Tea','source'=>'h1'],'Bounded sources');
$groups=PageKeywords::analyze($url,[],['Air filters','Air filters shop','Tea','чай','зелений чай'])['groups'];
keywordCheck($groups===[['Air filters','Air filters shop'],['зелений чай','чай']],'Group related personal keywords only');
echo "PASS page keyword suggestions, literal RU/UK/EN review, privacy, limits and missing fields\n";
