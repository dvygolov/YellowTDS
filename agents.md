# YellowTDS — Project Overview

YellowTDS — PHP Traffic Distribution System для арбитража трафика. Фильтрует входящий трафик: нежелательный трафик отправляет на "белую" страницу, реальных пользователей — на оффер (мультишаговые воронки). Работает на чистом PHP + SQLite, без фреймворков.

## Публикация в GitHub

- Основная и публикуемая ветка репозитория — `multipleconfigs`.
- Если пользователь просит отправить готовые изменения на GitHub, коммить изменения задачи непосредственно в `multipleconfigs` и выполняй push в `origin/multipleconfigs`.
- Не создавай ветки `agent/*`, feature-ветки и pull request, если пользователь явно не попросил отдельную ветку или PR.
- Перед коммитом всё равно проверь scope через `git status` и diff, не добавляй runtime-файлы, секреты и посторонние пользовательские изменения.
- **Версия системы** — `code/admin/version.txt`. Формат: `dd.MM.yy` для первой публикации дня и `dd.MM.yy.N` (N = 1, 2, 3…) для каждой следующей публикации в тот же день: `03.12.26` → `03.12.26.1` → `03.12.26.2`. Версия без суффикса считается ревизией 0.
- Версию поднимай в каждом коммите, который уходит в `multipleconfigs` и что-то меняет в `code/`. Автообновление в админке (Settings → Updates) сравнивает именно строку версии с файлом в ветке, а не коммиты: два push с одинаковой версией означают, что установки увидят только первый. Коммиты только с доками, тестами и AGENTS.md версию не трогают. Перед push сверься с последней опубликованной версией дня: `git show HEAD:code/admin/version.txt`.
- Установки на версиях до `02.12.26` (коммит `2bfc70a`) суффикс `.N` не разбирают (`Invalid version format` в логе) — их обновляют вручную, последующие обновления они получают сами.

### GitHub Releases

- Релизы в GitHub Releases собирает воркфлоу `.github/workflows/release.yml`. Триггеры: push в `multipleconfigs` с изменениями в `code/**` (то есть любой push с поднятой версией) и ручной запуск (Actions → Release → Run workflow).
- Воркфлоу создаёт тег и Release с версией из `code/admin/version.txt`, прикладывает zip `yellowtds-<версия>.zip` (содержимое `code/`, готовое к заливке на shared hosting — см. `docs/ru/shared-hosting.md`) и пишет в описание релиза список коммитов с предыдущего релиза.
- Один номер версии релизится один раз: если тег и Release для текущей версии уже существуют, запуск завершается успешно с предупреждением и ничего не публикует.
- Первый релиз после появления воркфлоу нужно запустить вручную или дождаться первого push с изменениями в `code/`.

## Архитектура (request flow)

```
index.php                     — точка входа, роутинг
  ├─ directload.php           — direct load: раздача статики лендингов/вайтов напрямую
  ├─ tds.php (class Tds)      — Traffic Distribution System, главная логика маршрутизации
  │    ├─ core.php (FiltrationCore)  — сбор параметров клика + матчинг фильтров
  │    ├─ main.php                   — функции safe(), black(), jscheck(), traficback()
  │    │    ├─ abtest.php (AbTest)   — A/B тестирование: equal, weighted, Thompson Sampling
  │    │    ├─ htmlprocessing.php    — загрузка и обработка HTML лендингов/вайтов
  │    │    └─ macros.php            — подстановка макросов ({clickid}, {country}, {c.*}, ...)
  │    └─ campaign.php               — все модели настроек кампании (Campaign, BlackSettings, FlowSettings, ...)
  └─ actions.php              — TdsAction, JsAction, PhpAction — выполнение результата (html/redirect/error)
```

## Режимы подключения

- **Прямой (index.php)** — TDS стоит на домене, трафик идёт напрямую
- **JS Connect (js/index.php → js/connect.js)** — подключение через `<script>` тег на белой странице. Ответ — JS-код, который заменяет контент или показывает iframe
- **PHP Connect (`api/phpconnect.php`)** — серверный API, POST JSON с api_key. Ответ — JSON с действием

## Структура файлов

Корень Git-репозитория содержит `code/` (самостоятельный дистрибутив), `docs/`, `tests/` и `.github/workflows/` (release-воркфлоу). Локальная папка `temp/` — рабочий скретч, она не отслеживается в гите. Все пути runtime ниже отсчитываются от `code/`.

```
code/
├── index.php              — главная точка входа
├── settings.php           — SettingsManager: defaults + локальная конфигурация, валидация, ревизии и безопасное переименование runtime-путей
├── campaigneditor.php     — Общий модуль редактора кампании: normalize_* входного JSON, mergeSettingsRecursive, save_campaign_input() — единственный путь сохранения настроек для админки и Management API
├── managementapi.php     — ManagementApi: скрытый JSON API (api/manage.php): CRUD кампаний, клики, расход, статистика, папки, system.info
├── core.php               — FiltrationCore: сбор click_params, матчинг фильтров (GEO, device, OS, ISP, referer, URL params, VPN/proxy)
├── tds.php                — Tds: маршрутизация (getAction, getJsAction, processJsCheck, getPhpAction, pick_flow_index)
├── main.php               — safe(), black(), jscheck(), traficback() — основные действия
├── campaign.php           — Модели: Campaign, BlackSettings, FlowSettings, StepSettings, JsBotDetection, ScriptsSettings, PostbackSettings, StatisticsSettings, StatisticsTable, S2sPostback
├── actions.php            — TdsAction (html/redirect/error/die), JsAction (replace/iframe/metaredirect), PhpAction (JSON API)
├── abtest.php             — AbTest: equal/weighted/Thompson Sampling (Beta distribution, Marsaglia & Tsang), compute_win_probabilities (Monte Carlo)
├── htmlprocessing.php     — Загрузка и обработка HTML шагов воронки и white-страниц (макросы, backfix, rewrite, sanitize)
├── directload.php         — Direct Load режим: раздача статики через 404 catch-all (black шаги через `__dl/<clickid>/<step>/...`, white/white_curl)
├── cookies.php            — Работа с cookies и сессиями (set_cookie, get_cookie, session_write/read/remove, userid, clickid, px, conversion dedup)
├── macros.php             — MacrosProcessor: подстановка макросов в URL и HTML ({clickid}, {userid}, {domain}, {ip}, {country}, {c.*}, {hash:*}, {random:*})
├── paths.php              — get_tds_path(), admin path helpers, is_https()
├── currency.php           — CurrencyConverter: конвертация валют в USD (Frankfurter API + Turkish Central Bank XML), с файловым кэшем
├── send.php               — Отправка формы лендинга на партнёрку (POST proxy), дедупликация, UTP (Universal Thank You Page)
├── next.php               — Переход между шагами воронки (`clickid` + `step`)
├── redirect.php           — Функция redirect() (301/302/meta/js)
├── requestfunc.php        — HTTP-функции: get(), post() через cURL
├── htmlinject.php         — Вставка скриптов в HTML (insert_after_tag, insert_before_tag, insert_file_content)
├── logging.php            — add_log(), add_error_log()
├── debug.php              — DebugMethods: замер времени, debug-заголовки
│
├── api/                   — HTTP API
│   ├── events.php         — события клиентских скриптов
│   ├── phpconnect.php     — PHP Connect, POST JSON с api_key
│   ├── postback.php       — входящие статусы и payout, S2S postbacks
│   └── updateparams.php   — обновление cost и params клика
│
├── js/                    — Клиентские JS-скрипты
│   ├── index.php          — JS Connect точка входа
│   ├── connect.js         — JS Connect клиент
│   ├── detect.js          — BotDetector: JS-проверки (pointerdown, touchstart, mousemove, keydown, scroll, devicemotion, timezone)
│   ├── jscheckui.js       — UI для JS-проверки (спиннер)
│   ├── jscheck.html       — HTML-шаблон для JS-проверки
│   ├── replace.js         — Замена контента страницы (для JS Connect)
│   ├── iframe.js          — Показ iframe (для JS Connect)
│   ├── metaredirect.js    — Meta-redirect
│   └── obfuscator.php     — HunterObfuscator: обфускация JS-кода
│
├── scripts/               — Инжектируемые скрипты
│   ├── backfix.js/php     — Back button fix (подмена history)
│   ├── fixanchors.js      — Фикс якорных ссылок
│   ├── replacelanding.js  — Замена лендинга при переходе на Thank You
│   └── replaceprelanding.js — Замена transit-шага при переходе дальше по воронке
│
├── bases/                 — Базы данных для фильтрации
│   ├── device/            — DeviceDetector (UA parsing, device/OS/browser detection) + Doctrine cache
│   ├── bots.txt           — Список ботов
│   ├── ipcountry.php      — GEO-определение по IP (MaxMind GeoIP2)
│   ├── iputils.php        — IP-утилиты (CIDR matching)
│   └── language.php       — Определение языка по Accept-Language
│
├── plugins/               — Расширяемые источники данных
│   ├── registry.php       — discovery, enable/disable и конфигурация плагинов
│   ├── currency/          — Frankfurter и Turkish Central Bank
│   └── vpn/               — Blackbox и GetIPIntel proxy/VPN проверки
│
├── db/                    — База данных
│   ├── db.php             — Класс Db (SQLite3): CRUD кампаний, кликов, статистики, постбэков
│   ├── db.sql             — SQL-схема (таблицы: campaigns, clicks, click_steps, blocked, common)
│   ├── default.json       — Дефолтные настройки новой кампании
│   ├── common.json        — Общие настройки (statistics columns)
│   └── clicks.db          — SQLite база данных (runtime)
│
├── caching/               — Кэш и страницы с фиксированными системными подпапками
│   ├── landings/          — Лендинги и прелендинги (ZIP-загрузка через админку)
│   ├── whites/            — Белые страницы (папки)
│   ├── whites_curl/       — Кэш CURL-проксированных белых страниц
│   ├── devices/           — Кэш DeviceDetector
│   └── currency/          — Кэш курсов валют
│
├── reverse/               — Reverse proxy (для nginx)
├── thankyou/              — Universal Thank You Page (UTP)
├── admin/                 — Админ-панель (см. admin/agents.md)
├── logs/                  — Логи
├── ycclogs/               — Логи YCC
└── tmp/                   — Временные файлы
```

## Ключевые модели (campaign.php)

- **Campaign** — корневая модель: domains, saveUserFlow, apiKey, flows[], black, scripts, postback, statistics
- **BlackSettings** — jsconnectAction (replace/iframe), jsBotDetection
- **FlowSettings** — type (safe/offer), name, filters, steps[], distribution (equal/weighted/thompson), optimize_for, optimize_mode. Safe Flows идут до JS gate и имеют одну терминальную Safe action; offer flows образуют воронки
- **StepSettings** — action (safe: folder/curl/redirect/error; offer: folder/redirect/error), folders, redirectUrls, curlUrls и errorCodes; варианты хранят loadtype, weight и MVT рядом с вариантом
- **JsBotDetection** — enabled, events[], timeout, timezone range
- **ScriptsSettings** — backfix, replacePrelanding, replaceLanding, imagesLazyLoad
- **PostbackSettings** — s2s postbacks[], event name mapping (lead/purchase/reject/trash)
- **StatisticsSettings** — timezone, allowed/leads/blocked column sets, custom tables[]

Системная кампания **Traffic Back** (`id=0`) всегда существует, имеет неизменное имя и не может быть удалена. У неё нет Domains, Safe Flows и Integration; обязательный последний flow **Default** имеет `system=trafficback_default` и на fresh install возвращает HTTP 200. Fallback-клики хранятся как обычные записи кампании 0 с `click_type=black`. Миграция переносит legacy URL, клики, настройки колонок и timezone; отдельная таблица `trafficback` после миграции удаляется. Legacy `white` и Domain-Specific настройки мигрируются в Safe Flows с Domain-фильтрами.

## База данных (SQLite)

Таблицы:
- **campaigns** — id, name, settings (JSON)
- **clicks** — один клик на проход по black-воронке (`userid`, `clickid`, `flow`, `path`, `step`, `params`, `cost`, `payout`, `status`)
- **click_steps** — факт входа в конкретный шаг (`clickid`, `step`, `variant`, `time`, `mvt`)
- **blocked** — Safe clicks (`campaign_id`, `flow`, `variant`, `reason`, параметры посетителя); участвует в сводной метрике `safe_clicks`
- **common** — общие настройки (JSON)

## A/B тестирование

- **Equal** — равномерное распределение (random)
- **Weighted** — взвешенное распределение (веса нормализуются до 100%)
- **Thompson Sampling** — байесовская оптимизация через Beta-распределение (Marsaglia & Tsang gamma sampling)
  - **Separate mode** — оптимизация вариантов в каждом шаге независимо
  - **Funnel mode** — оптимизация полного пути (`path`) как единого фаннела
  - **Win probabilities** — Monte Carlo симуляция для отображения вероятностей победы в UI

## Кэширование

Единая настраиваемая корневая папка `caching/`; системные подпапки `landings`, `whites`, `whites_curl`, `devices`, `currency`, `proxyvpn` имеют фиксированные имена и не входят в настройки. Хелпер `get_cache_path($subdirectory)` возвращает путь к разрешённой системной подпапке.

## Тесты

- Движковый набор (роутинг, потоки, статистика, Thompson Sampling, доступ в админку): `vendor/bin/phpunit` из корня репозитория.
- Набор приложения (установщик, автообновление, настройки, HTTP-клиент, плагины, GeoBases): `vendor/bin/phpunit -c tests/application/phpunit.xml`.
- Нагрузочный стенд: `tests/load/` (k6 + Caddy + php-cgi; `start-server.ps1`, `run.ps1`, `stop-server.ps1`).

## Документация и UI

- Основная пользовательская документация хранится в `docs/ru/` и `docs/en/`.
- UI-скриншоты для документации хранятся в `docs/assets/screenshots/`.
- Для пояснения отдельного UI-элемента предпочитай иконку `i` перед названием функции с tooltip-описанием вместо постоянного дополнительного текста мелким шрифтом рядом с элементом. Оставляй мелкий текст видимым только тогда, когда информация важна для выполнения действия и должна читаться без наведения.
- После любого изменения UI обязательно проверь результат в браузере и отправь пользователю скриншот как подтверждение выполненной работы.
- Если изменение затрагивает интерфейс админки, тексты, структуру экранов, навигацию, кнопки, модалки, таблицы или поведение настроек, нужно обновить соответствующие страницы документации.
- Если изменение делает существующие UI-скриншоты неактуальными, нужно переснять только релевантные изображения и сохранить их под понятными именами, связанными с документом или разделом.
- Не добавляй скриншоты массово; добавляй их только там, где они реально улучшают понимание UI.
