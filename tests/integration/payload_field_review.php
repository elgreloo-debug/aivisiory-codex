<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/PayloadFieldReview.php';
use AIVisiory\DataLifecycle\PayloadFieldReview as Review;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
function expectField(bool $test,string $label):void {
    if(!$test)throw new RuntimeException($label);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$table='payload_probe_'.bin2hex(random_bytes(6));
$canary='DEMO_'.bin2hex(random_bytes(10));
$created=false;
try {
    $before=Review::inspect($db);
    expectField(!$before['schema_review_required']&&$before['tables']===83&&$before['fields']===198,'schema baseline');
    expectField(array_sum($before['matched_by_group'])===198&&$before['matched_by_group']['restricted']===11,'review labels');
    $catalog=json_decode(file_get_contents(__DIR__.'/../../config/retention_payload_fields.json'),true,8,JSON_THROW_ON_ERROR);
    expectField($catalog['client_pagespeed_keys.sealed_key']===['varbinary','restricted']
        && $catalog['page_keywords.keywords_json']===['json','document']
        && $catalog['user_preferences.first_name']===['varchar','identity']
        && $catalog['user_preferences.last_name']===['varchar','identity'],'personal fields');
    $db->exec("CREATE TABLE `$table` (note VARCHAR(100), nested JSON, content BLOB) ENGINE=InnoDB");
    $created=true;
    $db->prepare("INSERT INTO `$table` VALUES(?, JSON_OBJECT('private',?), ?)")->execute([$canary,$canary,$canary]);
    $after=Review::inspect($db);
    expectField($after['schema_review_required']&&!$after['values_inspected']&&!$after['deletion_authorized'],'read only');
    expectField(count($after['changes'])===3&&array_unique(array_values($after['changes']))===['UNCLASSIFIED'],'unscoped additions');
    expectField(!str_contains(json_encode($after,JSON_THROW_ON_ERROR),$canary),'value disclosed');
    $child=proc_open([PHP_BINARY,'scripts/review_payload_fields.php'],[1=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    expectField(proc_close($child)===3&&json_decode($output,true,16,JSON_THROW_ON_ERROR)===$after,'CLI drift signal');
    $rows=$db->query("SELECT note, nested->>'$.private', content FROM `$table`")->fetch(PDO::FETCH_NUM);
    expectField($rows===[$canary,$canary,$canary],'values modified');
    $inventory=['read_only'=>true,'tables'=>[['table'=>'sample','payload_review_fields'=>['body'=>'longtext']]]];
    $drift=Review::compare($inventory,['sample.body'=>['text','free_text'],'sample.old'=>['varchar','resource']]);
    expectField($drift['changes']===['sample.body'=>'TYPE_CHANGED','sample.old'=>'NOT_PRESENT'],'changed and lost fields');
    try{
        Review::compare($inventory,['sample.body'=>['text','delete']]);
        throw new RuntimeException('unexpected label');
    }catch(InvalidArgumentException $e){expectField($e->getMessage()==='INVALID_FIELD_CATALOG','invalid group');}
    $db->exec("DROP TABLE `$table`");
    $created=false;
    expectField(Review::inspect($db)===$before,'recovery');
    echo "PASS 83 tables, 198 fields, unscoped JSON, text, binary, type change, removal and recovery\n";
} finally {
    if($created)$db->exec("DROP TABLE `$table`");
    $f->cleanup();
}
