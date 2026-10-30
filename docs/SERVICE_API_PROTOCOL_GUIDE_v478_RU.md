# Service result и recommendation contracts — v478

Дата: 28.10.2026. Документ дополняет `SERVICE_API_PROTOCOL_GUIDE_v477_RU.md` и `SERVICE_API_PROTOCOL_GUIDE_v476_RU.md`; он описывает локальную реализацию и её границы.

## Offline result metadata

`OfflineResultMetadata::attach()` добавляет к gateway result `result_metadata` с classification, execution path и флагами: production verification, возможность считать VERIFIED, persistence verification, tenant access verification, billing eligibility и внешний запрос. Все acceptance flags false; `billing_eligible=false` выставляется принудительно. Это safety annotation, а не контроль доступа к реальному биллинговому контуру и не замена тестов.

Fixture/AI/Google/PayPal ответы маркируются как synthetic. Локальный HTML обозначается как observation. Пользовательские snapshot inputs остаются unverified. Сохранение в UI и отображение возможны отдельно, но метаданные не позволяют назвать их внешне подтверждёнными фактами.

## AI preparation → envelope

`executePreparedAiProviderMock()` принимает whitelisted evidence facts и контекст, вызывает существующий privacy sanitizer/prompt contract, затем allowlisted synthetic response normalizer. Возврат — только intermediate provider envelope. Сюда не добавлены выводы модели, измерения SERP, цитирования, показатели бренда или действия клиента. Полный service contract и валидируемая рекомендация требуют отдельного алгоритма и acceptance.

## Recommendations

`RecommendationEngine::create()` сохраняет старый обязательный минимум и принимает optional metadata: category/factor/service, `data_source`, impact note, `implementation_steps`, `suggested_code_or_content`, confidence 0..1, `verification_method`, `analysis_version` and timestamps. Draft не применяется автоматически. `expected_effect` остается FORECAST с null value, если нет валидной исходной базы. Priority formula сохраняет прежний severity × 10 + effort points; незаполненные impact/confidence/quality/cost dimensions выводятся как unscored и не создают фиктивное преимущество.

Единая `analysis_workspace` показывает присутствующие поля в той же карточке рекомендации, используя DOM textContent. Браузерный рендер и accessibility пока не проверены.

## Estimate-only margin policy

`TargetMarginPolicy::calculate()` считает минимум client_price_cents для заданной целевой маржи из estimated cost в micro-USD и клиентской цены в cents. `DemoQuote` возвращает breakdown `margin_audit`, но оставляет status `DEMO_NOT_PAYABLE` и `can_confirm/can_reserve/can_charge=false`. Показатель остаётся оценкой до подтверждения реальной provider cost; 70% — целевой margin, а не измеренный финансовый результат. Операция округления цены вверх сохранена.

## Platform admin readiness view

Read-only `/admin/readiness` использует отдельную platform-admin сессию, перечитывает enabled/role из БД и разрешает owner/operator/auditor. Страница выводит текущий manifest, отсутствие сертификации и выключенные интеграции. Она не показывает credentials, не меняет настройки, тарифы, кошелёк или provider state. Auth/RBAC и отображение требуют HTTP/browser acceptance.

## 35-сервисная матрица и 349 факторов

- `verification/v478/SERVICE_35_DEVELOPMENT_MATRIX_v478.csv` перечисляет входы, контракт, declared source, code path, offline scope и все обязательные, но ещё не подтвержденные стадии.
- `verification/v478/FACTOR_349_STATUS_MATRIX_v478.csv` сохраняет все canonical rows и маркирует каждую BLOCKED.
- Ни одна запись не переводится в PASS по факту наличия класса, fixture, отчета или разработанного пути.

## Финансовая/интеграционная граница

Текущий OfflineResultMetadata не изменяет wallet, quotes, reservations, refunds или live provider controls. PayPal request/capture fixture остаётся synthetic. Внешние сервисы, OAuth и deployment выключены; для их активации требуется отдельное разрешение.
