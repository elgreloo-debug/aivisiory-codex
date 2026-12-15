<?php
declare(strict_types=1);
require_once getcwd().'/src/ServiceWorkbench/PdfText.php';

use AIVisiory\ServiceWorkbench\PdfText;

$groups = array_fill(0, 26, ['ctr' => 0]);
foreach (['en'=>'Showing 25 of 26 groups','ru'=>'Показаны 25 групп из 26','ua'=>'Показано 25 груп із 26','uk'=>'Показано 25 груп із 26'] as $locale=>$expected) {
    $boundary = PdfText::evidence(['groups'=>array_slice($groups, 0, 25)], $locale);
    $over = PdfText::evidence(['groups'=>$groups], $locale);
    if (count($boundary) !== 25 || count($over) !== 26 || !str_starts_with($over[25], $expected)) {
        throw new RuntimeException('Incorrect PDF group limit message for '.$locale);
    }
}
echo "PASS PDF group limit message at 25 and 26 groups across EN/RU/UA/UK\n";
