<?php

return [
    'samples' => [
        'default'       => 'Пример файла',
        'variants'      => 'Пример вариантов',
        'multi-locale'  => 'Многоязычный пример',
        'delete'        => 'Пример удаления',
        'custom-fields' => 'Пример пользовательских полей',
        'with-images'   => 'Пример с изображениями (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Продукты',
            'filters'    => [
                'clear-blank-values'      => 'Очищать существующие значения для пустых ячеек',
                'clear-blank-values-info' => 'Если включено, пустые ячейки в импортируемом файле очищают соответствующие существующие значения атрибутов товара. Если выключено, существующие значения сохраняются. Столбцы, отсутствующие в файле импорта, остаются без изменений.',
            ],
            'validation' => [
                'invalid-unit' => 'Единица ":unit" не является допустимой единицей для атрибута измерения ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'Ключ URL: \'%s\' уже был создан для элемента с SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Недопустимое значение для столбца семейства атрибутов (семейство атрибутов не существует?)',
                    'invalid-type'                             => 'Тип продукта недействителен или не поддерживается.',
                    'sku-not-found'                            => 'Товар с указанным артикулом не найден',
                    'super-attribute-not-found'                => 'Настраиваемый атрибут с кодом :code не найден или не принадлежит к семейству атрибутов :familyCode.',
                    'configurable-attributes-not-found'        => 'Для создания модели продукта необходимы настраиваемые атрибуты.',
                    'configurable-attributes-wrong-type'       => 'Только атрибуты выбранного типа, которые не основаны на локали или канале, могут быть настраиваемыми атрибутами для настраиваемого продукта.',
                    'variant-configurable-attribute-not-found' => 'Вариант настраиваемого атрибута :code создания требуется код',
                    'value-skipped-for-level'                  => ':sku: значение :code пропущено, так как оно относится к другому уровню вариантов.',
                    'not-unique-variant-product'               => 'Продукт с такими же настраиваемыми атрибутами уже существует.',
                    'channel-not-exist'                        => 'Этого канала не существует.',
                    'locale-not-in-channel'                    => 'Эта локаль не выбрана в канале.',
                    'locale-not-exist'                         => 'Эта локаль не существует',
                    'not-unique-value'                         => 'Значение :code должно быть уникальным.',
                    'incorrect-family-for-variant'             => 'Семья должна быть такой же, как родительская семья.',
                    'parent-not-exist'                         => 'Родителя не существует.',
                    'variant-structure-not-found'              => 'Структура вариантов :code не существует для этого семейства атрибутов.',
                    'variant-structure-levels-mismatch'        => 'Структура вариантов :code имеет только один уровень, поэтому не может содержать строки variant_group. Установите для неё 2 уровня или импортируйте варианты как простые товары в составе конфигурируемого товара.',
                    'variant-structure-two-levels-mismatch'    => 'Структура вариантов :code имеет два уровня, поэтому строки простых товаров должны находиться под строкой variant_group, а не непосредственно под конфигурируемым товаром.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Категории',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Вы не можете удалить корневую категорию, связанную с каналом.',
                    'used-by-products'              => 'Эта категория или одна из её подкатегорий назначена товарам и не может быть удалена.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Поля категории',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код поля категории :code уже используется.',
                    'code_not_found_to_delete' => 'Код поля категории не найден для удаления.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Атрибуты',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Код атрибута :code уже используется.',
                    'code_not_found_to_delete'             => 'Код атрибута для удаления не найден.',
                    'code_is_system_and_cannot_be_deleted' => 'Системный атрибут не может быть удален.',
                    'templates-unsupported'                => 'Шаблоны можно включить только для атрибутов типа "Текст" и "Текстовое поле", у которых нет проверки ввода и которые не являются уникальными.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Связи товаров',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Поле \'%s\' обязательно для заполнения.',
                    'self-link-not-allowed'       => 'Товар \'%s\' не может быть связан сам с собой.',
                    'sku-not-found'               => 'Товар с артикулом (SKU) \'%s\' не найден.',
                    'related-sku-not-found'       => 'Связанный товар с артикулом (SKU) \'%s\' не найден.',
                    'association-type-not-found'  => 'Тип связи \'%s\' не существует или неактивен.',
                    'invalid-field-value'         => 'Указано недопустимое значение для поля связи.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Группы атрибутов',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Код группы атрибутов :code уже используется.',
                    'code_not_found_to_delete'             => 'Код группы атрибутов для удаления не найден.',
                    'code_is_system_and_cannot_be_deleted' => 'Системная группа атрибутов не может быть удалена.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Семейства атрибутов',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код семейства атрибутов :code уже используется.',
                    'code_not_found_to_delete' => 'Код семейства атрибутов для удаления не найден.',
                    'invalid-attribute-group'  => 'Группа атрибутов ":code" не существует.',
                    'invalid-attribute'        => 'Атрибут ":code" не существует.',
                    'invalid-channel'          => 'Канал ":code" не существует.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Параметры атрибутов',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Код параметра атрибута :code уже используется.',
                    'code_not_found_to_delete' => 'Код параметра атрибута для удаления не найден.',
                    'ambiguous-code-to-delete' => 'Код параметра :code существует у нескольких атрибутов; добавьте attribute_code.',
                    'used-by-products'         => 'Вариант атрибута :code используется товарами и не может быть удалён.',
                    'locale-not-exist'         => 'Локаль ":code" не существует.',
                    'invalid-attribute'        => 'Атрибут ":code" не существует.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Языки',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Код языка \'%s\' уже импортирован в этой партии.',
                    'code-not-found-to-delete'    => 'Язык с кодом \'%s\' не найден в системе.',
                    'invalid-status'              => 'Статус должен быть 0 или 1 (или пустым для включения по умолчанию).',
                    'channel-related-locale-root' => 'Вы не можете удалить язык с кодом :code, так как он связан с каналом.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Каналы',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Канал с кодом :code не найден для удаления.',
                    'locale-not-found'         => 'Один или несколько языков не существуют.',
                    'root-category-not-found'  => 'Корневая категория не существует.',
                    'currency-not-found'       => 'Одна или несколько валют не существуют.',
                    'invalid-locale'           => 'Язык не существует.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Валюты',
            'filters' => [
                'status' => 'Статус',
                'enable' => 'Включено',
                'all'    => 'Все',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Статус должен быть 0 или 1 (или пустым для включения по умолчанию).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Роли',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Пользователи',
            'filters' => [
                'status' => 'Статус',
                'active' => 'Активный',
                'all'    => 'Все',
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
        'export-too-large'      => 'Этот экспорт слишком велик для выполнения: примерно :rows строк × :columns столбцов (~:estimated) превышают доступное пространство (~:available). Сократите экспорт, выбрав меньше каналов/локалей (и атрибутов), и повторите попытку.',
        'xls-too-many-columns'  => 'В этом экспорте больше :limit столбцов — это максимум для файла XLS. Выберите XLSX или CSV либо меньше атрибутов и повторите попытку.',
        'xls-too-many-rows'     => 'В этом экспорте больше :limit строк — это максимум для файла XLS. Выберите XLSX или CSV либо сузьте экспорт и повторите попытку.',
        'xls-too-large'         => 'Этот экспорт слишком велик для преобразования в XLS: :rows строк × :columns столбцов превышают :limit ячеек, которые может преобразовать этот сервер. Выберите XLSX или CSV либо сократите экспорт и повторите попытку.',
        'xls-conversion-failed' => 'Не удалось заменить файл экспорта его версией XLS. Повторите попытку или выберите XLSX или CSV.',
        'fields'                => [
            'file-format'            => 'Формат файла',
            'with-media'             => 'С медиафайлами',
            'with-associations'      => 'С ассоциациями',
            'with-associations-info' => 'Включить в экспорт устаревшие столбцы списков SKU (up_sells, cross_sells и related_products)',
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
            'file-name'      => 'Имя файла',
            'file-name-info' => 'Шаблон имени файла. Подстановки: [code], [date], [time], [entity_type]',
            'file-path'      => 'Путь к файлу',
            'file-path-info' => 'Шаблон имени файла. Подстановки: [code], [date], [time], [entity_type]',
            'status'         => 'Статус',
            'enable'         => 'Включён',
            'all'            => 'Все',
        ],
        'products' => [
            'title'              => 'Продукты',
            'invalid-locales'    => 'Не все выбранные локали доступны для выбранных каналов.',
            'invalid-currencies' => 'Не все выбранные валюты доступны для выбранных каналов.',
            'filters'            => [
                'channels'             => 'Каналы',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Валюты',
                'currencies-info'      => 'Атрибуты цен экспортируются для каждой выбранной валюты. Оставьте пустым, чтобы экспортировать все валюты канала.',
                'locales'              => 'Локали',
                'locales-info'         => 'Локализуемые атрибуты экспортируются один раз для каждой выбранной локали. Оставьте пустым, чтобы экспортировать все локали канала.',
                'attributes'           => 'Атрибуты',
                'attributes-info'      => 'Экспортируются только выбранные атрибуты. Оставьте пустым, чтобы экспортировать все атрибуты семейства.',
                'attribute-families'   => 'Семейства атрибутов',
                'categories'           => 'Категории',
                'completeness'         => 'Полнота',
                'completeness-options' => [
                    'none'         => 'Без условия полноты',
                    'at-least-one' => 'Полный хотя бы в одной выбранной локали',
                    'all'          => 'Полный во всех выбранных локалях',
                ],
                'time-condition' => 'Условие по времени',
                'time-options'   => [
                    'none'              => 'Без условия по дате',
                    'last-n-days'       => 'Товары, обновлённые за последние N дней',
                    'between-dates'     => 'Товары, обновлённые между двумя датами',
                    'since-last-export' => 'Товары, обновлённые с момента последнего экспорта',
                ],
                'time-value'     => 'Количество дней',
                'time-date'      => 'Дата начала',
                'time-date-end'  => 'Дата окончания',
                'status'         => 'Статус',
                'status-options' => [
                    'enable'  => 'Включён',
                    'disable' => 'Отключён',
                    'all'     => 'Все',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Идентификаторы',
                'identifiers-info' => 'Вставьте по одному SKU / идентификатору в строке, чтобы экспортировать только эти товары. Оставьте пустым, чтобы экспортировать все товары.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'Ключ URL: \'%s\' уже был создан для элемента с SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Недопустимое значение для столбца семейства атрибутов (семейство атрибутов не существует?)',
                    'invalid-type'              => 'Тип продукта недействителен или не поддерживается.',
                    'sku-not-found'             => 'Товар с указанным артикулом не найден',
                    'super-attribute-not-found' => 'Суператрибут с кодом: \'%s\' не найден или не принадлежит к семейству атрибутов: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Категории',
        ],
        'category-fields' => [
            'title' => 'Поля категории',
        ],
        'attributes' => [
            'title' => 'Атрибуты',
        ],
        'product-associations' => [
            'title' => 'Связи товаров',
        ],
        'attribute-groups' => [
            'title' => 'Группы атрибутов',
        ],
        'attribute-families' => [
            'title' => 'Семейства атрибутов',
        ],
        'attribute-options' => [
            'title' => 'Параметры атрибутов',
        ],
        'locales' => [
            'title' => 'Языки',
        ],
        'channels' => [
            'title' => 'Каналы',
        ],
        'currencies' => [
            'title' => 'Валюты',
        ],
        'roles' => [
            'title' => 'Роли',
        ],
        'users' => [
            'title'   => 'Пользователи',
            'filters' => [
                'status' => 'Статус',
                'active' => 'Активные',
                'all'    => 'Все',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Столбцы с номером «%s» имеют пустые заголовки.',
            'column-name-invalid'    => 'Недопустимые имена столбцов: «%s».',
            'column-not-found'       => 'Обязательные столбцы не найдены: %s.',
            'column-numbers'         => 'Количество столбцов не соответствует количеству строк в заголовке.',
            'invalid-attribute'      => 'Заголовок содержит недопустимые атрибуты: "%s".',
            'invalid-boolean'        => 'Столбец ":column" имеет значение ":value", которое не является логическим. Используйте true, false, yes, no, on, off, 1 или 0.',
            'system'                 => 'Произошла непредвиденная системная ошибка.',
            'wrong-quotes'           => 'Вместо прямых кавычек используются фигурные кавычки.',
            'file-empty'             => 'Файл пуст или не содержит строку заголовка. Пожалуйста, загрузите корректный файл с данными.',
            'file-missing'           => 'Исходный файл для этого задания не найден. Проверьте путь к файлу в профиле и загрузите файл заново.',
        ],
    ],
    'job' => [
        'started'                  => 'Выполнение задания началось',
        'completed'                => 'Выполнение задания завершено',
        'stalled'                  => 'Задание не отвечало более :minutes минут и было помечено как неудачное. Скорее всего, выполнявший его процесс был завершён.',
        'reaped'                   => 'Помечено :count зависших заданий как неудачные.',
        'stopped'                  => 'Импорт остановлен после проверки, ошибок: :count. Ни одна строка не импортирована.',
        'rows-skipped'             => ':count из :total строк не прошли проверку и были пропущены. Скачайте отчёт об ошибках, чтобы увидеть эти строки.',
        'trailing-rows-ignored'    => 'Строки начиная со строки :row не содержат значений ни в одном из столбцов :columns и были пропущены.',
        'module-disabled'          => 'Тип задания :type относится к отключённому модулю платформы, поэтому его нельзя запустить.',
        'search-index-out-of-sync' => 'Не удалось обновить поисковый индекс для :count удалённых товаров. Запустите переиндексацию товаров, чтобы убрать их из поиска.',
        'buffer-requeued'          => 'Буфер экспорта не найден при возобновлении, поэтому :count уже обработанных пакетов экспортируются повторно.',
        'migrate'                  => [
            'nothing-pending' => 'На публичном диске больше не осталось отслеживаемых файлов.',
            'pending-heading' => 'Файлы, которые всё ещё находятся на публичном диске (запустите снова с --move, чтобы перенести их):',
            'moved'           => 'Перенесено :count файл(ов) на приватный диск.',
            'failed-heading'  => 'Не удалось перенести :count файл(ов); они остались на публичном диске:',
        ],
    ],
];
