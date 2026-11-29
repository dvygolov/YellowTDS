# Click views

## Доступные представления

Страница `admin/clicks.php` поддерживает:

- Allowed
- Blocked
- Leads

Клики системной кампании **Traffic Back** отображаются в **Allowed** с `click_type=black`, как клики обычной кампании. Отдельного представления Trafficback нет.

Для Safe clicks представление **Blocked** показывает **Flow** (Safe Flow или `JS Bot Detection`), **Variant** (выбранную папку, URL или HTTP-код) и **Reason**. Сводная метрика **Safe clicks** описана в разделе [Статистика](statistics.md#safe-clicks).

## Что можно делать

- переключать view
- менять columns
- сохранять filters
- искать по User ID и Click ID для некоторых view
- экспортировать данные

![Allowed clicks view](../assets/screenshots/clicks-allowed-view.png)

![Blocked clicks view](../assets/screenshots/clicks-blocked-view.png)
