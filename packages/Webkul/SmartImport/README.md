# Smart Import

Smart Import turns a product file you already have into UnoPim products. You upload the file, check how its columns were matched, fix what it flags, look at what will change, and publish. You find it under Data Transfer.

## What it accepts

- CSV, TXT and TSV files, and spreadsheets in XLSX, XLS and ODS format.
- A ZIP with the file and its images. Images are matched by file name, SKU or row. Download file returns the extracted spreadsheet.
- Pictures placed inside the rows of an XLSX sheet.
- Image links in a cell are downloaded when the website allows it. When it does not, the screen says how many rows are affected and asks for a ZIP.
- Exports of platforms such as Shopify, WooCommerce and Magento, supplier price lists, and marketplace flat files. Header rows above the table are skipped, and variants, parent and group columns are recognised.

The size limit of an upload is `smart_import.limits.file_kilobytes` (50 MB by default); a ZIP may be as large as `image_import.max_upload_kilobytes`.

## Steps

1. Upload the file. It is read in the background.
2. Review columns. Check which UnoPim field each column goes to, and change what is wrong. Columns left empty are not imported.
3. Fix problems. Each problem says which rows it affects and what to do. Some can be fixed on the same screen, such as choosing a value for empty cells or creating missing options and categories.
4. Review changes. See which existing products will be changed (see Change preview).
5. Publish. Choose `Import N products`. Progress shows in the Job Tracker.

Checking the products does not change the catalog.

## Match badges

Each column shows why it was matched.

| Badge | Meaning |
| --- | --- |
| From your saved mapping | You used this mapping for an earlier file with the same columns. |
| From a similar file | The column was matched like in an earlier file with most of the same columns. |
| Same name | The column has the same name as the field. |
| Usual name for this field | The column name is a common name for the field, such as `Regular price` for price. |
| Guessed from the name | Only the end of the name fits, such as `item_sku`. Shown as Check this. |
| Guessed from the values | The values look like pictures or files. Shown as Check this. |
| Suggested by AI | See AI option. Shown as Check this. |
| Matched automatically | Matched by another rule added to your install. |

Check this means the match is a guess. Look at it before you continue.

## Change preview

When the file holds products that already exist, the Problems tab shows a card, "Changes to existing products". It lists each field that will be overwritten and how many products it changes. Each affected row also shows the old value, the new value and, for fields kept per locale or channel, the scope.

The card lists values that differ, with a price once per currency, such as "Price (USD)". Values that are the same, for example `19.9` and `19.90`, are not listed. Status and categories are compared too; pictures, files, family, parent and associations are not. Rows that are held back change nothing and are not counted.

Each row keeps at most `smart_import.changes.per_row` changes (20 by default). Further changes of that row are counted under "Other fields". Changes are not problems: they are not in the problems count or in "Download problems".

## Blank cells

A blank cell never changes an existing product. If a product has a description and the file has none, the description stays. To clear a value, do it in the product itself.

The values `n/a`, `null`, `-` and similar are read as blank (`smart_import.empty_values`).

## Saved and similar mappings

When you check the products, the mapping is remembered for your user. The next file with the same columns is matched the same way, shown as "From your saved mapping". A file that has most of those columns, with others added or left out, is matched like the earlier one, and the new columns by name ("From a similar file"). A matched column can always be changed on the columns screen.

## Feeds

A feed imports the newest file from a folder on a schedule, for example a supplier file delivered by SFTP. Add it to `smart_import.feeds`:

```php
'feeds' => [
    'supplier' => [
        'disk'    => ['driver' => 'sftp', 'host' => 'files.example.com', 'username' => '...', 'password' => '...'],
        'path'    => 'outgoing',
        'pattern' => 'prices_*.csv',
        'user'    => 'admin@example.com',
        'at'      => '02:00',
    ],
],
```

- `disk`: a Laravel filesystem disk definition (local, SFTP, FTP) or the name of a disk in `config/filesystems.php`. SFTP needs the Laravel SFTP driver package installed.
- `path` and `pattern`: the folder and the file name pattern. The newest matching file is used.
- `user`: the email of an active admin. The import runs with that admin's permissions.
- `at` (daily time) or `cron` (cron expression): when the scheduler runs the feed. Without either, run it by hand.

Run feeds by hand:

```
php artisan unopim:smart-import:feed            # every feed
php artisan unopim:smart-import:feed supplier   # one feed
```

A file that has not changed since the last run is not imported again. The feed creates a run that you review and publish on the Smart Import screen. The scheduler must be running (`php artisan schedule:run` every minute) for `at` and `cron`.

A failed feed version can be retried after `smart_import.limits.feed_retry_minutes` (default 5). Each version can start up to `smart_import.limits.feed_attempts` runs (default 3). A new version starts with a fresh budget.

The daily cleanup removes uploaded files from inactive runs after `smart_import.limits.keep_days` days (14 by default). Run `php artisan unopim:smart-import:clean` to run cleanup immediately. Run history and staged rows, including supplier values, remain available until an admin deletes the run.

## AI option

Off by default. When on, MagicAI suggests a field for columns that nothing else matched. Suggestions are shown as "Suggested by AI" with Check this, and are never used for a column that already has a match. Columns you chose to skip are never sent, and a file matched by your saved mapping is not sent at all.

To turn it on:

1. Set up a MagicAI platform and enable MagicAI in the configuration.
2. Set `SMART_IMPORT_AI=true` in `.env`.

Settings in `smart_import.ai`:

- `samples`: values sent per column (3 by default, each cut to 80 characters). `0` sends none.
- `max_columns`: most columns asked about (100 by default).

Privacy: the request holds the field ids and names of the attribute family, the headers of the unmatched columns and up to `samples` values of each. Nothing else of the file, no other rows, and no catalog data are sent. The values go to the platform you chose in MagicAI. With Ollama the platform runs on your own server and nothing leaves it. If the request fails, the file is matched without AI.

## Extension points

Everything is listed in `config/smart_import.php` of the package; add or replace entries from your own package.

- `readers`: file formats, by extension. Implement `Contracts\TableReader`.
- `transforms`: value conversions such as numbers, booleans and dates. Implement `Contracts\CellTransform`.
- `steps`: changes to the table before mapping, such as fill down, split and join. Implement `Contracts\RowStep`.
- `checks`: row checks that produce the problems and notes. Implement `Contracts\RowCheck`.
- `sources`: where a mapping comes from, tried in order (saved, similar, name). Implement `Contracts\RecipeSource`.
- `completers`: fill columns the sources left unmatched, such as the AI option. Implement `Contracts\RecipeCompleter`.

Other lists you may extend: `synonyms` (usual names of fields, in any language), `guesses` (which match reasons show as Check this), `empty_values`, `booleans`, `media_types` and `limits`.
