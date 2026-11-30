# Safe Flows

## Назначение

Safe Flow определяет действие для трафика, который не должен попадать в offer-воронку. Отдельного раздела **Safe Page** и отдельного переключателя Safe Page больше нет: безопасные маршруты настраиваются в разделе **Flows**.

Если в кампании нет ни одного Safe Flow, трафик сразу проходит к JS Checks и offer flows. Системная кампания **Traffic Back** не поддерживает Safe Flows.

Полный справочник правил находится в разделе [Формат значений фильтров](black-settings-and-flows.md#формат-значений-фильтров).

## Порядок обработки

Маршрутизация кампании выполняется в следующем порядке:

1. Safe Flows сверху вниз.
2. JS Checks, если включён.
3. Offer flows сверху вниз.
4. **Traffic Back**, если ни один offer flow не совпал.

Побеждает первый flow с совпавшими фильтрами. Пустые фильтры означают catch-all, поэтому Safe Flow без фильтров перехватывает весь дошедший до него трафик.

Кнопка **Add Safe Flow** создаёт новый поток в конце safe-группы. Safe Flows можно перетаскивать только среди других Safe Flows; JS gate и offer flows остаются ниже. Щит обозначает Safe Flow и в списке, и в боковом меню.

Кнопка **Add JS Checks** рядом с **Add Safe Flow** и **Add Flow** добавляет фиксированный гейт: в общем списке появляется строка **JS Checks** между safe- и offer-флоу, а в боковом меню — пункт на уровне строк flows. Гейт один, поэтому после добавления кнопка становится неактивной, а вернуть её в список можно только удалив гейт корзиной в его строке. Внутри пункта настраиваются только timeout, тесты и timezone — второго включателя там нет.

![Safe Flows и фиксированный JS gate](../assets/screenshots/campaign-safe-flows.png)

## Safe action

Каждый Safe Flow содержит ровно одно терминальное действие:

- **Local safe page(s) from folder**;
- **Load website(s) using CURL**;
- **Redirect(s)**;
- **HTTP response**.

Safe action редактируется прямо на странице своего Safe Flow. Отдельных Steps, страницы Step 1 и вложенного редактора нет.

Можно задать несколько папок, URL или HTTP-кодов — YellowTDS выбирает вариант по тем же правилам, что раньше для Safe Page. Многошаговые воронки, Thompson Sampling, MVT, uniqueness и conversion-cap фильтры в Safe Flows не используются.

В режиме **Local safe page(s) from folder** кнопка **Upload ZIP** создаёт папку в системном каталоге safe pages. ZIP должен содержать `index.php`, `index.html` или `index.htm` в корне архива либо внутри одной верхней папки. Уже загруженную папку выбирайте через **Add Existing**. Для folder поддерживаются load modes **base**, **rewrite** и **direct**, для CURL — **rewrite** и **direct**.

## Маршрутизация по доменам

Отдельный режим **Domain-Specific** удалён. Для разных safe pages по доменам создайте отдельные Safe Flows и добавьте в фильтры условие **Domain**. Например:

```text
Country in RU,BY
AND Domain in safe.example
```

Domain-фильтр нечувствителен к регистру и игнорирует порт в HTTP Host. При миграции старых настроек domain-specific Safe Flows размещаются перед прежним глобальным Safe Flow, чтобы сохранить их приоритет.

## Статистика

Каждый Safe click сохраняется в **Blocked** с полями:

- **Flow** — название Safe Flow или `JS Bot Detection`;
- **Variant** — выбранная папка, URL или HTTP-код;
- **Reason** — совпавший фильтр или причина JS-блокировки.

В сводной статистике метрика **Safe clicks** позволяет строить отчёты по странам, flows, landing/variant и другим измерениям. Подробнее: [Статистика](statistics.md#safe-clicks).
