<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/HtmlServiceInput.php';
use AIVisiory\ServiceWorkbench\HtmlServiceInput;
function checkMarkup(string $html,bool $valid,string $label):void{
    try{
        HtmlServiceInput::validate(['html'=>$html]);
    }catch(InvalidArgumentException $e){
        if(!$valid&&$e->getMessage()==='HTML_COMPLEXITY_LIMIT')return;
        throw new RuntimeException($label.' rejected: '.$e->getMessage());
    }
    if(!$valid)throw new RuntimeException($label.' bypassed the complexity limit');
}
$markers='<!--[--><!--]-->';
$dense=str_repeat('<b>x</b>',5000);
checkMarkup($dense,true,'exact markup bound');
checkMarkup($dense.'<hr>',false,'too many elements');
checkMarkup($dense.str_repeat($markers,5000),true,'bounded framework markers');
checkMarkup($dense.str_repeat($markers,5001),false,'combined hard ceiling');
checkMarkup(str_repeat($markers,5001),false,'comment flood');
checkMarkup($dense.'<!--'.str_repeat('a',17).'-->',false,'long comment');
checkMarkup($dense.'<!--<-->',false,'markup inside comment');
checkMarkup($dense.'<script>"<!--[-->"</script>',false,'comment-looking text');
checkMarkup(str_repeat('<div>',300).str_repeat($markers,4900).str_repeat('</div>',300),false,'excessive nesting');
echo "PASS 9 markup boundaries\n";
