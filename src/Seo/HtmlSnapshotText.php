<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Explanations for supplied markup. Never imply a live crawl or verified indexing. */
final class HtmlSnapshotText
{
    private const TEXT = [
        'A24' => [
            ['Check JSON-LD syntax and required fields for each type.', 'Only local JSON-LD syntax and structure were checked. Search eligibility and live rendering are unknown.'],
            ['Проверьте синтаксис JSON-LD и обязательные поля каждого типа.', 'Проверены синтаксис и структура JSON-LD. Право на расширенные результаты и отображение на сайте не проверены.'],
            ['Перевірте синтаксис JSON-LD та обов’язкові поля кожного типу.', 'Перевірено синтаксис і структуру JSON-LD. Право на розширені результати та відображення на сайті не перевірено.'],
        ],
        'A27' => [
            ['Check internal link addresses and replace invalid targets.', 'Only links on this page were counted. Target responses, discovery and indexing are unknown.'],
            ['Проверьте адреса внутренних ссылок и исправьте ошибки.', 'Учтены ссылки одной страницы. Ответы целевых страниц, обход и индексация не проверены.'],
            ['Перевірте адреси внутрішніх посилань і виправте помилки.', 'Враховано посилання однієї сторінки. Відповіді цільових сторінок, обхід та індексацію не перевірено.'],
        ],
        'A28' => [
            ['Check text alternatives, field labels and accessible button names. Test with a keyboard and screen reader.', 'Only HTML signals were checked. Rendering, assistive technology, contrast and WCAG compliance require separate testing.'],
            ['Проверьте описания изображений, подписи полей и названия кнопок. Повторите проверку с клавиатурой и диктором.', 'Учтены только признаки в HTML. Отображение, работа диктора, контраст и соответствие WCAG требуют отдельной проверки.'],
            ['Перевірте описи зображень, підписи полів і назви кнопок. Повторіть перевірку з клавіатурою та читачем екрана.', 'Враховано лише ознаки в HTML. Відображення, робота читача екрана, контраст і відповідність WCAG потребують окремої перевірки.'],
        ],
        'B18' => [
            ['Check headings, paragraphs and lists against the structure of the text.', 'Counting HTML elements does not assess readability, quality or accessibility.'],
            ['Сверьте заголовки, абзацы и списки со структурой текста.', 'Количество элементов HTML не определяет удобство чтения, качество и доступность текста.'],
            ['Зіставте заголовки, абзаци та списки зі структурою тексту.', 'Кількість елементів HTML не визначає зручність читання, якість і доступність тексту.'],
        ],
        'D05' => [
            ['If authorship matters, name the author and link to their profile.', 'Only author declarations in HTML were counted. Identity and qualifications are unverified.'],
            ['Если авторство важно, укажите автора и дайте ссылку на его профиль.', 'Учтены сведения об авторе в HTML. Личность и квалификация автора не проверены.'],
            ['Якщо авторство важливе, вкажіть автора й додайте посилання на його профіль.', 'Враховано відомості про автора в HTML. Особу та кваліфікацію автора не перевірено.'],
        ],
        'E01' => [
            ['Check internal links for empty or vague labels and repeated targets.', 'Only the supplied page was checked. Crawl depth, orphan pages and site-wide linking are unknown.'],
            ['Проверьте внутренние ссылки без текста, неясные подписи и повторы адресов.', 'Проверена одна страница. Глубина обхода, изолированные страницы и связи всего сайта не определены.'],
            ['Перевірте внутрішні посилання без тексту, нечіткі підписи й повтори адрес.', 'Перевірено одну сторінку. Глибину обходу, ізольовані сторінки та зв’язки всього сайту не визначено.'],
        ],
        'I01' => [
            ['Check the viewport declaration, then test layout and zoom on real devices.', 'The viewport declaration alone cannot confirm a usable mobile layout.'],
            ['Проверьте настройку viewport, затем вёрстку и масштабирование на устройствах.', 'Одного объявления viewport недостаточно для оценки удобства мобильной версии.'],
            ['Перевірте налаштування viewport, а потім верстку та масштабування на пристроях.', 'Одного оголошення viewport недостатньо для оцінки зручності мобільної версії.'],
        ],
        'N15' => [
            ['Check canonical and hreflang targets and their reciprocal links.', 'Only local declarations were examined. Regional versions, return links and search engine choices are unknown.'],
            ['Сверьте адреса canonical и hreflang и проверьте обратные ссылки между версиями.', 'Учтена локальная разметка. Региональные страницы, обратные ссылки и выбор поисковой системы не проверены.'],
            ['Зіставте адреси canonical і hreflang та перевірте зворотні посилання між версіями.', 'Враховано локальну розмітку. Регіональні сторінки, зворотні посилання та вибір пошукової системи не перевірено.'],
        ],
        'A03' => [
            ['Check whether noindex is intentional before changing meta robots.', 'Meta robots only. Server headers and actual indexing are unknown.'],
            ['Проверьте, намеренно ли задан noindex в meta robots.', 'Учтён только meta robots. Заголовки сервера и индексация неизвестны.'],
            ['Перевірте, чи навмисно задано noindex у meta robots.', 'Враховано лише meta robots. Заголовки сервера та індексація невідомі.'],
        ],
        'A07' => [
            ['Check the preferred URL and conflicting canonical links.', 'HTML declarations only. The search engine may select another URL.'],
            ['Сверьте предпочтительный URL и исключите конфликт ссылок canonical.', 'Проверены объявления в HTML. Поисковик может выбрать другой URL.'],
            ['Звірте бажаний URL та усуньте конфлікт посилань canonical.', 'Перевірено оголошення в HTML. Пошуковик може вибрати інший URL.'],
        ],
        'A11' => [
            ['Check HTTP resources in the browser and switch to HTTPS where supported.', 'Only explicit HTTP references are counted. Browser blocking is unknown.'],
            ['Проверьте HTTP-ресурсы в браузере и по возможности замените их на HTTPS.', 'Учтены явные HTTP-ссылки. Блокировка браузером не проверена.'],
            ['Перевірте HTTP-ресурси в браузері й за можливості замініть їх на HTTPS.', 'Враховано явні HTTP-посилання. Блокування браузером не перевірено.'],
        ],
        'A23' => [
            ['Check prev and next targets and remove duplicate declarations.', 'Only declared pagination links are examined. Targets were not visited.'],
            ['Сверьте адреса prev и next и уберите повторные объявления.', 'Проверена разметка пагинации. Переходы по ссылкам не выполнялись.'],
            ['Звірте адреси prev і next та приберіть повторні оголошення.', 'Перевірено розмітку пагінації. Переходи за посиланнями не виконувалися.'],
        ],
        'N11' => [
            ['Set html lang to a valid tag matching the main language.', 'Basic tag syntax only. The language of the text was not detected.'],
            ['Укажите в html lang корректный код основного языка.', 'Проверен формат кода. Язык текста не определялся.'],
            ['Укажіть в html lang коректний код основної мови.', 'Перевірено формат коду. Мову тексту не визначено.'],
        ],
    ];

    public static function translate(array $check, string $lang, array $dictionary): array
    {
        $id = self::key($check["code"]);
        $status = $check['status'];
        $index = match ($lang) { 'ru' => 1, 'ua', 'uk' => 2, default => 0 };
        [$review, $check['limitation']] = self::TEXT[$id][$index];
        $check['recommendation'] = $status === 'NEEDS_REVIEW' ? $review : $dictionary['recommendations'][$status];
        $check['display_status'] = $dictionary['states'][$status];
        return $check;
    }

    private static function key(string $id): string
    {
        return in_array($id, ["G27","H16","I05"], true) ? "A28" : $id;
    }

    public static function supports(string $id): bool
    {
        return isset(self::TEXT[self::key($id)]);
    }
}
