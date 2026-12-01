<?php

return [
    'samples' => [
        'default'       => 'Voorbeeldbestand',
        'variants'      => 'Voorbeeld met varianten',
        'multi-locale'  => 'Meertalig voorbeeld',
        'delete'        => 'Voorbeeld voor verwijderen',
        'custom-fields' => 'Voorbeeld met aangepaste velden',
        'with-images'   => 'Voorbeeld met afbeeldingen (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Producten',
            'filters'    => [
                'clear-blank-values'      => 'Bestaande waarden wissen bij lege cellen',
                'clear-blank-values-info' => 'Indien ingeschakeld, wissen lege cellen in het geïmporteerde bestand de bijbehorende bestaande productattribuutwaarden. Indien uitgeschakeld, blijven bestaande waarden behouden. Kolommen die niet in het importbestand staan, blijven ongewijzigd.',
            ],
            'validation' => [
                'invalid-unit' => 'De eenheid ":unit" is geen geldige eenheid voor het meetkenmerk ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL-sleutel: \'%s\' is al gegenereerd voor een item met de SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Ongeldige waarde voor de attribuutsetkolom (attribuutset bestaat niet?).',
                    'invalid-type'                             => 'Producttype is ongeldig of wordt niet ondersteund.',
                    'sku-not-found'                            => 'Product met opgegeven SKU niet gevonden.',
                    'super-attribute-not-found'                => 'Configureerbaar attribuut met code :code niet gevonden of behoort niet tot de attribuutset :familyCode.',
                    'configurable-attributes-not-found'        => 'Configureerbare attributen zijn vereist voor het aanmaken van een productmodel.',
                    'configurable-attributes-wrong-type'       => 'Alleen attributen die niet op taalinstellingen of kanalen zijn gebaseerd, mogen configureerbare attributen zijn voor een configureerbaar product.',
                    'variant-configurable-attribute-not-found' => 'Configureerbaar attribuut :code is vereist voor het aanmaken van de variant.',
                    'value-skipped-for-level'                  => ':sku: de waarde van :code is overgeslagen omdat deze bij een ander variantniveau hoort.',
                    'not-unique-variant-product'               => 'Er bestaat al een product met dezelfde configureerbare attributen.',
                    'channel-not-exist'                        => 'Dit kanaal bestaat niet.',
                    'locale-not-in-channel'                    => 'Deze taalinstelling is niet geselecteerd in het kanaal.',
                    'locale-not-exist'                         => 'Deze taalinstelling bestaat niet.',
                    'not-unique-value'                         => 'De waarde van :code moet uniek zijn.',
                    'incorrect-family-for-variant'             => 'De attribuutset moet gelijk zijn aan die van het hoofdproduct.',
                    'parent-not-exist'                         => 'Het hoofdproduct bestaat niet.',
                    'variant-structure-not-found'              => 'De variantstructuur :code bestaat niet voor deze attributenfamilie.',
                    'variant-structure-levels-mismatch'        => 'De variantstructuur :code heeft maar één niveau en kan daarom geen variant_group-rijen bevatten. Stel de niveaus in op 2 of importeer de varianten als eenvoudige producten onder het configureerbare product.',
                    'variant-structure-two-levels-mismatch'    => 'De variantstructuur :code heeft twee niveaus, dus eenvoudige rijen moeten onder een variant_group-rij staan en niet direct onder het configureerbare product.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Categorieën',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Je kunt de hoofdcategorie die aan een kanaal is gekoppeld niet verwijderen.',
                    'used-by-products'              => 'Deze categorie of een van haar subcategorieën is aan producten toegewezen en kan niet worden verwijderd.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Categorievelden',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'De code van het categorieveld :code is al in gebruik.',
                    'code_not_found_to_delete' => 'De code van het categorieveld is niet gevonden om te verwijderen.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Attributen',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attribuutcode :code is al in gebruik.',
                    'code_not_found_to_delete'             => 'Attribuutcode niet gevonden voor verwijdering.',
                    'code_is_system_and_cannot_be_deleted' => 'Systeemattribuut kan niet worden verwijderd.',
                    'templates-unsupported'                => 'Sjablonen kunnen alleen worden ingeschakeld voor tekst- en textarea-attributen die geen invoervalidatie hebben en niet uniek zijn.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Productassociaties',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Het veld \'%s\' is verplicht.',
                    'self-link-not-allowed'       => 'Product \'%s\' kan niet aan zichzelf worden gekoppeld.',
                    'sku-not-found'               => 'Product met SKU \'%s\' niet gevonden.',
                    'related-sku-not-found'       => 'Gekoppeld product met SKU \'%s\' niet gevonden.',
                    'association-type-not-found'  => 'Het associatietype \'%s\' bestaat niet of is inactief.',
                    'invalid-field-value'         => 'Ongeldige waarde opgegeven voor een associatieveld.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Attribuutgroepen',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attribuutgroepcode :code is al in gebruik.',
                    'code_not_found_to_delete'             => 'Attribuutgroepcode niet gevonden voor verwijdering.',
                    'code_is_system_and_cannot_be_deleted' => 'Systeemattribuutgroep kan niet worden verwijderd.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Attribuutfamilies',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attribuutfamiliecode :code is al in gebruik.',
                    'code_not_found_to_delete' => 'Attribuutfamiliecode niet gevonden voor verwijdering.',
                    'invalid-attribute-group'  => 'Attribuutgroep ":code" bestaat niet.',
                    'invalid-attribute'        => 'Attribuut ":code" bestaat niet.',
                    'invalid-channel'          => 'Kanaal ":code" bestaat niet.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Attribuutopties',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attribuutoptiecode :code is al in gebruik.',
                    'code_not_found_to_delete' => 'Attribuutoptiecode niet gevonden voor verwijdering.',
                    'ambiguous-code-to-delete' => 'Optiecode :code bestaat bij meer dan één attribuut; voeg attribute_code toe.',
                    'used-by-products'         => 'Attribuutoptie :code wordt door producten gebruikt en kan niet worden verwijderd.',
                    'locale-not-exist'         => 'Landinstelling ":code" bestaat niet.',
                    'invalid-attribute'        => 'Attribuut ":code" bestaat niet.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Talen',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'De taalcode \'%s\' is al geïmporteerd in deze batch.',
                    'code-not-found-to-delete'    => 'Taal met code \'%s\' niet gevonden in het systeem.',
                    'invalid-status'              => 'Status moet 0 of 1 zijn (of leeg voor standaard ingeschakeld).',
                    'channel-related-locale-root' => 'Je kunt de taal met code :code niet verwijderen omdat deze is gekoppeld aan een kanaal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Kanalen',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Kanaal met code :code niet gevonden om te verwijderen.',
                    'locale-not-found'         => 'Een of meer talen bestaan niet.',
                    'root-category-not-found'  => 'De hoofdcategorie bestaat niet.',
                    'currency-not-found'       => 'Een of meer valuta bestaan niet.',
                    'invalid-locale'           => 'De taal bestaat niet.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Valuta',
            'filters' => [
                'status' => 'Status',
                'enable' => 'Inschakelen',
                'all'    => 'Alle',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Status moet 0 of 1 zijn (of leeg voor standaard ingeschakeld).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Rollen',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Gebruikers',
            'filters' => [
                'status' => 'Status',
                'active' => 'Actief',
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
        'export-too-large'      => 'Deze export is te groot om uit te voeren: naar schatting :rows rijen × :columns kolommen (~:estimated) overschrijden de beschikbare ruimte (~:available). Beperk de export door minder kanalen/talen (en attributen) te selecteren en probeer het opnieuw.',
        'xls-too-many-columns'  => 'Deze export heeft meer dan :limit kolommen, het maximum dat een XLS-bestand kan bevatten. Kies XLSX of CSV, of selecteer minder attributen, en probeer het opnieuw.',
        'xls-too-many-rows'     => 'Deze export heeft meer dan :limit rijen, het maximum dat een XLS-bestand kan bevatten. Kies XLSX of CSV, of beperk de export, en probeer het opnieuw.',
        'xls-too-large'         => 'Deze export is te groot om naar XLS te converteren: :rows rijen × :columns kolommen is meer dan de :limit cellen die deze server kan converteren. Kies XLSX of CSV, of beperk de export, en probeer het opnieuw.',
        'xls-conversion-failed' => 'Het exportbestand kon niet worden vervangen door de XLS-versie. Probeer het opnieuw, of kies XLSX of CSV.',
        'fields'                => [
            'file-format'            => 'Bestandsformaat',
            'with-media'             => 'Met media',
            'with-associations'      => 'Met koppelingen',
            'with-associations-info' => 'Neem de verouderde SKU-lijstkolommen (up_sells, cross_sells en related_products) op in de export',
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
            'file-name'      => 'Bestandsnaam',
            'file-name-info' => 'Patroon voor de bestandsnaam. Plaatsaanduidingen: [code], [date], [time], [entity_type]',
            'file-path'      => 'Bestandspad',
            'file-path-info' => 'Patroon voor de bestandsnaam. Plaatsaanduidingen: [code], [date], [time], [entity_type]',
            'status'         => 'Status',
            'enable'         => 'Ingeschakeld',
            'all'            => 'Alle',
        ],
        'products' => [
            'title'              => 'Producten',
            'invalid-locales'    => 'Niet alle geselecteerde talen zijn beschikbaar voor de geselecteerde kanalen.',
            'invalid-currencies' => 'Niet alle geselecteerde valuta\'s zijn beschikbaar voor de geselecteerde kanalen.',
            'filters'            => [
                'channels'             => 'Kanalen',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Valuta\'s',
                'currencies-info'      => 'Prijsattributen worden per geselecteerde valuta geëxporteerd. Laat leeg om alle kanaalvaluta\'s te exporteren.',
                'locales'              => 'Talen',
                'locales-info'         => 'Lokaliseerbare attributen worden eenmaal per geselecteerde taal geëxporteerd. Laat leeg om alle kanaaltalen te exporteren.',
                'attributes'           => 'Attributen',
                'attributes-info'      => 'Alleen de geselecteerde attributen worden geëxporteerd. Laat leeg om alle attributen in de familie te exporteren.',
                'attribute-families'   => 'Attribuutfamilies',
                'categories'           => 'Categorieën',
                'completeness'         => 'Volledigheid',
                'completeness-options' => [
                    'none'         => 'Geen voorwaarde voor volledigheid',
                    'at-least-one' => 'Volledig in ten minste één geselecteerde taal',
                    'all'          => 'Volledig in alle geselecteerde talen',
                ],
                'time-condition' => 'Tijdvoorwaarde',
                'time-options'   => [
                    'none'              => 'Geen datumvoorwaarde',
                    'last-n-days'       => 'Producten bijgewerkt in de laatste N dagen',
                    'between-dates'     => 'Producten bijgewerkt tussen twee datums',
                    'since-last-export' => 'Producten bijgewerkt sinds de laatste export',
                ],
                'time-value'     => 'Aantal dagen',
                'time-date'      => 'Startdatum',
                'time-date-end'  => 'Einddatum',
                'status'         => 'Status',
                'status-options' => [
                    'enable'  => 'Ingeschakeld',
                    'disable' => 'Uitgeschakeld',
                    'all'     => 'Alle',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identificatoren',
                'identifiers-info' => 'Plak één SKU / identificatie per regel om alleen die producten te exporteren. Laat leeg om alle producten te exporteren.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL-sleutel: \'%s\' is al gegenereerd voor een item met de SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Ongeldige waarde voor de attribuutsetkolom (attribuutset bestaat niet?).',
                    'invalid-type'              => 'Producttype is ongeldig of wordt niet ondersteund.',
                    'sku-not-found'             => 'Product met opgegeven SKU niet gevonden.',
                    'super-attribute-not-found' => 'Configureerbaar attribuut met code \'%s\' niet gevonden of behoort niet tot de attribuutset \'%s\'.',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Categorieën',
        ],
        'category-fields' => [
            'title' => 'Categorievelden',
        ],
        'attributes' => [
            'title' => 'Attributen',
        ],
        'product-associations' => [
            'title' => 'Productassociaties',
        ],
        'attribute-groups' => [
            'title' => 'Attribuutgroepen',
        ],
        'attribute-families' => [
            'title' => 'Attribuutfamilies',
        ],
        'attribute-options' => [
            'title' => 'Attribuutopties',
        ],
        'locales' => [
            'title' => 'Talen',
        ],
        'channels' => [
            'title' => 'Kanalen',
        ],
        'currencies' => [
            'title' => 'Valuta',
        ],
        'roles' => [
            'title' => 'Rollen',
        ],
        'users' => [
            'title'   => 'Gebruikers',
            'filters' => [
                'status' => 'Status',
                'active' => 'Actief',
                'all'    => 'Alle',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Kolom(men) met nummer "%s" hebben lege kopteksten.',
            'column-name-invalid'    => 'Ongeldige kolomnamen: "%s".',
            'column-not-found'       => 'Vereiste kolommen niet gevonden: %s.',
            'column-numbers'         => 'Het aantal kolommen komt niet overeen met het aantal rijen in de koptekst.',
            'invalid-attribute'      => 'Koptekst bevat ongeldig(e) attribuut(en): "%s".',
            'invalid-boolean'        => 'Kolom ":column" heeft de waarde ":value", die geen boolean is. Gebruik true, false, yes, no, on, off, 1 of 0.',
            'system'                 => 'Er is een onverwachte systeemfout opgetreden.',
            'wrong-quotes'           => 'Er worden gekrulde aanhalingstekens gebruikt in plaats van rechte aanhalingstekens.',
            'file-empty'             => 'Het bestand is leeg of bevat geen kopregel. Upload een geldig bestand met gegevens.',
            'file-missing'           => 'Het bronbestand voor deze taak is niet gevonden. Controleer het bestandspad in het profiel en upload het bestand opnieuw.',
        ],
    ],
    'job' => [
        'started'                  => 'De taak is gestart.',
        'completed'                => 'Taak succesvol voltooid.',
        'stalled'                  => 'De taak reageerde langer dan :minutes minuten niet en is als mislukt gemarkeerd. De uitvoerende worker is waarschijnlijk beëindigd.',
        'reaped'                   => ':count vastgelopen taken zijn als mislukt gemarkeerd.',
        'stopped'                  => 'Import gestopt na validatie met :count fouten. Er zijn geen rijen geïmporteerd.',
        'rows-skipped'             => ':count van :total rijen zijn niet door de validatie gekomen en zijn overgeslagen. Download het foutenrapport om de betreffende rijen te zien.',
        'trailing-rows-ignored'    => 'Rijen vanaf rij :row hebben geen waarde in de kolommen :columns en zijn genegeerd.',
        'module-disabled'          => 'Het taaktype :type hoort bij een platformmodule die is uitgeschakeld en kan daarom niet worden uitgevoerd.',
        'search-index-out-of-sync' => 'De zoekindex kon niet worden bijgewerkt voor :count verwijderde producten. Voer de productherindexering uit om ze uit de zoekresultaten te verwijderen.',
        'buffer-requeued'          => 'De exportbuffer is bij het hervatten niet gevonden, dus :count al verwerkte batches worden opnieuw geëxporteerd.',
        'migrate'                  => [
            'nothing-pending' => 'Er staan geen gevolgde bestanden meer op de openbare schijf.',
            'pending-heading' => 'Bestanden die nog op de openbare schijf staan (voer opnieuw uit met --move om ze te migreren):',
            'moved'           => ':count bestand(en) verplaatst naar de privéschijf.',
            'failed-heading'  => ':count bestand(en) konden niet worden verplaatst en bleven op de openbare schijf:',
        ],
    ],
];
