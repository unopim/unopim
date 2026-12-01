<?php

return [
    'samples' => [
        'default'       => 'Зразок файлу',
        'variants'      => 'Приклад варіантів',
        'multi-locale'  => 'Багатомовний приклад',
        'delete'        => 'Приклад видалення',
        'custom-fields' => 'Приклад користувацьких полів',
        'with-images'   => 'Приклад із зображеннями (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Продукти',
            'filters'    => [
                'clear-blank-values'      => 'Очищати наявні значення для порожніх клітинок',
                'clear-blank-values-info' => 'Якщо ввімкнено, порожні клітинки в імпортованому файлі очищають відповідні наявні значення атрибутів товару. Якщо вимкнено, наявні значення зберігаються. Стовпці, яких немає у файлі імпорту, залишаються без змін.',
            ],
            'validation' => [
                'invalid-unit' => 'Одиниця ":unit" не є дійсною одиницею для атрибута вимірювання ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL ключ: \'%s\' вже створено для товару зі SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Недопустиме значення для стовпця сімейства атрибутів (сімейство атрибутів відсутнє?)',
                    'invalid-type'                             => 'Тип продукту недійсний або не підтримується',
                    'sku-not-found'                            => 'Продукт з вказаним SKU не знайдено',
                    'super-attribute-not-found'                => 'Конфігурований атрибут з кодом: \'%s\' не знайдено або не належить сімейству атрибутів: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Конфігуровані атрибути потрібні для створення моделі продукту',
                    'configurable-attributes-wrong-type'       => 'Тільки вибрані атрибути типу, які не базуються на місті або каналі, можуть бути конфігурованими атрибутами для конфігурованого продукту',
                    'variant-configurable-attribute-not-found' => 'Потрібний конфігурований атрибут варіанту: :code',
                    'value-skipped-for-level'                  => ':sku: значення :code пропущено, оскільки воно належить до іншого рівня варіантів.',
                    'not-unique-variant-product'               => 'Продукт з такими конфігурованими атрибутами вже існує.',
                    'channel-not-exist'                        => 'Цей канал не існує.',
                    'locale-not-in-channel'                    => 'Ця локалізація не вибрана в каналі.',
                    'locale-not-exist'                         => 'Ця локалізація не існує',
                    'not-unique-value'                         => 'Значення :code повинно бути унікальним.',
                    'incorrect-family-for-variant'             => 'Сімейство має бути таким самим, як і основне сімейство',
                    'parent-not-exist'                         => 'Батьківський товар не існує.',
                    'variant-structure-not-found'              => 'Структура варіантів :code не існує для цього сімейства атрибутів.',
                    'variant-structure-levels-mismatch'        => 'Структура варіантів :code має лише один рівень, тому не може містити рядки variant_group. Установіть для неї 2 рівні або імпортуйте варіанти як прості товари в межах конфігурованого товару.',
                    'variant-structure-two-levels-mismatch'    => 'Структура варіантів :code має два рівні, тому рядки простих товарів мають бути під рядком variant_group, а не безпосередньо під конфігурованим товаром.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Категорії',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Ви не можете видалити кореневу категорію, яка пов\'язана з каналом',
                    'used-by-products'              => 'Ця категорія або одна з її підкатегорій призначена товарам і не може бути видалена.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Поля категорії',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код поля категорії :code вже використовується.',
                    'code_not_found_to_delete' => 'Код поля категорії не знайдено для видалення.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Атрибути',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Код атрибута :code вже використовується.',
                    'code_not_found_to_delete'             => 'Код атрибута для видалення не знайдено.',
                    'code_is_system_and_cannot_be_deleted' => 'Системний атрибут не може бути видалено.',
                    'templates-unsupported'                => 'Шаблони можна ввімкнути лише для атрибутів типу "Текст" і "Текстове поле", які не мають валідації введення та не є унікальними.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Зв\'язки товарів',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Поле \'%s\' є обов\'язковим.',
                    'self-link-not-allowed'       => 'Товар \'%s\' не може бути пов\'язаний сам із собою.',
                    'sku-not-found'               => 'Товар з артикулом (SKU) \'%s\' не знайдено.',
                    'related-sku-not-found'       => 'Пов\'язаний товар з артикулом (SKU) \'%s\' не знайдено.',
                    'association-type-not-found'  => 'Тип зв\'язку \'%s\' не існує або є неактивним.',
                    'invalid-field-value'         => 'Вказано неприпустиме значення для поля зв\'язку.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Групи атрибутів',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Код групи атрибутів :code вже використовується.',
                    'code_not_found_to_delete'             => 'Код групи атрибутов для видалення не знайдено.',
                    'code_is_system_and_cannot_be_deleted' => 'Системна група атрибутів не може бути видалена.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Сімейства атрибутів',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код сімейства атрибутів :code вже використовується.',
                    'code_not_found_to_delete' => 'Код сімейства атрибутів для видалення не знайдено.',
                    'invalid-attribute-group'  => 'Група атрибутів ":code" не існує.',
                    'invalid-attribute'        => 'Атрибут ":code" не існує.',
                    'invalid-channel'          => 'Канал ":code" не існує.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Варіанти атрибутів',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код варіанта атрибута :code вже використовується.',
                    'code_not_found_to_delete' => 'Код варіанта атрибута для видалення не знайдено.',
                    'ambiguous-code-to-delete' => 'Код варіанта :code існує в кількох атрибутах; додайте attribute_code.',
                    'used-by-products'         => 'Варіант атрибута :code використовується товарами і не може бути видалений.',
                    'locale-not-exist'         => 'Локаль ":code" не існує.',
                    'invalid-attribute'        => 'Атрибут ":code" не існує.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Мови',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Код мови \'%s\' вже імпортовано в цьому пакеті.',
                    'code-not-found-to-delete'    => 'Мову з кодом \'%s\' не знайдено в системі.',
                    'invalid-status'              => 'Статус має бути 0 або 1 (або порожній для увімкнення за замовчуванням).',
                    'channel-related-locale-root' => 'Ви не можете видалити мову з кодом :code, оскільки вона пов’язана з каналом.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Канали',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Канал з кодом :code не знайдено для видалення.',
                    'locale-not-found'         => 'Одна або кілька мов не існують.',
                    'root-category-not-found'  => 'Коренева категорія не існує.',
                    'currency-not-found'       => 'Одна або кілька валют не існують.',
                    'invalid-locale'           => 'Мова не існує.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Валюти',
            'filters' => [
                'status' => 'Статус',
                'enable' => 'Увімкнено',
                'all'    => 'Усі',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Статус має бути 0 або 1 (або порожній для увімкнення за замовчуванням).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Ролі',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Користувачі',
            'filters' => [
                'status' => 'Статус',
                'active' => 'Активний',
                'all'    => 'Усі',
            ],
            'validation' => [
                'errors' => [
                    'email-not-found-to-delete' => 'User with specified email not found to delete.',
                    'invalid-role'              => 'Invalid role name found.',
                    'invalid-locale'            => 'Invalid UI locale code found.',
                ],
            ],
        ],
    ],
    'exporters' => [
        'export-too-large'      => 'Цей експорт надто великий для виконання: приблизно :rows рядків × :columns стовпців (~:estimated) перевищують доступний простір (~:available). Звузьте експорт, вибравши менше каналів/локалей (та атрибутів), і повторіть спробу.',
        'xls-too-many-columns'  => 'У цьому експорті більше :limit стовпців — це максимум для файлу XLS. Виберіть XLSX або CSV чи менше атрибутів і повторіть спробу.',
        'xls-too-many-rows'     => 'У цьому експорті більше :limit рядків — це максимум для файлу XLS. Виберіть XLSX або CSV чи звузьте експорт і повторіть спробу.',
        'xls-too-large'         => 'Цей експорт завеликий для перетворення в XLS: :rows рядків × :columns стовпців перевищують :limit комірок, які може перетворити цей сервер. Виберіть XLSX або CSV чи звузьте експорт і спробуйте ще раз.',
        'xls-conversion-failed' => 'Не вдалося замінити файл експорту його версією XLS. Спробуйте ще раз або виберіть XLSX чи CSV.',
        'fields'                => [
            'file-format'            => 'Формат файлу',
            'with-media'             => 'З медіафайлами',
            'with-associations'      => 'З асоціаціями',
            'with-associations-info' => 'Включити до експорту застарілі стовпці списків SKU (up_sells, cross_sells і related_products)',
            'header-row'             => 'Header Row',
            'header-row-info'        => 'Write attribute codes as the first line',
            'use-labels'             => 'Use Labels',
            'use-labels-info'        => 'Export readable labels instead of codes',
            'date-format'            => 'Date Format',
            'date-format-options'    => [
                'yyyy-mm-dd'       => 'YYYY-MM-DD',
                'dd-mm-yyyy'       => 'DD-MM-YYYY',
                'dd-mm-yyyy-slash' => 'DD/MM/YYYY',
                'mm-dd-yyyy-slash' => 'MM/DD/YYYY',
            ],
            'file-name'      => 'Назва файлу',
            'file-name-info' => 'Шаблон назви файлу. Підстановки: [code], [date], [time], [entity_type]',
            'file-path'      => 'Шлях до файлу',
            'file-path-info' => 'Шаблон назви файлу. Підстановки: [code], [date], [time], [entity_type]',
            'status'         => 'Статус',
            'enable'         => 'Увімкнено',
            'all'            => 'Усі',
        ],
        'products' => [
            'title'              => 'Продукти',
            'invalid-locales'    => 'Не всі вибрані локалі доступні для вибраних каналів.',
            'invalid-currencies' => 'Не всі вибрані валюти доступні для вибраних каналів.',
            'filters'            => [
                'channels'             => 'Канали',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Валюти',
                'currencies-info'      => 'Атрибути цін експортуються для кожної вибраної валюти. Залиште порожнім, щоб експортувати всі валюти каналу.',
                'locales'              => 'Локалі',
                'locales-info'         => 'Локалізовані атрибути експортуються один раз для кожної вибраної локалі. Залиште порожнім, щоб експортувати всі локалі каналу.',
                'attributes'           => 'Атрибути',
                'attributes-info'      => 'Експортуються лише вибрані атрибути. Залиште порожнім, щоб експортувати всі атрибути сімейства.',
                'attribute-families'   => 'Сімейства атрибутів',
                'categories'           => 'Категорії',
                'completeness'         => 'Повнота',
                'completeness-options' => [
                    'none'         => 'Без умови повноти',
                    'at-least-one' => 'Повний хоча б в одній вибраній локалі',
                    'all'          => 'Повний у всіх вибраних локалях',
                ],
                'time-condition' => 'Умова за часом',
                'time-options'   => [
                    'none'              => 'Без умови за датою',
                    'last-n-days'       => 'Товари, оновлені за останні N днів',
                    'between-dates'     => 'Товари, оновлені між двома датами',
                    'since-last-export' => 'Товари, оновлені з моменту останнього експорту',
                ],
                'time-value'     => 'Кількість днів',
                'time-date'      => 'Дата початку',
                'time-date-end'  => 'Дата завершення',
                'status'         => 'Статус',
                'status-options' => [
                    'enable'  => 'Увімкнено',
                    'disable' => 'Вимкнено',
                    'all'     => 'Усі',
                ],
                'sku'              => 'Артикул',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Ідентифікатори',
                'identifiers-info' => 'Вставте по одному SKU / ідентифікатору в рядку, щоб експортувати лише ці товари. Залиште порожнім, щоб експортувати всі товари.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL ключ: \'%s\' вже створено для товару зі SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Недопустиме значення для стовпця сімейства атрибутів (сімейство атрибутів відсутнє?)',
                    'invalid-type'              => 'Тип продукту недійсний або не підтримується',
                    'sku-not-found'             => 'Продукт з вказаним SKU не знайдено',
                    'super-attribute-not-found' => 'Конфігурований атрибут з кодом: \'%s\' не знайдено або не належить сімейству атрибутів: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Категорії',
        ],
        'category-fields' => [
            'title' => 'Поля категорії',
        ],
        'attributes' => [
            'title' => 'Атрибути',
        ],
        'product-associations' => [
            'title' => 'Зв\'язки товарів',
        ],
        'attribute-groups' => [
            'title' => 'Групи атрибутів',
        ],
        'attribute-families' => [
            'title' => 'Сімейства атрибутів',
        ],
        'attribute-options' => [
            'title' => 'Варіанти атрибутів',
        ],
        'locales' => [
            'title' => 'Мови',
        ],
        'channels' => [
            'title' => 'Канали',
        ],
        'currencies' => [
            'title' => 'Валюти',
        ],
        'roles' => [
            'title' => 'Ролі',
        ],
        'users' => [
            'title'   => 'Користувачі',
            'filters' => [
                'status' => 'Статус',
                'active' => 'Активні',
                'all'    => 'Усі',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Кількість колонок "%s" має пусті заголовки.',
            'column-name-invalid'    => 'Недійсні імена колонок: "%s".',
            'column-not-found'       => 'Вимагані колонки не знайдені: %s.',
            'column-numbers'         => 'Кількість колонок не відповідає кількості рядків у заголовку.',
            'invalid-attribute'      => 'Заголовок містить недійсні атрибути: "%s".',
            'invalid-boolean'        => 'Стовпець ":column" має значення ":value", яке не є логічним. Використовуйте true, false, yes, no, on, off, 1 або 0.',
            'system'                 => 'Сталася несподівана система помилка.',
            'wrong-quotes'           => 'Використано криві лапки замість прямих лапок.',
            'file-empty'             => 'Файл порожній або не містить рядка заголовка. Будь ласка, завантажте коректний файл з даними.',
            'file-missing'           => 'Вихідний файл для цього завдання не знайдено. Перевірте шлях до файлу в профілі та завантажте файл ще раз.',
        ],
    ],
    'job' => [
        'started'                  => 'Запущено виконання завдання',
        'completed'                => 'Завдання виконане',
        'stalled'                  => 'Завдання не відповідало понад :minutes хвилин і було позначене як невдале. Найімовірніше, процес, що його виконував, було завершено.',
        'reaped'                   => 'Позначено :count завислих завдань як невдалі.',
        'stopped'                  => 'Імпорт зупинено після перевірки, помилок: :count. Жодного рядка не імпортовано.',
        'rows-skipped'             => ':count з :total рядків не пройшли перевірку й були пропущені. Завантажте звіт про помилки, щоб побачити ці рядки.',
        'trailing-rows-ignored'    => 'Рядки починаючи з рядка :row не мають значення в жодному зі стовпців :columns і були пропущені.',
        'module-disabled'          => 'Тип завдання :type належить до вимкненого модуля платформи, тому його не можна запустити.',
        'search-index-out-of-sync' => 'Не вдалося оновити пошуковий індекс для :count видалених товарів. Запустіть повторне індексування товарів, щоб прибрати їх із пошуку.',
        'buffer-requeued'          => 'Буфер експорту не знайдено під час відновлення, тому :count уже оброблених пакетів експортуються повторно.',
        'migrate'                  => [
            'nothing-pending' => 'На публічному диску більше не залишилося відстежуваних файлів.',
            'pending-heading' => 'Файли, які все ще на публічному диску (запустіть знову з --move, щоб перенести їх):',
            'moved'           => 'Перенесено :count файл(и/ів) на приватний диск.',
            'failed-heading'  => 'Не вдалося перенести :count файл(и/ів); вони залишились на публічному диску:',
        ],
    ],
];
