<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\Catalog;
require_once __DIR__.'/../../src/ServiceWorkbench/Catalog.php';
require_once __DIR__.'/ServiceCases32.php';

function pdfPacketNames(string $profile):array {
    $names=[];
    if($profile==='catalog'){
        foreach(['en','ru','uk'] as $lang){
            foreach(Catalog::all() as $id=>$_)$names[]="$lang-$id.pdf";
        }
        foreach(['en','ru','uk','ua'] as $lang){
            $names[]="$lang-a01.pdf";
            $names[]="$lang-graph.pdf";
        }
    }elseif($profile==='extra'){
        foreach(cases32() as $key=>$_){
            [$id,$mode]=explode('/',$key);
            if($mode==='base')continue;
            foreach(['en','ru','ua'] as $lang)$names[]="$lang-$id-$mode.pdf";
        }
    }else throw new RuntimeException('Unknown PDF packet');
    sort($names,SORT_STRING);
    return $names;
}

function pdfCheckPacket(string $profile,array $paths):void {
    $actual=array_map('basename',$paths);
    sort($actual,SORT_STRING);
    $expected=pdfPacketNames($profile);
    if($actual!==$expected){
        throw new RuntimeException("Invalid $profile PDF packet. Missing: ".implode(', ',array_diff($expected,$actual)).
            '. Unexpected: '.implode(', ',array_diff($actual,$expected)));
    }
}
