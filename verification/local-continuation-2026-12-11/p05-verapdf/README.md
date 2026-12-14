# Автоматическая проверка PDF/UA-1 для P05

Проверенный код `fbd084d7`. veraPDF Greenfield 1.28.2 установлен в рабочий каталог из [официального дистрибутива](https://software.verapdf.org/releases/1.28/verapdf-greenfield-1.28.2-installer.zip). SHA-256 архива `d1693a5f0bf0997180f6d97e8a5568b0cf39e27eee338d439c8adb58435c1e89`. Отчёты обработаны локально.

[Результаты](validation.json) — 12/12 прошли профиль PDF/UA-1 без ошибок. Девять коротких отчётов покрывают наличие рекомендаций, подавление рекомендаций при выборочных данных и отсутствие наблюдаемого падения на EN/RU/UA. Три предельных отчёта содержат по 365 точек и 358 наблюдений с рекомендациями.

Из корня репозитория, с отдельным временным каталогом `$proof_dir`:

```bash
php verification/local-continuation-2026-12-11/p05-verapdf/render-short.php "$proof_dir"
php verification/local-continuation-2026-12-11/p05-verapdf/render-maximum.php "$proof_dir"
verapdf --flavour ua1 --format xml "$proof_dir"/*.pdf
```

Ручной проход с экранным диктором и проверка порядка чтения пользователем остаются открытыми. Код продукта не менялся.
