<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/PilotLimits.php';
final class LargeDatasetText {
 public static function locale(mixed $lang):string{return $lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');}
 public static function dictionary(string $lang):array{static $d=null;$d??=json_decode(file_get_contents(__DIR__.'/../../config/large_dataset_text_20261106.json'),true,32,JSON_THROW_ON_ERROR);return $d[self::locale($lang)];}
 public static function upload(string $lang):array{
  $text=self::dictionary($lang)['upload'];if(PilotLimits::enabled())$text['upload_help']=$text['upload_help_pilot'];unset($text['upload_help_pilot']);return $text;
 }
 public static function rowLimitError(int $limit,string $lang):string{
  if(!in_array($limit,[10000,50000,1000000],true))throw new \InvalidArgumentException('INVALID_ROW_LIMIT');
  return match(self::locale($lang)){'ru'=>"В файле больше {$limit} строк. Уменьшите набор данных перед импортом.",'uk'=>"У файлі більше {$limit} рядків. Зменште набір даних перед імпортом.",default=>"The file contains more than {$limit} rows. Reduce the dataset before importing."};
 }
 public static function message(string $code,string $lang):string{
  if($code==='OVERLAPPING_GSC_ROWS')return match(self::locale($lang)){
   'ru'=>'Итоги и разбивка по странам или устройствам пересекаются. Оставьте один уровень детализации для каждой даты, страницы и запроса.',
   'uk'=>'Підсумки та розподіл за країнами або пристроями перетинаються. Залиште один рівень деталізації для кожної дати, сторінки та запиту.',
   default=>'Country or device totals overlap with a breakdown. Keep one level of detail per date, page and query.',
  };
  if($code==='GSC_REIMPORT_REQUIRED')return match(self::locale($lang)){
   'ru'=>'Этот импорт начат в предыдущей версии. Отмените его и загрузите файл заново.',
   'uk'=>'Цей імпорт розпочато в попередній версії. Скасуйте його й завантажте файл ще раз.',
   default=>'This import started in an older version. Cancel it and upload the file again.',
  };
  if($code==='INVALID_NATIVE_RESPONSE')return match(self::locale($lang)){
   'ru'=>'В ответе Google есть ошибка или неверные поля. Сохраните новую выгрузку с данными и повторите импорт.',
   'uk'=>'Відповідь Google містить помилку або некоректні поля. Збережіть нову вибірку з даними й повторіть імпорт.',
   default=>'The Google response contains an error or invalid fields. Save a fresh export with data and retry the import.',
  };
  if(in_array($code,['RAW_SOURCE_REQUIRED','INVALID_SOURCE_HEADER','SOURCE_STORAGE_UNAVAILABLE','LARGE_SOURCE_CHANGED'],true))return match(self::locale($lang)){'ru'=>'Загрузите исходный файл повторно. Для старого незавершённого импорта сначала выполните отмену. При нехватке места обратитесь в поддержку.','uk'=>'Завантажте вихідний файл повторно. Для старого незавершеного імпорту спочатку виконайте скасування. За нестачі місця зверніться до підтримки.',default=>'Upload the original file again. Discard an older unfinished import first. Contact support if storage is unavailable.'};
  if($code==='PILOT_SOURCE_FILE_LIMIT')return match(self::locale($lang)){'ru'=>'Исходный файл превышает пилотный лимит 16 MiB. Уменьшите файл и повторите импорт.','uk'=>'Вихідний файл перевищує пілотний ліміт 16 MiB. Зменште файл і повторіть імпорт.',default=>'The source file exceeds the pilot limit of 16 MiB. Reduce the file and import again.'};
  $map=['PILOT_ROW_LIMIT'=>'limit','NATIVE_EVENT_METRIC_CONFLICT'=>'native_event_conflict','IMPORT_TOTAL_LIMIT'=>'limit','IMPORT_CHUNK_LIMIT'=>'limit','NATIVE_FILE_INCOMPLETE'=>'incomplete','NATIVE_MANIFEST_MISMATCH'=>'conflict','NATIVE_ROW_COUNT_MISMATCH'=>'conflict','NATIVE_TIMEZONE_MISMATCH'=>'period','NATIVE_PROPERTY_URL_MISMATCH'=>'rows','NATIVE_CHUNK_REQUIRED'=>'rows','NATIVE_MANIFEST_REQUIRED'=>'rows','UNAUTHENTICATED'=>'auth','SESSION_EXPIRED'=>'auth','FORBIDDEN'=>'forbidden','CSRF_INVALID'=>'csrf','NOT_FOUND'=>'not_found','LARGE_DATASET_NOT_FOUND'=>'not_found','LARGE_DATASET_DISABLED'=>'not_found','LARGE_USER_QUOTA'=>'quota','LARGE_ACTIVE_QUOTA'=>'active','REQUEST_TOO_LARGE'=>'limit','LARGE_TOTAL_LIMIT'=>'limit','LARGE_CHUNK_LIMIT'=>'limit','INPUT_TOO_LARGE'=>'limit','INPUT_DEPTH'=>'limit','INVALID_DATASET_CURSOR'=>'cursor','INVALID_DATASET_INTEGER'=>'cursor','INVALID_DATASET_DIMENSION'=>'dimension','LARGE_REPLAY_CONFLICT'=>'conflict','LARGE_SEQUENCE_CONFLICT'=>'conflict','LARGE_COMPLETION_MISMATCH'=>'conflict','DUPLICATE_LARGE_ROW'=>'duplicate','DUPLICATE_GSC_ROW'=>'duplicate','DUPLICATE_GA4_ROW'=>'duplicate','LARGE_INCOMPLETE'=>'incomplete','LARGE_NOT_OPEN'=>'closed','CONFIRMATION_REQUIRED'=>'confirmation','LEGAL_HOLD'=>'hold','INVALID_DATE'=>'period','INVALID_PERIOD'=>'period','ROW_OUTSIDE_PERIOD'=>'period','INVALID_CURRENCY'=>'currency','MIXED_CSV_CURRENCIES'=>'currency','SECRET_FIELD_NOT_ALLOWED'=>'secret','INVALID_ROWS'=>'rows','INVALID_ROW'=>'rows','UNKNOWN_IMPORT_COLUMNS'=>'rows','INVALID_METRIC'=>'numeric','INVALID_INTEGER'=>'numeric','INVALID_ATTRIBUTED_COUNT'=>'numeric','ATTRIBUTION_PRECISION_LOSS'=>'numeric','ATTRIBUTION_TOTAL_TOO_LARGE'=>'numeric','IMPORT_TOTAL_TOO_LARGE'=>'numeric','SERVICE_UNAVAILABLE'=>'unavailable'];
  return self::dictionary($lang)['errors'][$map[$code]??'body'];
 }
}
