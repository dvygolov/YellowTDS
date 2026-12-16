# Click views

## Доступные представления

Страница `admin/clicks.php` поддерживает:

- Allowed
- Blocked
- Leads

Клики системной кампании **Traffic Back** отображаются в **Allowed** с `click_type=black`, как клики обычной кампании. Отдельного представления Trafficback нет.

Для Safe clicks представление **Blocked** показывает **Flow** (Safe Flow или `JS Bot Detection`), **Variant** (выбранную папку, URL или HTTP-код) и **Reason**. Сводная метрика **Safe clicks** описана в разделе [Статистика](statistics.md#safe-clicks).

## Колонки и фильтры

Состав колонок настраивается кнопкой с иконкой колонок; там же сохраняются фильтры (`=`, `!=`, `in`, `not in`, `contains`, `not contains`, `is null`, `is not null`). `contains` и `not contains` ищут подстроку без учёта регистра. Набор полей фильтра зависит от представления:

- **Allowed** и **Leads** — Country, Lang, OS, OS version, Brand, Model, Device, ISP, Client, Client version, IP, Referer, Flow, Step, Path, Status и Param;
- **Blocked** — поля посетителя, IP, Flow, Variant, Reason и Param.

Referer у Safe clicks не сохраняется, поэтому в **Blocked** его нет ни среди колонок, ни среди полей фильтра. `Referer is null` и `is not null` выбирают или исключают клики без referer — ту же группу `unknown`, что показывают группировки в [статистике](statistics.md#группировка-по-referer). `Referer contains facebook` оставляет только клики с этой подстрокой, а `not contains` исключает их, но сохраняет клики без referer.

## Что можно делать

- переключать view
- менять columns
- сохранять filters
- искать по User ID и Click ID для некоторых view
- экспортировать данные

![Allowed clicks view](../assets/screenshots/clicks-allowed-view.png)

![Blocked clicks view](../assets/screenshots/clicks-blocked-view.png)
