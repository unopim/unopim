<?php

return [
    'samples' => [
        'default'       => 'Fichier d\'exemple',
        'variants'      => 'Exemple de variantes',
        'multi-locale'  => 'Exemple multilingue',
        'delete'        => 'Exemple de suppression',
        'custom-fields' => 'Exemple de champs personnalisés',
        'with-images'   => 'Exemple avec images (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produits',
            'filters'    => [
                'clear-blank-values'      => 'Effacer les valeurs existantes des cellules vides',
                'clear-blank-values-info' => 'Lorsque cette option est activée, les cellules vides du fichier importé effacent les valeurs d’attribut produit existantes correspondantes. Lorsqu’elle est désactivée, les valeurs existantes sont conservées. Les colonnes absentes du fichier d’importation restent inchangées.',
            ],
            'validation' => [
                'invalid-unit' => 'L\'unité ":unit" n\'est pas une unité valide pour l\'attribut de mesure ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'URL-Schlüssel: \'%s\' wurde bereits für einen Artikel mit der SKU: \'%s\' generiert.',
                    'invalid-attribute-family'                 => 'Ungültiger Wert für die Spalte „Attributfamilie“ (Attributfamilie existiert nicht?)',
                    'invalid-type'                             => 'Der Produkttyp ist ungültig oder wird nicht unterstützt',
                    'sku-not-found'                            => 'Produkt mit der angegebenen SKU nicht gefunden',
                    'super-attribute-not-found'                => 'Konfigurierbares Attribut mit Code :code nicht gefunden oder gehört nicht zur Attributfamilie :familyCode',
                    'configurable-attributes-not-found'        => 'Für die Erstellung eines Produktmodells sind konfigurierbare Attribute erforderlich',
                    'configurable-attributes-wrong-type'       => 'Nur ausgewählte Typattribute, die nicht auf dem Gebietsschema oder Kanal basieren, dürfen konfigurierbare Attribute für ein konfigurierbares Produkt sein',
                    'variant-configurable-attribute-not-found' => 'Für die Erstellung ist ein konfigurierbares Variantenattribut :code erforderlich',
                    'value-skipped-for-level'                  => ':sku : la valeur de :code a été ignorée, car elle appartient à un autre niveau de variante.',
                    'not-unique-variant-product'               => 'Ein Produkt mit denselben konfigurierbaren Attributen ist bereits vorhanden.',
                    'channel-not-exist'                        => 'Dieser Kanal existiert nicht.',
                    'locale-not-in-channel'                    => 'Dieses Gebietsschema ist im Kanal nicht ausgewählt.',
                    'locale-not-exist'                         => 'Dieses Gebietsschema existiert nicht',
                    'not-unique-value'                         => 'Der :code-Wert muss eindeutig sein.',
                    'incorrect-family-for-variant'             => 'Die Familie muss mit der Elternfamilie identisch sein',
                    'parent-not-exist'                         => 'Das übergeordnete Element existiert nicht.',
                    'variant-structure-not-found'              => 'La structure de variantes :code n\'existe pas pour cette famille d\'attributs.',
                    'variant-structure-levels-mismatch'        => 'La structure de variantes :code n\'a qu\'un seul niveau, elle ne peut donc pas contenir de lignes variant_group. Définissez ses niveaux sur 2 ou importez les variantes en tant que produits simples sous le produit configurable.',
                    'variant-structure-two-levels-mismatch'    => 'La structure de variantes :code comporte deux niveaux, les lignes de produits simples doivent donc se trouver sous une ligne variant_group et non directement sous le produit configurable.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Catégories',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Sie können die Stammkategorie, die einem Kanal zugeordnet ist, nicht löschen',
                    'used-by-products'              => 'Cette catégorie ou l\'une de ses sous-catégories est attribuée à des produits et ne peut pas être supprimée.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Champs de catégorie',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Le code du champ de catégorie :code est déjà utilisé.',
                    'code_not_found_to_delete' => 'Le code du champ de catégorie n\'a pas été trouvé pour suppression.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Attributs',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Le code d\'attribut :code est déjà utilisé.',
                    'code_not_found_to_delete'             => 'Code d\'attribut introuvable pour la suppression.',
                    'code_is_system_and_cannot_be_deleted' => 'L\'attribut système ne peut pas être supprimé.',
                    'templates-unsupported'                => 'Les modèles ne peuvent être activés que sur les attributs de type texte et zone de texte qui n\'ont pas de validation du champ et qui ne sont pas uniques.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Associations de produits',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'Le champ \'%s\' est obligatoire.',
                    'self-link-not-allowed'       => 'Le produit \'%s\' ne peut pas être associé à lui-même.',
                    'sku-not-found'               => 'Produit avec le SKU \'%s\' introuvable.',
                    'related-sku-not-found'       => 'Produit associé avec le SKU \'%s\' introuvable.',
                    'association-type-not-found'  => 'Le type d\'association \'%s\' n\'existe pas ou est inactif.',
                    'invalid-field-value'         => 'Valeur invalide fournie pour un champ d\'association.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Groupes d\'attributs',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'Le code du groupe d\'attributs :code est déjà utilisé.',
                    'code_not_found_to_delete'             => 'Code du groupe d\'attributs introuvable pour la suppression.',
                    'code_is_system_and_cannot_be_deleted' => 'Le groupe d\'attributs système ne peut pas être supprimé.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Familles d\'attributs',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Le code de la famille d\'attributs :code est déjà utilisé.',
                    'code_not_found_to_delete' => 'Code de la famille d\'attributs introuvable pour la suppression.',
                    'invalid-attribute-group'  => 'Le groupe d\'attributs ":code" n\'existe pas.',
                    'invalid-attribute'        => 'L\'attribut ":code" n\'existe pas.',
                    'invalid-channel'          => 'Le canal ":code" n\'existe pas.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Options d\'attribut',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'Le code de l\'option d\'attribut :code est déjà utilisé.',
                    'code_not_found_to_delete' => 'Code de l\'option d\'attribut introuvable pour la suppression.',
                    'ambiguous-code-to-delete' => 'Le code d\'option :code existe pour plusieurs attributs ; ajoutez attribute_code.',
                    'used-by-products'         => 'L\'option d\'attribut :code est utilisée par des produits et ne peut pas être supprimée.',
                    'locale-not-exist'         => 'La langue ":code" n\'existe pas.',
                    'invalid-attribute'        => 'L\'attribut ":code" n\'existe pas.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Langues',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Le code de langue \'%s\' a déjà été importé dans ce lot.',
                    'code-not-found-to-delete'    => 'Aucune langue avec le code \'%s\' trouvée dans le système.',
                    'invalid-status'              => 'Le statut doit être 0 ou 1 (ou vide pour activé par défaut).',
                    'channel-related-locale-root' => 'Vous ne pouvez pas supprimer la langue avec le code :code car elle est associée à un canal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Canaux',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Le canal avec le code :code est introuvable pour suppression.',
                    'locale-not-found'         => 'Une ou plusieurs langues n\'existent pas.',
                    'root-category-not-found'  => 'La catégorie racine n\'existe pas.',
                    'currency-not-found'       => 'Une ou plusieurs devises n\'existent pas.',
                    'invalid-locale'           => 'La langue n\'existe pas.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Devises',
            'filters' => [
                'status' => 'Statut',
                'enable' => 'Activé',
                'all'    => 'Tous',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'Le statut doit être 0 ou 1 (ou vide pour activé par défaut).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Rôles',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Utilisateurs',
            'filters' => [
                'status' => 'Statut',
                'active' => 'Actif',
                'all'    => 'Tous',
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
        'export-too-large'      => 'Cet export est trop volumineux pour être exécuté : environ :rows lignes × :columns colonnes (~:estimated) dépassent l\'espace disponible (~:available). Réduisez l\'export en sélectionnant moins de canaux/locales (et d\'attributs), puis réessayez.',
        'xls-too-many-columns'  => 'Cet export contient plus de :limit colonnes, le maximum qu\'un fichier XLS peut contenir. Choisissez XLSX ou CSV, ou sélectionnez moins d\'attributs, puis réessayez.',
        'xls-too-many-rows'     => 'Cet export contient plus de :limit lignes, le maximum qu\'un fichier XLS peut contenir. Choisissez XLSX ou CSV, ou réduisez l\'export, puis réessayez.',
        'xls-too-large'         => 'Cet export est trop volumineux pour être converti en XLS : :rows lignes × :columns colonnes dépassent les :limit cellules que ce serveur peut convertir. Choisissez XLSX ou CSV, ou réduisez l\'export, puis réessayez.',
        'xls-conversion-failed' => 'Le fichier d\'export n\'a pas pu être remplacé par sa version XLS. Réessayez, ou choisissez XLSX ou CSV.',
        'fields'                => [
            'file-format'            => 'Format de fichier',
            'with-media'             => 'Avec médias',
            'with-associations'      => 'Avec associations',
            'with-associations-info' => 'Inclure les anciennes colonnes de listes de SKU (up_sells, cross_sells et related_products) dans l\'export',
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
            'file-name'      => 'Nom du fichier',
            'file-name-info' => 'Modèle de nom de fichier. Variables : [code], [date], [time], [entity_type]',
            'file-path'      => 'Chemin du fichier',
            'file-path-info' => 'Modèle de nom de fichier. Variables : [code], [date], [time], [entity_type]',
            'status'         => 'Statut',
            'enable'         => 'Activé',
            'all'            => 'Tous',
        ],
        'products' => [
            'title'              => 'Produits',
            'invalid-locales'    => 'Toutes les langues sélectionnées ne sont pas disponibles pour les canaux sélectionnés.',
            'invalid-currencies' => 'Toutes les devises sélectionnées ne sont pas disponibles pour les canaux sélectionnés.',
            'filters'            => [
                'channels'             => 'Canaux',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Devises',
                'currencies-info'      => 'Les attributs de prix sont exportés par devise sélectionnée. Laissez vide pour exporter toutes les devises du canal.',
                'locales'              => 'Langues',
                'locales-info'         => 'Les attributs localisables sont exportés une fois par langue sélectionnée. Laissez vide pour exporter toutes les langues du canal.',
                'attributes'           => 'Attributs',
                'attributes-info'      => 'Seuls les attributs sélectionnés sont exportés. Laissez vide pour exporter tous les attributs de la famille.',
                'attribute-families'   => 'Familles d\'attributs',
                'categories'           => 'Catégories',
                'completeness'         => 'Complétude',
                'completeness-options' => [
                    'none'         => 'Aucune condition de complétude',
                    'at-least-one' => 'Complet dans au moins une langue sélectionnée',
                    'all'          => 'Complet dans toutes les langues sélectionnées',
                ],
                'time-condition' => 'Condition temporelle',
                'time-options'   => [
                    'none'              => 'Aucune condition de date',
                    'last-n-days'       => 'Produits mis à jour au cours des N derniers jours',
                    'between-dates'     => 'Produits mis à jour entre deux dates',
                    'since-last-export' => 'Produits mis à jour depuis le dernier export',
                ],
                'time-value'     => 'Nombre de jours',
                'time-date'      => 'Date de début',
                'time-date-end'  => 'Date de fin',
                'status'         => 'Statut',
                'status-options' => [
                    'enable'  => 'Activé',
                    'disable' => 'Désactivé',
                    'all'     => 'Tous',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identifiants',
                'identifiers-info' => 'Collez un SKU / identifiant par ligne pour exporter uniquement ces produits. Laissez vide pour exporter tous les produits.',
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
            'title' => 'Catégories',
        ],
        'category-fields' => [
            'title' => 'Champs de catégorie',
        ],
        'attributes' => [
            'title' => 'Attributs',
        ],
        'product-associations' => [
            'title' => 'Associations de produits',
        ],
        'attribute-groups' => [
            'title' => 'Groupes d\'attributs',
        ],
        'attribute-families' => [
            'title' => 'Familles d\'attributs',
        ],
        'attribute-options' => [
            'title' => 'Options d\'attribut',
        ],
        'locales' => [
            'title' => 'Langues',
        ],
        'channels' => [
            'title' => 'Canaux',
        ],
        'currencies' => [
            'title' => 'Devises',
        ],
        'roles' => [
            'title' => 'Rôles',
        ],
        'users' => [
            'title'   => 'Utilisateurs',
            'filters' => [
                'status' => 'Statut',
                'active' => 'Actif',
                'all'    => 'Tous',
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
            'invalid-boolean'        => 'La colonne ":column" a la valeur ":value", qui n\'est pas un booléen. Utilisez true, false, yes, no, on, off, 1 ou 0.',
            'system'                 => 'Es ist ein unerwarteter Systemfehler aufgetreten.',
            'wrong-quotes'           => 'Anstelle von geraden Anführungszeichen werden geschweifte Anführungszeichen verwendet.',
            'file-empty'             => 'Le fichier est vide ou ne contient pas de ligne d\'en-tête. Veuillez télécharger un fichier valide contenant des données.',
            'file-missing'           => 'Le fichier source de cette tâche est introuvable. Vérifiez le chemin du fichier dans le profil, puis téléversez-le à nouveau.',
        ],
    ],
    'job' => [
        'started'                  => 'L\'exécution du travail a commencé',
        'completed'                => 'Exécution du travail terminée',
        'stalled'                  => 'La tâche n\'a plus répondu pendant plus de :minutes minutes et a été marquée comme échouée. Le processus qui l\'exécutait a probablement été interrompu.',
        'reaped'                   => ':count tâches bloquées ont été marquées comme échouées.',
        'stopped'                  => 'Importation arrêtée après la validation avec :count erreurs. Aucune ligne n\'a été importée.',
        'rows-skipped'             => ':count lignes sur :total n\'ont pas passé la validation et ont été ignorées. Téléchargez le rapport d\'erreurs pour voir les lignes concernées.',
        'trailing-rows-ignored'    => 'Les lignes à partir de la ligne :row n\'ont aucune valeur dans les colonnes :columns et ont été ignorées.',
        'module-disabled'          => 'Le type de tâche :type appartient à un module de la plateforme désactivé et ne peut donc pas s’exécuter.',
        'search-index-out-of-sync' => 'L’index de recherche n’a pas pu être mis à jour pour :count produits supprimés. Lancez la réindexation des produits pour les retirer de la recherche.',
        'buffer-requeued'          => 'Le tampon d\'exportation est introuvable à la reprise : :count lots déjà traités sont donc exportés à nouveau.',
        'migrate'                  => [
            'nothing-pending' => 'Aucun fichier suivi ne reste sur le disque public.',
            'pending-heading' => 'Fichiers encore présents sur le disque public (relancez avec --move pour les migrer) :',
            'moved'           => ':count fichier(s) déplacé(s) vers le disque privé.',
            'failed-heading'  => ':count fichier(s) n\'ont pas pu être déplacés et sont restés sur le disque public :',
        ],
    ],
];
