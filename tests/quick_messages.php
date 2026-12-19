<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Text;
require_once __DIR__.'/../src/ServiceWorkbench/Text.php';
// Guard user decisions and quantitative limits that must survive translation.
$anchors=[
    'csv_rows'=>['%s'],
    'file_encoding'=>['UTF-8','JSON','CSV'],
    'input_branch_mismatch'=>['content_context','JSON'],
    'invalid_history'=>['2','365','YYYY-MM-DD','date','value'],
    'invalid_source_context'=>['complete','sampled','true','false','null'],
    'invalid_source_timezone'=>['IANA'],
    'pending_memory_only'=>['HTTPS','localhost'],
    'native_event_conflict'=>['GA4','keyEvents','conversions'],
];
$semantic=[
    'file_size'=>['1 MiB','1 МиБ','1 МіБ'],
    'invalid_history'=>['without duplicates','без повторов','без повторів'],
    'pending_storage'=>['not sent','не отправлен','не надіслано'],
    'pending_reset_confirmation'=>['may have completed','могла завершиться','могла завершитися'],
    'native_event_conflict'=>['not added','не суммируются','не підсумовуються'],
    'unauthenticated'=>['Sign in','Войдите','Увійдіть'],
    'forbidden'=>['do not have access','Нет доступа','Немає доступу'],
];
foreach(['en','ru','ua'] as $i=>$lang){
    $messages=Text::errors($lang);
    foreach($anchors as $key=>$terms)foreach($terms as $term)
        if(!str_contains($messages[$key],$term))throw new RuntimeException("$lang $key missing $term");
    foreach($semantic as $key=>$terms)
        if(!str_contains($messages[$key],$terms[$i]))throw new RuntimeException("$lang $key changed meaning");
    foreach($messages as $key=>$text){
        if(preg_match('/<[^>]+>|SQLSTATE|Stack trace|\b[A-Z]+_[A-Z_]+\b/u',$text))
            throw new RuntimeException("$lang $key technical output");
    }
    echo "PASS $lang ".count($messages)." messages, ".count($anchors)." field and ".count($semantic)." meaning checks\n";
}
