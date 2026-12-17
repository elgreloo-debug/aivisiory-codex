<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Explanations for supplied markup. Never imply a live crawl or verified indexing. */
final class HtmlSnapshotText
{
    private const TEXT = [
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
        $id = $check['code'];
        $status = $check['status'];
        $index = match ($lang) { 'ru' => 1, 'ua', 'uk' => 2, default => 0 };
        [$review, $check['limitation']] = self::TEXT[$id][$index];
        $check['recommendation'] = $status === 'NEEDS_REVIEW' ? $review : $dictionary['recommendations'][$status];
        $check['display_status'] = $dictionary['states'][$status];
        return $check;
    }

    public static function supports(string $id): bool
    {
        return isset(self::TEXT[$id]);
    }
}
