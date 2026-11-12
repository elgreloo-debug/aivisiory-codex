<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/LargeDatasetText.php';
/** Public messages only; diagnostic codes remain stable for existing clients. */
final class BatchImportText {
 public static function locale(mixed $lang):string{return LargeDatasetText::locale($lang);}
 public static function dictionary(string $lang):array{
  $texts=[
   'en'=>['expired'=>'This temporary import has expired. Start a new import with the source file.','rate'=>'Too many import requests. Wait before trying again.','method'=>'Use a supported request method.'],
   'ru'=>['expired'=>'Срок временного импорта истёк. Начните новый импорт исходного файла.','rate'=>'Слишком много запросов импорта. Подождите перед повторной попыткой.','method'=>'Используйте поддерживаемый метод запроса.'],
   'uk'=>['expired'=>'Термін тимчасового імпорту минув. Почніть новий імпорт вихідного файлу.','rate'=>'Забагато запитів імпорту. Зачекайте перед повторною спробою.','method'=>'Використовуйте підтримуваний метод запиту.']
  ];return $texts[self::locale($lang)];
 }
 public static function message(string $code,string $lang):string{
  $special=['IMPORT_EXPIRED'=>'expired','RATE_LIMIT'=>'rate','IMPORT_RATE_LIMIT'=>'rate','METHOD_NOT_ALLOWED'=>'method'];
  if(isset($special[$code]))return self::dictionary($lang)[$special[$code]];
  $map=['IMPORT_NOT_FOUND'=>'NOT_FOUND','IMPORT_REPORT_REMOVED'=>'NOT_FOUND','IMPORT_REPORT_NOT_DELETABLE'=>'LARGE_NOT_OPEN','REPORT_TOO_LARGE'=>'LARGE_TOTAL_LIMIT','IMPORT_EMPTY'=>'INVALID_ROWS','IMPORT_ACTIVE_LIMIT'=>'LARGE_ACTIVE_QUOTA','IMPORT_REPLAY_CONFLICT'=>'LARGE_REPLAY_CONFLICT','IMPORT_SEQUENCE_CONFLICT'=>'LARGE_SEQUENCE_CONFLICT','IMPORT_COMPLETION_CONFLICT'=>'LARGE_COMPLETION_MISMATCH','IMPORT_METADATA_MISMATCH'=>'NATIVE_MANIFEST_MISMATCH','IMPORT_NOT_OPEN'=>'LARGE_NOT_OPEN','DUPLICATE_IMPORT_ROW'=>'DUPLICATE_LARGE_ROW'];
  return LargeDatasetText::message($map[$code]??$code,$lang);
 }
}
