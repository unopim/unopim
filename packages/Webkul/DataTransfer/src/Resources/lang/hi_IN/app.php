<?php

return [
    'samples' => [
        'default'       => 'नमूना फ़ाइल',
        'variants'      => 'वैरिएंट उदाहरण',
        'multi-locale'  => 'बहु-लोकेल उदाहरण',
        'delete'        => 'हटाने का उदाहरण',
        'custom-fields' => 'कस्टम फ़ील्ड उदाहरण',
        'with-images'   => 'छवियों सहित नमूना (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'उत्पादों',
            'filters'    => [
                'clear-blank-values'      => 'खाली सेल के लिए मौजूदा मान हटाएँ',
                'clear-blank-values-info' => 'सक्षम होने पर, आयात की गई फ़ाइल के खाली सेल संबंधित मौजूदा उत्पाद विशेषता मान हटा देते हैं। अक्षम होने पर, मौजूदा मान बने रहते हैं। आयात फ़ाइल में शामिल न किए गए कॉलम अपरिवर्तित रहते हैं।',
            ],
            'validation' => [
                'invalid-unit' => 'इकाई ":unit", ":attribute" माप विशेषता के लिए मान्य इकाई नहीं है।',
                'errors'       => [
                    'duplicate-url-key'                        => 'यूआरएल कुंजी: \'%s\' SKU: \'%s\' वाले आइटम के लिए पहले से ही जेनरेट किया गया था।',
                    'invalid-attribute-family'                 => 'विशेषता परिवार कॉलम के लिए अमान्य मान (विशेषता परिवार मौजूद नहीं है?)',
                    'invalid-type'                             => 'उत्पाद प्रकार अमान्य है या समर्थित नहीं है',
                    'sku-not-found'                            => 'निर्दिष्ट SKU वाला उत्पाद नहीं मिला',
                    'super-attribute-not-found'                => 'कोड के साथ कॉन्फ़िगर करने योग्य विशेषता :code नहीं मिला या विशेषता परिवार :familyCode से संबंधित नहीं है',
                    'configurable-attributes-not-found'        => 'उत्पाद मॉडल बनाने के लिए कॉन्फ़िगर करने योग्य विशेषताओं की आवश्यकता होती है',
                    'configurable-attributes-wrong-type'       => 'केवल चुनिंदा प्रकार की विशेषताएँ जो स्थानीय या चैनल आधारित नहीं हैं, उन्हें कॉन्फ़िगर करने योग्य उत्पाद के लिए कॉन्फ़िगर करने योग्य विशेषताएँ होने की अनुमति है',
                    'variant-configurable-attribute-not-found' => 'वैरिएंट कॉन्फ़िगर करने योग्य विशेषता :code बनाने के लिए आवश्यक है',
                    'value-skipped-for-level'                  => ':sku: :code का मान छोड़ दिया गया क्योंकि यह किसी अन्य वेरिएंट स्तर का है।',
                    'not-unique-variant-product'               => 'समान कॉन्फ़िगर करने योग्य विशेषताओं वाला एक उत्पाद पहले से मौजूद है।',
                    'channel-not-exist'                        => 'यह चैनल मौजूद नहीं है.',
                    'locale-not-in-channel'                    => 'यह स्थान चैनल में चयनित नहीं है.',
                    'locale-not-exist'                         => 'यह स्थान मौजूद नहीं है',
                    'not-unique-value'                         => ':code मान अद्वितीय होना चाहिए।',
                    'incorrect-family-for-variant'             => 'परिवार मूल परिवार के समान ही होना चाहिए',
                    'parent-not-exist'                         => 'अभिभावक मौजूद नहीं है.',
                    'variant-structure-not-found'              => 'इस विशेषता परिवार के लिए वेरिएंट संरचना :code मौजूद नहीं है।',
                    'variant-structure-levels-mismatch'        => 'वेरिएंट संरचना :code में केवल एक स्तर है, इसलिए यह variant_group पंक्तियों को धारण नहीं कर सकती। इसके स्तर 2 पर सेट करें या वेरिएंट को कॉन्फ़िगर करने योग्य उत्पाद के अंतर्गत सरल उत्पादों के रूप में आयात करें।',
                    'variant-structure-two-levels-mismatch'    => 'वेरिएंट संरचना :code में दो स्तर हैं, इसलिए सरल उत्पाद पंक्तियाँ सीधे कॉन्फ़िगर करने योग्य उत्पाद के अंतर्गत नहीं, बल्कि किसी variant_group पंक्ति के अंतर्गत होनी चाहिए।',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'श्रेणियाँ',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'आप किसी चैनल से संबद्ध रूट श्रेणी को नहीं हटा सकते',
                    'used-by-products'              => 'यह श्रेणी या इसकी कोई उप-श्रेणी उत्पादों को असाइन की गई है और इसे हटाया नहीं जा सकता।',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'श्रेणी फ़ील्ड',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'श्रेणी फ़ील्ड कोड :code पहले से उपयोग में है।',
                    'code_not_found_to_delete' => 'हटाने के लिए श्रेणी फ़ील्ड कोड नहीं मिला।',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'विशेषताएँ',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'विशेषता कोड :code पहले से ही उपयोग में है।',
                    'code_not_found_to_delete'             => 'हटाने के लिए विशेषता कोड नहीं मिला।',
                    'code_is_system_and_cannot_be_deleted' => 'सिस्टम विशेषता को हटाया नहीं जा सकता।',
                    'templates-unsupported'                => 'टेम्पलेट केवल उन टेक्स्ट और टेक्स्टएरिया विशेषताओं पर सक्षम किए जा सकते हैं जिनमें कोई इनपुट सत्यापन नहीं है और जो अद्वितीय नहीं हैं।',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'उत्पाद संबंध',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => '\'%s\' फ़ील्ड आवश्यक है।',
                    'self-link-not-allowed'       => 'उत्पाद \'%s\' को स्वयं से संबद्ध नहीं किया जा सकता।',
                    'sku-not-found'               => 'SKU \'%s\' वाला उत्पाद नहीं मिला।',
                    'related-sku-not-found'       => 'SKU \'%s\' वाला संबंधित उत्पाद नहीं मिला।',
                    'association-type-not-found'  => 'संबंध प्रकार \'%s\' मौजूद नहीं है या निष्क्रिय है।',
                    'invalid-field-value'         => 'संबंध फ़ील्ड के लिए अमान्य मान प्रदान किया गया।',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'विशेषता समूह',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'विशेषता समूह कोड :code पहले से ही उपयोग में है।',
                    'code_not_found_to_delete'             => 'हटाने के लिए विशेषता समूह कोड नहीं मिला।',
                    'code_is_system_and_cannot_be_deleted' => 'सिस्टम विशेषता समूह को हटाया नहीं जा सकता।',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'विशेषता परिवार',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'विशेषता परिवार कोड :code पहले से ही उपयोग में है।',
                    'code_not_found_to_delete' => 'हटाने के लिए विशेषता परिवार कोड नहीं मिला।',
                    'invalid-attribute-group'  => 'विशेषता समूह ":code" मौजूद नहीं है।',
                    'invalid-attribute'        => 'विशेषता ":code" मौजूद नहीं है।',
                    'invalid-channel'          => 'चैनल ":code" मौजूद नहीं है।',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'विशेषता विकल्प',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'विशेषता विकल्प कोड :code पहले से ही उपयोग में है।',
                    'code_not_found_to_delete' => 'हटाने के लिए विशेषता विकल्प कोड नहीं मिला।',
                    'ambiguous-code-to-delete' => 'विकल्प कोड :code एक से अधिक विशेषताओं में मौजूद है; attribute_code जोड़ें।',
                    'used-by-products'         => 'एट्रिब्यूट विकल्प :code का उपयोग उत्पादों द्वारा किया जा रहा है और इसे हटाया नहीं जा सकता।',
                    'locale-not-exist'         => 'लोकेल ":code" मौजूद नहीं है।',
                    'invalid-attribute'        => 'विशेषता ":code" मौजूद नहीं है।',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'भाषाएँ',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'भाषा कोड \'%s\' इस बैच में पहले ही आयात किया जा चुका है।',
                    'code-not-found-to-delete'    => 'कोड \'%s\' वाली भाषा सिस्टम में नहीं मिली।',
                    'invalid-status'              => 'स्थिति 0 या 1 होनी चाहिए (या डिफ़ॉल्ट सक्षम के लिए खाली)।',
                    'channel-related-locale-root' => 'आप कोड :code वाली भाषा को हटा नहीं सकते क्योंकि यह एक चैनल से जुड़ी है।',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'चैनल',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'कोड :code वाला चैनल हटाने के लिए नहीं मिला।',
                    'locale-not-found'         => 'एक या अधिक भाषाएँ मौजूद नहीं हैं।',
                    'root-category-not-found'  => 'मूल श्रेणी मौजूद नहीं है।',
                    'currency-not-found'       => 'एक या अधिक मुद्राएँ मौजूद नहीं हैं।',
                    'invalid-locale'           => 'यह भाषा मौजूद नहीं है।',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'मुद्राओं',
            'filters' => [
                'status' => 'स्थिति',
                'enable' => 'सक्षम',
                'all'    => 'सभी',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'स्थिति 0 या 1 होनी चाहिए (या डिफ़ॉल्ट सक्षम के लिए खाली)।',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'भूमिकाएँ',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'उपयोगकर्ताओं',
            'filters' => [
                'status' => 'स्थिति',
                'active' => 'सक्रिय',
                'all'    => 'सभी',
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
        'export-too-large'      => 'यह निर्यात चलाने के लिए बहुत बड़ा है: अनुमानित :rows पंक्तियाँ × :columns स्तंभ (~:estimated) उपलब्ध स्थान (~:available) से अधिक हैं। कम चैनल/लोकेल (और विशेषताएँ) चुनकर निर्यात को सीमित करें और पुनः प्रयास करें।',
        'xls-too-many-columns'  => 'इस निर्यात में :limit से अधिक स्तंभ हैं, जो एक XLS फ़ाइल की अधिकतम सीमा है। XLSX या CSV चुनें, या कम विशेषताएँ चुनें, और पुनः प्रयास करें।',
        'xls-too-many-rows'     => 'इस निर्यात में :limit से अधिक पंक्तियाँ हैं, जो एक XLS फ़ाइल की अधिकतम सीमा है। XLSX या CSV चुनें, या निर्यात को सीमित करें, और पुनः प्रयास करें।',
        'xls-too-large'         => 'यह एक्सपोर्ट XLS में बदलने के लिए बहुत बड़ा है: :rows पंक्तियाँ × :columns कॉलम उन :limit सेल से अधिक हैं जिन्हें यह सर्वर बदल सकता है। XLSX या CSV चुनें, या एक्सपोर्ट को सीमित करें, और फिर से प्रयास करें।',
        'xls-conversion-failed' => 'एक्सपोर्ट फ़ाइल को उसके XLS संस्करण से बदला नहीं जा सका। फिर से प्रयास करें, या XLSX या CSV चुनें।',
        'fields'                => [
            'file-format'            => 'फ़ाइल प्रारूप',
            'with-media'             => 'मीडिया के साथ',
            'with-associations'      => 'संबंधों सहित',
            'with-associations-info' => 'निर्यात में पुराने up_sells, cross_sells और related_products SKU-सूची कॉलम शामिल करें',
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
            'file-name'      => 'फ़ाइल का नाम',
            'file-name-info' => 'फ़ाइल के नाम का प्रारूप। उपलब्ध टोकन: [code], [date], [time], [entity_type]',
            'file-path'      => 'दस्तावेज पथ',
            'file-path-info' => 'फ़ाइल के नाम का प्रारूप। उपलब्ध टोकन: [code], [date], [time], [entity_type]',
            'status'         => 'स्थिति',
            'enable'         => 'सक्षम',
            'all'            => 'सभी',
        ],
        'products' => [
            'title'              => 'उत्पादों',
            'invalid-locales'    => 'चयनित सभी लोकेल चयनित चैनलों के लिए उपलब्ध नहीं हैं।',
            'invalid-currencies' => 'चयनित सभी मुद्राएँ चयनित चैनलों के लिए उपलब्ध नहीं हैं।',
            'filters'            => [
                'channels'             => 'चैनल',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'मुद्राएँ',
                'currencies-info'      => 'मूल्य विशेषताएँ प्रत्येक चयनित मुद्रा के लिए निर्यात की जाती हैं। सभी चैनल मुद्राएँ निर्यात करने के लिए खाली छोड़ें।',
                'locales'              => 'लोकेल',
                'locales-info'         => 'स्थानीयकरण योग्य विशेषताएँ प्रत्येक चयनित लोकेल के लिए एक बार निर्यात की जाती हैं। सभी चैनल लोकेल निर्यात करने के लिए खाली छोड़ें।',
                'attributes'           => 'विशेषताएँ',
                'attributes-info'      => 'केवल चयनित विशेषताएँ निर्यात की जाती हैं। परिवार की सभी विशेषताएँ निर्यात करने के लिए खाली छोड़ें।',
                'attribute-families'   => 'विशेषता परिवार',
                'categories'           => 'श्रेणियाँ',
                'completeness'         => 'पूर्णता',
                'completeness-options' => [
                    'none'         => 'पूर्णता पर कोई शर्त नहीं',
                    'at-least-one' => 'कम से कम एक चयनित लोकेल में पूर्ण',
                    'all'          => 'सभी चयनित लोकेल में पूर्ण',
                ],
                'time-condition' => 'समय शर्त',
                'time-options'   => [
                    'none'              => 'कोई दिनांक शर्त नहीं',
                    'last-n-days'       => 'पिछले N दिनों में अपडेट किए गए उत्पाद',
                    'between-dates'     => 'दो तिथियों के बीच अपडेट किए गए उत्पाद',
                    'since-last-export' => 'पिछले निर्यात के बाद से अपडेट किए गए उत्पाद',
                ],
                'time-value'     => 'दिनों की संख्या',
                'time-date'      => 'प्रारंभ तिथि',
                'time-date-end'  => 'समाप्ति तिथि',
                'status'         => 'स्थिति',
                'status-options' => [
                    'enable'  => 'सक्षम',
                    'disable' => 'अक्षम',
                    'all'     => 'सभी',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'पहचानकर्ता',
                'identifiers-info' => 'केवल उन उत्पादों को निर्यात करने के लिए प्रति पंक्ति एक SKU / पहचानकर्ता पेस्ट करें। सभी उत्पादों को निर्यात करने के लिए खाली छोड़ें।',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL कुंजी: \'%s\' SKU: \'%s\' वाले आइटम के लिए पहले से ही जेनरेट किया गया था।',
                    'invalid-attribute-family'  => 'विशेषता परिवार कॉलम के लिए अमान्य मान (विशेषता परिवार मौजूद नहीं है?)',
                    'invalid-type'              => 'उत्पाद प्रकार अमान्य है या समर्थित नहीं है',
                    'sku-not-found'             => 'निर्दिष्ट SKU वाला उत्पाद नहीं मिला',
                    'super-attribute-not-found' => 'कोड के साथ सुपर विशेषता: \'%s\' नहीं मिला या विशेषता परिवार से संबंधित नहीं है: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'श्रेणियाँ',
        ],
        'category-fields' => [
            'title' => 'श्रेणी फ़ील्ड',
        ],
        'attributes' => [
            'title' => 'विशेषताएँ',
        ],
        'product-associations' => [
            'title' => 'उत्पाद संबंध',
        ],
        'attribute-groups' => [
            'title' => 'विशेषता समूह',
        ],
        'attribute-families' => [
            'title' => 'विशेषता परिवार',
        ],
        'attribute-options' => [
            'title' => 'विशेषता विकल्प',
        ],
        'locales' => [
            'title' => 'भाषाएँ',
        ],
        'channels' => [
            'title' => 'चैनल',
        ],
        'currencies' => [
            'title' => 'मुद्राओं',
        ],
        'roles' => [
            'title' => 'भूमिकाएँ',
        ],
        'users' => [
            'title'   => 'उपयोगकर्ताओं',
            'filters' => [
                'status' => 'स्थिति',
                'active' => 'सक्रिय',
                'all'    => 'सभी',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'कॉलम संख्या "%s" में खाली हेडर हैं।',
            'column-name-invalid'    => 'अमान्य स्तंभ नाम: "%s"।',
            'column-not-found'       => 'आवश्यक कॉलम नहीं मिले: %s.',
            'column-numbers'         => 'स्तंभों की संख्या शीर्षलेख में पंक्तियों की संख्या से मेल नहीं खाती.',
            'invalid-attribute'      => 'शीर्षलेख में अमान्य विशेषताएँ शामिल हैं: "%s"।',
            'invalid-boolean'        => 'कॉलम ":column" का मान ":value" है, जो बूलियन नहीं है। true, false, yes, no, on, off, 1 या 0 का उपयोग करें।',
            'system'                 => 'एक अप्रत्याशित सिस्टम त्रुटि उत्पन्न हुई.',
            'wrong-quotes'           => 'सीधे उद्धरणों के स्थान पर घुंघराले उद्धरणों का प्रयोग किया गया।',
            'file-empty'             => 'फ़ाइल खाली है या इसमें शीर्षक पंक्ति नहीं है। कृपया डेटा वाली एक वैध फ़ाइल अपलोड करें।',
            'file-missing'           => 'इस जॉब की स्रोत फ़ाइल नहीं मिली। प्रोफ़ाइल में फ़ाइल पथ जाँचें, फिर फ़ाइल दोबारा अपलोड करें।',
        ],
    ],
    'job' => [
        'started'                  => 'कार्य निष्पादन प्रारंभ हुआ',
        'completed'                => 'कार्य निष्पादन पूरा हुआ',
        'stalled'                  => 'कार्य :minutes मिनट से अधिक समय तक प्रतिक्रिया नहीं दे रहा था और इसे विफल चिह्नित कर दिया गया। संभवतः इसे चलाने वाली प्रक्रिया समाप्त हो गई थी।',
        'reaped'                   => ':count रुके हुए कार्यों को विफल चिह्नित किया गया।',
        'stopped'                  => 'सत्यापन के बाद :count त्रुटियों के कारण आयात रोक दिया गया। कोई पंक्ति आयात नहीं की गई।',
        'rows-skipped'             => ':total में से :count पंक्तियाँ सत्यापन में विफल रहीं और छोड़ दी गईं। प्रभावित पंक्तियाँ देखने के लिए त्रुटि रिपोर्ट डाउनलोड करें।',
        'trailing-rows-ignored'    => 'पंक्ति :row से आगे की पंक्तियों में :columns कॉलम में से किसी में भी कोई मान नहीं है, इसलिए उन्हें अनदेखा किया गया।',
        'module-disabled'          => 'जॉब प्रकार :type एक ऐसे प्लेटफ़ॉर्म मॉड्यूल का है जो बंद है, इसलिए इसे चलाया नहीं जा सकता।',
        'search-index-out-of-sync' => ':count हटाए गए उत्पादों के लिए सर्च इंडेक्स अपडेट नहीं हो सका। उन्हें सर्च से हटाने के लिए उत्पाद रीइंडेक्स चलाएँ।',
        'buffer-requeued'          => 'पुनः आरंभ करने पर निर्यात बफ़र नहीं मिला, इसलिए :count पहले से संसाधित बैच फिर से निर्यात किए जा रहे हैं।',
        'migrate'                  => [
            'nothing-pending' => 'सार्वजनिक डिस्क पर अब कोई ट्रैक की गई फ़ाइल शेष नहीं है।',
            'pending-heading' => 'फ़ाइलें जो अभी भी सार्वजनिक डिस्क पर हैं (उन्हें स्थानांतरित करने के लिए --move के साथ फिर से चलाएँ):',
            'moved'           => ':count फ़ाइल(ें) निजी डिस्क पर स्थानांतरित की गईं।',
            'failed-heading'  => ':count फ़ाइल(ें) स्थानांतरित नहीं की जा सकीं और सार्वजनिक डिस्क पर ही रहीं:',
        ],
    ],
];
