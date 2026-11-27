# API и endpoints

## Основные runtime endpoints

- `index.php`
- `js/index.php`
- `api/phpconnect.php`
- `api/postback.php`
- `api/conversion.php`
- `api/manage.php`
- `send.php`
- `next.php`
- `api/updateparams.php`

## Management API

`api/manage.php` — скрытый JSON API для серверных интеграций. Глобальный ключ задаётся в Settings → Security. Пустой ключ выключает API. Ключ передаётся заголовком `X-Ytds-Key` или `Authorization: Bearer`, либо полем `key` в JSON. Без ключа, с неверным ключом и для не-POST запросов ответ — `404 Not Found`. В Debug mode те же ошибки возвращаются JSON.

Тело запроса — JSON с полем `action`:

- `click.get` — `{clickid}` или `{subid}`
- `click.update` — `{clickid, params?, cost?}`. `params` мержатся, `cost` заменяет расход клика. `null` в params удаляет метку.
- `cost.distribute` — `{from, to, amount, campaign_id?, filters?}`. Размазывает сумму поровну по кликам периода. `campaign_id` опционален: без него поиск идёт по всем кампаниям и расход распределяется сразу по всем подходящим кликам; с ним обновляется только эта кампания. `from`/`to` — `YYYY-MM-DD` в timezone кампании (при отсутствии `campaign_id` — в timezone из настроек) или unix timestamp. Фильтр меток: `{"params":{"utm_campaign":"fb"}}`.
- `campaigns.list` — `[{id, name}]`
- `campaigns.get` — `{campaign_id}` → имя, домены и timezone кампании
- `tokens.list` — `{campaign_id?, from, to}` → имена URL-параметров кликов, которые можно использовать как метки
- `tokens.values` — `{campaign_id, field, from, to}` → уникальные значения метки (для PixelLink broadcasting)
- `stats.get` — `{campaign_id, from, to, columns?, groupby?, filters?}`. Обёртка над статистикой кампании.

Системная кампания **Traffic Back** присутствует в `campaigns.list` с `id=0`; её статистика доступна через `stats.get` с `campaign_id=0`, как у обычной кампании.

Это не CRUD кампаний и не замена postback.

`api/updateparams.php` остаётся публичным GET-пикселем с лендинга: обновляет только метки по `clickid`, расход не принимает. Ошибки вне Debug mode маскируются как `404 Not Found`.

## Endpoints конверсий

`api/postback.php` принимает `clickid`, `status`, необязательные `payout`, `currency`, настроенный в кампании параметр Transaction ID и campaign `pbkey`. По умолчанию Transaction ID приходит в `tid`; для разных партнёрских программ можно разрешить несколько имён, но в одном запросе непустым должно быть только одно. Query и form fields читаются явно: cookies не используются, а один field одновременно в GET и POST отклоняется. Обычно endpoint возвращает структурированный JSON; при включённой pbkey-защите ошибка маскируется как `404 Not Found`. Подробнее: [Конверсии и Postbacks](postbacks.md).

`api/conversion.php` — same-origin POST endpoint для инжектируемой функции `ytdsConversion(status)`. В кампании должен быть включён Website status tracking. Endpoint принимает только текущий `clickid` и внутреннее имя статуса или alias; payout через браузер не передаётся.

Все источники конверсий атомарно пишут одну историю `conversions` и обновляют snapshot клика.

## Интеграция кампании

В разделе **Integration** редактора кампании собраны оба способа внешнего запуска:

- PHP Connect: адрес endpoint и API-ключ кампании для комплектного `phpclient.php`.
- JavaScript Connect: готовый тег со скриптом `js/index.php` и выбор способа открытия результата.

JavaScript-действие хранится на уровне кампании и поддерживает замену содержимого, iframe и redirect.

## Admin endpoints

- `admin/login.php`
- `admin/campeditor.php`
- `admin/clmnseditor.php`
- `admin/clicksdata.php`
- `admin/fileeditor.php`
- `admin/listfolders.php`
- `admin/zipupload.php`
