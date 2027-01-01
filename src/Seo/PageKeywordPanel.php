<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Security\Security;

/** Per-page drafts and coverage. No external requests or ranking promises. */
final class PageKeywordPanel
{
    public static function respond(\PDO $db,int $tenant,int $user,int $project,int $urlId):never
    {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            require_once __DIR__.'/PageKeywordStore.php';
            require_once __DIR__.'/PageKeywords.php';
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                Security::requireCsrf($_POST['csrf']??null);
                $revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                $terms=$_POST['terms']??null;
                if ($revision===false || !is_string($terms) || strlen($terms)>30000 ||
                    array_diff(array_keys($_POST),['revision','terms','csrf']) || $_FILES) {
                    throw new \InvalidArgumentException('INVALID_LIST');
                }
                $lines=preg_split('/\r\n?|\n/',trim($terms),-1,PREG_SPLIT_NO_EMPTY);
                $saved=PageKeywordStore::save($db,$tenant,$user,$project,$urlId,$revision,$lines);
            }
            $state=PageKeywordStore::read($db,$tenant,$user,$project,$urlId);
            if (isset($saved) && $state['revision']!==$saved) throw new \RuntimeException('KEYWORDS_CONFLICT');
            $result=PageKeywords::analyze($state['url'],$state['fields'],$state['keywords'],$state['queries']);
            echo json_encode(['url_id'=>$urlId,'revision'=>$state['revision']]+$result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $error) {
            $code=$error->getMessage()==='KEYWORDS_CONFLICT'?409:($error instanceof \InvalidArgumentException?422:Security::errorCode($error));
            http_response_code($code);
            echo '{"error":true}';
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
</div>
<form id="pk-form" method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<label for="pk-terms"><?=$t('Мои ключевые слова','Мої ключові слова','My keywords')?></label>
<small id="pk-limit"><?=$t('До 50 фраз по 120 символов. Каждая с новой строки.','Одна фраза в рядку. До 50 фраз по 120 символів кожна.','One phrase per line. Up to 50 phrases of 120 characters each.')?></small>
<textarea id="pk-terms" rows="4" autocomplete="off" aria-describedby="pk-limit" disabled></textarea>
<div class="line">
<button type="submit" id="pk-save" disabled><?=$t('Сохранить и проверить','Зберегти й перевірити','Save and check')?></button>
<button type="button" id="pk-reload" class="secondary"><?=$t('Обновить','Оновити','Reload')?></button>
</div>
</form>
</div>
<div id="pk-insights" hidden></div>
<div id="pk-review" tabindex="0"></div>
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
