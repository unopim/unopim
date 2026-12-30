<?php

return [
    'samples' => [
        'default'       => 'Eksempelfil',
        'variants'      => 'Eksempel med varianter',
        'multi-locale'  => 'Eksempel med flere sprog',
        'delete'        => 'Eksempel på sletning',
        'custom-fields' => 'Eksempel med brugerdefinerede felter',
        'with-images'   => 'Eksempel med billeder (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produkter',
            'filters'    => [
                'clear-blank-values'      => 'Ryd eksisterende værdier for tomme celler',
                'clear-blank-values-info' => 'Når aktiveret, rydder tomme celler i den importerede fil de tilsvarende eksisterende produktattributværdier. Når deaktiveret, bevares eksisterende værdier. Kolonner, der ikke er med i importfilen, forbliver uændrede.',
            ],
            'validation' => [
                'invalid-unit' => 'Enheden ":unit" er ikke en gyldig enhed for måleattributten ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL nøgle: \'%s\' blev allerede genereret for en vare med SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Ugyldig værdi for attributfamilie kolonne (attributfamilien eksisterer ikke?)',
                    'invalid-type'                             => 'Produkttypen er ugyldig eller ikke understøttet',
                    'sku-not-found'                            => 'Produkt med angivet SKU ikke fundet',
                    'super-attribute-not-found'                => 'Konfigurerbart attribut med kode: \'%s\' ikke fundet eller tilhører ikke attributfamilie: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Konfigurerbare attributter kræves for at oprette produktmodel',
                    'configurable-attributes-wrong-type'       => 'Kun valg af typen attributter, som ikke er lokation eller kanalbaserede, er tilladt som konfigurerbare attributter for en konfigurerbar produkt',
                    'variant-configurable-attribute-not-found' => 'Variant konfigurerbart attribut: :code er nødvendigt for at oprette',
                    'value-skipped-for-level'                  => ':sku: værdien for :code blev sprunget over, fordi den tilhører et andet variantniveau.',
                    'not-unique-variant-product'               => 'Produkt med samme konfigurerbare attributter eksisterer allerede.',
                    'channel-not-exist'                        => 'Dette kanal eksisterer ikke.',
                    'locale-not-in-channel'                    => 'Denne lokation er ikke valgt i kanalen.',
                    'locale-not-exist'                         => 'Denne lokation eksisterer ikke',
                    'not-unique-value'                         => 'Værdien :code skal være unik.',
                    'incorrect-family-for-variant'             => 'Familien skal være den samme som forældrefamilien',
                    'parent-not-exist'                         => 'Forælderen findes ikke.',
                    'variant-structure-not-found'              => 'Variantstrukturen :code findes ikke for denne attributfamilie.',
                    'variant-structure-levels-mismatch'        => 'Variantstrukturen :code har kun ét niveau, så den kan ikke indeholde variant_group-rækker. Sæt dens niveauer til 2, eller importer varianterne som simple produkter under det konfigurerbare produkt.',
                    'variant-structure-two-levels-mismatch'    => 'Variantstrukturen :code har to niveauer, så simple rækker skal ligge under en variant_group-række og ikke direkte under det konfigurerbare produkt.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Kategorier',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Du kan ikke slette rodkategorien, der er knyttet til en kanal',
                    'used-by-products'              => 'Denne kategori eller en af dens underkategorier er tildelt produkter og kan ikke slettes.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Kategorifelter',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Kategorifeltskode :code er allerede i brug.',
                    'code_not_found_to_delete' => 'Kategorifeltskode blev ikke fundet til sletning.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Attributter',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributkoden :code er allerede i brug.',
                    'code_not_found_to_delete'             => 'Attributkode blev ikke fundet til sletning.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattribut kan ikke slettes.',
                    'templates-unsupported'                => 'Skabeloner kan kun aktiveres på tekst- og tekstområdeattributter, der ikke har indtastningsvalidering og ikke er unikke.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Produktassociationer',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Feltet \'%s\' er påkrævet.',
                    'self-link-not-allowed'       => 'Produktet \'%s\' kan ikke tilknyttes sig selv.',
                    'sku-not-found'               => 'Produkt med SKU \'%s\' blev ikke fundet.',
                    'related-sku-not-found'       => 'Relateret produkt med SKU \'%s\' blev ikke fundet.',
                    'association-type-not-found'  => 'Associationstypen \'%s\' findes ikke eller er inaktiv.',
                    'invalid-field-value'         => 'Ugyldig værdi angivet for et associationsfelt.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Attributgrupper',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributgruppekoden :code er allerede i brug.',
                    'code_not_found_to_delete'             => 'Attributgruppekode blev ikke fundet til sletning.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattributgruppe kan ikke slettes.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Attributfamilier',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributfamiliekoden :code er allerede i brug.',
                    'code_not_found_to_delete' => 'Attributfamiliekode blev ikke fundet til sletning.',
                    'invalid-attribute-group'  => 'Attributgruppen ":code" findes ikke.',
                    'invalid-attribute'        => 'Attributten ":code" findes ikke.',
                    'invalid-channel'          => 'Kanalen ":code" findes ikke.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Attributindstillinger',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributindstillingskoden :code er allerede i brug.',
                    'code_not_found_to_delete' => 'Attributindstillingskode blev ikke fundet til sletning.',
                    'ambiguous-code-to-delete' => 'Indstillingskoden :code findes på mere end én attribut; tilføj attribute_code.',
                    'used-by-products'         => 'Attributmuligheden :code bruges af produkter og kan ikke slettes.',
                    'locale-not-exist'         => 'Sprog ":code" findes ikke.',
                    'invalid-attribute'        => 'Attributten ":code" findes ikke.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Sprog',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Sprogkoden \'%s\' er allerede importeret i denne batch.',
                    'code-not-found-to-delete'    => 'Sprog med koden \'%s\' blev ikke fundet i systemet.',
                    'invalid-status'              => 'Status skal være 0 eller 1 (eller tom for standard aktiveret).',
                    'channel-related-locale-root' => 'Du kan ikke slette sproget med koden :code, da det er knyttet til en kanal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Kanaler',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Kanal med koden :code blev ikke fundet til sletning.',
                    'locale-not-found'         => 'En eller flere sprog findes ikke.',
                    'root-category-not-found'  => 'Rodkategorien findes ikke.',
                    'currency-not-found'       => 'En eller flere valutaer findes ikke.',
                    'invalid-locale'           => 'Sproget findes ikke.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Valutaer',
            'filters' => [
                'status' => 'Status',
                'enable' => 'Aktiver',
                'all'    => 'Alle',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Status skal være 0 eller 1 (eller tom for standard aktiveret).',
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
            'title'   => 'Brugere',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktiv',
                'all'    => 'Alle',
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
        'export-too-large'      => 'Denne eksport er for stor til at køre: anslået :rows rækker × :columns kolonner (~:estimated) overstiger den tilgængelige plads (~:available). Indsnævr eksporten ved at vælge færre kanaler/sprog (og attributter), og prøv igen.',
        'xls-too-many-columns'  => 'Denne eksport har mere end :limit kolonner, hvilket er det maksimale en XLS-fil kan indeholde. Vælg XLSX eller CSV, eller vælg færre attributter, og prøv igen.',
        'xls-too-many-rows'     => 'Denne eksport har mere end :limit rækker, hvilket er det maksimale en XLS-fil kan indeholde. Vælg XLSX eller CSV, eller indsnævr eksporten, og prøv igen.',
        'xls-too-large'         => 'Denne eksport er for stor til at blive konverteret til XLS: :rows rækker × :columns kolonner er mere end de :limit celler, denne server kan konvertere. Vælg XLSX eller CSV, eller indsnævr eksporten, og prøv igen.',
        'xls-conversion-failed' => 'Eksportfilen kunne ikke erstattes med dens XLS-version. Prøv igen, eller vælg XLSX eller CSV.',
        'fields'                => [
            'file-format'            => 'Filformat',
            'with-media'             => 'Med medier',
            'with-associations'      => 'Med tilknytninger',
            'with-associations-info' => 'Inkluder de gamle SKU-listekolonner (up_sells, cross_sells og related_products) i eksporten',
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
            'file-name'      => 'Filnavn',
            'file-name-info' => 'Mønster for filnavn. Pladsholdere: [code], [date], [time], [entity_type]',
            'file-path'      => 'Filsti',
            'file-path-info' => 'Mønster for filnavn. Pladsholdere: [code], [date], [time], [entity_type]',
            'status'         => 'Status',
            'enable'         => 'Aktiveret',
            'all'            => 'Alle',
        ],
        'products' => [
            'title'              => 'Produkter',
            'invalid-locales'    => 'Ikke alle valgte sprog er tilgængelige for de valgte kanaler.',
            'invalid-currencies' => 'Ikke alle valgte valutaer er tilgængelige for de valgte kanaler.',
            'filters'            => [
                'channels'             => 'Kanaler',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Valutaer',
                'currencies-info'      => 'Prisattributter eksporteres pr. valgt valuta. Lad feltet være tomt for at eksportere alle kanalvalutaer.',
                'locales'              => 'Sprog',
                'locales-info'         => 'Lokaliserbare attributter eksporteres én gang pr. valgt sprog. Lad feltet være tomt for at eksportere alle kanalsprog.',
                'attributes'           => 'Attributter',
                'attributes-info'      => 'Kun de valgte attributter eksporteres. Lad feltet være tomt for at eksportere alle attributter i familien.',
                'attribute-families'   => 'Attributfamilier',
                'categories'           => 'Kategorier',
                'completeness'         => 'Fuldstændighed',
                'completeness-options' => [
                    'none'         => 'Ingen betingelse for fuldstændighed',
                    'at-least-one' => 'Fuldstændig på mindst ét valgt sprog',
                    'all'          => 'Fuldstændig på alle valgte sprog',
                ],
                'time-condition' => 'Tidsbetingelse',
                'time-options'   => [
                    'none'              => 'Ingen datobetingelse',
                    'last-n-days'       => 'Produkter opdateret inden for de seneste N dage',
                    'between-dates'     => 'Produkter opdateret mellem to datoer',
                    'since-last-export' => 'Produkter opdateret siden sidste eksport',
                ],
                'time-value'     => 'Antal dage',
                'time-date'      => 'Startdato',
                'time-date-end'  => 'Slutdato',
                'status'         => 'Status',
                'status-options' => [
                    'enable'  => 'Aktiveret',
                    'disable' => 'Deaktiveret',
                    'all'     => 'Alle',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identifikatorer',
                'identifiers-info' => 'Indsæt ét SKU / én identifikator pr. linje for kun at eksportere disse produkter. Lad feltet være tomt for at eksportere alle produkter.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL nøgle: \'%s\' blev allerede genereret for en vare med SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Ugyldig værdi for attributfamilie kolonne (attributfamilien eksisterer ikke?)',
                    'invalid-type'              => 'Produkttypen er ugyldig eller ikke understøttet',
                    'sku-not-found'             => 'Produkt med angivet SKU ikke fundet',
                    'super-attribute-not-found' => 'Super attribut med kode: \'%s\' ikke fundet eller tilhører ikke attributfamilie: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Kategorier',
        ],
        'category-fields' => [
            'title' => 'Kategorifelter',
        ],
        'attributes' => [
            'title' => 'Attributter',
        ],
        'product-associations' => [
            'title' => 'Produktassociationer',
        ],
        'attribute-groups' => [
            'title' => 'Attributgrupper',
        ],
        'attribute-families' => [
            'title' => 'Attributfamilier',
        ],
        'attribute-options' => [
            'title' => 'Attributindstillinger',
        ],
        'locales' => [
            'title' => 'Sprog',
        ],
        'channels' => [
            'title' => 'Kanaler',
        ],
        'currencies' => [
            'title' => 'Valutaer',
        ],
        'roles' => [
            'title' => 'Roller',
        ],
        'users' => [
            'title'   => 'Brugere',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktiv',
                'all'    => 'Alle',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Kolonnenummer "%s" har tomme overskrifter.',
            'column-name-invalid'    => 'Ugyldige kolonnenavne: "%s".',
            'column-not-found'       => 'Krævede kolonner findes ikke: %s.',
            'column-numbers'         => 'Antallet af kolonner svarer ikke til antallet af rækker i overskriften.',
            'invalid-attribute'      => 'Overskriften indeholder ugyldige attributter: "%s".',
            'invalid-boolean'        => 'Kolonnen ":column" har værdien ":value", som ikke er en boolsk værdi. Brug true, false, yes, no, on, off, 1 eller 0.',
            'system'                 => 'En uventet systemfejl opstod.',
            'wrong-quotes'           => 'Korte citationstegn blev brugt i stedet for lige citationstegn.',
            'file-empty'             => 'Filen er tom eller indeholder ingen headerrække. Upload venligst en gyldig fil med data.',
            'file-missing'           => 'Kildefilen til dette job blev ikke fundet. Kontrollér filstien i profilen, og upload filen igen.',
        ],
    ],
    'job' => [
        'started'                  => 'Job udførelsen startet',
        'completed'                => 'Job udførelsen afsluttet',
        'stalled'                  => 'Jobbet holdt op med at svare i mere end :minutes minutter og blev markeret som mislykket. Arbejdsprocessen blev sandsynligvis afbrudt.',
        'reaped'                   => ':count fastlåste job blev markeret som mislykkede.',
        'stopped'                  => 'Importen blev stoppet efter validering med :count fejl. Ingen rækker blev importeret.',
        'rows-skipped'             => ':count af :total rækker fejlede validering og blev sprunget over. Download fejlrapporten for at se de berørte rækker.',
        'trailing-rows-ignored'    => 'Rækker fra række :row og frem har ingen værdi i kolonnerne :columns og blev ignoreret.',
        'module-disabled'          => 'Jobtypen :type hører til et platformmodul, der er slået fra, så den kan ikke køre.',
        'search-index-out-of-sync' => 'Søgeindekset kunne ikke opdateres for :count slettede produkter. Kør produktgenindekseringen for at fjerne dem fra søgningen.',
        'buffer-requeued'          => 'Eksportbufferen blev ikke fundet ved genoptagelse, så :count allerede behandlede batches eksporteres igen.',
        'migrate'                  => [
            'nothing-pending' => 'Der er ikke flere sporede filer tilbage på den offentlige disk.',
            'pending-heading' => 'Filer, der stadig er på den offentlige disk (kør igen med --move for at flytte dem):',
            'moved'           => ':count fil(er) blev flyttet til den private disk.',
            'failed-heading'  => ':count fil(er) kunne ikke flyttes og forblev på den offentlige disk:',
        ],
    ],
];
