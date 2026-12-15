<?php
foreach (['Text'=>'get formLabels errors recommendationLabels','MetricText'=>'labels','DatasetComparisonText'=>'get','BatchImportText'=>'dictionary','LargeDatasetText'=>'dictionary upload'] as $name=>$methods) {
 require_once getcwd().'/src/ServiceWorkbench/'.$name.'.php';
 $class='AIVisiory\\ServiceWorkbench\\'.$name;
 foreach(explode(' ',$methods) as $method) {
  $walk = static function ($a, $b, $path) use (&$walk) {
   foreach (array_diff_key($a, $b) as $key=>$_) echo "$path missing $key\n";
   foreach (array_diff_key($b, $a) as $key=>$_) echo "$path extra $key\n";
   foreach ($a as $key=>$value) if (isset($b[$key]) && is_array($value) && is_array($b[$key])) $walk($value,$b[$key],"$path.$key");
  };
  foreach(['ru','uk','ua'] as $lang) $walk($class::$method('en'),$class::$method($lang),"$name::$method/$lang");
 }
}
