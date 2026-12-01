<?php

return [
    'samples' => [
        'default'       => 'Fișier exemplu',
        'variants'      => 'Exemplu de variante',
        'multi-locale'  => 'Exemplu multilingv',
        'delete'        => 'Exemplu de ștergere',
        'custom-fields' => 'Exemplu de câmpuri personalizate',
        'with-images'   => 'Exemplu cu imagini (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produse',
            'filters'    => [
                'clear-blank-values'      => 'Șterge valorile existente pentru celulele goale',
                'clear-blank-values-info' => 'Când este activată, celulele goale din fișierul importat șterg valorile existente corespunzătoare ale atributelor de produs. Când este dezactivată, valorile existente sunt păstrate. Coloanele care nu sunt incluse în fișierul de import rămân neschimbate.',
            ],
            'validation' => [
                'invalid-unit' => 'Unitatea ":unit" nu este o unitate validă pentru atributul de măsură ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'Cheie URL: \'%s\' a fost deja generată pentru un articol cu SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Valoare invalidă pentru coloana familiei de atribute (familia de atribute nu există?)',
                    'invalid-type'                             => 'Tip de produs invalid sau neacceptat',
                    'sku-not-found'                            => 'Produsul cu SKU specificat nu a fost găsit',
                    'super-attribute-not-found'                => 'Atribut configurabil cu codul: \'%s\' nu a fost găsit sau nu aparține familiei de atribute: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Atributele configurabile sunt necesare pentru a crea model de produs',
                    'configurable-attributes-wrong-type'       => 'Doar atributele de tip care nu se bazează pe locație sau canal pot fi atribute configurabile pentru un produs configurabil',
                    'variant-configurable-attribute-not-found' => 'Atribut configurabil variant: :code este necesar pentru a crea',
                    'value-skipped-for-level'                  => ':sku: valoarea pentru :code a fost omisă deoarece aparține altui nivel de variantă.',
                    'not-unique-variant-product'               => 'Un produs cu aceleași atribute configurabile deja există.',
                    'channel-not-exist'                        => 'Canalul acesta nu există.',
                    'locale-not-in-channel'                    => 'Această locație nu este selectată în canal.',
                    'locale-not-exist'                         => 'Această locație nu există',
                    'not-unique-value'                         => 'Valoarea :code trebuie să fie unică.',
                    'incorrect-family-for-variant'             => 'Familia trebuie să fie aceeași cu familia principală',
                    'parent-not-exist'                         => 'Părintele nu există.',
                    'variant-structure-not-found'              => 'Structura de variante :code nu există pentru această familie de atribute.',
                    'variant-structure-levels-mismatch'        => 'Structura de variante :code are un singur nivel, deci nu poate conține rânduri variant_group. Setați nivelurile la 2 sau importați variantele ca produse simple sub produsul configurabil.',
                    'variant-structure-two-levels-mismatch'    => 'Structura de variante :code are două niveluri, deci rândurile de produse simple trebuie plasate sub un rând variant_group, nu direct sub produsul configurabil.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Categorii',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Nu poți șterge categoria rădăcină asociată unui canal',
                    'used-by-products'              => 'Această categorie sau una dintre subcategoriile ei este atribuită unor produse și nu poate fi ștearsă.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Câmpuri categorie',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Codul câmpului de categorie :code este deja utilizat.',
                    'code_not_found_to_delete' => 'Codul câmpului de categorie nu a fost găsit pentru ștergere.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Atribute',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Codul atributului :code este deja utilizat.',
                    'code_not_found_to_delete'             => 'Codul atributului nu a fost găsit pentru ștergere.',
                    'code_is_system_and_cannot_be_deleted' => 'Atributul de sistem nu poate fi șters.',
                    'templates-unsupported'                => 'Șabloanele pot fi activate doar pentru atributele de tip text și câmp text care nu au validare a intrării și nu sunt unice.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Asocieri de produse',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Câmpul \'%s\' este obligatoriu.',
                    'self-link-not-allowed'       => 'Produsul \'%s\' nu poate fi asociat cu el însuși.',
                    'sku-not-found'               => 'Produsul cu SKU \'%s\' nu a fost găsit.',
                    'related-sku-not-found'       => 'Produsul asociat cu SKU \'%s\' nu a fost găsit.',
                    'association-type-not-found'  => 'Tipul de asociere \'%s\' nu există sau este inactiv.',
                    'invalid-field-value'         => 'Valoare nevalidă furnizată pentru un câmp de asociere.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Grupuri de atribute',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Codul grupului de atribute :code este deja utilizat.',
                    'code_not_found_to_delete'             => 'Codul grupului de atribute nu a fost găsit pentru ștergere.',
                    'code_is_system_and_cannot_be_deleted' => 'Grupul de atribute de sistem nu poate fi șters.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Familii de atribute',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Codul familiei de atribute :code este deja utilizat.',
                    'code_not_found_to_delete' => 'Codul familiei de atribute nu a fost găsit pentru ștergere.',
                    'invalid-attribute-group'  => 'Grupul de atribute ":code" nu există.',
                    'invalid-attribute'        => 'Atributul ":code" nu există.',
                    'invalid-channel'          => 'Canalul ":code" nu există.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Opțiuni atribute',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Codul opțiunii atributului :code este deja utilizat.',
                    'code_not_found_to_delete' => 'Codul opțiunii atributului nu a fost găsit pentru ștergere.',
                    'ambiguous-code-to-delete' => 'Codul opțiunii :code există la mai multe atribute; adăugați attribute_code.',
                    'used-by-products'         => 'Opțiunea de atribut :code este folosită de produse și nu poate fi ștearsă.',
                    'locale-not-exist'         => 'Numele de localizare ":code" nu există.',
                    'invalid-attribute'        => 'Atributul ":code" nu există.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Limbi',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Codul limbii \'%s\' a fost deja importat în acest lot.',
                    'code-not-found-to-delete'    => 'Limba cu codul \'%s\' nu a fost găsită în sistem.',
                    'invalid-status'              => 'Statusul trebuie să fie 0 sau 1 (sau gol pentru activat implicit).',
                    'channel-related-locale-root' => 'Nu puteți șterge limba cu codul :code deoarece este asociată unui canal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Canale',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Canalul cu codul :code nu a fost găsit pentru ștergere.',
                    'locale-not-found'         => 'Una sau mai multe limbi nu există.',
                    'root-category-not-found'  => 'Categoria rădăcină nu există.',
                    'currency-not-found'       => 'Una sau mai multe valute nu există.',
                    'invalid-locale'           => 'Limba nu există.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Monede',
            'filters' => [
                'status' => 'Stare',
                'enable' => 'Activat',
                'all'    => 'Toate',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Statusul trebuie să fie 0 sau 1 (sau gol pentru activat implicit).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Roluri',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Utilizatori',
            'filters' => [
                'status' => 'Stare',
                'active' => 'Activ',
                'all'    => 'Toate',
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
        'export-too-large'      => 'Acest export este prea mare pentru a fi rulat: aproximativ :rows rânduri × :columns coloane (~:estimated) depășesc spațiul disponibil (~:available). Restrângeți exportul selectând mai puține canale/limbi (și atribute) și încercați din nou.',
        'xls-too-many-columns'  => 'Acest export are mai mult de :limit coloane, maximul pe care îl poate conține un fișier XLS. Alegeți XLSX sau CSV ori selectați mai puține atribute și încercați din nou.',
        'xls-too-many-rows'     => 'Acest export are mai mult de :limit rânduri, maximul pe care îl poate conține un fișier XLS. Alegeți XLSX sau CSV ori restrângeți exportul și încercați din nou.',
        'xls-too-large'         => 'Acest export este prea mare pentru a fi convertit în XLS: :rows rânduri × :columns coloane depășesc cele :limit celule pe care acest server le poate converti. Alegeți XLSX sau CSV ori restrângeți exportul și încercați din nou.',
        'xls-conversion-failed' => 'Fișierul de export nu a putut fi înlocuit cu versiunea sa XLS. Încercați din nou sau alegeți XLSX sau CSV.',
        'fields'                => [
            'file-format'            => 'Format fișier',
            'with-media'             => 'Cu media',
            'with-associations'      => 'Cu asocieri',
            'with-associations-info' => 'Include coloanele vechi cu liste de SKU-uri (up_sells, cross_sells și related_products) în export',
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
            'file-name'      => 'Numele fișierului',
            'file-name-info' => 'Șablon pentru numele fișierului. Variabile: [code], [date], [time], [entity_type]',
            'file-path'      => 'Calea Fișierului',
            'file-path-info' => 'Șablon pentru numele fișierului. Variabile: [code], [date], [time], [entity_type]',
            'status'         => 'Stare',
            'enable'         => 'Activat',
            'all'            => 'Toate',
        ],
        'products' => [
            'title'              => 'Produse',
            'invalid-locales'    => 'Nu toate limbile selectate sunt disponibile pentru canalele selectate.',
            'invalid-currencies' => 'Nu toate monedele selectate sunt disponibile pentru canalele selectate.',
            'filters'            => [
                'channels'             => 'Canale',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Monede',
                'currencies-info'      => 'Atributele de preț sunt exportate pentru fiecare monedă selectată. Lăsați gol pentru a exporta toate monedele canalului.',
                'locales'              => 'Localizări',
                'locales-info'         => 'Atributele localizabile sunt exportate o dată pentru fiecare limbă selectată. Lăsați gol pentru a exporta toate limbile canalului.',
                'attributes'           => 'Atribute',
                'attributes-info'      => 'Sunt exportate doar atributele selectate. Lăsați gol pentru a exporta toate atributele din familie.',
                'attribute-families'   => 'Familii de atribute',
                'categories'           => 'Categorii',
                'completeness'         => 'Completitudine',
                'completeness-options' => [
                    'none'         => 'Fără condiție de completitudine',
                    'at-least-one' => 'Complet în cel puțin o limbă selectată',
                    'all'          => 'Complet în toate limbile selectate',
                ],
                'time-condition' => 'Condiție de timp',
                'time-options'   => [
                    'none'              => 'Fără condiție de dată',
                    'last-n-days'       => 'Produse actualizate în ultimele N zile',
                    'between-dates'     => 'Produse actualizate între două date',
                    'since-last-export' => 'Produse actualizate de la ultimul export',
                ],
                'time-value'     => 'Număr de zile',
                'time-date'      => 'Data de început',
                'time-date-end'  => 'Data de sfârșit',
                'status'         => 'Stare',
                'status-options' => [
                    'enable'  => 'Activat',
                    'disable' => 'Dezactivat',
                    'all'     => 'Toate',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identificatori',
                'identifiers-info' => 'Lipiți câte un SKU / identificator pe linie pentru a exporta doar acele produse. Lăsați gol pentru a exporta toate produsele.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'Cheie URL: \'%s\' a fost deja generată pentru un articol cu SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Valoare invalidă pentru coloana familiei de atribute (familia de atribute nu există?)',
                    'invalid-type'              => 'Tip de produs invalid sau neacceptat',
                    'sku-not-found'             => 'Produsul cu SKU specificat nu a fost găsit',
                    'super-attribute-not-found' => 'Atribut configurabil cu codul: \'%s\' nu a fost găsit sau nu aparține familiei de atribute: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Categorii',
        ],
        'category-fields' => [
            'title' => 'Câmpuri categorie',
        ],
        'attributes' => [
            'title' => 'Atribute',
        ],
        'product-associations' => [
            'title' => 'Asocieri de produse',
        ],
        'attribute-groups' => [
            'title' => 'Grupuri de atribute',
        ],
        'attribute-families' => [
            'title' => 'Familii de atribute',
        ],
        'attribute-options' => [
            'title' => 'Opțiuni atribute',
        ],
        'locales' => [
            'title' => 'Limbi',
        ],
        'channels' => [
            'title' => 'Canale',
        ],
        'currencies' => [
            'title' => 'Monede',
        ],
        'roles' => [
            'title' => 'Roluri',
        ],
        'users' => [
            'title'   => 'Utilizatori',
            'filters' => [
                'status' => 'Stare',
                'active' => 'Activ',
                'all'    => 'Toate',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Coloanele numărului "%s" au antete goale.',
            'column-name-invalid'    => 'Anteturi de coloane invalide: "%s".',
            'column-not-found'       => 'Coloanele necesare nu au fost găsite: %s.',
            'column-numbers'         => 'Numărul de coloane nu corespunde numărului de rânduri din antet.',
            'invalid-attribute'      => 'Antetul conține atribute invalide: "%s".',
            'invalid-boolean'        => 'Coloana ":column" are valoarea ":value", care nu este un boolean. Utilizați true, false, yes, no, on, off, 1 sau 0.',
            'system'                 => 'A apărut o eroare sistemică neașteptată.',
            'wrong-quotes'           => 'A fost utilizată virgulă în loc de virgulă directă.',
            'file-empty'             => 'Fișierul este gol sau nu conține un rând de antet. Vă rugăm să încărcați un fișier valid cu date.',
            'file-missing'           => 'Fișierul sursă pentru această sarcină nu a fost găsit. Verificați calea fișierului din profil, apoi încărcați fișierul din nou.',
        ],
    ],
    'job' => [
        'started'                  => 'Start executie job',
        'completed'                => 'Finalizare executie job',
        'stalled'                  => 'Sarcina nu a mai răspuns timp de peste :minutes minute și a fost marcată ca eșuată. Procesul care o executa a fost probabil oprit.',
        'reaped'                   => 'Au fost marcate :count sarcini blocate ca eșuate.',
        'stopped'                  => 'Importul a fost oprit după validare cu :count erori. Niciun rând nu a fost importat.',
        'rows-skipped'             => ':count din :total rânduri nu au trecut validarea și au fost omise. Descărcați raportul de erori pentru a vedea rândurile afectate.',
        'trailing-rows-ignored'    => 'Rândurile începând cu rândul :row nu au nicio valoare în coloanele :columns și au fost ignorate.',
        'module-disabled'          => 'Tipul de job :type aparține unui modul al platformei care este dezactivat, așa că nu poate rula.',
        'search-index-out-of-sync' => 'Indexul de căutare nu a putut fi actualizat pentru :count produse șterse. Rulați reindexarea produselor pentru a le elimina din căutare.',
        'buffer-requeued'          => 'Bufferul de export nu a fost găsit la reluare, așa că :count loturi deja procesate sunt exportate din nou.',
        'migrate'                  => [
            'nothing-pending' => 'Nu mai există fișiere urmărite pe discul public.',
            'pending-heading' => 'Fișiere care sunt încă pe discul public (rulați din nou cu --move pentru a le muta):',
            'moved'           => 'S-au mutat :count fișier(e) pe discul privat.',
            'failed-heading'  => 'Nu s-au putut muta :count fișier(e) și au rămas pe discul public:',
        ],
    ],
];
