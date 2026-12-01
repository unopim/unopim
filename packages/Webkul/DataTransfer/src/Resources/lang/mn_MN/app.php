<?php

return [
    'samples' => [
        'default'       => 'Жишээ файл',
        'variants'      => 'Хувилбарын жишээ',
        'multi-locale'  => 'Олон хэлний жишээ',
        'delete'        => 'Устгах жишээ',
        'custom-fields' => 'Тусгай талбарын жишээ',
        'with-images'   => 'Зурагтай жишээ (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Бүтээгдэхүүн',
            'filters'    => [
                'clear-blank-values'      => 'Хоосон нүдний одоо байгаа утгыг арилгах',
                'clear-blank-values-info' => 'Идэвхжүүлсэн үед импортолсон файлын хоосон нүд нь харгалзах одоо байгаа бүтээгдэхүүний шинж чанарын утгыг арилгана. Идэвхгүй үед одоо байгаа утга хэвээр үлдэнэ. Импортын файлд ороогүй баганууд өөрчлөгдөхгүй.',
            ],
            'validation' => [
                'invalid-unit' => '":unit" нэгж нь ":attribute" хэмжих шинж чанарын хувьд хүчинтэй нэгж биш байна.',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL түлхүүр: \'%s\' SKU-тай зүйлд аль хэдийн үүсгэгдсэн: \'%s\'.',
                    'invalid-attribute-family'                 => 'Атрибутын гэр бүлийн баганын утга буруу байна (атрибутын гэр бүл байхгүй юу?)',
                    'invalid-type'                             => 'Бүтээгдэхүүний төрөл буруу эсвэл дэмжигдээгүй байна',
                    'sku-not-found'                            => 'Заасан SKU-тай бүтээгдэхүүн олдсонгүй',
                    'super-attribute-not-found'                => 'Кодтой тохируулах боломжтой атрибут :code олдоогүй эсвэл атрибутын гэр бүлд хамаарахгүй :familyCode',
                    'configurable-attributes-not-found'        => 'Бүтээгдэхүүний загварыг бий болгохын тулд тохируулж болох шинж чанарууд шаардлагатай',
                    'configurable-attributes-wrong-type'       => 'Зөвхөн локал болон сувагт тулгуурлаагүй сонгосон төрлийн шинж чанаруудыг тохируулж болох бүтээгдэхүүний тохируулж болох шинж чанаруудыг зөвшөөрдөг.',
                    'variant-configurable-attribute-not-found' => 'Хувилбарыг тохируулах боломжтой шинж чанар :code үүсгэхэд шаардлагатай',
                    'value-skipped-for-level'                  => ':sku: :code утга өөр хувилбарын түвшинд хамаарах тул алгаслаа.',
                    'not-unique-variant-product'               => 'Тохируулж болох шинж чанаруудтай бүтээгдэхүүн аль хэдийн байна.',
                    'channel-not-exist'                        => 'Энэ суваг байхгүй байна.',
                    'locale-not-in-channel'                    => 'Суваг дээр энэ хэлийг сонгоогүй байна.',
                    'locale-not-exist'                         => 'Энэ локал байхгүй байна',
                    'not-unique-value'                         => ':code утга нь өвөрмөц байх ёстой.',
                    'incorrect-family-for-variant'             => 'Гэр бүл нь эцэг эхтэй ижил байх ёстой',
                    'parent-not-exist'                         => 'Эцэг эх нь байхгүй.',
                    'variant-structure-not-found'              => 'Энэ шинж чанарын бүлэгт :code хувилбарын бүтэц байхгүй байна.',
                    'variant-structure-levels-mismatch'        => ':code хувилбарын бүтэц зөвхөн нэг түвшинтэй тул variant_group мөрүүдийг агуулах боломжгүй. Түвшнийг нь 2 болгож тохируулах эсвэл хувилбаруудыг тохируулгатай бүтээгдэхүүний доор энгийн бүтээгдэхүүн болгон импортолно уу.',
                    'variant-structure-two-levels-mismatch'    => ':code хувилбарын бүтэц хоёр түвшинтэй тул энгийн бүтээгдэхүүний мөрүүд тохируулгатай бүтээгдэхүүний шууд доор биш, variant_group мөрийн доор байх ёстой.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Ангилал',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Та сувагтай холбоотой үндсэн категорийг устгах боломжгүй',
                    'used-by-products'              => 'Энэ ангилал эсвэл түүний дэд ангиллын аль нэг нь бүтээгдэхүүнд оноогдсон тул устгах боломжгүй.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Ангиллын талбарууд',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Ангиллын талбарын код :code аль хэдийн ашиглагдаж байна.',
                    'code_not_found_to_delete' => 'Устгах ангиллын талбарын код олдсонгүй.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Шинж чанарууд',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Шиж чанарын код :code аль хэдийн ашиглагдаж байна.',
                    'code_not_found_to_delete'             => 'Устгах шинж чанарын код олдсонгүй.',
                    'code_is_system_and_cannot_be_deleted' => 'Системийн шинж чанарыг устгах боломжгүй.',
                    'templates-unsupported'                => 'Загварыг зөвхөн оролтын баталгаажуулалтгүй бөгөөд өвөрмөц биш текст болон текст талбарын шинж чанарт идэвхжүүлэх боломжтой.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Бүтээгдэхүүний холбоо',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => '\'%s\' талбарыг бөглөх шаардлагатай.',
                    'self-link-not-allowed'       => '\'%s\' бүтээгдэхүүнийг өөртэй нь холбох боломжгүй.',
                    'sku-not-found'               => 'SKU \'%s\' бүхий бүтээгдэхүүн олдсонгүй.',
                    'related-sku-not-found'       => 'SKU \'%s\' бүхий холбогдох бүтээгдэхүүн олдсонгүй.',
                    'association-type-not-found'  => '\'%s\' холбооны төрөл байхгүй эсвэл идэвхгүй байна.',
                    'invalid-field-value'         => 'Холбооны талбарт буруу утга оруулсан байна.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Шинж чанарын бүлгүүд',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Шиж чанарын бүлгийн код :code аль хэдийн ашиглагдаж байна.',
                    'code_not_found_to_delete'             => 'Устгах шинж чанарын бүлгийн код олдсонгүй.',
                    'code_is_system_and_cannot_be_deleted' => 'Системийн шинж чанарын бүлгийг устгах боломжгүй.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Шинж чанарын бүлгэмүүд',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Шиж чанарын бүлгэмийн код :code аль хэдийн ашиглагдаж байна.',
                    'code_not_found_to_delete' => 'Устгах шинж чанарын бүлгэмийн код олдсонгүй.',
                    'invalid-attribute-group'  => '":code" шинж чанарын бүлэг байхгүй байна.',
                    'invalid-attribute'        => '":code" шинж чанар байхгүй байна.',
                    'invalid-channel'          => '":code" суваг байхгүй байна.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Шинж чанарын сонголтууд',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Шиж чанарын сонголтын код :code аль хэдийн ашиглагдаж байна.',
                    'code_not_found_to_delete' => 'Устгах шинж чанарын сонголтын код олдсонгүй.',
                    'ambiguous-code-to-delete' => 'Сонголтын код :code нэгээс олон шинж чанарт байна; attribute_code нэмнэ үү.',
                    'used-by-products'         => 'Шинж чанарын сонголт :code-ыг бүтээгдэхүүнүүд ашиглаж байгаа тул устгах боломжгүй.',
                    'locale-not-exist'         => '":code" хэл байхгүй байна.',
                    'invalid-attribute'        => '":code" шинж чанар байхгүй байна.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Хэлүүд',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Хэлний код \'%s\' энэ багцад аль хэдийн импортлогдсон байна.',
                    'code-not-found-to-delete'    => 'Код \'%s\' бүхий хэл системд олдсонгүй.',
                    'invalid-status'              => 'Төлөв 0 эсвэл 1 байх ёстой (эсвэл анхдагчаар идэвхжүүлэхийн тулд хоосон).',
                    'channel-related-locale-root' => 'Та :code кодтой хэлийг устгах боломжгүй, учир нь энэ нь сувагтай холбоотой.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Сувгууд',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => ' :code кодтой суваг устгахад олдсонгүй.',
                    'locale-not-found'         => 'Нэг эсвэл хэд хэдэн хэл байхгүй байна.',
                    'root-category-not-found'  => 'Үндсэн ангилал байхгүй байна.',
                    'currency-not-found'       => 'Нэг эсвэл хэд хэдэн валют байхгүй байна.',
                    'invalid-locale'           => 'Хэл байхгүй байна.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Валютууд',
            'filters' => [
                'status' => 'Төлөв',
                'enable' => 'Идэвхтэй',
                'all'    => 'Бүгд',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Төлөв 0 эсвэл 1 байх ёстой (эсвэл анхдагчаар идэвхжүүлэхийн тулд хоосон).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Дүрээ',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Хэрэглэгчид',
            'filters' => [
                'status' => 'Төлөв',
                'active' => 'Идэвхтэй',
                'all'    => 'Бүгд',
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
        'export-too-large'      => 'Энэ экспорт хэт том тул ажиллуулах боломжгүй: ойролцоогоор :rows мөр × :columns багана (~:estimated) нь боломжтой зайнаас (~:available) хэтэрсэн байна. Цөөн суваг/хэл (болон шинж чанар) сонгож экспортыг багасгаад дахин оролдоно уу.',
        'xls-too-many-columns'  => 'Энэ экспорт :limit-аас олон баганатай бөгөөд энэ нь XLS файлын дээд хязгаар юм. XLSX эсвэл CSV сонгох, эсвэл цөөн шинж чанар сонгоод дахин оролдоно уу.',
        'xls-too-many-rows'     => 'Энэ экспорт :limit-аас олон мөртэй бөгөөд энэ нь XLS файлын дээд хязгаар юм. XLSX эсвэл CSV сонгох, эсвэл экспортыг багасгаад дахин оролдоно уу.',
        'xls-too-large'         => 'Энэ экспорт XLS руу хөрвүүлэхэд хэт том байна: :rows мөр × :columns багана нь энэ серверийн хөрвүүлж чадах :limit нүднээс их байна. XLSX эсвэл CSV-г сонгох, эсвэл экспортыг багасгаад дахин оролдоно уу.',
        'xls-conversion-failed' => 'Экспортын файлыг түүний XLS хувилбараар солих боломжгүй байлаа. Дахин оролдох, эсвэл XLSX эсвэл CSV-г сонгоно уу.',
        'fields'                => [
            'file-format'            => 'Файлын формат',
            'with-media'             => 'Медиатай',
            'with-associations'      => 'Холбоотой',
            'with-associations-info' => 'Экспортод хуучин up_sells, cross_sells, related_products SKU-жагсаалтын баганыг оруулна',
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
            'file-name'      => 'Файлын нэр',
            'file-name-info' => 'Файлын нэрийн загвар. Орлуулах тэмдэглэгээ: [code], [date], [time], [entity_type]',
            'file-path'      => 'Файлын зам',
            'file-path-info' => 'Файлын нэрийн загвар. Орлуулах тэмдэглэгээ: [code], [date], [time], [entity_type]',
            'status'         => 'Төлөв',
            'enable'         => 'Идэвхтэй',
            'all'            => 'Бүгд',
        ],
        'products' => [
            'title'              => 'Бүтээгдэхүүн',
            'invalid-locales'    => 'Сонгосон бүх локаль сонгосон сувгуудад боломжтой биш байна.',
            'invalid-currencies' => 'Сонгосон бүх валют сонгосон сувгуудад боломжтой биш байна.',
            'filters'            => [
                'channels'             => 'Сувгууд',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Валют',
                'currencies-info'      => 'Үнийн шинж чанаруудыг сонгосон валют бүрээр экспортолно. Сувгийн бүх валютыг экспортлохын тулд хоосон үлдээнэ үү.',
                'locales'              => 'Локаль',
                'locales-info'         => 'Нутагшуулж болох шинж чанаруудыг сонгосон локаль бүрт нэг удаа экспортолно. Сувгийн бүх локалийг экспортлохын тулд хоосон үлдээнэ үү.',
                'attributes'           => 'Шинж чанарууд',
                'attributes-info'      => 'Зөвхөн сонгосон шинж чанаруудыг экспортолно. Бүлгийн бүх шинж чанарыг экспортлохын тулд хоосон үлдээнэ үү.',
                'attribute-families'   => 'Шинж чанарын бүлэг',
                'categories'           => 'Ангиллууд',
                'completeness'         => 'Бүрэн байдал',
                'completeness-options' => [
                    'none'         => 'Бүрэн байдлын нөхцөл байхгүй',
                    'at-least-one' => 'Сонгосон дор хаяж нэг локальд бүрэн',
                    'all'          => 'Сонгосон бүх локальд бүрэн',
                ],
                'time-condition' => 'Цагийн нөхцөл',
                'time-options'   => [
                    'none'              => 'Огнооны нөхцөл байхгүй',
                    'last-n-days'       => 'Сүүлийн N хоногт шинэчлэгдсэн бүтээгдэхүүн',
                    'between-dates'     => 'Хоёр огнооны хооронд шинэчлэгдсэн бүтээгдэхүүн',
                    'since-last-export' => 'Сүүлийн экспортоос хойш шинэчлэгдсэн бүтээгдэхүүн',
                ],
                'time-value'     => 'Хоногийн тоо',
                'time-date'      => 'Эхлэх огноо',
                'time-date-end'  => 'Дуусах огноо',
                'status'         => 'Төлөв',
                'status-options' => [
                    'enable'  => 'Идэвхтэй',
                    'disable' => 'Идэвхгүй',
                    'all'     => 'Бүгд',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Танигчид',
                'identifiers-info' => 'Зөвхөн тэдгээр бүтээгдэхүүнийг экспортлохын тулд мөр бүрт нэг SKU / танигч буулгана уу. Бүх бүтээгдэхүүнийг экспортлохын тулд хоосон үлдээнэ үү.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL түлхүүр: \'%s\' SKU-тай зүйлд аль хэдийн үүсгэгдсэн: \'%s\'.',
                    'invalid-attribute-family'  => 'Атрибутын гэр бүлийн баганын утга буруу байна (атрибутын гэр бүл байхгүй юу?)',
                    'invalid-type'              => 'Бүтээгдэхүүний төрөл буруу эсвэл дэмжигдээгүй байна',
                    'sku-not-found'             => 'Заасан SKU-тай бүтээгдэхүүн олдсонгүй',
                    'super-attribute-not-found' => 'Кодтой супер атрибут: \'%s\' олдсонгүй эсвэл атрибутын бүлэгт хамаарахгүй: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Ангилал',
        ],
        'category-fields' => [
            'title' => 'Ангиллын талбарууд',
        ],
        'attributes' => [
            'title' => 'Шинж чанарууд',
        ],
        'product-associations' => [
            'title' => 'Бүтээгдэхүүний холбоо',
        ],
        'attribute-groups' => [
            'title' => 'Шинж чанарын бүлгүүд',
        ],
        'attribute-families' => [
            'title' => 'Шинж чанарын бүлгэмүүд',
        ],
        'attribute-options' => [
            'title' => 'Шинж чанарын сонголтууд',
        ],
        'locales' => [
            'title' => 'Хэлүүд',
        ],
        'channels' => [
            'title' => 'Сувгууд',
        ],
        'currencies' => [
            'title' => 'Валютууд',
        ],
        'roles' => [
            'title' => 'Дүрээ',
        ],
        'users' => [
            'title'   => 'Хэрэглэгчид',
            'filters' => [
                'status' => 'Төлөв',
                'active' => 'Идэвхтэй',
                'all'    => 'Бүгд',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => '"%s" дугаартай баганын толгой хоосон байна.',
            'column-name-invalid'    => 'Баганын нэр буруу: "%s".',
            'column-not-found'       => 'Шаардлагатай баганууд олдсонгүй: %s.',
            'column-numbers'         => 'Баганын тоо толгойн мөрийн тоотой тохирохгүй байна.',
            'invalid-attribute'      => 'Толгой хэсэгт хүчингүй атрибут(ууд) агуулагдаж байна: "%s".',
            'invalid-boolean'        => '":column" багана ":value" утгатай бөгөөд энэ нь boolean биш байна. true, false, yes, no, on, off, 1 эсвэл 0 утгыг ашиглана уу.',
            'system'                 => 'Гэнэтийн системийн алдаа гарлаа.',
            'wrong-quotes'           => 'Шулуун ишлэлийн оронд буржгар ишлэл ашигласан.',
            'file-empty'             => 'Файл хоосон эсвэл толгой мөр агуулаагүй байна. Өгөгдөл бүхий зөв файл байршуулна уу.',
            'file-missing'           => 'Энэ ажлын эх файл олдсонгүй. Профайл дахь файлын замыг шалгаад файлаа дахин байршуулна уу.',
        ],
    ],
    'job' => [
        'started'                  => 'Ажлын гүйцэтгэл эхэлсэн',
        'completed'                => 'Ажлын гүйцэтгэл дууссан',
        'stalled'                  => 'Ажил :minutes минутаас удаан хариу өгөөгүй тул амжилтгүй гэж тэмдэглэв. Гүйцэтгэж байсан процесс тасалдсан байх магадлалтай.',
        'reaped'                   => 'Гацсан :count ажлыг амжилтгүй гэж тэмдэглэв.',
        'stopped'                  => 'Баталгаажуулалтын дараа :count алдаатай тул импортыг зогсоов. Ямар ч мөр импортлогдоогүй.',
        'rows-skipped'             => ':total мөрөөс :count нь баталгаажуулалтад тэнцээгүй тул алгасагдлаа. Холбогдох мөрүүдийг харахын тулд алдааны тайланг татаж авна уу.',
        'trailing-rows-ignored'    => ':row-р мөрөөс хойшхи мөрүүдэд :columns баганын аль алинд нь утга байхгүй тул алгассан.',
        'module-disabled'          => ':type ажлын төрөл унтраалттай платформын модульд хамаардаг тул ажиллуулах боломжгүй.',
        'search-index-out-of-sync' => 'Устгагдсан :count бүтээгдэхүүний хайлтын индексийг шинэчилж чадсангүй. Хайлтаас хасахын тулд бүтээгдэхүүнийг дахин индексжүүлнэ үү.',
        'buffer-requeued'          => 'Үргэлжлүүлэх үед экспортын буфер олдсонгүй тул аль хэдийн боловсруулсан :count багцыг дахин экспортлож байна.',
        'migrate'                  => [
            'nothing-pending' => 'Нийтийн диск дээр хянагдсан файл үлдсэнгүй.',
            'pending-heading' => 'Нийтийн диск дээр хэвээр байгаа файлууд (тэдгээрийг шилжүүлэхийн тулд --move-тэй дахин ажиллуул):',
            'moved'           => ':count файлыг хувийн диск рүү шилжүүлэв.',
            'failed-heading'  => ':count файлыг шилжүүлж чадаагүй бөгөөд нийтийн диск дээр үлдэв:',
        ],
    ],
];
