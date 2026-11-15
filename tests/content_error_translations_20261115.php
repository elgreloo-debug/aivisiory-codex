<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Text.php';
use AIVisiory\ServiceWorkbench\Text;
$n=0;foreach(['en','ru','uk','ua'] as $lang){$t=Text::errors($lang);foreach(['invalid_content_context','invalid_source_timezone','invalid_history'] as $key){if(!is_string($t[$key]??null)||trim($t[$key])===''||preg_match('/^INVALID_/',$t[$key]))throw new RuntimeException('missing translation');$n++;}}
if(Text::errors('uk')!==Text::errors('ua'))throw new RuntimeException('alias drift');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'New error messages EN/RU/UK/UA nonempty,UA alias']).PHP_EOL;
