<?php
declare(strict_types=1);
// Only public factor labels are sent to the interactive sample.
$demoLabels=[];
foreach(json_decode(file_get_contents(__DIR__.'/../../config/factors.json'),true,512,JSON_THROW_ON_ERROR) as $factor){
    $demoLabels[]=[$factor['ID'],$factor['Factor']];
}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory · Демонстрация</title>
<link rel="preload" as="font" href="/aivisiory/assets/fonts/inter/inter-cyrillic-wght-normal.woff2" type="font/woff2" crossorigin>
<link rel="preload" as="font" href="/aivisiory/assets/fonts/inter/inter-latin-wght-normal.woff2" type="font/woff2" crossorigin>
<link rel="icon" href="/aivisiory/assets/favicon.svg">
<script type="application/json" id="factor-labels"><?=json_encode($demoLabels,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_UNESCAPED_UNICODE)?></script>
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
<link rel="stylesheet" href="/aivisiory/assets/css/design-demo.css">
<link rel="stylesheet" href="/aivisiory/assets/css/demo-workspace.css">
<script defer src="/aivisiory/assets/js/demo-reports.js"></script>
<script defer src="/aivisiory/assets/js/design-demo.js"></script>
<script defer src="/aivisiory/assets/js/vision.js"></script>
</head><body class="design-demo"><main><noscript><h1>Пример отчёта AIVisiory</h1><p>Демонстрационные данные. Для просмотра включите JavaScript.</p></noscript></main></body></html>
