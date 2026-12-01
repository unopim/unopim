<?php

return [
    'samples' => [
        'default'       => '샘플 파일',
        'variants'      => '변형 예시',
        'multi-locale'  => '다국어 예시',
        'delete'        => '삭제 예시',
        'custom-fields' => '사용자 정의 필드 예시',
        'with-images'   => '이미지 포함 샘플 (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => '제품',
            'filters'    => [
                'clear-blank-values'      => '빈 셀의 기존 값 지우기',
                'clear-blank-values-info' => '활성화하면 가져온 파일의 빈 셀이 해당하는 기존 상품 속성 값을 지웁니다. 비활성화하면 기존 값이 유지됩니다. 가져오기 파일에 포함되지 않은 열은 변경되지 않습니다.',
            ],
            'validation' => [
                'invalid-unit' => '":unit" 단위는 ":attribute" 측정 속성에 유효한 단위가 아닙니다.',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL 키: \'%s\'는 SKU: \'%s\'를 가진 항목에 이미 생성되었습니다.',
                    'invalid-attribute-family'                 => '속성 가족 열에 유효하지 않은 값(속성 가족이 존재하지 않음?)',
                    'invalid-type'                             => '제품 유형이 잘못되었거나 지원되지 않음',
                    'sku-not-found'                            => '지정된 SKU를 가진 제품을 찾을 수 없습니다',
                    'super-attribute-not-found'                => '코드: \'%s\'의 구성 가능한 속성이 찾을 수 없거나 속성 가족: \'%s\'에 속하지 않음 :code :familyCode',
                    'configurable-attributes-not-found'        => '구성 가능한 속성이 제품 모델을 생성하기 위해 필요함',
                    'configurable-attributes-wrong-type'       => '구성 가능한 제품을 위한 구성 가능한 속성으로 지역이나 채널 기반이 아닌 속성만 선택할 수 있음',
                    'variant-configurable-attribute-not-found' => '생성하려는 변형 구성 가능한 속성: :code이 필요함',
                    'value-skipped-for-level'                  => ':sku: :code 값은 다른 변형 수준에 속하므로 건너뛰었습니다.',
                    'not-unique-variant-product'               => '같은 구성 가능한 속성이 있는 제품이 이미 존재함.',
                    'channel-not-exist'                        => '이 채널이 존재하지 않음.',
                    'locale-not-in-channel'                    => '이 로컬은 채널에서 선택되지 않음.',
                    'locale-not-exist'                         => '이 로컬이 존재하지 않음',
                    'not-unique-value'                         => ':code 값은 고유해야 함.',
                    'incorrect-family-for-variant'             => '가족은 부모 가족과 동일해야 함',
                    'parent-not-exist'                         => '부모가 존재하지 않음.',
                    'variant-structure-not-found'              => '이 속성 패밀리에는 변형 구조 :code 가 존재하지 않습니다.',
                    'variant-structure-levels-mismatch'        => '변형 구조 :code 는 레벨이 하나뿐이므로 variant_group 행을 담을 수 없습니다. 레벨을 2로 설정하거나 변형을 구성 가능한 상품 아래의 단순 상품으로 가져오세요.',
                    'variant-structure-two-levels-mismatch'    => '변형 구조 :code 는 레벨이 두 개이므로 단순 상품 행은 구성 가능한 상품 바로 아래가 아니라 variant_group 행 아래에 있어야 합니다.',
                ],
            ],
        ],
        'categories' => [
            'title'      => '카테고리',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => '채널과 관련된 루트 카테고리를 삭제할 수 없음',
                    'used-by-products'              => '이 카테고리 또는 하위 카테고리가 상품에 할당되어 있어 삭제할 수 없습니다.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => '카테고리 필드',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '카테고리 필드 코드 :code 는 이미 사용 중입니다.',
                    'code_not_found_to_delete' => '삭제할 카테고리 필드 코드를 찾을 수 없습니다.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => '속성',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => '속성 코드 :code는 이미 사용 중입니다.',
                    'code_not_found_to_delete'             => '삭제할 속성 코드를 찾을 수 없습니다.',
                    'code_is_system_and_cannot_be_deleted' => '시스템 속성은 삭제할 수 없습니다.',
                    'templates-unsupported'                => '템플릿은 입력 유효성 검사가 없고 고유하지 않은 텍스트 및 텍스트 영역 속성에서만 활성화할 수 있습니다.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => '제품 연관 관계',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => '\'%s\' 필드는 필수입니다.',
                    'self-link-not-allowed'       => '제품 \'%s\'은(는) 자기 자신과 연결할 수 없습니다.',
                    'sku-not-found'               => 'SKU \'%s\'에 해당하는 제품을 찾을 수 없습니다.',
                    'related-sku-not-found'       => 'SKU \'%s\'에 해당하는 연관 제품을 찾을 수 없습니다.',
                    'association-type-not-found'  => '연관 유형 \'%s\'이(가) 존재하지 않거나 비활성 상태입니다.',
                    'invalid-field-value'         => '연관 필드에 유효하지 않은 값이 지정되었습니다.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => '속성 그룹',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => '속성 그룹 코드 :code는 이미 사용 중입니다.',
                    'code_not_found_to_delete'             => '삭제할 속성 그룹 코드를 찾을 수 없습니다.',
                    'code_is_system_and_cannot_be_deleted' => '시스템 속성 그룹은 삭제할 수 없습니다.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => '속성 계열',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '속성 계열 코드 :code는 이미 사용 중입니다.',
                    'code_not_found_to_delete' => '삭제할 속성 계열 코드를 찾을 수 없습니다.',
                    'invalid-attribute-group'  => '속성 그룹 ":code"가 존재하지 않습니다.',
                    'invalid-attribute'        => '속성 ":code"가 존재하지 않습니다.',
                    'invalid-channel'          => '채널 ":code"가 존재하지 않습니다.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => '속성 옵션',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => '속성 옵션 코드 :code는 이미 사용 중입니다.',
                    'code_not_found_to_delete' => '삭제할 속성 옵션 코드를 찾을 수 없습니다.',
                    'ambiguous-code-to-delete' => '옵션 코드 :code이(가) 둘 이상의 속성에 존재합니다. attribute_code를 추가하세요.',
                    'used-by-products'         => '속성 옵션 :code은(는) 상품에서 사용 중이므로 삭제할 수 없습니다.',
                    'locale-not-exist'         => '로캘 ":code"가 존재하지 않습니다.',
                    'invalid-attribute'        => '속성 ":code"가 존재하지 않습니다.',
                ],
            ],
        ],
        'locales' => [
            'title'      => '로케일',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => '로케일 코드 \'%s\' 는 이 배치에서 이미 가져왔습니다.',
                    'code-not-found-to-delete'    => '코드 \'%s\' 의 로케일을 시스템에서 찾을 수 없습니다.',
                    'invalid-status'              => '상태는 0 또는 1이어야 합니다 (또는 기본 활성화를 위해 비워둡니다).',
                    'channel-related-locale-root' => '코드 :code 의 로케일은 채널과 연결되어 있으므로 삭제할 수 없습니다.',
                ],
            ],
        ],
        'channels' => [
            'title'      => '채널',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => '코드 :code 인 채널을 삭제할 수 없습니다.',
                    'locale-not-found'         => '하나 이상의 로케일이 존재하지 않습니다.',
                    'root-category-not-found'  => '루트 카테고리가 존재하지 않습니다.',
                    'currency-not-found'       => '하나 이상의 통화가 존재하지 않습니다.',
                    'invalid-locale'           => '로케일이 존재하지 않습니다.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => '통화',
            'filters' => [
                'status' => '상태',
                'enable' => '활성화',
                'all'    => '전체',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => '상태는 0 또는 1이어야 합니다 (또는 기본 활성화를 위해 비워둡니다).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => '역할',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => '사용자',
            'filters' => [
                'status' => '상태',
                'active' => '활성',
                'all'    => '전체',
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
        'export-too-large'      => '이 내보내기는 너무 커서 실행할 수 없습니다: 예상 :rows 행 × :columns 열(~:estimated)이 사용 가능한 공간(~:available)을 초과합니다. 채널/로케일(및 속성)을 줄여 범위를 좁힌 후 다시 시도하세요.',
        'xls-too-many-columns'  => '이 내보내기에는 XLS 파일이 담을 수 있는 최대치인 :limit열을 초과하는 열이 있습니다. XLSX 또는 CSV를 선택하거나 속성을 줄인 후 다시 시도하세요.',
        'xls-too-many-rows'     => '이 내보내기에는 XLS 파일이 담을 수 있는 최대치인 :limit행을 초과하는 행이 있습니다. XLSX 또는 CSV를 선택하거나 내보내기 범위를 좁힌 후 다시 시도하세요.',
        'xls-too-large'         => '이 내보내기는 너무 커서 XLS로 변환할 수 없습니다: :rows행 × :columns열은 이 서버가 변환할 수 있는 :limit개 셀을 초과합니다. XLSX 또는 CSV를 선택하거나 내보내기 범위를 좁힌 후 다시 시도하세요.',
        'xls-conversion-failed' => '내보내기 파일을 XLS 버전으로 교체하지 못했습니다. 다시 시도하거나 XLSX 또는 CSV를 선택하세요.',
        'fields'                => [
            'file-format'            => '파일 형식',
            'with-media'             => '미디어 포함',
            'with-associations'      => '연관 관계 포함',
            'with-associations-info' => '레거시 up_sells, cross_sells, related_products SKU 목록 열을 내보내기에 포함합니다',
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
            'file-name'      => '파일 이름',
            'file-name-info' => '파일 이름 패턴. 사용 가능한 토큰: [code], [date], [time], [entity_type]',
            'file-path'      => '파일 경로',
            'file-path-info' => '파일 이름 패턴. 사용 가능한 토큰: [code], [date], [time], [entity_type]',
            'status'         => '상태',
            'enable'         => '활성화',
            'all'            => '전체',
        ],
        'products' => [
            'title'              => '제품',
            'invalid-locales'    => '선택한 로케일이 모두 선택한 채널에서 사용 가능한 것은 아닙니다.',
            'invalid-currencies' => '선택한 통화가 모두 선택한 채널에서 사용 가능한 것은 아닙니다.',
            'filters'            => [
                'channels'             => '채널',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => '통화',
                'currencies-info'      => '가격 속성은 선택한 통화별로 내보내집니다. 모든 채널 통화를 내보내려면 비워 두세요.',
                'locales'              => '로케일',
                'locales-info'         => '현지화 가능한 속성은 선택한 로케일마다 한 번씩 내보내집니다. 모든 채널 로케일을 내보내려면 비워 두세요.',
                'attributes'           => '속성',
                'attributes-info'      => '선택한 속성만 내보내집니다. 패밀리의 모든 속성을 내보내려면 비워 두세요.',
                'attribute-families'   => '속성 패밀리',
                'categories'           => '카테고리',
                'completeness'         => '완전성',
                'completeness-options' => [
                    'none'         => '완전성 조건 없음',
                    'at-least-one' => '선택한 하나 이상의 로케일에서 완전',
                    'all'          => '선택한 모든 로케일에서 완전',
                ],
                'time-condition' => '시간 조건',
                'time-options'   => [
                    'none'              => '날짜 조건 없음',
                    'last-n-days'       => '지난 N일 동안 업데이트된 제품',
                    'between-dates'     => '두 날짜 사이에 업데이트된 제품',
                    'since-last-export' => '마지막 내보내기 이후 업데이트된 제품',
                ],
                'time-value'     => '일수',
                'time-date'      => '시작일',
                'time-date-end'  => '종료일',
                'status'         => '상태',
                'status-options' => [
                    'enable'  => '활성화',
                    'disable' => '비활성화',
                    'all'     => '전체',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => '식별자',
                'identifiers-info' => '해당 제품만 내보내려면 한 줄에 하나의 SKU / 식별자를 붙여넣으세요. 모든 제품을 내보내려면 비워 두세요.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL 키: \'%s\'는 SKU: \'%s\'를 가진 항목에 이미 생성되었습니다.',
                    'invalid-attribute-family'  => '속성 가족 열에 유효하지 않은 값(속성 가족이 존재하지 않음?)',
                    'invalid-type'              => '제품 유형이 잘못되었거나 지원되지 않음',
                    'sku-not-found'             => '지정된 SKU를 가진 제품을 찾을 수 없습니다',
                    'super-attribute-not-found' => '코드: \'%s\'의 구성 가능한 속성이 찾을 수 없거나 속성 가족: \'%s\'에 속하지 않음',
                ],
            ],
        ],
        'categories' => [
            'title' => '카테고리',
        ],
        'category-fields' => [
            'title' => '카테고리 필드',
        ],
        'attributes' => [
            'title' => '속성',
        ],
        'product-associations' => [
            'title' => '제품 연관 관계',
        ],
        'attribute-groups' => [
            'title' => '속성 그룹',
        ],
        'attribute-families' => [
            'title' => '속성 계열',
        ],
        'attribute-options' => [
            'title' => '속성 옵션',
        ],
        'locales' => [
            'title' => '로케일',
        ],
        'channels' => [
            'title' => '채널',
        ],
        'currencies' => [
            'title' => '통화',
        ],
        'roles' => [
            'title' => '역할',
        ],
        'users' => [
            'title'   => '사용자',
            'filters' => [
                'status' => '상태',
                'active' => '활성',
                'all'    => '전체',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => '열 번호 "%s"에 빈 머리글이 있습니다.',
            'column-name-invalid'    => '유효하지 않은 열 이름: "%s".',
            'column-not-found'       => '필수 열을 찾을 수 없습니다: %s.',
            'column-numbers'         => '열 수가 헤더의 행 수와 일치하지 않습니다.',
            'invalid-attribute'      => '헤더에 유효하지 않은 속성이 있습니다: "%s".',
            'invalid-boolean'        => '열 ":column"의 값 ":value"은(는) 불리언이 아닙니다. true, false, yes, no, on, off, 1 또는 0을 사용하세요.',
            'system'                 => '예기치 않은 시스템 오류가 발생했습니다.',
            'wrong-quotes'           => '쌍따옴표 대신 곧은 따옴표가 사용되었습니다.',
            'file-empty'             => '파일이 비어 있거나 헤더 행이 없습니다. 데이터가 포함된 유효한 파일을 업로드하세요.',
            'file-missing'           => '이 작업의 소스 파일을 찾을 수 없습니다. 프로필의 파일 경로를 확인한 후 파일을 다시 업로드하세요.',
        ],
    ],
    'job' => [
        'started'                  => '작업 실행 시작됨',
        'completed'                => '작업 실행 완료됨',
        'stalled'                  => '작업이 :minutes분 넘게 응답하지 않아 실패로 표시되었습니다. 작업을 실행하던 워커가 종료된 것으로 보입니다.',
        'reaped'                   => '중단된 작업 :count건을 실패로 표시했습니다.',
        'stopped'                  => '검증 결과 오류 :count건으로 가져오기를 중단했습니다. 가져온 행이 없습니다.',
        'rows-skipped'             => ':total개 행 중 :count개 행이 검증에 실패하여 건너뛰었습니다. 해당 행을 확인하려면 오류 보고서를 다운로드하세요.',
        'trailing-rows-ignored'    => ':row행부터의 행은 :column 열에 값이 없어 무시되었습니다.',
        'module-disabled'          => '작업 유형 :type은(는) 꺼져 있는 플랫폼 모듈에 속해 있어 실행할 수 없습니다.',
        'search-index-out-of-sync' => '삭제된 제품 :count개의 검색 인덱스를 업데이트하지 못했습니다. 검색에서 제거하려면 제품 재색인을 실행하세요.',
        'buffer-requeued'          => '재개 시 내보내기 버퍼를 찾을 수 없어 이미 처리된 :count개의 배치를 다시 내보냅니다.',
        'migrate'                  => [
            'nothing-pending' => '공개 디스크에 남아 있는 추적 파일이 없습니다.',
            'pending-heading' => '아직 공개 디스크에 있는 파일 (이동하려면 --move와 함께 다시 실행하세요):',
            'moved'           => ':count개의 파일을 비공개 디스크로 이동했습니다.',
            'failed-heading'  => ':count개의 파일을 이동하지 못해 공개 디스크에 남아 있습니다:',
        ],
    ],
];
