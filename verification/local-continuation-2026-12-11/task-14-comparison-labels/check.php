<?php
declare(strict_types=1);
require_once getcwd().'/src/ServiceWorkbench/DatasetComparisonView.php';
use AIVisiory\ServiceWorkbench\DatasetComparisonView;

foreach(['en'=>'Device','ru'=>'Устройство','ua'=>'Пристрій'] as $locale=>$device){
    $html=DatasetComparisonView::render($locale);
    if(!str_contains($html,'<option value="device">'.$device.' (GSC)</option>') ||
       !str_contains($html,$device.'<input name="filter_device"') ||
       !str_contains($html,'value="query,url,device,country"')){
        throw new RuntimeException('Invalid locale contract: '.$locale);
    }
}
echo "PASS 3 localized option and filter profiles\n";
