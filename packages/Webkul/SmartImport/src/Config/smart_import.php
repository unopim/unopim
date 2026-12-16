<?php

use Webkul\SmartImport\Checks\AssociationCheck;
use Webkul\SmartImport\Checks\ChangeCheck;
use Webkul\SmartImport\Checks\GtinCheck;
use Webkul\SmartImport\Checks\MediaCheck;
use Webkul\SmartImport\Checks\PriceCheck;
use Webkul\SmartImport\Checks\ProductCheck;
use Webkul\SmartImport\Checks\SkuCheck;
use Webkul\SmartImport\Checks\UniqueCheck;
use Webkul\SmartImport\Checks\ValueCheck;
use Webkul\SmartImport\Checks\VariantCheck;
use Webkul\SmartImport\Completers\AiCompleter;
use Webkul\SmartImport\Readers\CsvReader;
use Webkul\SmartImport\Readers\OdsReader;
use Webkul\SmartImport\Readers\XlsReader;
use Webkul\SmartImport\Readers\XlsxReader;
use Webkul\SmartImport\Sources\NameSource;
use Webkul\SmartImport\Sources\SavedRecipeSource;
use Webkul\SmartImport\Sources\SimilarRecipeSource;
use Webkul\SmartImport\Steps\ExtractPairsStep;
use Webkul\SmartImport\Steps\FillDownStep;
use Webkul\SmartImport\Steps\JoinColumnsStep;
use Webkul\SmartImport\Steps\NamedPairsStep;
use Webkul\SmartImport\Steps\SplitStep;
use Webkul\SmartImport\Transforms\BooleanTransform;
use Webkul\SmartImport\Transforms\DateTransform;
use Webkul\SmartImport\Transforms\ListTransform;
use Webkul\SmartImport\Transforms\NumberTransform;
use Webkul\SmartImport\Transforms\StripLinkTransform;
use Webkul\SmartImport\Transforms\StripTrailingTransform;

return [
    'readers' => [
        'csv'  => CsvReader::class,
        'xlsx' => XlsxReader::class,
        'xls'  => XlsReader::class,
        'ods'  => OdsReader::class,
    ],

    'extensions' => ['csv', 'txt', 'tsv', 'xlsx', 'xls', 'ods', 'zip'],

    'mime_types' => [
        'csv'  => ['text/plain', 'text/csv', 'text/x-csv', 'application/csv', 'text/tab-separated-values'],
        'txt'  => ['text/plain', 'text/csv', 'text/x-csv', 'application/csv', 'text/tab-separated-values'],
        'tsv'  => ['text/plain', 'text/csv', 'text/x-csv', 'application/csv', 'text/tab-separated-values'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip', 'application/octet-stream'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
    ],

    'transforms' => [
        'number'         => NumberTransform::class,
        'boolean'        => BooleanTransform::class,
        'date'           => DateTransform::class,
        'list'           => ListTransform::class,
        'strip_link'     => StripLinkTransform::class,
        'strip_trailing' => StripTrailingTransform::class,
    ],

    'steps' => [
        'fill_down'     => FillDownStep::class,
        'extract_pairs' => ExtractPairsStep::class,
        'named_pairs'   => NamedPairsStep::class,
        'join_columns'  => JoinColumnsStep::class,
        'split'         => SplitStep::class,
    ],

    'checks' => [
        'sku'          => SkuCheck::class,
        'product'      => ProductCheck::class,
        'variant'      => VariantCheck::class,
        'value'        => ValueCheck::class,
        'gtin'         => GtinCheck::class,
        'unique'       => UniqueCheck::class,
        'price'        => PriceCheck::class,
        'associations' => AssociationCheck::class,
        'media'        => MediaCheck::class,
        'changes'      => ChangeCheck::class,
    ],

    'sources' => [
        'saved'   => SavedRecipeSource::class,
        'similar' => SimilarRecipeSource::class,
        'name'    => NameSource::class,
    ],

    'completers' => [
        'ai' => AiCompleter::class,
    ],

    'ai' => [
        'enabled'     => env('SMART_IMPORT_AI', false),
        'samples'     => 3,
        'max_columns' => 100,
    ],

    'changes' => [
        'per_row' => 20,
    ],

    'guesses' => ['ending', 'media', 'ai'],

    'synonyms' => [
        'sku'               => ['sku code', 'sku number', 'item number', 'item code', 'article number', 'article code', 'product code', 'product number', 'product sku', 'part number', 'stock code', 'reference', 'reference number', 'ref', 'seller sku', 'variant sku', 'item sku', 'artikelnummer', 'artikelnr', 'artikel nummer', 'artikelcode', 'productcode', 'productnummer', 'produktnummer', 'produktcode', 'bestellnummer', 'bestelnummer', 'référence', 'reference produit', 'référence produit', 'code article', 'référence article', 'referencia', 'código', 'codigo', 'código de producto', 'codice', 'codice articolo', 'codice prodotto', 'riferimento', 'referência', 'varenummer', 'indeks', 'kod produktu', 'артикул', '型番', '货号'],
        'name'              => ['title', 'product title', 'item title', 'product name', 'item name', 'article name', 'bezeichnung', 'artikelbezeichnung', 'produktname', 'produkttitel', 'artikelname', 'productnaam', 'producttitel', 'artikelnaam', 'naam', 'titel', 'nom', 'nom du produit', 'nom produit', 'titre', 'désignation', 'libellé', 'nombre', 'nombre del producto', 'título', 'titulo', 'nome', 'nome prodotto', 'nome do produto', 'titolo', 'nazwa', 'nazwa produktu', 'produktnamn', 'produktnavn', 'название', 'наименование', '商品名', '商品名称'],
        'ean'               => ['ean code', 'ean number', 'ean13', 'ean upc', 'upc', 'upc code', 'gtin', 'gtin13', 'barcode', 'bar code', 'variant barcode', 'strichcode', 'streepjescode', 'code barre', 'code barres', 'código de barras', 'codice a barre', 'kod ean', 'штрихкод'],
        'price'             => ['variant price', 'standard price', 'list price', 'base price', 'sales price', 'selling price', 'unit price', 'retail price', 'regular price', 'preis', 'verkaufspreis', 'vk preis', 'prijs', 'verkoopprijs', 'prix', 'prix de vente', 'prix ttc', 'precio', 'precio de venta', 'prezzo', 'prezzo di vendita', 'preço', 'preço de venda', 'cena', 'pris', 'цена', '価格', '价格'],
        'cost'              => ['cost price', 'cost per item', 'purchase price', 'buying price', 'einkaufspreis', 'ek preis', 'inkoopprijs', 'prix d achat', 'precio de compra', 'prezzo di acquisto', 'preço de custo'],
        'color'             => ['colour', 'color name', 'colour name', 'farbe', 'kleur', 'couleur', 'colore', 'cor', 'kolor', 'färg', 'farge', 'цвет'],
        'size'              => ['size name', 'größe', 'groesse', 'grösse', 'maat', 'taille', 'talla', 'taglia', 'tamanho', 'rozmiar', 'storlek', 'størrelse', 'размер'],
        'brand'             => ['brand name', 'vendor', 'manufacturer', 'make', 'marke', 'hersteller', 'merk', 'merknaam', 'fabrikant', 'marque', 'fabricant', 'marca', 'fabricante', 'produttore', 'marka', 'producent', 'varumärke', 'бренд'],
        'weight'            => ['weight kg', 'gewicht kg', 'gewicht', 'poids', 'peso', 'waga', 'vikt', 'вес'],
        'description'       => ['body html', 'long description', 'full description', 'product description', 'item description', 'beschreibung', 'langbeschreibung', 'produktbeschreibung', 'omschrijving', 'lange omschrijving', 'productomschrijving', 'description longue', 'description produit', 'descripción', 'descripcion', 'descrizione', 'descrição', 'opis', 'beskrivning', 'описание'],
        'short_description' => ['summary', 'excerpt', 'short desc', 'kurzbeschreibung', 'kurztext', 'korte omschrijving', 'description courte', 'résumé', 'descripción corta', 'descrizione breve', 'descrição curta', 'krótki opis'],
        'group'             => ['handle', 'style number', 'style code', 'model number', 'model code', 'item group id', 'variant group id', 'modellnummer', 'modelnummer'],
        'parent'            => ['parent sku', 'parent id', 'parent product', 'parent code'],
        'status'            => ['published', 'active', 'enabled', 'aktiv', 'actief', 'actif', 'activo', 'attivo'],
        'categories'        => ['category', 'category path', 'category list', 'category tree', 'categories path', 'product category', 'kategorie', 'categorie', 'categorieën', 'catégorie', 'catégories', 'categoría', 'categoria', 'kategoria', 'категория'],
        'meta_title'        => ['seo title', 'meta titel'],
        'meta_description'  => ['seo description', 'meta beschreibung'],
        'meta_keywords'     => ['seo keywords', 'meta schlüsselwörter'],
    ],

    'name_endings' => [
        'targets' => ['sku', 'color', 'size', 'ean'],
        'except'  => ['parent', 'related', 'old', 'previous', 'vendor', 'supplier', 'customer', 'competitor', 'pack', 'box', 'carton', 'package'],
    ],

    'media' => [
        'words' => ['image', 'images', 'img', 'imgs', 'photo', 'photos', 'picture', 'pictures', 'gallery', 'thumbnail', 'bild', 'bilder', 'afbeelding', 'afbeeldingen', 'foto', 'fotos', 'imagen', 'imagenes', 'imágenes', 'immagine', 'immagini', 'imagem', 'imagens', 'zdjęcie', 'zdjęcia', 'изображение', 'фото'],
        'views' => ['front', 'back', 'side', 'left', 'right', 'top', 'bottom', 'main', 'detail', 'open', 'inside'],
        'links' => [
            '~^https://(?:drive|docs)\.google\.com/(?:file/d/|open\?id=|uc\?(?:\S*&)?id=)([\w-]+).*$~' => 'https://drive.usercontent.google.com/download?id=$1&export=download',
            '~^(https://(?:www\.)?dropbox\.com/\S*[?&])dl=0~'                                          => '${1}raw=1',
        ],
    ],

    'encodings' => [
        'Windows-1251' => 'оеаинтсрвл',
        'Windows-1253' => 'αεοιτνσςάέίό',
    ],

    'media_types' => ['image', 'gallery', 'file'],

    'media_stores' => [],

    'currency_words' => ['rs' => 'INR', 'zł' => 'PLN', 'kč' => 'CZK', 'lei' => 'RON', 'руб' => 'RUB', '元' => 'CNY', '円' => 'JPY'],

    'price_words' => ['price', 'cost', 'msrp', 'rrp', 'preis', 'prijs', 'prix', 'precio', 'prezzo', 'preço', 'cena', 'pris', 'цена'],

    'booleans' => [
        'true'  => ['yes', 'y', 'true', '1', 'x', 'ja', 'oui', 'si', 'sí', 'sim', 'tak', 'da', 'да', 'так', 'ναι', 'nai', 'evet', 'kyllä', 'igen', 'ano', '是', 'はい', '예', 'active', 'actief', 'aktiv', 'actif', 'activo', 'attivo', 'enabled', 'published', 'in stock', 'visible', 'live'],
        'false' => ['no', 'n', 'false', '0', 'nein', 'nee', 'non', 'não', 'nao', 'nie', 'ne', 'nej', 'нет', 'ні', 'όχι', 'οχι', 'oxi', 'ochi', 'hayır', 'hayir', 'ei', 'nem', '否', 'いいえ', '아니요', 'inactive', 'inactief', 'inaktiv', 'inactif', 'inactivo', 'inattivo', 'disabled', 'draft', 'archived', 'unpublished', 'out of stock', 'hidden'],
    ],

    'scripts' => [
        'Greek'    => 'el_GR',
        'Hebrew'   => 'he_IL',
        'Thai'     => 'th_TH',
        'Hangul'   => 'ko_KR',
        'Hiragana' => 'ja_JP',
        'Katakana' => 'ja_JP',
        'Georgian' => 'ka_GE',
        'Armenian' => 'hy_AM',
    ],

    'axes' => ['color', 'size'],

    'preview' => ['name', 'price', 'color', 'size'],

    'feeds' => [],

    'empty_values' => ['n/a', '#n/a', 'n.a.', 'null', '-', '--', 'not applicable'],

    'gtin_attributes' => ['ean', 'ean8', 'ean13', 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14', 'upc', 'barcode'],

    'cost_attributes' => ['cost', 'cost_price', 'purchase_price'],

    'limits' => [
        'file_kilobytes'     => 51200,
        'workbook_kilobytes' => 524288,
        'sheets'             => 100,
        'media_kilobytes'    => 15360,
        'media_seconds'      => 20,
        'xls_rows'           => 20000,
        'xls_styles'         => 20000,
        'stream_rows'        => 1048576,
        'staging_passes'     => 10,
        'merged_ranges'      => 100000,
        'related_skus'       => 1000,
        'variants'           => 1000,
        'job_seconds'        => 3600,
        'columns'            => 2000,
        'memory_cells'       => 300000,
        'stream_cells'       => 50000000,
        'record_kilobytes'   => 1024,
        'xml_tags'           => 500000,
        'feed_attempts'      => 3,
        'feed_retry_minutes' => 5,
        'keep_days'          => 14,
        'slow_minutes'       => 10,
    ],

    'without' => [],
];
