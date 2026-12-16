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

`api/manage.php` — скрытый JSON API для серверных интеграций: полный контроль над кампаниями, клики, расход, статистика и состояние системы. Глобальный ключ задаётся в Settings → Security. Пустой ключ выключает API. Ключ передаётся заголовком `X-Ytds-Key` или `Authorization: Bearer`, либо полем `key` в JSON. Без ключа, с неверным ключом и для не-POST запросов ответ — `404 Not Found`. В Debug mode те же ошибки возвращаются JSON. Лимит тела — 1 МБ. Успех: `{"ok":true,"code":"ok","data":{...}}`, ошибка: `{"ok":false,"code":"...","message":"..."}`. Все действия, меняющие данные, пишутся в лог с `source = manage-api`.

Тело запроса — JSON с полем `action`.

### Кампании

- `campaigns.list` — `[{id, name}]`
- `campaigns.get` — `{campaign_id}` → `{id, name, domains, timezone, settings}`. `settings` — полный JSON настроек кампании в том виде, в каком он хранится в БД (включая `apikey` для PHP Connect). Его можно изменить и отправить обратно через `campaigns.update`.
- `campaigns.create` — `{name, clone_from?, settings?}`. Без `clone_from` кампания создаётся из системного шаблона `db/default.json` (timezone берётся системная), с `clone_from` — копия другой кампании: домены очищаются, `apikey` генерируется заново. `settings` применяется к результату тем же валидатором, что и форма админки; при ошибке кампания не создаётся (ответ `422 campaign_invalid` или `409 domain_conflict`). `clone_from=0` запрещён.
- `campaigns.update` — `{campaign_id, name?, settings?}`. Переименование и/или изменение настроек; ответ — сохранённая кампания после нормализации (веса, метки, loadtype). Семантика `settings` совпадает с формой админки: объекты сливаются с сохранёнными рекурсивно, списки (`flows`, `paths`, `steps`, `urls`, `domains`…) заменяются целиком, поэтому `flows` присылается полностью. Ошибки: `422 campaign_invalid` с тем же текстом, что видит админка, и `409 domain_conflict`, когда домен пересекается с другой кампанией.
- `campaigns.delete` — `{campaign_id}` → `{id, deleted: true}`. Вместе с кампанией SQLite удаляет её клики, заблокированные клики, шаги и конверсии (`ON DELETE CASCADE`), как и удаление в админке.
- `folders.list` — `{type: "landing"|"white"}` (по умолчанию `landing`) → `{type, folders: [...]}`. Папки, которые можно указывать в шагах с action «из папки»: офферные шаги — `caching/landings`, Safe Flow — `caching/whites`.

Системная кампания **Traffic Back** (`id=0`) читается и меняется через `campaigns.get` / `campaigns.update` (только настройки); её ограничения — нет доменов и Safe Flows, Default flow всегда последний — применяет тот же код. Переименовать или удалить её нельзя: `422 traffic_back_protected`. В `clicks.list`, `cost.distribute`, `tokens.*` и `stats.get` тоже принимается `campaign_id=0`.

### Клики, расход, статистика

- `click.get` — `{clickid}` или `{subid}`
- `click.update` — `{clickid, params?, cost?}`. `params` мержатся, `cost` заменяет расход клика. `null` в params удаляет метку.
- `clicks.list` — `{campaign_id, from, to, view?, page?, size?, sort?, dir?, filters?, search?}`. Постраничный список кликов кампании. `view` — `allowed` (по умолчанию), `blocked` или `leads`; `size` — до 1000; `sort` — любая колонка клика или `param.<имя>`, `dir` — `asc`/`desc`; `search` — подстрока в `userid`/`clickid`. `filters` — `{condition?: "AND"|"OR", rules: [{field, operator, value?}]}` с операторами `=`, `!=`, `in`, `not_in`, `contains`, `not_contains`, `is_null`, `is_not_null`; набор полей зависит от `view` (у `blocked` есть `reason` и `variant`, у остальных — `referer`, `step`, `path`, `status`), `ip` и `param.<имя>` доступны везде. Ответ: `{clicks, page, size, last_page, from, to}`; колонки `param.*` из фильтров и сортировки добавляются в строки.
- `cost.distribute` — `{from, to, amount, campaign_id?, filters?}`. Размазывает сумму поровну по кликам периода. `campaign_id` опционален: без него поиск идёт по всем кампаниям и расход распределяется сразу по всем подходящим кликам; с ним обновляется только эта кампания. `from`/`to` — `YYYY-MM-DD` в timezone кампании (при отсутствии `campaign_id` — в timezone из настроек) или unix timestamp. Фильтр меток: `{"params":{"utm_campaign":"fb"}}`.
- `tokens.list` — `{campaign_id?, from, to}` → имена URL-параметров кликов, которые можно использовать как метки
- `tokens.values` — `{campaign_id, field, from, to}` → уникальные значения метки (для PixelLink broadcasting)
- `stats.get` — `{campaign_id, from, to, columns?, groupby?, filters?}`. Обёртка над статистикой кампании. `filters` — тот же формат, что в `clicks.list`; поля — `country`, `lang`, `os`, `osver`, `brand`, `model`, `device`, `isp`, `client`, `clientver`, `referer`, `flow`, `step`, `landing`, `path`, `status` и `param.<имя>`. `contains` и `not_contains` принимают одну строку: поиск идёт по подстроке без учёта регистра, `%` и `_` считаются обычными символами; `not_contains` также включает записи с пустым значением.

### Система

- `system.info` — версия YellowTDS, версия PHP, timezone, признак Debug mode, версия GeoBase и показатели `status`: диск (`disk`), база данных (`database`), папка кэша (`cache`) и логи (`logs`).

API не заменяет postback: статусы и выплаты приходят через `api/postback.php`.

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
- `admin/campaignsdata.php`
- `admin/statisticsdata.php`
- `admin/statsdata.php`
- `admin/fileeditor.php`
- `admin/listfolders.php`
- `admin/zipupload.php`
