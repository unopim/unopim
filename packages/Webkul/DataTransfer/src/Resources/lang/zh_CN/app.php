<?php

return [
    'samples' => [
        'default'       => '示例文件',
        'variants'      => '变体示例',
        'multi-locale'  => '多语言示例',
        'delete'        => '删除示例',
        'custom-fields' => '自定义字段示例',
        'with-images'   => '含图片的示例 (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => '产品',
            'filters'    => [
                'clear-blank-values'      => '清除空白单元格对应的现有值',
                'clear-blank-values-info' => '启用后，导入文件中的空白单元格将清除相应的现有产品属性值。禁用后，保留现有值。导入文件中未包含的列保持不变。',
            ],
            'validation' => [
                'invalid-unit' => '单位 ":unit" 不是测量属性 ":attribute" 的有效单位。',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL 密钥：已为 SKU 为“%s”的商品生成了“%s”。',
                    'invalid-attribute-family'                 => '属性系列列的值无效（属性系列不存在？）',
                    'invalid-type'                             => '产品类型无效或不受支持',
                    'sku-not-found'                            => '未找到指定 SKU 的产品',
                    'super-attribute-not-found'                => '代码为 :code 的可配置属性未找到或不属于属性系列 :familyCode',
                    'configurable-attributes-not-found'        => '创建产品模型需要可配置的属性',
                    'configurable-attributes-wrong-type'       => '仅允许选择不基于区域设置或通道的类型属性作为可配置产品的可配置属性',
                    'variant-configurable-attribute-not-found' => '变体可配置属性 创建时需要 :code',
                    'value-skipped-for-level'                  => ':sku:已跳过 :code 的值,因为它属于其他变体层级。',
                    'not-unique-variant-product'               => '具有相同可配置属性的产品已经存在。',
                    'channel-not-exist'                        => '该频道不存在。',
                    'locale-not-in-channel'                    => '未在频道中选择此区域设置。',
                    'locale-not-exist'                         => '该区域设置不存在',
                    'not-unique-value'                         => ':code 值必须是唯一的。',
                    'incorrect-family-for-variant'             => '家庭必须与父母家庭相同',
                    'parent-not-exist'                         => '父级不存在。',
                    'variant-structure-not-found'              => '该属性族不存在变体结构 :code。',
                    'variant-structure-levels-mismatch'        => '变体结构 :code 只有一个层级，因此无法包含 variant_group 行。请将其层级设置为 2，或将变体作为简单产品导入到可配置产品下。',
                    'variant-structure-two-levels-mismatch'    => '变体结构 :code 有两个层级，因此简单产品行必须位于 variant_group 行之下，而不能直接位于可配置产品之下。',
                ],
            ],
        ],
        'categories' => [
            'title'      => '类别',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => '您无法删除与频道关联的根类别',
                    'used-by-products'              => '此分类或其子分类已分配给商品，无法删除。',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => '分类字段',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '分类字段代码 :code 已被使用。',
                    'code_not_found_to_delete' => '未找到用于删除的分类字段代码。',
                ],
            ],
        ],
        'attributes' => [
            'title'      => '属性',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => '属性代码 :code 已被使用。',
                    'code_not_found_to_delete'             => '未找到要删除的属性代码。',
                    'code_is_system_and_cannot_be_deleted' => '无法删除系统属性。',
                    'templates-unsupported'                => '只有没有输入验证且非唯一的文本和文本区域属性才能启用模板。',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => '产品关联',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => '\'%s\' 字段为必填项。',
                    'self-link-not-allowed'       => '产品 \'%s\' 不能与自身关联。',
                    'sku-not-found'               => '未找到 SKU 为 \'%s\' 的产品。',
                    'related-sku-not-found'       => '未找到 SKU 为 \'%s\' 的关联产品。',
                    'association-type-not-found'  => '关联类型 \'%s\' 不存在或未启用。',
                    'invalid-field-value'         => '关联字段提供了无效的值。',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => '属性组',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => '属性组代码 :code 已被使用。',
                    'code_not_found_to_delete'             => '未找到要删除的属性组代码。',
                    'code_is_system_and_cannot_be_deleted' => '无法删除系统属性组。',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => '属性族',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '属性族代码 :code 已被使用。',
                    'code_not_found_to_delete' => '未找到要删除的属性族代码。',
                    'invalid-attribute-group'  => '属性组“:code”不存在。',
                    'invalid-attribute'        => '属性“:code”不存在。',
                    'invalid-channel'          => '渠道“:code”不存在。',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => '属性选项',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '属性选项代码 :code 已被使用。',
                    'code_not_found_to_delete' => '未找到要删除的属性选项代码。',
                    'ambiguous-code-to-delete' => '选项代码 :code 存在于多个属性中；请添加 attribute_code。',
                    'used-by-products'         => '属性选项 :code 正被商品使用，无法删除。',
                    'locale-not-exist'         => '区域设置“:code”不存在。',
                    'invalid-attribute'        => '属性“:code”不存在。',
                ],
            ],
        ],
        'locales' => [
            'title'      => '语言',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => '语言代码 \'%s\' 已在此批次中导入。',
                    'code-not-found-to-delete'    => '系统中未找到代码为 \'%s\' 的语言。',
                    'invalid-status'              => '状态必须为 0 或 1（或留空表示默认启用）。',
                    'channel-related-locale-root' => '无法删除代码为 :code 的语言，因为它与某个渠道关联。',
                ],
            ],
        ],
        'channels' => [
            'title'      => '渠道',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => '未找到代码为 :code 的渠道，无法删除。',
                    'locale-not-found'         => '一个或多个语言不存在。',
                    'root-category-not-found'  => '根分类不存在。',
                    'currency-not-found'       => '一个或多个货币不存在。',
                    'invalid-locale'           => '语言不存在。',
                ],
            ],
        ],
        'currencies' => [
            'title'   => '货币',
            'filters' => [
                'status' => '状态',
                'enable' => '启用',
                'all'    => '全部',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => '状态必须为 0 或 1（或留空表示默认启用）。',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => '角色',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => '用户',
            'filters' => [
                'status' => '状态',
                'active' => '活跃',
                'all'    => '全部',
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
        'export-too-large'      => '此导出过大，无法运行：预计 :rows 行 × :columns 列（~:estimated）超出了可用空间（~:available）。请通过选择更少的渠道/区域（和属性）来缩小导出范围，然后重试。',
        'xls-too-many-columns'  => '此导出超过 :limit 列，这是 XLS 文件可容纳的上限。请选择 XLSX 或 CSV，或减少所选属性后重试。',
        'xls-too-many-rows'     => '此导出超过 :limit 行，这是 XLS 文件可容纳的上限。请选择 XLSX 或 CSV，或缩小导出范围后重试。',
        'xls-too-large'         => '此导出过大，无法转换为 XLS：:rows 行 × :columns 列超过了此服务器可转换的 :limit 个单元格。请选择 XLSX 或 CSV，或缩小导出范围后重试。',
        'xls-conversion-failed' => '无法用 XLS 版本替换导出文件。请重试，或选择 XLSX 或 CSV。',
        'fields'                => [
            'file-format'            => '文件格式',
            'with-media'             => '包含媒体',
            'with-associations'      => '包含关联',
            'with-associations-info' => '在导出中包含旧版 up_sells、cross_sells、related_products SKU 列表列',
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
            'file-name'      => '文件名',
            'file-name-info' => '文件名模板。可用变量：[code], [date], [time], [entity_type]',
            'file-path'      => '文件路径',
            'file-path-info' => '文件名模板。可用变量：[code], [date], [time], [entity_type]',
            'status'         => '状态',
            'enable'         => '启用',
            'all'            => '全部',
        ],
        'products' => [
            'title'              => '产品',
            'invalid-locales'    => '并非所有所选语言环境都适用于所选渠道。',
            'invalid-currencies' => '并非所有所选货币都适用于所选渠道。',
            'filters'            => [
                'channels'             => '渠道',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => '货币',
                'currencies-info'      => '价格属性按每个所选货币导出。留空则导出所有渠道货币。',
                'locales'              => '语言环境',
                'locales-info'         => '可本地化属性按每个所选语言环境导出一次。留空则导出所有渠道语言环境。',
                'attributes'           => '属性',
                'attributes-info'      => '仅导出所选属性。留空则导出该属性族中的所有属性。',
                'attribute-families'   => '属性族',
                'categories'           => '类别',
                'completeness'         => '完整度',
                'completeness-options' => [
                    'none'         => '无完整度条件',
                    'at-least-one' => '在至少一个所选语言环境中完整',
                    'all'          => '在所有所选语言环境中完整',
                ],
                'time-condition' => '时间条件',
                'time-options'   => [
                    'none'              => '无日期条件',
                    'last-n-days'       => '过去 N 天内更新的产品',
                    'between-dates'     => '在两个日期之间更新的产品',
                    'since-last-export' => '自上次导出以来更新的产品',
                ],
                'time-value'     => '天数',
                'time-date'      => '开始日期',
                'time-date-end'  => '结束日期',
                'status'         => '状态',
                'status-options' => [
                    'enable'  => '启用',
                    'disable' => '禁用',
                    'all'     => '全部',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => '标识符',
                'identifiers-info' => '每行粘贴一个 SKU / 标识符，仅导出这些产品。留空则导出所有产品。',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL 密钥：已为 SKU 为“%s”的商品生成了“%s”。',
                    'invalid-attribute-family'  => '属性系列列的值无效（属性系列不存在？）',
                    'invalid-type'              => '产品类型无效或不受支持',
                    'sku-not-found'             => '未找到指定 SKU 的产品',
                    'super-attribute-not-found' => '代码为“%s”的超级属性未找到或不属于属性系列：“%s”',
                ],
            ],
        ],
        'categories' => [
            'title' => '类别',
        ],
        'category-fields' => [
            'title' => '分类字段',
        ],
        'attributes' => [
            'title' => '属性',
        ],
        'product-associations' => [
            'title' => '产品关联',
        ],
        'attribute-groups' => [
            'title' => '属性组',
        ],
        'attribute-families' => [
            'title' => '属性族',
        ],
        'attribute-options' => [
            'title' => '属性选项',
        ],
        'locales' => [
            'title' => '语言',
        ],
        'channels' => [
            'title' => '渠道',
        ],
        'currencies' => [
            'title' => '货币',
        ],
        'roles' => [
            'title' => '角色',
        ],
        'users' => [
            'title'   => '用户',
            'filters' => [
                'status' => '状态',
                'active' => '启用',
                'all'    => '全部',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => '列号“%s”的标题为空。',
            'column-name-invalid'    => '无效的列名：“%s”。',
            'column-not-found'       => '未找到所需的列：%s。',
            'column-numbers'         => '列数与标题中的行数不对应。',
            'invalid-attribute'      => '标头包含无效属性：“%s”。',
            'invalid-boolean'        => '列“:column”的值为“:value”，不是布尔值。请使用 true, false, yes, no, on, off, 1 或 0。',
            'system'                 => '发生意外的系统错误。',
            'wrong-quotes'           => '使用弯引号代替直引号。',
            'file-empty'             => '文件为空或不包含标题行。请上传包含数据的有效文件。',
            'file-missing'           => '找不到此作业的源文件。请检查配置中的文件路径，然后重新上传文件。',
        ],
    ],
    'job' => [
        'started'                  => '作业执行开始',
        'completed'                => '作业执行完成',
        'stalled'                  => '该任务超过 :minutes 分钟没有响应，已标记为失败。执行它的工作进程很可能已被终止。',
        'reaped'                   => '已将 :count 个停滞的任务标记为失败。',
        'stopped'                  => '验证发现 :count 个错误，导入已停止。未导入任何行。',
        'rows-skipped'             => ':total 行中有 :count 行未通过验证，已被跳过。请下载错误报告查看受影响的行。',
        'trailing-rows-ignored'    => '从第 :row 行开始的行在 :columns 列中均没有值，已被忽略。',
        'module-disabled'          => ':type 作业类型属于已关闭的平台模块，因此无法运行。',
        'search-index-out-of-sync' => '无法为 :count 个已删除的产品更新搜索索引。请运行产品重建索引，将其从搜索中移除。',
        'buffer-requeued'          => '恢复时未找到导出缓冲区，因此正在重新导出 :count 个已处理的批次。',
        'migrate'                  => [
            'nothing-pending' => '公共磁盘上已没有被跟踪的文件。',
            'pending-heading' => '仍在公共磁盘上的文件（使用 --move 重新运行以迁移它们）：',
            'moved'           => '已将 :count 个文件移动到私有磁盘。',
            'failed-heading'  => '无法移动 :count 个文件，它们仍保留在公共磁盘上：',
        ],
    ],
];
