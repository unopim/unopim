<?php

return [
    'samples' => [
        'default'       => 'Archivo de ejemplo',
        'variants'      => 'Ejemplo de variantes',
        'multi-locale'  => 'Ejemplo multiidioma',
        'delete'        => 'Ejemplo de eliminación',
        'custom-fields' => 'Ejemplo de campos personalizados',
        'with-images'   => 'Ejemplo con imágenes (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Productos',
            'filters'    => [
                'clear-blank-values'      => 'Borrar valores existentes en celdas vacías',
                'clear-blank-values-info' => 'Cuando está activado, las celdas vacías del archivo importado borran los valores de atributo de producto existentes correspondientes. Cuando está desactivado, los valores existentes se conservan. Las columnas no incluidas en el archivo de importación no se modifican.',
            ],
            'validation' => [
                'invalid-unit' => 'La unidad ":unit" no es una unidad válida para el atributo de medida ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'La clave URL: \'%s\' ya se generó para un artículo con el SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Valor no válido para la columna de familia de atributos (¿la familia de atributos no existe?)',
                    'invalid-type'                             => 'El tipo de producto no es válido o no es compatible',
                    'sku-not-found'                            => 'Producto con SKU especificado no encontrado',
                    'super-attribute-not-found'                => 'Atributo configurable con código :code no encontrado o no pertenece a la familia de atributos :familyCode',
                    'configurable-attributes-not-found'        => 'Se requieren atributos configurables para crear el modelo de producto',
                    'configurable-attributes-wrong-type'       => 'Sólo los atributos de tipo seleccionado que no están basados ​​en la configuración regional o en el canal pueden ser atributos configurables para un producto configurable.',
                    'variant-configurable-attribute-not-found' => 'Atributo configurable variante se requiere :code para crear',
                    'value-skipped-for-level'                  => ':sku: se omitió el valor de :code porque pertenece a otro nivel de variante.',
                    'not-unique-variant-product'               => 'Ya existe un producto con los mismos atributos configurables.',
                    'channel-not-exist'                        => 'Este canal no existe.',
                    'locale-not-in-channel'                    => 'Esta configuración regional no está seleccionada en el canal.',
                    'locale-not-exist'                         => 'Esta localidad no existe',
                    'not-unique-value'                         => 'El valor :code debe ser único.',
                    'incorrect-family-for-variant'             => 'La familia debe ser la misma que la familia principal.',
                    'parent-not-exist'                         => 'El padre no existe.',
                    'variant-structure-not-found'              => 'La estructura de variantes :code no existe para esta familia de atributos.',
                    'variant-structure-levels-mismatch'        => 'La estructura de variantes :code solo tiene un nivel, por lo que no puede contener filas variant_group. Establezca sus niveles en 2 o importe las variantes como productos simples bajo el producto configurable.',
                    'variant-structure-two-levels-mismatch'    => 'La estructura de variantes :code tiene dos niveles, por lo que las filas de productos simples deben ir bajo una fila variant_group, no directamente bajo el producto configurable.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Categorías',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'No se puede eliminar la categoría raíz asociada a un canal.',
                    'used-by-products'              => 'Esta categoría o alguna de sus subcategorías está asignada a productos y no se puede eliminar.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Campos de categoría',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'El código del campo de categoría :code ya está en uso.',
                    'code_not_found_to_delete' => 'No se encontró el código del campo de categoría para eliminar.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'El código de atributo :code ya está en uso.',
                    'code_not_found_to_delete'             => 'Código de atributo no encontrado para su eliminación.',
                    'code_is_system_and_cannot_be_deleted' => 'El atributo del sistema no se puede eliminar.',
                    'templates-unsupported'                => 'Las plantillas solo se pueden habilitar en atributos de texto y área de texto que no tengan validación de entrada y no sean únicos.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Asociaciones de productos',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'El campo \'%s\' es obligatorio.',
                    'self-link-not-allowed'       => 'El producto \'%s\' no se puede asociar consigo mismo.',
                    'sku-not-found'               => 'No se encontró ningún producto con el SKU \'%s\'.',
                    'related-sku-not-found'       => 'No se encontró el producto relacionado con el SKU \'%s\'.',
                    'association-type-not-found'  => 'El tipo de asociación \'%s\' no existe o está inactivo.',
                    'invalid-field-value'         => 'Valor no válido proporcionado para un campo de asociación.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Grupos de Atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'El código de grupo de atributos :code ya está en uso.',
                    'code_not_found_to_delete'             => 'Código de grupo de atributos no encontrado para su eliminación.',
                    'code_is_system_and_cannot_be_deleted' => 'El grupo de atributos del sistema no se puede eliminar.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Familias de Atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'El código de familia de atributos :code ya está en uso.',
                    'code_not_found_to_delete' => 'Código de familia de atributos no encontrado para su eliminación.',
                    'invalid-attribute-group'  => 'El grupo de atributos ":code" no existe.',
                    'invalid-attribute'        => 'El atributo ":code" no existe.',
                    'invalid-channel'          => 'El canal ":code" no existe.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Opciones de Atributo',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'El código de opción de atributo :code ya está en uso.',
                    'code_not_found_to_delete' => 'Código de opción de atributo no encontrado para su eliminación.',
                    'ambiguous-code-to-delete' => 'El código de opción :code existe en más de un atributo; añada attribute_code.',
                    'used-by-products'         => 'La opción de atributo :code la utilizan productos y no se puede eliminar.',
                    'locale-not-exist'         => 'La configuración regional ":code" no existe.',
                    'invalid-attribute'        => 'El atributo ":code" no existe.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Idiomas',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'El código de idioma \'%s\' ya ha sido importado en este lote.',
                    'code-not-found-to-delete'    => 'No se encontró un idioma con el código \'%s\' en el sistema.',
                    'invalid-status'              => 'El estado debe ser 0 o 1 (o vacío para habilitado por defecto).',
                    'channel-related-locale-root' => 'No puedes eliminar el idioma con código :code porque está asociado a un canal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Canales',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Canal con código :code no encontrado para eliminar.',
                    'locale-not-found'         => 'Uno o más idiomas no existen.',
                    'root-category-not-found'  => 'La categoría raíz no existe.',
                    'currency-not-found'       => 'Una o más monedas no existen.',
                    'invalid-locale'           => 'El idioma no existe.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Monedas',
            'filters' => [
                'status' => 'Estado',
                'enable' => 'Activar',
                'all'    => 'Todos',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'El estado debe ser 0 o 1 (o vacío para habilitado por defecto).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Roles',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Usuarios',
            'filters' => [
                'status' => 'Estado',
                'active' => 'Activo',
                'all'    => 'Todos',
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
        'export-too-large'      => 'Esta exportación es demasiado grande para ejecutarse: se estiman :rows filas × :columns columnas (~:estimated), que superan el espacio disponible (~:available). Reduzca la exportación seleccionando menos canales/idiomas (y atributos) e inténtelo de nuevo.',
        'xls-too-many-columns'  => 'Esta exportación tiene más de :limit columnas, el máximo que admite un archivo XLS. Elija XLSX o CSV, o seleccione menos atributos, e inténtelo de nuevo.',
        'xls-too-many-rows'     => 'Esta exportación tiene más de :limit filas, el máximo que admite un archivo XLS. Elija XLSX o CSV, o reduzca la exportación, e inténtelo de nuevo.',
        'xls-too-large'         => 'Esta exportación es demasiado grande para convertirla a XLS: :rows filas × :columns columnas supera las :limit celdas que este servidor puede convertir. Elige XLSX o CSV, o reduce la exportación, e inténtalo de nuevo.',
        'xls-conversion-failed' => 'No se pudo sustituir el archivo de exportación por su versión XLS. Inténtalo de nuevo o elige XLSX o CSV.',
        'fields'                => [
            'file-format'            => 'Formato de archivo',
            'with-media'             => 'Con medios',
            'with-associations'      => 'Con asociaciones',
            'with-associations-info' => 'Incluir las columnas heredadas de listas de SKU (up_sells, cross_sells y related_products) en la exportación',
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
            'file-name'      => 'Nombre del archivo',
            'file-name-info' => 'Patrón del nombre del archivo. Variables: [code], [date], [time], [entity_type]',
            'file-path'      => 'Ruta de archivo',
            'file-path-info' => 'Patrón del nombre del archivo. Variables: [code], [date], [time], [entity_type]',
            'status'         => 'Estado',
            'enable'         => 'Habilitado',
            'all'            => 'Todos',
        ],
        'products' => [
            'title'              => 'Productos',
            'invalid-locales'    => 'No todos los idiomas seleccionados están disponibles para los canales seleccionados.',
            'invalid-currencies' => 'No todas las monedas seleccionadas están disponibles para los canales seleccionados.',
            'filters'            => [
                'channels'             => 'Canales',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Monedas',
                'currencies-info'      => 'Los atributos de precio se exportan por cada moneda seleccionada. Déjalo vacío para exportar todas las monedas del canal.',
                'locales'              => 'Idiomas',
                'locales-info'         => 'Los atributos localizables se exportan una vez por cada idioma seleccionado. Déjalo vacío para exportar todos los idiomas del canal.',
                'attributes'           => 'Atributos',
                'attributes-info'      => 'Solo se exportan los atributos seleccionados. Déjalo vacío para exportar todos los atributos de la familia.',
                'attribute-families'   => 'Familias de atributos',
                'categories'           => 'Categorías',
                'completeness'         => 'Completitud',
                'completeness-options' => [
                    'none'         => 'Sin condición de completitud',
                    'at-least-one' => 'Completo en al menos un idioma seleccionado',
                    'all'          => 'Completo en todos los idiomas seleccionados',
                ],
                'time-condition' => 'Condición de tiempo',
                'time-options'   => [
                    'none'              => 'Sin condición de fecha',
                    'last-n-days'       => 'Productos actualizados en los últimos N días',
                    'between-dates'     => 'Productos actualizados entre dos fechas',
                    'since-last-export' => 'Productos actualizados desde la última exportación',
                ],
                'time-value'     => 'Número de días',
                'time-date'      => 'Fecha de inicio',
                'time-date-end'  => 'Fecha de fin',
                'status'         => 'Estado',
                'status-options' => [
                    'enable'  => 'Habilitado',
                    'disable' => 'Deshabilitado',
                    'all'     => 'Todos',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identificadores',
                'identifiers-info' => 'Pega un SKU / identificador por línea para exportar solo esos productos. Déjalo vacío para exportar todos los productos.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'La clave URL: \'%s\' ya se generó para un artículo con el SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Valor no válido para la columna de familia de atributos (¿la familia de atributos no existe?)',
                    'invalid-type'              => 'El tipo de producto no es válido o no es compatible',
                    'sku-not-found'             => 'Producto con SKU especificado no encontrado',
                    'super-attribute-not-found' => 'Súper atributo con código: \'%s\' no encontrado o no pertenece a la familia de atributos: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Categorías',
        ],
        'category-fields' => [
            'title' => 'Campos de categoría',
        ],
        'attributes' => [
            'title' => 'Atributos',
        ],
        'product-associations' => [
            'title' => 'Asociaciones de productos',
        ],
        'attribute-groups' => [
            'title' => 'Grupos de Atributos',
        ],
        'attribute-families' => [
            'title' => 'Familias de Atributos',
        ],
        'attribute-options' => [
            'title' => 'Opciones de Atributo',
        ],
        'locales' => [
            'title' => 'Idiomas',
        ],
        'channels' => [
            'title' => 'Canales',
        ],
        'currencies' => [
            'title' => 'Monedas',
        ],
        'roles' => [
            'title' => 'Roles',
        ],
        'users' => [
            'title'   => 'Usuarios',
            'filters' => [
                'status' => 'Estado',
                'active' => 'Activo',
                'all'    => 'Todos',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'Las columnas número "%s" tienen encabezados vacíos.',
            'column-name-invalid'    => 'Nombres de columnas no válidos: "%s".',
            'column-not-found'       => 'Columnas obligatorias no encontradas: %s.',
            'column-numbers'         => 'El número de columnas no corresponde al número de filas del encabezado.',
            'invalid-attribute'      => 'El encabezado contiene atributos no válidos: "%s".',
            'invalid-boolean'        => 'La columna ":column" tiene el valor ":value", que no es un booleano. Use true, false, yes, no, on, off, 1 o 0.',
            'system'                 => 'Se produjo un error inesperado del sistema.',
            'wrong-quotes'           => 'Se utilizan comillas rizadas en lugar de comillas rectas.',
            'file-empty'             => 'El archivo está vacío o no contiene una fila de encabezado. Por favor, suba un archivo válido con datos.',
            'file-missing'           => 'No se ha encontrado el archivo de origen de esta tarea. Comprueba la ruta del archivo en el perfil y vuelve a subirlo.',
        ],
    ],
    'job' => [
        'started'                  => 'La ejecución del trabajo ha comenzado.',
        'completed'                => 'Ejecución del trabajo completada',
        'stalled'                  => 'La tarea dejó de responder durante más de :minutes minutos y se marcó como fallida. Es probable que el proceso que la ejecutaba se detuviera.',
        'reaped'                   => 'Se marcaron :count tareas detenidas como fallidas.',
        'stopped'                  => 'La importación se detuvo tras la validación con :count errores. No se importó ninguna fila.',
        'rows-skipped'             => ':count de :total filas no superaron la validación y se omitieron. Descarga el informe de errores para ver las filas afectadas.',
        'trailing-rows-ignored'    => 'Las filas a partir de la fila :row no tienen ningún valor en las columnas :columns y se han ignorado.',
        'module-disabled'          => 'El tipo de trabajo :type pertenece a un módulo de la plataforma que está desactivado, por lo que no se puede ejecutar.',
        'search-index-out-of-sync' => 'No se pudo actualizar el índice de búsqueda para :count productos eliminados. Ejecute la reindexación de productos para quitarlos de la búsqueda.',
        'buffer-requeued'          => 'No se encontró el búfer de exportación al reanudar, por lo que se vuelven a exportar :count lotes ya procesados.',
        'migrate'                  => [
            'nothing-pending' => 'No quedan archivos rastreados en el disco público.',
            'pending-heading' => 'Archivos que aún están en el disco público (vuelva a ejecutar con --move para migrarlos):',
            'moved'           => 'Se movieron :count archivo(s) al disco privado.',
            'failed-heading'  => 'No se pudieron mover :count archivo(s) y permanecieron en el disco público:',
        ],
    ],
];
