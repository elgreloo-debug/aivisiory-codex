# План локальной ёмкости —16ноября2026

Снимок:диск7,84GiB,свободно≈1,70GiB. MySQL показывалтотжеразмер/запассвободногоместа;это наблюдение текущегоокружения,не гарантияразмещения на другомhost. При переносе отдельно проверять всеfilesystems БД/application/backup.

Агрегированные размеры:binlog1 607 860KiB≈1,53GiB;тестоваяБД179 612KiB≈175MiB;redo102 404KiB≈100MiB;undo32 768+163 844KiB≈192MiB;ibtmp1=12MiB. Это filesystem size,не количество полезных строк. Удалениеfixtures не обнуляет binlog и не гарантирует физического уменьшения таблиц.

## Бюджетпередтестом

[Конфигурация](../config/local_capacity_budget_20261116.json) задаёт консервативный инженерный бюджет,не измеренный максимальный расход. Общий reserve=max(1GiB,10%диска),2048inode. Расчётrequired=reserve+temporary+retained+journal;все значения серверные,не HTTP-параметры.

| Профиль | Temporary | Retained | Journal | Requiredпри reserve1GiB |
|---|---|---|---|---|
| apache_smoke |1280MiB|64MiB|64MiB|2432MiB|
| fresh_maximum |1280MiB|64MiB|256MiB|2624MiB|
| parallel_fresh_maximum |1280MiB|128MiB|256MiB|2688MiB|
| existing_worker_probe |64MiB|0|64MiB|1152MiB|

Temporary1280MiB — консервативный запас по наблюдавшемуся изменению free-space во время собственногоApache,не доказанная причина всего изменения. Filesystemusage может меняться другимпроцессом. Journal budget предназначен только ограниченному числуfixtures,не безлимитной нагрузке.

`python3 scripts/local_capacity_budget_20261116.py --profile fresh_maximum` возвращает0только при допустимом запасе,2приотказе. UNKNOWN тожеотказ. Guard выполняется вApacheоснастке доDockerinspect/create/fixtures. Во времяfreshциклов сохраняютсяreserve1GiB/10%и2048inode вместо прежних512MiB. Это admission,не реальное резервирование блоков;при изменении free-space возможна безопасная остановка. Defaultproductionpolicy не менялась.

На снимке доочисткиfresh/parallelпрофили былиBLOCKED_CAPACITY:не хватает примерно0,87/0,93GiB свободного места соответственно. Нельзя снимать guard радиPASS. Existingworkerprobe допускается по дисковому бюджету,но его собственная методическая и эксплуатационная приёмка отдельная.

## Безопасноеобслуживание

1. Проверить dfbytes/inode иагрегированные размеры БД/binlog;не сканировать весь диск после каждоготеста.
2. Сначала очистить только своиfixtures и подтверждённые временные контейнеры. Непустые таблицы/активныежурналы не удалять.
3. Для закрытыхbinlog:сначала проверить backup/restorechain,PITR/replication,допустимость удаления;архивировать/verify на разрешённом offsiteилиотдельномдиске,затем только штатныйPURGE. Этот пакет PURGE не выполняет.
4. OPTIMIZE только после проверенногоbackup,с budgetдляперестроения и digest/schema checks;не удалятьdatadir вручную.
5. Если безопасное обслуживание не даётrequiredfree — расширитьдиск/перенести окружение с проверкой восстановления. Не создавать новыйпроект вместо имеющегося.

[Доказательства](../verification/local-capacity-budget-2026-11-16/receipt.json). Подготовкаёмкости не закрываетSLA,restore,production илиполнуюприёмку35/349.

Обновлениепослеочистки16ноября:свободно≈3.35GiB,freshиparallel preflight READY:[новоедоказательство](../verification/disk-cleanup-2026-11-16/parallel-preflight.json). Порогинеослаблялись;сам нагрузочныйпрофиль этимнепринят.
