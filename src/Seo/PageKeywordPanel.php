<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Security\Security;

/** Per-page drafts and coverage. No external requests or ranking promises. */
final class PageKeywordPanel
{
    public static function respond(\PDO $db,int $tenant,int $user,int $project,int $urlId,string $host,string $lang):never
    {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            require_once __DIR__.'/PageKeywordStore.php';
            require_once __DIR__.'/PageKeywords.php';
            $mode=$_SERVER['HTTP_X_AIV_KEYWORD_VIEW']??'';
            $params=array_diff_key($_GET,array_flip(['project_id','url_id','lang','page_keywords']));
            if (!in_array($mode,['','compact','review','edit'],true)||($params&&$mode!=='review')||
                ($_SERVER['REQUEST_METHOD']==='POST'&&!in_array($mode,['','compact'],true))) {
                throw new \InvalidArgumentException('INVALID_FILTER');
            }
            if ($_SERVER['REQUEST_METHOD']==='GET'&&session_status()===PHP_SESSION_ACTIVE) session_write_close();
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                Security::requireCsrf($_POST['csrf']??null);
                if (isset($_POST['preview']) || $_FILES) {
                    PageKeywordStore::requirePage($db,$tenant,$user,$project,$urlId);
                    require_once __DIR__.'/KeywordImport.php';
                    try {
                        $preview=KeywordImport::upload($_POST,$_FILES,$host);
                        echo json_encode(['url_id'=>$urlId]+$preview,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                    } catch (\InvalidArgumentException $e) {
                        $reason=$e->getMessage();
                        http_response_code(422);
                        echo json_encode(['error'=>in_array($reason,['ENCODING','LIMIT','FORMAT'],true)?$reason:'INVALID']);
                    }
                    exit;
                }
                $revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                $terms=$_POST['terms']??null;
                if ($revision===false || !is_string($terms) || strlen($terms)>30000 ||
                    array_diff(array_keys($_POST),['revision','terms','csrf']) || $_FILES) {
                    throw new \InvalidArgumentException('INVALID_LIST');
                }
                $lines=preg_split('/\r\n?|\n/',trim($terms),-1,PREG_SPLIT_NO_EMPTY);
                $receipt=$_SERVER['HTTP_X_AIV_KEYWORD_SAVE']??null;
                if ($receipt!==null&&!preg_match('/^[a-f0-9]{32}$/D',$receipt)) {
                    throw new \InvalidArgumentException('INVALID_REQUEST');
                }
                $saved=PageKeywordStore::save($db,$tenant,$user,$project,$urlId,$revision,$lines);
            }
            if ($mode!=='') {
                $body=PageKeywordStore::panel($db,$tenant,$user,$project,$urlId,$lang,$mode,$params,$saved??null);
                if (isset($saved,$receipt)) $body['save_id']=$receipt;
                echo json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                exit;
            }
            $state=PageKeywordStore::read($db,$tenant,$user,$project,$urlId);
            if (isset($saved) && $state['revision']!==$saved) throw new \RuntimeException('KEYWORDS_CONFLICT');
            $result=PageKeywords::analyze($state['url'],$state['fields'],$state['keywords'],$state['queries']);
            echo json_encode(['url_id'=>$urlId,'revision'=>$state['revision']]+$result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $error) {
            $code=$error->getMessage()==='KEYWORDS_CONFLICT'?409:($error instanceof \InvalidArgumentException?422:Security::errorCode($error));
            http_response_code($code);
            $failure=['error'=>true];
            // Locate only rejected lines. Never return private keywords in an error.
            if ($code===422&&isset($lines)&&in_array($error->getMessage(),['INVALID_KEYWORD','INVALID_KEYWORD_LIST'],true)) {
                $count=0;
                $prefix=substr($terms,0,strlen($terms)-strlen(ltrim($terms)));
                $offset=preg_match_all('/\r\n?|\n/',$prefix);
                foreach (preg_split('/\r\n?|\n/',trim($terms)) as $index=>$text) {
                    if ($text==='') continue;
                    if (++$count>PageKeywords::MAX_TERMS) {
                        $failure+=['line'=>$offset+$index+1,'reason'=>'limit'];
                        break;
                    }
                    try { PageKeywords::normalize([$text]); }
                    catch (\InvalidArgumentException) {
                        $failure+=['line'=>$offset+$index+1,'reason'=>'phrase'];
                        break;
                    }
                }
            }
            echo json_encode($failure,JSON_THROW_ON_ERROR);
        }
        exit;
    }

    public static function render(int $project,string $lang,string $csrf):void
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $e=static fn($value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<details id="page-keywords" data-project="<?=$project?>" data-lang="<?=$e($lang)?>">
<summary><?=$t('Ключевые слова страницы','Ключові слова сторінки','Page keywords')?> <span id="pk-count"></span></summary>
<div class="pk-layout">
<div class="pk-choices">
<p id="pk-url"></p>
<p><?=$t('Выберите подсказки или добавьте свои запросы. Список сохранится только для этой страницы.','Виберіть підказки або додайте свої запити. Список збережеться лише для цієї сторінки.','Choose suggestions or add your own queries. Your list stays with this page.')?></p>
<p role="status" id="pk-status" aria-live="polite"></p>
<div id="pk-suggestions"></div>
<div id="pk-upload">
<label class="pk-browse">
<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3m-5 5 5-5 5 5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/></svg>
<?=$t('Загрузить из файла','Завантажити з файлу','Import from file')?>
<input id="pk-file" type="file" accept=".txt,.csv,.tsv,.xlsx,.zip" aria-describedby="pk-file-help" disabled>
</label>
<small id="pk-file-help">TXT · CSV · TSV · XLSX · Search Console ZIP · <?=$t('до 2 МБ','до 2 МБ','up to 2 MB')?></small>
<p id="pk-file-status" role="status" aria-live="polite"></p>
</div>
</div>
<form id="pk-form" method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<div id="pk-collapsed" hidden>
<p><?=$t('Для правок откройте весь список. Поиск ниже работает по сохранённым фразам.',
'Для змін відкрийте весь список. Пошук нижче працює за збереженими фразами.',
'Open the full list to edit it. Search below covers your saved phrases.')?></p>

</div>
<label for="pk-terms"><?=$t('Мои ключевые слова','Мої ключові слова','My keywords')?></label>
<small id="pk-limit"><?=$t('До 50 фраз по 120 символов. Каждая с новой строки.','Одна фраза в рядку. До 50 фраз по 120 символів кожна.','One phrase per line. Up to 50 phrases of 120 characters each.')?></small>
<textarea id="pk-terms" rows="4" autocomplete="off" aria-describedby="pk-limit" disabled></textarea>
<div class="line">
<button id="pk-edit" type="button" hidden aria-controls="pk-terms">
<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 20h8M16 4l4 4M3 21l5-1L21 7a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
<?=$t('Изменить список','Змінити список','Edit full list')?></button>
<button type="submit" id="pk-save" disabled><?=$t('Сохранить и проверить','Зберегти й перевірити','Save and check')?></button>
<button type="button" id="pk-reload" class="secondary"><?=$t('Обновить','Оновити','Reload')?></button>
</div>
</form>
</div>
<div id="pk-preview" hidden>
<div class="pk-tools">
<label><?=$t('Столбец с фразами','Стовпець із фразами','Keyword column')?><select id="pk-column"></select></label>
<label><input id="pk-header" type="checkbox"> <?=$t('В первой строке заголовки','У першому рядку заголовки','First row contains headers')?></label>
</div>
<div class="pk-tools">
<input id="pk-find" type="search" aria-label="<?=$t('Найти фразу','Знайти фразу','Find a phrase')?>" placeholder="<?=$t('Найти фразу','Знайти фразу','Find a phrase')?>">
<button type="button" class="secondary" id="pk-toggle"></button>
</div>
<p id="pk-summary" role="status"></p>
<div id="pk-candidates"></div>
<div class="pk-pages">
<button type="button" id="pk-back" class="secondary"><?=$t('Назад','Назад','Previous')?></button>
<span id="pk-position"></span>
<button type="button" id="pk-next" class="secondary"><?=$t('Далее','Далі','Next')?></button>
</div>
<div class="pk-tools">
<button id="pk-append" type="button"><?=$t('Добавить в список','Додати до списку','Add to list')?></button>
<button id="pk-cancel" type="button" class="secondary"><?=$t('Отмена','Скасувати','Cancel')?></button>
</div>
<small><?=$t('Проверьте список и нажмите «Сохранить и проверить». Файл не сохраняется. В Excel читается первый лист без формул.',
'Перевірте список і натисніть «Зберегти й перевірити». Файл не зберігається. В Excel читається перший аркуш без формул.',
'Review the list, then choose “Save and check”. The file is discarded. Excel imports the first worksheet and skips formulas.')?></small>
</div>
<div id="pk-insights" hidden></div>
<div id="pk-results" hidden>
<div class="pk-review-tools">
<label for="pk-search"><?=$t('Проверка сохранённых фраз','Перевірка збережених фраз','Saved phrase checks')?></label>
<input type="search" id="pk-search" autocomplete="off" maxlength="100" aria-controls="pk-review"
 placeholder="<?=$t('Фраза или результат','Фраза або результат','Phrase or result')?>">
<span id="pk-matched" role="status" aria-live="polite"></span>
</div>
<div id="pk-review" tabindex="0"></div>
<div id="pk-review-note" role="status" aria-live="polite"></div>
<button type="button" id="pk-more" class="secondary" aria-controls="pk-review" hidden>
<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 9l7 7 7-7"/></svg>
<?=$t('Показать ещё','Показати ще','Show more')?></button>
</div>
<details class="av-help-note">
<summary><?=$t('Как проверяются фразы','Як перевіряються фрази','How phrases are checked')?></summary>
<p><?=$t('После анализа мы ищем фразы в заголовке вкладки, H1 и описании страницы. Если данных нет, повторите анализ. Наличие фразы само по себе не определяет позицию в поиске.',
'Після аналізу шукаємо фрази в заголовку вкладки, H1 та описі сторінки. Якщо даних немає, повторіть аналіз. Наявність фрази сама по собі не визначає позицію в пошуку.',
'After analysis, we look for the phrases in the page title, H1 and meta description. Run the analysis again if data is missing. A matching phrase alone does not determine search rank.')?></p>
</details>
</details>
<?php
    }
}
