<?php

return [
    'samples' => [
        'default'       => 'Beispieldatei',
        'variants'      => 'Beispiel mit Varianten',
        'multi-locale'  => 'Mehrsprachiges Beispiel',
        'delete'        => 'Beispiel zum Löschen',
        'custom-fields' => 'Beispiel mit benutzerdefinierten Feldern',
        'with-images'   => 'Beispiel mit Bildern (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produkte',
            'filters'    => [
                'clear-blank-values'      => 'Vorhandene Werte bei leeren Zellen löschen',
                'clear-blank-values-info' => 'Wenn aktiviert, löschen leere Zellen in der importierten Datei die entsprechenden vorhandenen Produktattributwerte. Wenn deaktiviert, bleiben vorhandene Werte erhalten. Spalten, die nicht in der Importdatei enthalten sind, bleiben unverändert.',
            ],
            'validation' => [
                'invalid-unit' => 'Die Einheit ":unit" ist keine gültige Einheit für das Maßattribut ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL-Schlüssel: \'%s\' wurde bereits für einen Artikel mit der SKU: \'%s\' generiert.',
                    'invalid-attribute-family'                 => 'Ungültiger Wert für die Spalte „Attributfamilie“ (Attributfamilie existiert nicht?)',
                    'invalid-type'                             => 'Der Produkttyp ist ungültig oder wird nicht unterstützt',
                    'sku-not-found'                            => 'Produkt mit der angegebenen SKU nicht gefunden',
                    'super-attribute-not-found'                => 'Konfigurierbares Attribut mit Code :code nicht gefunden oder gehört nicht zur Attributfamilie :familyCode',
                    'configurable-attributes-not-found'        => 'Für die Erstellung eines Produktmodells sind konfigurierbare Attribute erforderlich',
                    'configurable-attributes-wrong-type'       => 'Nur ausgewählte Typattribute, die nicht auf dem Gebietsschema oder Kanal basieren, dürfen konfigurierbare Attribute für ein konfigurierbares Produkt sein',
                    'variant-configurable-attribute-not-found' => 'Für die Erstellung ist ein konfigurierbares Variantenattribut :code erforderlich',
                    'value-skipped-for-level'                  => ':sku: Der Wert für :code wurde übersprungen, da er zu einer anderen Variantenebene gehört.',
                    'not-unique-variant-product'               => 'Ein Produkt mit denselben konfigurierbaren Attributen ist bereits vorhanden.',
                    'channel-not-exist'                        => 'Dieser Kanal existiert nicht.',
                    'locale-not-in-channel'                    => 'Dieses Gebietsschema ist im Kanal nicht ausgewählt.',
                    'locale-not-exist'                         => 'Dieses Gebietsschema existiert nicht',
                    'not-unique-value'                         => 'Der :code-Wert muss eindeutig sein.',
                    'incorrect-family-for-variant'             => 'Die Familie muss mit der Elternfamilie identisch sein',
                    'parent-not-exist'                         => 'Das übergeordnete Element existiert nicht.',
                    'variant-structure-not-found'              => 'Die Variantenstruktur :code existiert für diese Attributfamilie nicht.',
                    'variant-structure-levels-mismatch'        => 'Die Variantenstruktur :code hat nur eine Ebene und kann daher keine variant_group-Zeilen enthalten. Setzen Sie die Ebenen auf 2 oder importieren Sie die Varianten als einfache Produkte unter dem konfigurierbaren Produkt.',
                    'variant-structure-two-levels-mismatch'    => 'Die Variantenstruktur :code hat zwei Ebenen, daher müssen einfache Zeilen unter einer variant_group-Zeile stehen und nicht direkt unter dem konfigurierbaren Produkt.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Kategorien',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Sie können die Stammkategorie, die einem Kanal zugeordnet ist, nicht löschen',
                    'used-by-products'              => 'Diese Kategorie oder eine ihrer Unterkategorien ist Produkten zugeordnet und kann nicht gelöscht werden.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Kategoriefelder',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Der Code des Kategoriefeldes :code wird bereits verwendet.',
                    'code_not_found_to_delete' => 'Der Code des Kategoriefeldes wurde zum Löschen nicht gefunden.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Attribute',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributcode :code wird bereits verwendet.',
                    'code_not_found_to_delete'             => 'Attributcode zum Löschen nicht gefunden.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattribut kann nicht gelöscht werden.',
                    'templates-unsupported'                => 'Vorlagen können nur für Text- und Textbereich-Attribute aktiviert werden, die keine Eingabevalidierung haben und nicht eindeutig sind.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Produktverknüpfungen',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Das Feld \'%s\' ist erforderlich.',
                    'self-link-not-allowed'       => 'Das Produkt \'%s\' kann nicht mit sich selbst verknüpft werden.',
                    'sku-not-found'               => 'Produkt mit der SKU \'%s\' wurde nicht gefunden.',
                    'related-sku-not-found'       => 'Verknüpftes Produkt mit der SKU \'%s\' wurde nicht gefunden.',
                    'association-type-not-found'  => 'Der Verknüpfungstyp \'%s\' existiert nicht oder ist inaktiv.',
                    'invalid-field-value'         => 'Ungültiger Wert für ein Verknüpfungsfeld angegeben.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Attributgruppen',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Attributgruppencode :code wird bereits verwendet.',
                    'code_not_found_to_delete'             => 'Attributgruppencode zum Löschen nicht gefunden.',
                    'code_is_system_and_cannot_be_deleted' => 'Systemattributgruppe kann nicht gelöscht werden.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Attributfamilien',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributfamiliencode :code wird bereits verwendet.',
                    'code_not_found_to_delete' => 'Attributfamiliencode zum Löschen nicht gefunden.',
                    'invalid-attribute-group'  => 'Attributgruppe ":code" existiert nicht.',
                    'invalid-attribute'        => 'Attribut ":code" existiert nicht.',
                    'invalid-channel'          => 'Kanal ":code" existiert nicht.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Attributoptionen',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Attributoptionscode :code wird bereits verwendet.',
                    'code_not_found_to_delete' => 'Attributoptionscode zum Löschen nicht gefunden.',
                    'ambiguous-code-to-delete' => 'Optionscode :code existiert bei mehr als einem Attribut; bitte attribute_code angeben.',
                    'used-by-products'         => 'Die Attributoption :code wird von Produkten verwendet und kann nicht gelöscht werden.',
                    'locale-not-exist'         => 'Gebietsschema ":code" existiert nicht.',
                    'invalid-attribute'        => 'Attribut ":code" existiert nicht.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Gebietsschemata',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Der Sprachcode \'%s\' wurde bereits in diesem Batch importiert.',
                    'code-not-found-to-delete'    => 'Sprache mit dem Code \'%s\' wurde im System nicht gefunden.',
                    'invalid-status'              => 'Der Status muss 0 oder 1 sein (oder leer für standardmäßig aktiviert).',
                    'channel-related-locale-root' => 'Sie können die Sprache mit dem Code :code nicht löschen, da sie mit einem Kanal verknüpft ist.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Kanäle',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Kanal mit dem Code :code wurde zum Löschen nicht gefunden.',
                    'locale-not-found'         => 'Eine oder mehrere Gebietsschemata existieren nicht.',
                    'root-category-not-found'  => 'Die Stammkategorie existiert nicht.',
                    'currency-not-found'       => 'Eine oder mehrere Währungen existieren nicht.',
                    'invalid-locale'           => 'Das Gebietsschema existiert nicht.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Währungen',
            'filters' => [
                'status' => 'Status',
                'enable' => 'Aktiviert',
                'all'    => 'Alle',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Der Status muss 0 oder 1 sein (oder leer für standardmäßig aktiviert).',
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
            'title'   => 'Benutzer',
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
        'export-too-large'      => 'Dieser Export ist zu groß: geschätzte :rows Zeilen × :columns Spalten (~:estimated) überschreiten den verfügbaren Speicherplatz (~:available). Schränken Sie den Export ein, indem Sie weniger Kanäle/Sprachen (und Attribute) auswählen, und versuchen Sie es erneut.',
        'xls-too-many-columns'  => 'Dieser Export hat mehr als :limit Spalten, das Maximum, das eine XLS-Datei aufnehmen kann. Wählen Sie XLSX oder CSV oder weniger Attribute aus und versuchen Sie es erneut.',
        'xls-too-many-rows'     => 'Dieser Export hat mehr als :limit Zeilen, das Maximum, das eine XLS-Datei aufnehmen kann. Wählen Sie XLSX oder CSV oder grenzen Sie den Export ein und versuchen Sie es erneut.',
        'xls-too-large'         => 'Dieser Export ist zu groß für die Umwandlung in XLS: :rows Zeilen × :columns Spalten sind mehr als die :limit Zellen, die dieser Server umwandeln kann. Wählen Sie XLSX oder CSV oder grenzen Sie den Export ein und versuchen Sie es erneut.',
        'xls-conversion-failed' => 'Die Exportdatei konnte nicht durch ihre XLS-Version ersetzt werden. Versuchen Sie es erneut oder wählen Sie XLSX oder CSV.',
        'fields'                => [
            'file-format'            => 'Dateiformat',
            'with-media'             => 'Mit Medien',
            'with-associations'      => 'Mit Verknüpfungen',
            'with-associations-info' => 'Die alten SKU-Listenspalten (up_sells, cross_sells und related_products) in den Export einschließen',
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
            'file-name'      => 'Dateiname',
            'file-name-info' => 'Muster für den Dateinamen. Platzhalter: [code], [date], [time], [entity_type]',
            'file-path'      => 'Dateipfad',
            'file-path-info' => 'Muster für den Dateinamen. Platzhalter: [code], [date], [time], [entity_type]',
            'status'         => 'Status',
            'enable'         => 'Aktiviert',
            'all'            => 'Alle',
        ],
        'products' => [
            'title'              => 'Produkte',
            'invalid-locales'    => 'Nicht alle ausgewählten Sprachen sind für die ausgewählten Kanäle verfügbar.',
            'invalid-currencies' => 'Nicht alle ausgewählten Währungen sind für die ausgewählten Kanäle verfügbar.',
            'filters'            => [
                'channels'             => 'Kanäle',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Währungen',
                'currencies-info'      => 'Preisattribute werden je ausgewählter Währung exportiert. Leer lassen, um alle Kanalwährungen zu exportieren.',
                'locales'              => 'Sprachen',
                'locales-info'         => 'Lokalisierbare Attribute werden einmal je ausgewählter Sprache exportiert. Leer lassen, um alle Kanalsprachen zu exportieren.',
                'attributes'           => 'Attribute',
                'attributes-info'      => 'Es werden nur die ausgewählten Attribute exportiert. Leer lassen, um alle Attribute der Familie zu exportieren.',
                'attribute-families'   => 'Attributfamilien',
                'categories'           => 'Kategorien',
                'completeness'         => 'Vollständigkeit',
                'completeness-options' => [
                    'none'         => 'Keine Bedingung für Vollständigkeit',
                    'at-least-one' => 'Vollständig in mindestens einer ausgewählten Sprache',
                    'all'          => 'Vollständig in allen ausgewählten Sprachen',
                ],
                'time-condition' => 'Zeitbedingung',
                'time-options'   => [
                    'none'              => 'Keine Datumsbedingung',
                    'last-n-days'       => 'In den letzten N Tagen aktualisierte Produkte',
                    'between-dates'     => 'Zwischen zwei Daten aktualisierte Produkte',
                    'since-last-export' => 'Seit dem letzten Export aktualisierte Produkte',
                ],
                'time-value'     => 'Anzahl der Tage',
                'time-date'      => 'Startdatum',
                'time-date-end'  => 'Enddatum',
                'status'         => 'Status',
                'status-options' => [
                    'enable'  => 'Aktiviert',
                    'disable' => 'Deaktiviert',
                    'all'     => 'Alle',
                ],
                'sku'              => 'Artikelnummer',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Bezeichner',
                'identifiers-info' => 'Fügen Sie pro Zeile eine SKU / einen Bezeichner ein, um nur diese Produkte zu exportieren. Leer lassen, um alle Produkte zu exportieren.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'URL-Schlüssel: \'%s\' wurde bereits für einen Artikel mit der SKU: \'%s\' generiert.',
                    'invalid-attribute-family'  => 'Ungültiger Wert für die Spalte „Attributfamilie“ (Attributfamilie existiert nicht?)',
                    'invalid-type'              => 'Der Produkttyp ist ungültig oder wird nicht unterstützt',
                    'sku-not-found'             => 'Produkt mit der angegebenen SKU nicht gefunden',
                    'super-attribute-not-found' => 'Superattribut mit Code: \'%s\' nicht gefunden oder gehört nicht zur Attributfamilie: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Kategorien',
        ],
        'category-fields' => [
            'title' => 'Kategoriefelder',
        ],
        'attributes' => [
            'title' => 'Attribute',
        ],
        'product-associations' => [
            'title' => 'Produktverknüpfungen',
        ],
        'attribute-groups' => [
            'title' => 'Attributgruppen',
        ],
        'attribute-families' => [
            'title' => 'Attributfamilien',
        ],
        'attribute-options' => [
            'title' => 'Attributoptionen',
        ],
        'locales' => [
            'title' => 'Gebietsschemata',
        ],
        'channels' => [
            'title' => 'Kanäle',
        ],
        'currencies' => [
            'title' => 'Währungen',
        ],
        'roles' => [
            'title' => 'Rollen',
        ],
        'users' => [
            'title'   => 'Benutzer',
            'filters' => [
                'status' => 'Status',
                'active' => 'Aktiv',
                'all'    => 'Alle',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Die Spalten mit der Nummer „%s“ haben leere Kopfzeilen.',
            'column-name-invalid'    => 'Ungültige Spaltennamen: „%s“.',
            'column-not-found'       => 'Erforderliche Spalten nicht gefunden: %s.',
            'column-numbers'         => 'Die Anzahl der Spalten entspricht nicht der Anzahl der Zeilen in der Kopfzeile.',
            'invalid-attribute'      => 'Header enthält ungültige Attribute: „%s“.',
            'invalid-boolean'        => 'Die Spalte ":column" hat den Wert ":value", der kein Boolean ist. Verwenden Sie true, false, yes, no, on, off, 1 oder 0.',
            'system'                 => 'Es ist ein unerwarteter Systemfehler aufgetreten.',
            'wrong-quotes'           => 'Anstelle von geraden Anführungszeichen werden geschweifte Anführungszeichen verwendet.',
            'file-empty'             => 'Die Datei ist leer oder enthält keine Kopfzeile. Bitte laden Sie eine gültige Datei mit Daten hoch.',
            'file-missing'           => 'Die Quelldatei für diesen Auftrag wurde nicht gefunden. Prüfen Sie den Dateipfad im Profil und laden Sie die Datei erneut hoch.',
        ],
    ],
    'job' => [
        'started'                  => 'Jobausführung gestartet',
        'completed'                => 'Jobausführung abgeschlossen',
        'stalled'                  => 'Der Auftrag hat länger als :minutes Minuten nicht reagiert und wurde als fehlgeschlagen markiert. Der ausführende Worker wurde vermutlich beendet.',
        'reaped'                   => ':count hängengebliebene Aufträge wurden als fehlgeschlagen markiert.',
        'stopped'                  => 'Import nach der Validierung mit :count Fehlern abgebrochen. Es wurden keine Zeilen importiert.',
        'rows-skipped'             => ':count von :total Zeilen haben die Validierung nicht bestanden und wurden übersprungen. Laden Sie den Fehlerbericht herunter, um die betroffenen Zeilen zu sehen.',
        'trailing-rows-ignored'    => 'Zeilen ab Zeile :row haben in keiner der Spalten :columns einen Wert und wurden ignoriert.',
        'module-disabled'          => 'Der Auftragstyp :type gehört zu einem deaktivierten Plattformmodul und kann daher nicht ausgeführt werden.',
        'search-index-out-of-sync' => 'Der Suchindex konnte für :count gelöschte Produkte nicht aktualisiert werden. Führen Sie die Produkt-Neuindizierung aus, um sie aus der Suche zu entfernen.',
        'buffer-requeued'          => 'Der Exportpuffer wurde beim Fortsetzen nicht gefunden, daher werden :count bereits verarbeitete Stapel erneut exportiert.',
        'migrate'                  => [
            'nothing-pending' => 'Es sind keine nachverfolgten Dateien mehr auf dem öffentlichen Laufwerk vorhanden.',
            'pending-heading' => 'Dateien, die sich noch auf dem öffentlichen Laufwerk befinden (mit --move erneut ausführen, um sie zu verschieben):',
            'moved'           => ':count Datei(en) auf das private Laufwerk verschoben.',
            'failed-heading'  => ':count Datei(en) konnten nicht verschoben werden und blieben auf dem öffentlichen Laufwerk:',
        ],
    ],
];
