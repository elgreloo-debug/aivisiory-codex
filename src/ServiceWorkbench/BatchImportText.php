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
 /** Localized, accessible error document; never render exception details. */
 public static function accessError(int $status,string $lang):string{
  $lang=self::locale($lang);$code=match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',405=>'METHOD_NOT_ALLOWED',422=>'INVALID_PROJECT',default=>'SERVICE_UNAVAILABLE'};
  $message=$code==='INVALID_PROJECT'?match($lang){'ru'=>'Выберите допустимый проект.','uk'=>'Виберіть допустимий проєкт.',default=>'Select a valid project.'}:self::message($code,$lang);
  $e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  return '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($message).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"></head><body class="cabinet-access"><main><header><strong>AIVisiory.com</strong></header><section class="card"><h1>'.$e($message).'</h1></section></main></body></html>';
 }
 public static function sourceFileError(int $bytes,string $lang):string{
  if(!in_array($bytes,[16777216,67108864],true))throw new \InvalidArgumentException('INVALID_SOURCE_FILE_LIMIT');
  $text=match(self::locale($lang)){'ru'=>'Исходный файл должен содержать от 1 байта до %d MiB.','uk'=>'Вихідний файл має містити від 1 байта до %d MiB.',default=>'The source file must contain 1 byte to %d MiB.'};return sprintf($text,intdiv($bytes,1048576));
 }
 public static function limitHint(int $rows,string $lang,int $sourceBytes=67108864):string{
  if($rows<1||$rows>50000)throw new \InvalidArgumentException('INVALID_IMPORT_ROW_LIMIT');
  if(!in_array($sourceBytes,[16777216,67108864],true))throw new \InvalidArgumentException('INVALID_SOURCE_FILE_LIMIT');$lang=self::locale($lang);$number=number_format($rows,0,'.',$lang==='en'?',':' ');
  $text=[
   'en'=>'Up to %s rows, %d MiB per source file, 32 MiB normalized data. Up to 500 rows per request. CSV and JSON above 16 MiB are streamed, including supplied Google JSON.',
   'ru'=>'До %s строк, %d MiB на исходный файл, 32 MiB нормализованных данных. До 500 строк в запросе. CSV и JSON свыше 16 MiB читаются потоком, включая предоставленный Google JSON.',
   'uk'=>'До %s рядків, %d MiB на вихідний файл, 32 MiB нормалізованих даних. До 500 рядків у запиті. CSV і JSON понад 16 MiB читаються потоком, включно з наданим Google JSON.'
  ];return sprintf($text[$lang],$number,intdiv($sourceBytes,1048576));
 }
}
