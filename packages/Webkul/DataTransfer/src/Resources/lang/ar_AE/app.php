<?php

return [
    'samples' => [
        'default'       => 'ملف نموذجي',
        'variants'      => 'مثال المتغيرات',
        'multi-locale'  => 'مثال متعدد اللغات',
        'delete'        => 'مثال الحذف',
        'custom-fields' => 'مثال الحقول المخصصة',
        'with-images'   => 'نموذج مع صور (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'منتجات',
            'filters'    => [
                'clear-blank-values'      => 'مسح القيم الموجودة عند ترك الخلايا فارغة',
                'clear-blank-values-info' => 'عند التفعيل، تمسح الخلايا الفارغة في الملف المستورد قيم سمات المنتج الحالية المقابلة. عند التعطيل، يتم الاحتفاظ بالقيم الحالية. تبقى الأعمدة غير المضمّنة في ملف الاستيراد دون تغيير.',
            ],
            'validation' => [
                'invalid-unit' => 'الوحدة ":unit" ليست وحدة صالحة لسمة القياس ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'مفتاح URL: تم إنشاء \'%s\' بالفعل لعنصر يحتوي على SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'قيمة غير صالحة لعمود عائلة السمات (عائلة السمات غير موجودة؟)',
                    'invalid-type'                             => 'نوع المنتج غير صالح أو غير مدعوم',
                    'sku-not-found'                            => 'لم يتم العثور على المنتج الذي يحتوي على SKU محدد',
                    'super-attribute-not-found'                => 'السمة القابلة للتكوين مع الكود :code لم يتم العثور عليها أو لا تنتمي إلى عائلة السمات :familyCode',
                    'configurable-attributes-not-found'        => 'السمات القابلة للتكوين مطلوبة لإنشاء نموذج المنتج',
                    'configurable-attributes-wrong-type'       => 'يُسمح فقط لسمات النوع المحددة التي لا تعتمد على اللغة أو القناة بأن تكون سمات قابلة للتكوين لمنتج قابل للتكوين',
                    'variant-configurable-attribute-not-found' => 'السمة المتغيرة القابلة للتكوين :code مطلوبة للإنشاء',
                    'value-skipped-for-level'                  => 'SKU :sku: تم تخطي قيمة :code لأنها تنتمي إلى مستوى متغير آخر.',
                    'not-unique-variant-product'               => 'يوجد منتج بنفس السمات القابلة للتكوين بالفعل.',
                    'channel-not-exist'                        => 'هذه القناة غير موجودة.',
                    'locale-not-in-channel'                    => 'لم يتم تحديد هذه اللغة في القناة.',
                    'locale-not-exist'                         => 'هذه اللغة غير موجودة',
                    'not-unique-value'                         => 'يجب أن تكون قيمة :code فريدة.',
                    'incorrect-family-for-variant'             => 'يجب أن تكون العائلة هي نفس عائلة الوالدين',
                    'parent-not-exist'                         => 'الوالد غير موجود.',
                    'variant-structure-not-found'              => 'بنية المتغيرات :code غير موجودة لعائلة السمات هذه.',
                    'variant-structure-levels-mismatch'        => 'بنية المتغيرات :code تحتوي على مستوى واحد فقط، لذلك لا يمكنها استيعاب صفوف variant_group. اضبط مستوياتها على 2 أو استورد المتغيرات كمنتجات بسيطة ضمن المنتج القابل للتهيئة.',
                    'variant-structure-two-levels-mismatch'    => 'بنية المتغيرات :code تحتوي على مستويين، لذلك يجب وضع صفوف المنتجات البسيطة ضمن صف variant_group وليس مباشرة ضمن المنتج القابل للتهيئة.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'فئات',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'لا يمكنك حذف الفئة الجذرية المرتبطة بالقناة',
                    'used-by-products'              => 'هذه الفئة أو إحدى فئاتها الفرعية مُعيَّنة لمنتجات ولا يمكن حذفها.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'حقول الفئة',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'رمز حقل الفئة :code مستخدم بالفعل.',
                    'code_not_found_to_delete' => 'لم يتم العثور على رمز حقل الفئة للحذف.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'السمات',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'كود السمة :code مستخدم بالفعل.',
                    'code_not_found_to_delete'             => 'لم يتم العثور على كود السمة للحذف.',
                    'code_is_system_and_cannot_be_deleted' => 'لا يمكن حذف سمة النظام.',
                    'templates-unsupported'                => 'يمكن تفعيل القوالب فقط على سمات النص ومنطقة النص التي لا تحتوي على تحقق من صحة المدخلات وليست فريدة.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'ارتباطات المنتج',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'الحقل \'%s\' مطلوب.',
                    'self-link-not-allowed'       => 'لا يمكن ربط المنتج \'%s\' بنفسه.',
                    'sku-not-found'               => 'لم يتم العثور على منتج بوحدة SKU \'%s\'.',
                    'related-sku-not-found'       => 'لم يتم العثور على المنتج المرتبط بوحدة SKU \'%s\'.',
                    'association-type-not-found'  => 'نوع الارتباط \'%s\' غير موجود أو غير نشط.',
                    'invalid-field-value'         => 'قيمة غير صالحة لحقل الارتباط.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'مجموعات السمات',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'كود مجموعة السمات :code مستخدم بالفعل.',
                    'code_not_found_to_delete'             => 'لم يتم العثور على كود مجموعة السمات للحذف.',
                    'code_is_system_and_cannot_be_deleted' => 'لا يمكن حذف مجموعة سمات النظام.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'عائلات السمات',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'كود عائلة السمات :code مستخدم بالفعل.',
                    'code_not_found_to_delete' => 'لم يتم العثور على كود عائلة السمات للحذف.',
                    'invalid-attribute-group'  => 'مجموعة السمات ":code" غير موجودة.',
                    'invalid-attribute'        => 'السمة ":code" غير موجودة.',
                    'invalid-channel'          => 'القناة ":code" غير موجودة.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'خيارات السمة',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'كود خيار السمة :code مستخدم بالفعل.',
                    'code_not_found_to_delete' => 'لم يتم العثور على كود خيار السمة للحذف.',
                    'ambiguous-code-to-delete' => 'كود الخيار :code موجود في أكثر من سمة؛ أضف attribute_code.',
                    'used-by-products'         => 'خيار السمة :code مستخدم في منتجات ولا يمكن حذفه.',
                    'locale-not-exist'         => 'اللغة المحلية ":code" غير موجودة.',
                    'invalid-attribute'        => 'السمة ":code" غير موجودة.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'اللغات',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'رمز اللغة \'%s\' تم استيراده بالفعل في هذه الدفعة.',
                    'code-not-found-to-delete'    => 'لم يتم العثور على لغة بالرمز \'%s\' في النظام.',
                    'invalid-status'              => 'يجب أن تكون الحالة 0 أو 1 (أو فارغة للتفعيل الافتراضي).',
                    'channel-related-locale-root' => 'لا يمكنك حذف اللغة بالرمز :code لأنها مرتبطة بقناة.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'القنوات',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'القناة ذات الرمز :code غير موجودة للحذف.',
                    'locale-not-found'         => 'واحد أو أكثر من اللغات غير موجود.',
                    'root-category-not-found'  => 'الفئة الجذرية غير موجودة.',
                    'currency-not-found'       => 'واحدة أو أكثر من العملات غير موجودة.',
                    'invalid-locale'           => 'اللغة غير موجودة.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'العملات',
            'filters' => [
                'status' => 'الحالة',
                'enable' => 'مفعل',
                'all'    => 'الكل',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'يجب أن تكون الحالة 0 أو 1 (أو فارغة للتفعيل الافتراضي).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'أدوار',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'المستخدمون',
            'filters' => [
                'status' => 'الحالة',
                'active' => 'نشط',
                'all'    => 'الكل',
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
        'export-too-large'      => 'هذا التصدير كبير جدًا بحيث لا يمكن تشغيله: العدد التقديري :rows صف × :columns عمود (~:estimated) يتجاوز المساحة المتاحة (~:available). قلّص نطاق التصدير باختيار عدد أقل من القنوات/اللغات (والسمات) ثم حاول مرة أخرى.',
        'xls-too-many-columns'  => 'يحتوي هذا التصدير على أكثر من :limit عمودًا، وهو الحد الأقصى الذي يمكن أن يحتويه ملف XLS. اختر XLSX أو CSV، أو حدد سمات أقل، ثم حاول مرة أخرى.',
        'xls-too-many-rows'     => 'يحتوي هذا التصدير على أكثر من :limit صفًا، وهو الحد الأقصى الذي يمكن أن يحتويه ملف XLS. اختر XLSX أو CSV، أو قلّص نطاق التصدير، ثم حاول مرة أخرى.',
        'xls-too-large'         => 'هذا التصدير كبير جدًا بحيث لا يمكن تحويله إلى XLS: :rows صفًا × :columns عمودًا يتجاوز :limit خلية يمكن لهذا الخادم تحويلها. اختر XLSX أو CSV، أو قلّص نطاق التصدير، ثم حاول مرة أخرى.',
        'xls-conversion-failed' => 'تعذّر استبدال ملف التصدير بنسخة XLS منه. حاول مرة أخرى، أو اختر XLSX أو CSV.',
        'fields'                => [
            'file-format'            => 'تنسيق الملف',
            'with-media'             => 'مع الوسائط',
            'with-associations'      => 'مع الارتباطات',
            'with-associations-info' => 'تضمين أعمدة قوائم SKU القديمة (up_sells وcross_sells وrelated_products) في التصدير',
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
            'file-name'      => 'اسم الملف',
            'file-name-info' => 'نمط اسم الملف. الرموز: [code], [date], [time], [entity_type]',
            'file-path'      => 'مسار الملف',
            'file-path-info' => 'نمط اسم الملف. الرموز: [code], [date], [time], [entity_type]',
            'status'         => 'الحالة',
            'enable'         => 'مفعّل',
            'all'            => 'الكل',
        ],
        'products' => [
            'title'              => 'منتجات',
            'invalid-locales'    => 'ليست كل اللغات المحددة متاحة للقنوات المحددة.',
            'invalid-currencies' => 'ليست كل العملات المحددة متاحة للقنوات المحددة.',
            'filters'            => [
                'channels'             => 'القنوات',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'العملات',
                'currencies-info'      => 'يتم تصدير سمات السعر لكل عملة محددة. اتركه فارغًا لتصدير جميع عملات القناة.',
                'locales'              => 'اللغات',
                'locales-info'         => 'يتم تصدير السمات القابلة للترجمة مرة واحدة لكل لغة محددة. اتركه فارغًا لتصدير جميع لغات القناة.',
                'attributes'           => 'السمات',
                'attributes-info'      => 'يتم تصدير السمات المحددة فقط. اتركه فارغًا لتصدير جميع السمات في العائلة.',
                'attribute-families'   => 'عائلات السمات',
                'categories'           => 'الفئات',
                'completeness'         => 'الاكتمال',
                'completeness-options' => [
                    'none'         => 'لا يوجد شرط على الاكتمال',
                    'at-least-one' => 'مكتمل في لغة واحدة على الأقل من اللغات المحددة',
                    'all'          => 'مكتمل في جميع اللغات المحددة',
                ],
                'time-condition' => 'شرط الوقت',
                'time-options'   => [
                    'none'              => 'لا يوجد شرط على التاريخ',
                    'last-n-days'       => 'المنتجات المحدّثة خلال آخر N أيام',
                    'between-dates'     => 'المنتجات المحدّثة بين تاريخين',
                    'since-last-export' => 'المنتجات المحدّثة منذ آخر تصدير',
                ],
                'time-value'     => 'عدد الأيام',
                'time-date'      => 'تاريخ البدء',
                'time-date-end'  => 'تاريخ الانتهاء',
                'status'         => 'الحالة',
                'status-options' => [
                    'enable'  => 'مفعّل',
                    'disable' => 'معطّل',
                    'all'     => 'الكل',
                ],
                'sku'              => 'رمز التخزين التعريفي',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'المعرّفات',
                'identifiers-info' => 'الصق معرّف SKU / معرّفًا واحدًا في كل سطر لتصدير تلك المنتجات فقط. اتركه فارغًا لتصدير جميع المنتجات.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'مفتاح URL: تم إنشاء \'%s\' بالفعل لعنصر يحتوي على SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'قيمة غير صالحة لعمود عائلة السمات (عائلة السمات غير موجودة؟)',
                    'invalid-type'              => 'نوع المنتج غير صالح أو غير مدعوم',
                    'sku-not-found'             => 'لم يتم العثور على المنتج الذي يحتوي على SKU محدد',
                    'super-attribute-not-found' => 'السمة المميزة ذات الرمز: \'%s\' لم يتم العثور عليها أو لا تنتمي إلى عائلة السمات: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'فئات',
        ],
        'category-fields' => [
            'title' => 'حقول الفئة',
        ],
        'attributes' => [
            'title' => 'السمات',
        ],
        'product-associations' => [
            'title' => 'ارتباطات المنتج',
        ],
        'attribute-groups' => [
            'title' => 'مجموعات السمات',
        ],
        'attribute-families' => [
            'title' => 'عائلات السمات',
        ],
        'attribute-options' => [
            'title' => 'خيارات السمة',
        ],
        'locales' => [
            'title' => 'اللغات',
        ],
        'channels' => [
            'title' => 'القنوات',
        ],
        'currencies' => [
            'title' => 'العملات',
        ],
        'roles' => [
            'title' => 'أدوار',
        ],
        'users' => [
            'title'   => 'المستخدمون',
            'filters' => [
                'status' => 'الحالة',
                'active' => 'نشط',
                'all'    => 'الكل',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'تحتوي الأعمدة رقم "%s" على رؤوس فارغة.',
            'column-name-invalid'    => 'أسماء الأعمدة غير صالحة: "%s".',
            'column-not-found'       => 'لم يتم العثور على الأعمدة المطلوبة: %s.',
            'column-numbers'         => 'عدد الأعمدة لا يتوافق مع عدد الصفوف في الرأس.',
            'invalid-attribute'      => 'يحتوي الرأس على سمة (سمات) غير صالحة: "%s".',
            'invalid-boolean'        => 'العمود ":column" يحتوي على القيمة ":value" وهي ليست قيمة منطقية. استخدم true, false, yes, no, on, off, 1 أو 0.',
            'system'                 => 'حدث خطأ غير متوقع في النظام.',
            'wrong-quotes'           => 'يتم استخدام علامات الاقتباس المتعرجة بدلاً من علامات الاقتباس المستقيمة.',
            'file-empty'             => 'الملف فارغ أو لا يحتوي على صف رأس. يرجى تحميل ملف صالح يحتوي على بيانات.',
            'file-missing'           => 'تعذر العثور على الملف المصدر لهذه المهمة. تحقق من مسار الملف في ملف التعريف، ثم ارفع الملف مرة أخرى.',
        ],
    ],
    'job' => [
        'started'                  => 'بدأ تنفيذ المهمة',
        'completed'                => 'الانتهاء من تنفيذ المهمة',
        'stalled'                  => 'توقف المهمة عن الاستجابة لأكثر من :minutes دقيقة وتم وضع علامة فشل عليها. من المرجح أن العامل المنفذ قد أُنهي.',
        'reaped'                   => 'تم وضع علامة فشل على :count مهمة متوقفة.',
        'stopped'                  => 'توقف الاستيراد بعد التحقق مع :count أخطاء. لم يتم استيراد أي صفوف.',
        'rows-skipped'             => ':count من :total صفوف لم تجتز التحقق وتم تخطيها. نزّل تقرير الأخطاء لمعرفة الصفوف المتأثرة.',
        'trailing-rows-ignored'    => 'تم تجاهل الصفوف بدءًا من الصف :row لأنها لا تحتوي على أي قيمة في الأعمدة :columns.',
        'module-disabled'          => 'ينتمي نوع المهمة :type إلى وحدة منصة معطّلة، لذا لا يمكن تشغيله.',
        'search-index-out-of-sync' => 'تعذّر تحديث فهرس البحث لـ :count من المنتجات المحذوفة. شغّل إعادة فهرسة المنتجات لإزالتها من البحث.',
        'buffer-requeued'          => 'لم يتم العثور على مخزن التصدير المؤقت عند الاستئناف، لذلك تتم إعادة تصدير :count من الدفعات التي تمت معالجتها بالفعل.',
        'migrate'                  => [
            'nothing-pending' => 'لم تتبق أي ملفات متتبَّعة على القرص العام.',
            'pending-heading' => 'الملفات التي لا تزال على القرص العام (أعد التشغيل مع --move لترحيلها):',
            'moved'           => 'تم نقل :count ملف (ملفات) إلى القرص الخاص.',
            'failed-heading'  => 'تعذّر نقل :count ملف (ملفات) وبقيت على القرص العام:',
        ],
    ],
];
