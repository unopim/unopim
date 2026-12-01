<?php

return [
    'samples' => [
        'default'       => 'Primjer datoteke',
        'variants'      => 'Primjer varijanti',
        'multi-locale'  => 'Višejezični primjer',
        'delete'        => 'Primjer brisanja',
        'custom-fields' => 'Primjer prilagođenih polja',
        'with-images'   => 'Primjer sa slikama (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Proizvodi',
            'filters'    => [
                'clear-blank-values'      => 'Obriši postojeće vrijednosti za prazne ćelije',
                'clear-blank-values-info' => 'Kada je omogućeno, prazne ćelije u uvezenoj datoteci brišu odgovarajuće postojeće vrijednosti atributa proizvoda. Kada je onemogućeno, postojeće se vrijednosti zadržavaju. Stupci koji nisu uključeni u datoteku za uvoz ostaju nepromijenjeni.',
            ],
            'validation' => [
                'invalid-unit' => 'Jedinica ":unit" nije valjana jedinica za mjerni atribut ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL ključ: \'%s\' već je generiran za stavku sa SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Neispravna vrijednost za kolonu obitelji atributa (obitelj atributa ne postoji?)',
                    'invalid-type'                             => 'Vrsta proizvoda je neispravna ili nije podržana',
                    'sku-not-found'                            => 'Proizvod sa specificiranim SKU-om nije pronađen',
                    'super-attribute-not-found'                => 'Configurable attribute with code: \'%s\' not found or does not belong to the attribute family: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Konfigurabilni atributi su potrebni za kreiranje modela proizvoda',
                    'configurable-attributes-wrong-type'       => 'Samo atributi tipa \'select\' koji nisu vezani uz lokalizaciju ili kanal mogu biti konfigurabilni atributi za konfigurabilni proizvod',
                    'variant-configurable-attribute-not-found' => 'Variant configurable attribute: :code is required for creating',
                    'value-skipped-for-level'                  => ':sku: vrijednost za :code je preskočena jer pripada drugoj razini varijante.',
                    'not-unique-variant-product'               => 'Proizvod sa istim konfigurabilnim atributima već postoji.',
                    'channel-not-exist'                        => 'Ovaj kanal ne postoji.',
                    'locale-not-in-channel'                    => 'Ova lokalizacija nije odabrana u kanalu.',
                    'locale-not-exist'                         => 'Ova lokalizacija ne postoji',
                    'not-unique-value'                         => 'Vrijednost :code mora biti jedinstvena.',
                    'incorrect-family-for-variant'             => 'Obitelj mora biti ista kao obitelj roditelja',
                    'parent-not-exist'                         => 'Roditelj ne postoji.',
                    'variant-structure-not-found'              => 'Struktura varijanti :code ne postoji za ovu obitelj atributa.',
                    'variant-structure-levels-mismatch'        => 'Struktura varijanti :code ima samo jednu razinu pa ne može sadržavati retke variant_group. Postavite njezine razine na 2 ili uvezite varijante kao jednostavne proizvode unutar konfigurabilnog proizvoda.',
                    'variant-structure-two-levels-mismatch'    => 'Struktura varijanti :code ima dvije razine pa jednostavni retci moraju biti unutar retka variant_group, a ne izravno unutar konfigurabilnog proizvoda.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Kategorije',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Ne možete izbrisati korijensku kategoriju koja je povezana s kanalom',
                    'used-by-products'              => 'Ova kategorija ili neka od njezinih potkategorija dodijeljena je proizvodima i ne može se izbrisati.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Polja kategorije',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Kod polja kategorije :code već je u upotrebi.',
                    'code_not_found_to_delete' => 'Kod polja kategorije nije pronađen za brisanje.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Značajke',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Kod značajke :code već se koristi.',
                    'code_not_found_to_delete'             => 'Kod značajke nije pronađen za brisanje.',
                    'code_is_system_and_cannot_be_deleted' => 'Značajka sustava ne može se izbrisati.',
                    'templates-unsupported'                => 'Predlošci se mogu omogućiti samo za tekstualne atribute i atribute tekstualnog polja koji nemaju validaciju unosa i nisu jedinstveni.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Povezanosti proizvoda',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Polje \'%s\' je obavezno.',
                    'self-link-not-allowed'       => 'Proizvod \'%s\' ne može biti povezan sam sa sobom.',
                    'sku-not-found'               => 'Proizvod sa SKU-om \'%s\' nije pronađen.',
                    'related-sku-not-found'       => 'Povezani proizvod sa SKU-om \'%s\' nije pronađen.',
                    'association-type-not-found'  => 'Vrsta povezanosti \'%s\' ne postoji ili nije aktivna.',
                    'invalid-field-value'         => 'Navedena je nevažeća vrijednost za polje povezanosti.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Grupe značajki',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Kod grupe značajki :code već se koristi.',
                    'code_not_found_to_delete'             => 'Kod grupe značajki nije pronađen za brisanje.',
                    'code_is_system_and_cannot_be_deleted' => 'Grupa značajki sustava ne može se izbrisati.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Obitelji značajki',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Kod obitelji značajki :code već se koristi.',
                    'code_not_found_to_delete' => 'Kod obitelji značajki nije pronađen za brisanje.',
                    'invalid-attribute-group'  => 'Grupa značajki ":code" ne postoji.',
                    'invalid-attribute'        => 'Značajka ":code" ne postoji.',
                    'invalid-channel'          => 'Kanal ":code" ne postoji.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Opcije značajki',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Kod opcije značajki :code već se koristi.',
                    'code_not_found_to_delete' => 'Kod opcije značajki nije pronađen za brisanje.',
                    'ambiguous-code-to-delete' => 'Kod opcije :code postoji na više od jedne značajke; dodajte attribute_code.',
                    'used-by-products'         => 'Opciju atributa :code koriste proizvodi i ne može se izbrisati.',
                    'locale-not-exist'         => 'Lokalizacija ":code" ne postoji.',
                    'invalid-attribute'        => 'Značajka ":code" ne postoji.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Jezici',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Kod jezika \'%s\' već je uvezen u ovom paketu.',
                    'code-not-found-to-delete'    => 'Jezik s kodom \'%s\' nije pronađen u sustavu.',
                    'invalid-status'              => 'Status mora biti 0 ili 1 (ili prazno za zadano omogućeno).',
                    'channel-related-locale-root' => 'Ne možete izbrisati jezik s kodom :code jer je povezan s kanalom.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Kanali',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Kanal s kodom :code nije pronađen za brisanje.',
                    'locale-not-found'         => 'Jedan ili više jezika ne postoje.',
                    'root-category-not-found'  => 'Glavna kategorija ne postoji.',
                    'currency-not-found'       => 'Jedna ili više valuta ne postoje.',
                    'invalid-locale'           => 'Jezik ne postoji.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Valute',
            'filters' => [
                'status' => 'Status',
                'enable' => 'Omogući',
                'all'    => 'Sve',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Status mora biti 0 ili 1 (ili prazno za zadano omogućeno).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Uloge',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Korisnici',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktivno',
                'all'    => 'Sve',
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
        'export-too-large'      => 'Ovaj izvoz je prevelik za pokretanje: procijenjeno :rows redaka × :columns stupaca (~:estimated) premašuje dostupan prostor (~:available). Suzite izvoz odabirom manje kanala/jezika (i atributa) i pokušajte ponovno.',
        'xls-too-many-columns'  => 'Ovaj izvoz ima više od :limit stupaca, što je najviše što XLS datoteka može sadržavati. Odaberite XLSX ili CSV ili manje atributa i pokušajte ponovno.',
        'xls-too-many-rows'     => 'Ovaj izvoz ima više od :limit redaka, što je najviše što XLS datoteka može sadržavati. Odaberite XLSX ili CSV ili suzite izvoz i pokušajte ponovno.',
        'xls-too-large'         => 'Ovaj izvoz je prevelik za pretvorbu u XLS: :rows redaka × :columns stupaca premašuje :limit ćelija koje ovaj poslužitelj može pretvoriti. Odaberite XLSX ili CSV ili suzite izvoz i pokušajte ponovno.',
        'xls-conversion-failed' => 'Datoteku izvoza nije bilo moguće zamijeniti njezinom XLS verzijom. Pokušajte ponovno ili odaberite XLSX ili CSV.',
        'fields'                => [
            'file-format'            => 'Format datoteke',
            'with-media'             => 'S medijima',
            'with-associations'      => 'S povezivanjima',
            'with-associations-info' => 'Uključi zastarjele SKU-popis stupce (up_sells, cross_sells i related_products) u izvoz',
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
            'file-name'      => 'Naziv datoteke',
            'file-name-info' => 'Predložak naziva datoteke. Oznake: [code], [date], [time], [entity_type]',
            'file-path'      => 'Putanja Datoteke',
            'file-path-info' => 'Predložak naziva datoteke. Oznake: [code], [date], [time], [entity_type]',
            'status'         => 'Status',
            'enable'         => 'Omogućeno',
            'all'            => 'Sve',
        ],
        'products' => [
            'title'              => 'Proizvodi',
            'invalid-locales'    => 'Nisu sve odabrane lokalizacije dostupne za odabrane kanale.',
            'invalid-currencies' => 'Nisu sve odabrane valute dostupne za odabrane kanale.',
            'filters'            => [
                'channels'             => 'Kanali',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Valute',
                'currencies-info'      => 'Atributi cijena izvoze se po odabranoj valuti. Ostavite prazno za izvoz svih valuta kanala.',
                'locales'              => 'Lokalizacije',
                'locales-info'         => 'Lokalizirani atributi izvoze se jednom po odabranoj lokalizaciji. Ostavite prazno za izvoz svih lokalizacija kanala.',
                'attributes'           => 'Atributi',
                'attributes-info'      => 'Izvoze se samo odabrani atributi. Ostavite prazno za izvoz svih atributa obitelji.',
                'attribute-families'   => 'Obitelji atributa',
                'categories'           => 'Kategorije',
                'completeness'         => 'Potpunost',
                'completeness-options' => [
                    'none'         => 'Bez uvjeta potpunosti',
                    'at-least-one' => 'Potpun u barem jednoj odabranoj lokalizaciji',
                    'all'          => 'Potpun u svim odabranim lokalizacijama',
                ],
                'time-condition' => 'Vremenski uvjet',
                'time-options'   => [
                    'none'              => 'Bez uvjeta datuma',
                    'last-n-days'       => 'Proizvodi ažurirani u posljednjih N dana',
                    'between-dates'     => 'Proizvodi ažurirani između dva datuma',
                    'since-last-export' => 'Proizvodi ažurirani od posljednjeg izvoza',
                ],
                'time-value'     => 'Broj dana',
                'time-date'      => 'Datum početka',
                'time-date-end'  => 'Datum završetka',
                'status'         => 'Status',
                'status-options' => [
                    'enable'  => 'Omogućeno',
                    'disable' => 'Onemogućeno',
                    'all'     => 'Sve',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identifikatori',
                'identifiers-info' => 'Zalijepite jedan SKU / identifikator po retku za izvoz samo tih proizvoda. Ostavite prazno za izvoz svih proizvoda.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL ključ: \'%s\' već je generiran za stavku sa SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Neispravna vrijednost za kolonu obitelji atributa (obitelj atributa ne postoji?)',
                    'invalid-type'              => 'Vrsta proizvoda je neispravna ili nije podržana',
                    'sku-not-found'             => 'Proizvod sa specificiranim SKU-om nije pronađen',
                    'super-attribute-not-found' => 'Super atribut sa kodom: \'%s\' nije pronađen ili ne pripada obitelji atributa: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Kategorije',
        ],
        'category-fields' => [
            'title' => 'Polja kategorije',
        ],
        'attributes' => [
            'title' => 'Značajke',
        ],
        'product-associations' => [
            'title' => 'Povezanosti proizvoda',
        ],
        'attribute-groups' => [
            'title' => 'Grupe značajki',
        ],
        'attribute-families' => [
            'title' => 'Obitelji značajki',
        ],
        'attribute-options' => [
            'title' => 'Opcije značajki',
        ],
        'locales' => [
            'title' => 'Jezici',
        ],
        'channels' => [
            'title' => 'Kanali',
        ],
        'currencies' => [
            'title' => 'Valute',
        ],
        'roles' => [
            'title' => 'Uloge',
        ],
        'users' => [
            'title'   => 'Korisnici',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktivno',
                'all'    => 'Sve',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Kolone broj "%s" imaju prazne zaglavlja.',
            'column-name-invalid'    => 'Neispravna imena kolona: "%s".',
            'column-not-found'       => 'Potrebne kolone nisu pronađene: %s.',
            'column-numbers'         => 'Broj kolona ne odgovara broju redaka u zaglavlju.',
            'invalid-attribute'      => 'Zaglavlje sadrži neispravne atribut(e): "%s".',
            'invalid-boolean'        => 'Stupac ":column" ima vrijednost ":value", koja nije boolean. Koristite true, false, yes, no, on, off, 1 ili 0.',
            'system'                 => 'Došlo je do neočekivane sistemske greške.',
            'wrong-quotes'           => 'Kovrčave navodnike koristite umjesto ravnih navodnika.',
            'file-empty'             => 'Datoteka je prazna ili ne sadrži redak zaglavlja. Molimo učitajte valjanu datoteku s podacima.',
            'file-missing'           => 'Izvorna datoteka za ovaj posao nije pronađena. Provjerite putanju datoteke u profilu, a zatim je ponovno učitajte.',
        ],
    ],
    'job' => [
        'started'                  => 'Izvršenje posla je započelo',
        'completed'                => 'Izvršenje posla je završeno',
        'stalled'                  => 'Zadatak nije odgovarao više od :minutes minuta i označen je kao neuspješan. Proces koji ga je izvršavao vjerojatno je prekinut.',
        'reaped'                   => 'Označeno je :count zaustavljenih zadataka kao neuspješnih.',
        'stopped'                  => 'Uvoz je zaustavljen nakon provjere s :count pogrešaka. Nijedan redak nije uvezen.',
        'rows-skipped'             => ':count od :total redaka nije prošlo provjeru i preskočeno je. Preuzmite izvješće o pogreškama da biste vidjeli zahvaćene retke.',
        'trailing-rows-ignored'    => 'Retci od retka :row nadalje nemaju vrijednost ni u jednom od stupaca :columns pa su zanemareni.',
        'module-disabled'          => 'Vrsta posla :type pripada isključenom modulu platforme pa se ne može pokrenuti.',
        'search-index-out-of-sync' => 'Indeks pretraživanja nije moguće ažurirati za :count izbrisanih proizvoda. Pokrenite ponovno indeksiranje proizvoda kako biste ih uklonili iz pretraživanja.',
        'buffer-requeued'          => 'Međuspremnik izvoza nije pronađen pri nastavku pa se :count već obrađenih serija ponovno izvozi.',
        'migrate'                  => [
            'nothing-pending' => 'Na javnom disku više nema praćenih datoteka.',
            'pending-heading' => 'Datoteke koje su i dalje na javnom disku (ponovno pokrenite s --move da ih premjestite):',
            'moved'           => 'Premješteno :count datoteka(e) na privatni disk.',
            'failed-heading'  => 'Nije bilo moguće premjestiti :count datoteka(e) pa su ostale na javnom disku:',
        ],
    ],
];
