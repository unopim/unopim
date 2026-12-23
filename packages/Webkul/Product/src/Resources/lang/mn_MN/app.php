<?php

return [
    'acl' => [
        'variant-structures' => 'Хувилбарын бүтцүүд',
    ],

    'datagrid' => [
        'copy-of-slug'                  => 'хуулбар - :value',
        'copy-of'                       => 'хуулбар :value',
        'variant-already-exist-message' => 'Ижил шинж чанарын сонголттой хувилбар аль хэдийн байна.',
    ],

    'response' => [
        'product-can-not-be-copied' => ':type төрлийн бүтээгдэхүүнийг хуулбарлах боломжгүй',
    ],

    'identifier' => [
        'code' => 'Код',
        'sku'  => 'SKU',
    ],

    'type'     => [
        'configurable'  => 'Тохируулах боломжтой',
        'simple'        => 'Энгийн',
        'variant-group' => 'Хувилбарын бүлэг',
        'variant_group' => 'Хувилбарын бүлэг',
    ],

    'templates' => [
        'messages' => [
            'circular-reference'      => 'Загварын тойрог лавлагаа илэрлээ: :path.',
            'currency-not-allowed'    => 'Зөвхөн үнийн шинж чанар валют хүлээн авдаг боловч ":attribute" нь үнийн шинж чанар биш байна.',
            'currency-not-enabled'    => 'Загварт ашигласан ":currency" валют аль ч сувагт идэвхжээгүй байна.',
            'currency-not-in-channel' => '":currency" валют ":channel" сувагт идэвхжээгүй байна.',
            'filter-failed'           => '":filter" шүүлтүүрийг ":attribute" шинж чанарын утгад хэрэглэж чадсангүй.',
            'filter-not-supported'    => '":filter" шүүлтүүрийг ":attribute" шинж чанарт хэрэглэх боломжгүй.',
            'format-date-position'    => 'format_date шүүлтүүр нь ":expression" доторх эхний шүүлтүүр байх ёстой.',
            'inside-html-tag'         => 'Загварын илэрхийллийг холбоос, зураг зэрэг HTML шошго эсвэл шинж чанарын дотор байрлуулах боломжгүй.',
            'invalid-filter-argument' => '":expression" доторх ":filter" шүүлтүүрийн аргумент дутуу эсвэл буруу байна.',
            'invalid-reference'       => '":attribute" шинж чанарт хадгалсан загвар буруу тул боловсруулж чадсангүй.',
            'invalid-syntax'          => '":expression" загварын илэрхийлэл буруу байна. Шинж чанарын кодын араас сонголтот шүүлтүүрүүдийг ашиглана уу, жишээ нь: name | upper.',
            'max-depth'               => 'Загварын лавлагаа ":attribute" дээр :max түвшнээс илүү гүн давхарласан байна.',
            'missing-value'           => '":attribute" шинж чанарт энэ суваг болон хэлний утга байхгүй байна.',
            'not-in-family'           => 'Загварт ашигласан ":attribute" шинж чанар бүтээгдэхүүний гэр бүлд хамаарахгүй байна.',
            'output-too-large'        => 'Боловсруулсан загвар :max байтаас том тул таслагдсан.',
            'self-reference'          => 'Загвар өөрийн ":attribute" шинж чанарыг лавлах боломжгүй.',
            'single-brace'            => 'Ганц буржгар хаалтанд ":text" олдлоо. Загварын илэрхийлэлд давхар буржгар хаалт шаардлагатай.',
            'source-too-long'         => 'Загвар хамгийн ихдээ :max байт урттай байж болно.',
            'too-complex'             => 'Загвар шалгахад хэт төвөгтэй байна. Үүнийг богиносгох эсвэл хялбарчилна уу.',
            'too-many-expressions'    => 'Загвар хамгийн ихдээ :max илэрхийлэл агуулж болно.',
            'too-many-filters'        => '":expression" загварын илэрхийлэл хамгийн ихдээ :max шүүлтүүр ашиглаж болно.',
            'unclosed-expression'     => 'Загварын илэрхийлэл нээгдсэн боловч хаагдаагүй байна.',
            'unknown-attribute'       => 'Загварт ашигласан ":attribute" шинж чанар байхгүй байна.',
            'unknown-currency'        => 'Загварт ашигласан ":currency" валют байхгүй байна.',
            'unknown-filter'          => '":filter" шүүлтүүрийг дэмжихгүй. Боломжтой шүүлтүүрүүд: :filters.',
            'unsupported-attribute'   => '":attribute" шинж чанарын төрлийг дэмждэггүй тул загварт ашиглах боломжгүй.',
        ],
    ],

    'validation' => [
        'attribute-not-in-family' => '“:attribute” шинж чанар нь “:family” бүтээгдэхүүний бүлэгт хамаарахгүй.',
        'parent-family-mismatch'  => 'Дэд бүтээгдэхүүн нь эх бүтээгдэхүүнтэйгээ ижил бүлэгт хамаарах ёстой.',
    ],
];
