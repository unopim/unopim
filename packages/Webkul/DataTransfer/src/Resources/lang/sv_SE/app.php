<?php

return [
    'samples' => [
        'default'       => 'Exempelfil',
        'variants'      => 'Exempel med varianter',
        'multi-locale'  => 'Flerspråkigt exempel',
        'delete'        => 'Exempel på borttagning',
        'custom-fields' => 'Exempel med anpassade fält',
        'with-images'   => 'Exempel med bilder (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produkter',
            'filters'    => [
                'clear-blank-values'      => 'Rensa befintliga värden för tomma celler',
                'clear-blank-values-info' => 'När det är aktiverat rensar tomma celler i den importerade filen motsvarande befintliga produktattributvärden. När det är inaktiverat behålls befintliga värden. Kolumner som inte finns med i importfilen förblir oförändrade.',
            ],
            'validation' => [
                'invalid-unit' => 'Enheten ":unit" är inte en giltig enhet för mätattributet ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL-suffix: \'%s\' har redan skapats för en artikel med SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Ogiltigt värde för attributfamiljens kolumn (attributfamiljen finns inte?)',
                    'invalid-type'                             => 'Produktens typ är ogiltig eller inte stöds',
                    'sku-not-found'                            => 'Produkt med angiven SKU hittades inte',
                    'super-attribute-not-found'                => 'Konfigurerbart attribut med kod: \'%s\' hittades inte eller tillhör inte attributfamiljen: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Konfigurerbara attribut krävs för att skapa produktmodell',
                    'configurable-attributes-wrong-type'       => 'Endast attribut av typ som inte är baserade på plats eller kanal får vara konfigurerbara attribut för en konfigurerbar produkt',
                    'variant-configurable-attribute-not-found' => 'Variantkonfigurerbart attribut: :code krävs för att skapa',
                    'value-skipped-for-level'                  => ':sku: värdet för :code hoppades över eftersom det tillhör en annan variantnivå.',
                    'not-unique-variant-product'               => 'En produkt med samma konfigurerbara attribut finns redan.',
                    'channel-not-exist'                        => 'Denna kanal finns inte.',
                    'locale-not-in-channel'                    => 'Denna plats är inte vald i kanalen.',
                    'locale-not-exist'                         => 'Denna plats finns inte',
                    'not-unique-value'                         => 'Värdet :code måste vara unikt.',
                    'incorrect-family-for-variant'             => 'Familjen måste vara samma som huvudfamiljen',
                    'parent-not-exist'                         => 'Föräldern finns inte.',
                    'variant-structure-not-found'              => 'Variantstrukturen :code finns inte för denna attributfamilj.',
                    'variant-structure-levels-mismatch'        => 'Variantstrukturen :code har bara en nivå och kan därför inte innehålla variant_group-rader. Ställ in dess nivåer på 2 eller importera varianterna som enkla produkter under den konfigurerbara produkten.',
                    'variant-structure-two-levels-mismatch'    => 'Variantstrukturen :code har två nivåer, så enkla rader måste ligga under en variant_group-rad och inte direkt under den konfigurerbara produkten.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Kategorier',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Du kan inte radera rotkategorin som är associerad med en kanal',
                    'used-by-products'              => 'Den här kategorin eller någon av dess underkategorier är tilldelad produkter och kan inte tas bort.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Kategorifält',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Kategorifältskod :code används redan.',
                    'code_not_found_to_delete' => 'Kategorifältskod hittades inte för borttagning.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Attribut',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributkoden :code används redan.',
                    'code_not_found_to_delete'             => 'Attributkoden för borttagning hittades inte.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattributet kan inte tas bort.',
                    'templates-unsupported'                => 'Mallar kan endast aktiveras för text- och textområdesattribut som saknar inmatningsvalidering och inte är unika.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Produktassociationer',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Fältet \'%s\' är obligatoriskt.',
                    'self-link-not-allowed'       => 'Produkten \'%s\' kan inte kopplas till sig själv.',
                    'sku-not-found'               => 'Produkt med SKU \'%s\' hittades inte.',
                    'related-sku-not-found'       => 'Relaterad produkt med SKU \'%s\' hittades inte.',
                    'association-type-not-found'  => 'Associationstypen \'%s\' finns inte eller är inaktiv.',
                    'invalid-field-value'         => 'Ogiltigt värde angavs för ett associationsfält.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Attributgrupper',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributgruppskoden :code används redan.',
                    'code_not_found_to_delete'             => 'Attributgruppskoden för borttagning hittades inte.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattributgruppen kan inte tas bort.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Attributfamiljer',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributfamiljkoden :code används redan.',
                    'code_not_found_to_delete' => 'Attributfamiljkoden för borttagning hittades inte.',
                    'invalid-attribute-group'  => 'Attributgruppen ":code" existerar inte.',
                    'invalid-attribute'        => 'Attributet ":code" existerar inte.',
                    'invalid-channel'          => 'Kanalen ":code" existerar inte.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Attributalternativ',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributalternativkoden :code används redan.',
                    'code_not_found_to_delete' => 'Attributalternativkoden för borttagning hittades inte.',
                    'ambiguous-code-to-delete' => 'Alternativkoden :code finns på mer än ett attribut; lägg till attribute_code.',
                    'used-by-products'         => 'Attributalternativet :code används av produkter och kan inte tas bort.',
                    'locale-not-exist'         => 'Språkinställningen ":code" existerar inte.',
                    'invalid-attribute'        => 'Attributet ":code" existerar inte.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Språk',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Språkkoden \'%s\' har redan importerats i denna batch.',
                    'code-not-found-to-delete'    => 'Språk med koden \'%s\' hittades inte i systemet.',
                    'invalid-status'              => 'Status måste vara 0 eller 1 (eller tom för standard aktiverad).',
                    'channel-related-locale-root' => 'Du kan inte ta bort språket med kod :code eftersom det är kopplat till en kanal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Kanaler',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Kanal med kod :code hittades inte för borttagning.',
                    'locale-not-found'         => 'Ett eller flera språk finns inte.',
                    'root-category-not-found'  => 'Rotkategori finns inte.',
                    'currency-not-found'       => 'En eller flera valutor finns inte.',
                    'invalid-locale'           => 'Språket finns inte.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Valutor',
            'filters' => [
                'status' => 'Status',
                'enable' => 'Aktivera',
                'all'    => 'Alla',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Status måste vara 0 eller 1 (eller tom för standard aktiverad).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Roller',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Användare',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktiv',
                'all'    => 'Alla',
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
        'export-too-large'      => 'Den här exporten är för stor för att köras: uppskattade :rows rader × :columns kolumner (~:estimated) överskrider det tillgängliga utrymmet (~:available). Begränsa exporten genom att välja färre kanaler/språk (och attribut) och försök igen.',
        'xls-too-many-columns'  => 'Den här exporten har fler än :limit kolumner, vilket är det maximala en XLS-fil kan innehålla. Välj XLSX eller CSV, eller välj färre attribut, och försök igen.',
        'xls-too-many-rows'     => 'Den här exporten har fler än :limit rader, vilket är det maximala en XLS-fil kan innehålla. Välj XLSX eller CSV, eller begränsa exporten, och försök igen.',
        'xls-too-large'         => 'Den här exporten är för stor för att konverteras till XLS: :rows rader × :columns kolumner är fler än de :limit celler som den här servern kan konvertera. Välj XLSX eller CSV, eller begränsa exporten, och försök igen.',
        'xls-conversion-failed' => 'Exportfilen kunde inte ersättas med sin XLS-version. Försök igen, eller välj XLSX eller CSV.',
        'fields'                => [
            'file-format'            => 'Filformat',
            'with-media'             => 'Med media',
            'with-associations'      => 'Med kopplingar',
            'with-associations-info' => 'Inkludera de gamla SKU-listkolumnerna (up_sells, cross_sells och related_products) i exporten',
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
            'file-name'      => 'Filnamn',
            'file-name-info' => 'Mönster för filnamn. Platshållare: [code], [date], [time], [entity_type]',
            'file-path'      => 'Fil Sökväg',
            'file-path-info' => 'Mönster för filnamn. Platshållare: [code], [date], [time], [entity_type]',
            'status'         => 'Status',
            'enable'         => 'Aktiverad',
            'all'            => 'Alla',
        ],
        'products' => [
            'title'              => 'Produkter',
            'invalid-locales'    => 'Alla valda språk är inte tillgängliga för de valda kanalerna.',
            'invalid-currencies' => 'Alla valda valutor är inte tillgängliga för de valda kanalerna.',
            'filters'            => [
                'channels'             => 'Kanaler',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Valutor',
                'currencies-info'      => 'Prisattribut exporteras per vald valuta. Lämna tomt för att exportera alla kanalvalutor.',
                'locales'              => 'Språk',
                'locales-info'         => 'Lokaliserbara attribut exporteras en gång per valt språk. Lämna tomt för att exportera alla kanalspråk.',
                'attributes'           => 'Attribut',
                'attributes-info'      => 'Endast de valda attributen exporteras. Lämna tomt för att exportera alla attribut i familjen.',
                'attribute-families'   => 'Attributfamiljer',
                'categories'           => 'Kategorier',
                'completeness'         => 'Fullständighet',
                'completeness-options' => [
                    'none'         => 'Inget villkor för fullständighet',
                    'at-least-one' => 'Komplett på minst ett valt språk',
                    'all'          => 'Komplett på alla valda språk',
                ],
                'time-condition' => 'Tidsvillkor',
                'time-options'   => [
                    'none'              => 'Inget datumvillkor',
                    'last-n-days'       => 'Produkter uppdaterade de senaste N dagarna',
                    'between-dates'     => 'Produkter uppdaterade mellan två datum',
                    'since-last-export' => 'Produkter uppdaterade sedan senaste exporten',
                ],
                'time-value'     => 'Antal dagar',
                'time-date'      => 'Startdatum',
                'time-date-end'  => 'Slutdatum',
                'status'         => 'Status',
                'status-options' => [
                    'enable'  => 'Aktiverad',
                    'disable' => 'Inaktiverad',
                    'all'     => 'Alla',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identifierare',
                'identifiers-info' => 'Klistra in ett SKU / en identifierare per rad för att endast exportera dessa produkter. Lämna tomt för att exportera alla produkter.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL-suffix: \'%s\' har redan skapats för en artikel med SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Ogiltigt värde för attributfamiljens kolumn (attributfamiljen finns inte?)',
                    'invalid-type'              => 'Produktens typ är ogiltig eller inte stöds',
                    'sku-not-found'             => 'Produkt med angiven SKU hittades inte',
                    'super-attribute-not-found' => 'Konfigurerbart attribut med kod: \'%s\' hittades inte eller tillhör inte attributfamiljen: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Kategorier',
        ],
        'category-fields' => [
            'title' => 'Kategorifält',
        ],
        'attributes' => [
            'title' => 'Attribut',
        ],
        'product-associations' => [
            'title' => 'Produktassociationer',
        ],
        'attribute-groups' => [
            'title' => 'Attributgrupper',
        ],
        'attribute-families' => [
            'title' => 'Attributfamiljer',
        ],
        'attribute-options' => [
            'title' => 'Attributalternativ',
        ],
        'locales' => [
            'title' => 'Språk',
        ],
        'channels' => [
            'title' => 'Kanaler',
        ],
        'currencies' => [
            'title' => 'Valutor',
        ],
        'roles' => [
            'title' => 'Roller',
        ],
        'users' => [
            'title'   => 'Användare',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktiv',
                'all'    => 'Alla',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Kolumner med nummer "%s" har tomma rubriker.',
            'column-name-invalid'    => 'Ogiltiga kolumnnamn: "%s".',
            'column-not-found'       => 'Krävda kolumner hittades inte: %s.',
            'column-numbers'         => 'Antalet kolumner överensstämmer inte med antalet rader i rubriken.',
            'invalid-attribute'      => 'Rubriken innehåller ogiltiga attribut: "%s".',
            'invalid-boolean'        => 'Kolumnen ":column" har värdet ":value", som inte är ett booleskt värde. Använd true, false, yes, no, on, off, 1 eller 0.',
            'system'                 => 'Ett oväntat systemfel inträffade.',
            'wrong-quotes'           => 'Krokiga citattecken användes i stället för raka citattecken.',
            'file-empty'             => 'Filen är tom eller innehåller ingen rubrikrad. Vänligen ladda upp en giltig fil med data.',
            'file-missing'           => 'Källfilen för det här jobbet kunde inte hittas. Kontrollera filsökvägen i profilen och ladda upp filen igen.',
        ],
    ],
    'job' => [
        'started'                  => 'Jobbutförande påbörjades',
        'completed'                => 'Jobbutförande slutfört',
        'stalled'                  => 'Jobbet slutade svara i mer än :minutes minuter och markerades som misslyckat. Processen som körde det avbröts sannolikt.',
        'reaped'                   => ':count fastnade jobb markerades som misslyckade.',
        'stopped'                  => 'Importen stoppades efter validering med :count fel. Inga rader importerades.',
        'rows-skipped'             => ':count av :total rader klarade inte valideringen och hoppades över. Ladda ner felrapporten för att se de berörda raderna.',
        'trailing-rows-ignored'    => 'Rader från rad :row och framåt saknar värde i kolumnerna :columns och ignorerades.',
        'module-disabled'          => 'Jobbtypen :type tillhör en plattformsmodul som är avstängd och kan därför inte köras.',
        'search-index-out-of-sync' => 'Sökindexet kunde inte uppdateras för :count borttagna produkter. Kör omindexeringen av produkter för att ta bort dem från sökningen.',
        'buffer-requeued'          => 'Exportbufferten hittades inte vid återupptagning, så :count redan bearbetade batcher exporteras igen.',
        'migrate'                  => [
            'nothing-pending' => 'Det finns inga spårade filer kvar på den publika disken.',
            'pending-heading' => 'Filer som fortfarande finns på den publika disken (kör igen med --move för att flytta dem):',
            'moved'           => ':count fil(er) flyttades till den privata disken.',
            'failed-heading'  => ':count fil(er) kunde inte flyttas och blev kvar på den publika disken:',
        ],
    ],
];
