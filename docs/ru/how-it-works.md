# Как это работает

## Общий request flow

Главный путь обработки запроса:

1. Запрос приходит в `index.php`.
2. Проект определяет кампанию по домену.
3. `core.php` собирает параметры клика и проверяет фильтры.
4. `tds.php` последовательно проверяет Safe Flows, JS Bot Detection и offer flows; при отсутствии совпадений выбирает обязательный Default flow системной кампании **Traffic Back**.
5. Выбранный action выполняется через `main.php`, `actions.php`, `htmlprocessing.php` и связанные части.

## Safe Flows

Safe Flows используются для нежелательного трафика и находятся перед JS gate и offer flows. Возможные действия:

- local safe page from folder
- redirect
- curl-loaded page
- HTTP error code

Safe Flows необязательны. Для маршрутизации по домену используется обычный фильтр **Domain**; отдельных domain-specific настроек больше нет.

## Black branch

Black-ветка используется для разрешённого трафика. Она состоит из flows, а flow состоит из шагов funnel.

Для каждого шага можно настроить:

- folders
- redirect URLs
- weights
- load mode

## Distribution modes

Поддерживаются:

- equal
- weighted
- thompson

## Логирование и данные

Во время обработки система пишет:

- clicks, включая клики Traffic Back с `click_type=black`
- blocked clicks
- statuses and payouts
- custom events

Эти данные затем используются в статистике и click views.
