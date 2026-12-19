# Проверка GSC и GA4 через localhost

Только для изолированного теста с разрешением владельца. Реальный запрос требует входа пользователя и отдельного согласия на каждый сервис. Внешняя интеграция в обычном окружении остаётся отключённой.

## Подготовка Google Cloud

1. В [Google Cloud Console](https://console.cloud.google.com/auth/clients) выберите проект AIVisiory. Проверьте список существующих клиентов, чтобы не создавать дубликаты.
2. В библиотеке API включите Google Search Console API, Google Analytics Admin API и Google Analytics Data API. Не подключайте платные услуги. Остановитесь, если запрошен платёжный профиль.
3. В Google Auth Platform настройте Branding, укажите название AIVisiory и доступный адрес поддержки. Для внешнего теста выберите External и Testing. Добавьте только одобренный тестовый аккаунт в Audience. Если уже есть рабочее приложение, не меняйте его аудиторию.
4. В Data Access нужны openid, email и разрешения https://www.googleapis.com/auth/webmasters.readonly и https://www.googleapis.com/auth/analytics.readonly. Приложение запрашивает один аналитический сервис за раз. Разрешения на редактирование не нужны.
5. В Clients создайте Web application для локальной проверки. Точный адрес возврата при порте 8123 — `http://localhost:8123/aivisiory/oauth/google/callback`. Не добавляйте завершающую косую черту. Не используйте этот адрес для production.
6. Сохраните данные клиента в защищённом хранилище вне репозитория. Не отправляйте файл или секрет в чат. В режиме Testing Google может потребовать повторного входа после истечения срока токена.

## Тестовая среда
Запускайте из корня AIVisiory на компьютере, где будете входить в Google. Нужны PHP 8.2+ CLI с curl, openssl, mbstring, pdo_mysql и proc_open, отдельная тестовая MySQL с миграциями по 060 включительно, тестовый пользователь AIVisiory и его проект. Команды не создают базу и не применяют миграции. Cloud Shell и браузер на разных компьютерах для этого localhost не подходят.

В отдельной сессии PowerShell задайте параметры для своей тестовой базы. В примере она называется aivisiory_integration_test. Учётные данные MySQL передайте из защищённого хранилища через AIVISIORY_DB_USER и AIVISIORY_DB_PASSWORD. Не используйте production.

```powershell
$env:AIVISIORY_ENV = 'test'
$env:AIVISIORY_DISPOSABLE_DB = 'YES'
$env:AIVISIORY_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4'
```

Задайте AIVISIORY_TOKEN_ENCRYPTION_KEY из хранилища. Только для новой одноразовой базы без сохранённых подключений можно создать временный ключ командой ниже. Он действует до закрытия PowerShell. С другим ключом сохранённые токены не расшифруются.

```powershell
$env:AIVISIORY_TOKEN_ENCRYPTION_KEY = php -r 'echo base64_encode(random_bytes(32));'
```

### Без файла JSON

Для существующего Web application нужны Client ID и действующий Client Secret. Если секрет утерян, создайте замену в Google Cloud и сразу сохраните в менеджере паролей. Не используйте ранее раскрытый секрет. В PowerShell можно ввести значения через запросы без записи секрета в историю команд.

```powershell
$env:AIVISIORY_GOOGLE_CLIENT_ID = Read-Host 'Client ID'
$env:AIVISIORY_GOOGLE_CLIENT_SECRET = [System.Net.NetworkCredential]::new('', (Read-Host 'Client Secret' -AsSecureString)).Password
php scripts/google_local.php check
```

После успешной проверки запустите в том же терминале.

```powershell
php scripts/google_local.php start
```

### С JSON веб-клиента

Вместо ввода Client ID и секрета укажите путь к закрытому файлу вне репозитория. Не помещайте его в public, в чат или в Git.

```powershell
php scripts/google_local.php check "C:\Private\client.json"
php scripts/google_local.php start "C:\Private\client.json"
```

Оба режима проверяют локальные настройки и структуру MySQL без обращения к Google. Проверка не доказывает, что секрет принят Google. Сервер запускается только в режиме start на 127.0.0.1:8123. Откройте http://localhost:8123/aivisiory/login?lang=ru и войдите в тестовую учётную запись AIVisiory. Не подменяйте localhost IP-адресом. Не включайте туннель или журналирование URL с кодами авторизации. По завершении нажмите Enter в терминале для остановки сервера и закройте PowerShell.
Из корня проекта с подготовленным окружением и приватным каталогом сессий запустите `php -d display_errors=0 -d zend.exception_ignore_args=1 -S 127.0.0.1:8123 -t public scripts/dev_router.php 2>/dev/null`. Откройте `http://localhost:8123/aivisiory/login?lang=ru`. Для обращения к серверу обязательно использовать localhost с тем же портом. Удалённый прокси не подходит.

## Выбор ресурсов

В проекте откройте подключения Google, нажмите «Подключить Google Search Console» и подтвердите разрешения. Вернувшись, нажмите «Выбрать ресурс». Цель sc-domain:aivisiory.com отмечается только при точном совпадении. Если её нет, проверьте права или выберите другой сайт вручную. Чтобы сохранить выбор в AIVisiory, нажмите «Привязать к проекту». Повторите для GA4, сверив числовой ID нужного ресурса. Первый вариант списка никогда не присваивается автоматически. Через пять минут снова запросите список. Привязка не изменяет данные Google.

Сверьте один закрытый период по выбранному ресурсу с контрольным отчётом. При ошибках квоты или прав не засчитывайте нулевой результат. Удаление сохранённого подключения в AIVisiory не равнозначно отзыву разрешения в Google. Для проверки отзыва в Google нужно отдельное решение владельца.

Локальный тест `php tests/google_local_choice.php` работает с вымышленными данными. Он не создаёт клиента и не подтверждает живой доступ.
