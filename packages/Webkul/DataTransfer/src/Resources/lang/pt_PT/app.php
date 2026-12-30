<?php

return [
    'samples' => [
        'default'       => 'Ficheiro de exemplo',
        'variants'      => 'Exemplo de variantes',
        'multi-locale'  => 'Exemplo multi-idioma',
        'delete'        => 'Exemplo de eliminação',
        'custom-fields' => 'Exemplo de campos personalizados',
        'with-images'   => 'Exemplo com imagens (ZIP)',
    ],

    'importers' => [
        'products' => [
            'title'      => 'Produtos',
            'filters'    => [
                'clear-blank-values'      => 'Limpar valores existentes de células vazias',
                'clear-blank-values-info' => 'Quando ativado, as células vazias no ficheiro importado limpam os valores de atributo de produto existentes correspondentes. Quando desativado, os valores existentes são mantidos. As colunas não incluídas no ficheiro de importação permanecem inalteradas.',
            ],
            'validation' => [
                'invalid-unit' => 'A unidade ":unit" não é uma unidade válida para o atributo de medição ":attribute".',
                'errors'       => [
                    'duplicate-url-key'                        => 'Chave URL: \'%s\' já foi gerada para um item com SKU: \'%s\'.',
                    'invalid-attribute-family'                 => 'Valor inválido para a coluna da família de atributos (a família de atributos não existe?)',
                    'invalid-type'                             => 'Tipo de produto inválido ou não suportado',
                    'sku-not-found'                            => 'Produto com SKU especificado não encontrado',
                    'super-attribute-not-found'                => 'Atributo configurável com código: \'%s\' não encontrado ou não pertence à família de atributos: \'%s\' :code :familyCode',
                    'configurable-attributes-not-found'        => 'Atributos configuráveis são necessários para criar modelo de produto',
                    'configurable-attributes-wrong-type'       => 'Apenas atributos do tipo que não são baseados em local ou canal podem ser atributos configuráveis para um produto configurável',
                    'variant-configurable-attribute-not-found' => 'Atributo configurável variante: :code é necessário para criar',
                    'value-skipped-for-level'                  => ':sku: o valor de :code foi ignorado porque pertence a outro nível de variante.',
                    'not-unique-variant-product'               => 'Um produto com mesmos atributos configuráveis já existe.',
                    'channel-not-exist'                        => 'Este canal não existe.',
                    'locale-not-in-channel'                    => 'Este local não está selecionado no canal.',
                    'locale-not-exist'                         => 'Este local não existe',
                    'not-unique-value'                         => 'O valor :code deve ser único.',
                    'incorrect-family-for-variant'             => 'A família deve ser a mesma que a família principal',
                    'parent-not-exist'                         => 'O pai não existe.',
                    'variant-structure-not-found'              => 'A estrutura de variantes :code não existe para esta família de atributos.',
                    'variant-structure-levels-mismatch'        => 'A estrutura de variantes :code tem apenas um nível, pelo que não pode conter linhas variant_group. Defina os seus níveis como 2 ou importe as variantes como produtos simples sob o produto configurável.',
                    'variant-structure-two-levels-mismatch'    => 'A estrutura de variantes :code tem dois níveis, pelo que as linhas de produtos simples devem ficar sob uma linha variant_group e não diretamente sob o produto configurável.',
                ],
            ],
        ],
        'categories' => [
            'title'      => 'Categorias',
            'validation' => [
                'errors' => [
                    'channel-related-category-root' => 'Você não pode excluir a categoria raiz associada a um canal',
                    'used-by-products'              => 'Esta categoria ou uma das suas subcategorias está atribuída a produtos e não pode ser eliminada.',
                ],
            ],
        ],
        'category-fields' => [
            'title'      => 'Campos de categoria',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'O código do campo de categoria :code já está em uso.',
                    'code_not_found_to_delete' => 'Código do campo de categoria não encontrado para eliminação.',
                ],
            ],
        ],
        'attributes' => [
            'title'      => 'Atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'O código do atributo :code já está em uso.',
                    'code_not_found_to_delete'             => 'Código de atributo não encontrado para exclusão.',
                    'code_is_system_and_cannot_be_deleted' => 'O atributo do sistema não pode ser excluído.',
                    'templates-unsupported'                => 'Os modelos só podem ser ativados em atributos de texto e área de texto que não tenham validação de entrada e não sejam únicos.',
                ],
            ],
        ],
        'product-associations' => [
            'title'      => 'Associações de produtos',
            'validation' => [
                'errors' => [
                    'required-field-missing'      => 'O campo \'%s\' é obrigatório.',
                    'self-link-not-allowed'       => 'O produto \'%s\' não pode ser associado a si próprio.',
                    'sku-not-found'               => 'Produto com SKU \'%s\' não encontrado.',
                    'related-sku-not-found'       => 'Produto associado com SKU \'%s\' não encontrado.',
                    'association-type-not-found'  => 'O tipo de associação \'%s\' não existe ou está inativo.',
                    'invalid-field-value'         => 'Valor inválido fornecido para um campo de associação.',
                ],
            ],
        ],
        'attribute-groups' => [
            'title'      => 'Grupos de atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'                       => 'O código do grupo de atributos :code já está em uso.',
                    'code_not_found_to_delete'             => 'Código de grupo de atributos não encontrado para exclusão.',
                    'code_is_system_and_cannot_be_deleted' => 'O grupo de atributos do sistema não pode ser excluído.',
                ],
            ],
        ],
        'attribute-families' => [
            'title'      => 'Famílias de atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'O código da família de atributos :code já está em uso.',
                    'code_not_found_to_delete' => 'Código de família de atributos não encontrado para exclusão.',
                    'invalid-attribute-group'  => 'O grupo de atributos ":code" não existe.',
                    'invalid-attribute'        => 'O atributo ":code" não existe.',
                    'invalid-channel'          => 'O canal ":code" não existe.',
                ],
            ],
        ],
        'attribute-options' => [
            'title'      => 'Opções de atributos',
            'validation' => [
                'errors' => [
                    'duplicate-code'           => 'O código de opção de atributo :code já está em uso.',
                    'code_not_found_to_delete' => 'Código de opção de atributo não encontrado para exclusão.',
                    'ambiguous-code-to-delete' => 'O código de opção :code existe em mais do que um atributo; adicione attribute_code.',
                    'used-by-products'         => 'A opção de atributo :code é utilizada por produtos e não pode ser eliminada.',
                    'locale-not-exist'         => 'A localidade ":code" não existe.',
                    'invalid-attribute'        => 'O atributo ":code" não existe.',
                ],
            ],
        ],
        'locales' => [
            'title'      => 'Idiomas',
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'O código de idioma \'%s\' já foi importado neste lote.',
                    'code-not-found-to-delete'    => 'Idioma com código \'%s\' não encontrado no sistema.',
                    'invalid-status'              => 'O estado deve ser 0 ou 1 (ou vazio para ativado por defeito).',
                    'channel-related-locale-root' => 'Não pode eliminar o idioma com código :code porque está associado a um canal.',
                ],
            ],
        ],
        'channels' => [
            'title'      => 'Canais',
            'validation' => [
                'errors' => [
                    'code-not-found-to-delete' => 'Canal com o código :code não encontrado para eliminar.',
                    'locale-not-found'         => 'Um ou mais idiomas não existem.',
                    'root-category-not-found'  => 'A categoria raiz não existe.',
                    'currency-not-found'       => 'Uma ou mais moedas não existem.',
                    'invalid-locale'           => 'O idioma não existe.',
                ],
            ],
        ],
        'currencies' => [
            'title'   => 'Moedas',
            'filters' => [
                'status' => 'Estado',
                'enable' => 'Ativar',
                'all'    => 'Todos',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-code'              => 'Currency code \'%s\' was already imported in this batch.',
                    'code-not-found-to-delete'    => 'Currency with code \'%s\' not found in the system.',
                    'invalid-status'              => 'O estado deve ser 0 ou 1 (ou vazio para ativado por defeito).',
                    'channel-related-locale-root' => 'You cannot delete the locale with code :code because it is associated with a channel.',
                ],
            ],
        ],
        'roles' => [
            'title'      => 'Funções',
            'validation' => [
                'errors' => [
                    'duplicate-name'           => 'Duplicate role name found.',
                    'name-not-found-to-delete' => 'Role with the specified name not found to delete.',
                ],
            ],
        ],
        'users' => [
            'title'   => 'Utilizadores',
            'filters' => [
                'status' => 'Estado',
                'active' => 'Ativo',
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
        'export-too-large'      => 'Esta exportação é demasiado grande para ser executada: cerca de :rows linhas × :columns colunas (~:estimated) excedem o espaço disponível (~:available). Reduza a exportação selecionando menos canais/locais (e atributos) e tente novamente.',
        'xls-too-many-columns'  => 'Esta exportação tem mais de :limit colunas, o máximo que um ficheiro XLS suporta. Escolha XLSX ou CSV, ou selecione menos atributos, e tente novamente.',
        'xls-too-many-rows'     => 'Esta exportação tem mais de :limit linhas, o máximo que um ficheiro XLS suporta. Escolha XLSX ou CSV, ou reduza a exportação, e tente novamente.',
        'xls-too-large'         => 'Esta exportação é demasiado grande para ser convertida em XLS: :rows linhas × :columns colunas excedem as :limit células que este servidor consegue converter. Escolha XLSX ou CSV, ou restrinja a exportação, e tente novamente.',
        'xls-conversion-failed' => 'Não foi possível substituir o ficheiro de exportação pela versão XLS. Tente novamente ou escolha XLSX ou CSV.',
        'fields'                => [
            'file-format'            => 'Formato de ficheiro',
            'with-media'             => 'Com multimédia',
            'with-associations'      => 'Com associações',
            'with-associations-info' => 'Incluir as colunas legadas de listas de SKU (up_sells, cross_sells e related_products) na exportação',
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
            'file-name'      => 'Nome do ficheiro',
            'file-name-info' => 'Padrão do nome do ficheiro. Variáveis: [code], [date], [time], [entity_type]',
            'file-path'      => 'Caminho do Arquivo',
            'file-path-info' => 'Padrão do nome do ficheiro. Variáveis: [code], [date], [time], [entity_type]',
            'status'         => 'Estado',
            'enable'         => 'Ativado',
            'all'            => 'Todos',
        ],
        'products' => [
            'title'              => 'Produtos',
            'invalid-locales'    => 'Nem todos os idiomas selecionados estão disponíveis para os canais selecionados.',
            'invalid-currencies' => 'Nem todas as moedas selecionadas estão disponíveis para os canais selecionados.',
            'filters'            => [
                'channels'             => 'Canais',
                'channels-info'        => 'Values are exported for each selected channel\'s scope. Leave empty to export every channel.',
                'currencies'           => 'Moedas',
                'currencies-info'      => 'Os atributos de preço são exportados por moeda selecionada. Deixe em branco para exportar todas as moedas do canal.',
                'locales'              => 'Idiomas',
                'locales-info'         => 'Os atributos localizáveis são exportados uma vez por idioma selecionado. Deixe em branco para exportar todos os idiomas do canal.',
                'attributes'           => 'Atributos',
                'attributes-info'      => 'Apenas os atributos selecionados são exportados. Deixe em branco para exportar todos os atributos da família.',
                'attribute-families'   => 'Famílias de atributos',
                'categories'           => 'Categorias',
                'completeness'         => 'Completude',
                'completeness-options' => [
                    'none'         => 'Sem condição de completude',
                    'at-least-one' => 'Completo em pelo menos um idioma selecionado',
                    'all'          => 'Completo em todos os idiomas selecionados',
                ],
                'time-condition' => 'Condição de tempo',
                'time-options'   => [
                    'none'              => 'Sem condição de data',
                    'last-n-days'       => 'Produtos atualizados nos últimos N dias',
                    'between-dates'     => 'Produtos atualizados entre duas datas',
                    'since-last-export' => 'Produtos atualizados desde a última exportação',
                ],
                'time-value'     => 'Número de dias',
                'time-date'      => 'Data de início',
                'time-date-end'  => 'Data de fim',
                'status'         => 'Estado',
                'status-options' => [
                    'enable'  => 'Ativado',
                    'disable' => 'Desativado',
                    'all'     => 'Todos',
                ],
                'sku'              => 'SKU',
                'sku-info'         => 'Comma separated SKUs to export, e.g. SKU001, SKU002, SKU003. Leave empty to export every product.',
                'identifiers'      => 'Identificadores',
                'identifiers-info' => 'Cole um SKU / identificador por linha para exportar apenas esses produtos. Deixe em branco para exportar todos os produtos.',
            ],
            'validation' => [
                'errors' => [
                    'duplicate-url-key'         => 'Chave URL: \'%s\' já foi gerada para um item com SKU: \'%s\'.',
                    'invalid-attribute-family'  => 'Valor inválido para a coluna da família de atributos (a família de atributos não existe?)',
                    'invalid-type'              => 'Tipo de produto inválido ou não suportado',
                    'sku-not-found'             => 'Produto com SKU especificado não encontrado',
                    'super-attribute-not-found' => 'Atributo configurável com código: \'%s\' não encontrado ou não pertence à família de atributos: \'%s\'',
                ],
            ],
        ],
        'categories' => [
            'title' => 'Categorias',
        ],
        'category-fields' => [
            'title' => 'Campos de categoria',
        ],
        'attributes' => [
            'title' => 'Atributos',
        ],
        'product-associations' => [
            'title' => 'Associações de produtos',
        ],
        'attribute-groups' => [
            'title' => 'Grupos de atributos',
        ],
        'attribute-families' => [
            'title' => 'Famílies de atributos',
        ],
        'attribute-options' => [
            'title' => 'Opções de atributos',
        ],
        'locales' => [
            'title' => 'Idiomas',
        ],
        'channels' => [
            'title' => 'Canais',
        ],
        'currencies' => [
            'title' => 'Moedas',
        ],
        'roles' => [
            'title' => 'Funções',
        ],
        'users' => [
            'title'   => 'Utilizadores',
            'filters' => [
                'status' => 'Estado',
                'active' => 'Ativo',
                'all'    => 'Todos',
            ],
        ],
    ],
    'validation' => [
        'errors' => [
            'column-empty-headers'   => 'As colunas número "%s" têm cabeçalhos vazios.',
            'column-name-invalid'    => 'Cabeçalhos de coluna inválidos: "%s".',
            'column-not-found'       => 'Colunas necessárias não encontradas: %s.',
            'column-numbers'         => 'O número de colunas não corresponde ao número de linhas no cabeçalho.',
            'invalid-attribute'      => 'O cabeçalho contém atributos inválidos: "%s".',
            'invalid-boolean'        => 'A coluna ":column" tem o valor ":value", que não é um booleano. Utilize true, false, yes, no, on, off, 1 ou 0.',
            'system'                 => 'Ocorreu um erro do sistema inesperado.',
            'wrong-quotes'           => 'Aspas inclinadas usadas em vez de aspas diretas.',
            'file-empty'             => 'O ficheiro está vazio ou não contém uma linha de cabeçalho. Por favor, carregue um ficheiro válido com dados.',
            'file-missing'           => 'O ficheiro de origem desta tarefa não foi encontrado. Verifique o caminho do ficheiro no perfil e carregue o ficheiro novamente.',
        ],
    ],
    'job' => [
        'started'                  => 'Início da execução do trabalho',
        'completed'                => 'Conclusão da execução do trabalho',
        'stalled'                  => 'A tarefa deixou de responder durante mais de :minutes minutos e foi marcada como falhada. O processo que a executava foi provavelmente terminado.',
        'reaped'                   => ':count tarefas bloqueadas foram marcadas como falhadas.',
        'stopped'                  => 'A importação foi interrompida após a validação com :count erros. Nenhuma linha foi importada.',
        'rows-skipped'             => ':count de :total linhas falharam a validação e foram ignoradas. Transfira o relatório de erros para ver as linhas afetadas.',
        'trailing-rows-ignored'    => 'As linhas a partir da linha :row não têm valor em nenhuma das colunas :columns e foram ignoradas.',
        'module-disabled'          => 'O tipo de tarefa :type pertence a um módulo da plataforma que está desativado, pelo que não pode ser executado.',
        'search-index-out-of-sync' => 'Não foi possível atualizar o índice de pesquisa para :count produtos eliminados. Execute a reindexação de produtos para os remover da pesquisa.',
        'buffer-requeued'          => 'O buffer de exportação não foi encontrado ao retomar, pelo que :count lotes já processados estão a ser exportados novamente.',
        'migrate'                  => [
            'nothing-pending' => 'Já não existem ficheiros monitorizados no disco público.',
            'pending-heading' => 'Ficheiros ainda no disco público (execute novamente com --move para os migrar):',
            'moved'           => ':count ficheiro(s) movido(s) para o disco privado.',
            'failed-heading'  => 'Não foi possível mover :count ficheiro(s), que permaneceram no disco público:',
        ],
    ],
];
