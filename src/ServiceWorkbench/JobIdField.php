<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

final class JobIdField
{
    public static function render(string $id, string $locale): string
    {
        [$label, $hint, $empty, $invalid] = match ($locale) {
            'ru' => ['ID задания', 'Скопируйте ID из истории заданий.', 'Введите ID задания.',
                'Используйте от 1 до 64 символов. Допустимы латинские буквы, цифры, дефис и подчёркивание.'],
            'uk', 'ua' => ['ID завдання', 'Скопіюйте ID з історії завдань.', 'Введіть ID завдання.',
                'Використовуйте від 1 до 64 символів. Дозволено латинські літери, цифри, дефіс і підкреслення.'],
            default => ['Job ID', 'Copy the ID from job history.', 'Enter a job ID.',
                'Use 1 to 64 characters. Only English letters, digits, hyphens and underscores are allowed.'],
        };
        $id = htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return <<<HTML
        <label for="$id">$label</label>
        <input id="$id" pattern="[A-Za-z0-9_\\-]{1,64}" required autocapitalize="none" spellcheck="false"
            aria-describedby="$id-hint $id-error" data-empty="$empty" data-invalid="$invalid">
        <small id="$id-hint">$hint</small>
        <div id="$id-error" role="alert"></div>
        HTML;
    }
}
