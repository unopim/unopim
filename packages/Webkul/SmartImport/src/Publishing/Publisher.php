<?php

namespace Webkul\SmartImport\Publishing;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Helpers\Formatters\EscapeFormulaOperators;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Jobs\Import\ImportTrackBatch;
use Webkul\DataTransfer\Repositories\JobInstancesRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

/**
 * Hands the ready rows of a run to the product importer.
 */
class Publisher
{
    public const string FILE_PREFIX = 'imports/smart-import-';

    protected const string DELIMITER = ';';

    public function __construct(
        protected RunChecker $checker,
        protected LineBuilder $lines,
        protected JobInstancesRepository $jobInstances,
        protected JobTrackRepository $jobTracks,
    ) {}

    /**
     * Write the import file and queue its import, or return null when nothing is ready.
     */
    public function publish(SmartImportRun $run): ?JobTrack
    {
        Event::dispatch('smart_import.publish.before', $run);

        $path = $this->writeFile($run);

        if ($path === null) {
            return null;
        }

        $track = DB::transaction(fn (): JobTrack => $this->createTrack($run, $path));

        ImportTrackBatch::dispatch($track);

        Event::dispatch('smart_import.publish.after', $run);

        return $track;
    }

    /**
     * Parents go first, so variants never precede the product they belong to.
     */
    protected function writeFile(SmartImportRun $run): ?string
    {
        $spool = tmpfile();
        $columns = [];
        $number = 0;

        foreach (['=', '!='] as $operator) {
            $this->checker->chunks($run, function (Collection $rows, CheckContext $context) use ($spool, &$columns, &$number): void {
                $first = [];
                $last = [];

                foreach ($rows as $row) {
                    $first[$row->id] = $number + 1;
                    $number = $this->spool($context, $row, $spool, $columns, $number);
                    $last[$row->id] = $number;
                }

                SmartImportRow::query()->whereKey($rows->modelKeys())->update([
                    'first_line' => $this->byId($first),
                    'last_line'  => $this->byId($last),
                ]);
            }, fn ($query) => $this->importable($query, $run)->where('type', $operator, 'configurable'));
        }

        if ($number === 0) {
            return null;
        }

        $path = self::FILE_PREFIX.$run->id.'-'.Str::random(16).'.csv';
        $target = tmpfile();

        fputcsv($target, array_map($this->cell(...), array_map(strval(...), array_keys($columns))), self::DELIMITER, '"', '');

        rewind($spool);

        while (($json = fgets($spool)) !== false) {
            $line = json_decode($json, true);

            fputcsv($target, array_map(fn (string $column): string => $this->cell($line[$column] ?? ''), array_map(strval(...), array_keys($columns))), self::DELIMITER, '"', '');
        }

        rewind($target);

        Storage::disk('private')->put($path, $target);

        return $path;
    }

    protected function importable(mixed $query, SmartImportRun $run): mixed
    {
        $only = $run->definition['options']['only'] ?? null;

        return $query->where('status', RowStatus::Ready->value)
            ->when($only !== null, fn ($query) => $query->where('is_update', $only === 'existing'));
    }

    /**
     * @param  resource  $spool
     * @param  array<string, true>  $columns
     */
    protected function spool(CheckContext $context, SmartImportRow $row, mixed $spool, array &$columns, int $number): int
    {
        $lines = $this->lines->build($context, $row);

        foreach ($lines as $line) {
            $columns += array_fill_keys(array_keys($line), true);

            fwrite($spool, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
        }

        return $number + count($lines);
    }

    /**
     * One number for each row id.
     *
     * @param  array<int, int>  $numbers
     */
    protected function byId(array $numbers): Expression
    {
        $cases = array_map(fn (int $id, int $number): string => "when {$id} then {$number}", array_keys($numbers), $numbers);

        return DB::raw('case id '.implode(' ', $cases).' end');
    }

    /**
     * The file is written with doubled quotes, as spreadsheets read it, and read back by an importer that takes a
     * backslash for an escape. A backslash right before a quote or at the end of a value would hide that quote from
     * the importer, so a space is put after it.
     */
    protected function cell(string $value): string
    {
        $value = (string) preg_replace('/\\\\(?=")/', '\\\\ ', (string) EscapeFormulaOperators::escapeValue($value));

        return str_ends_with($value, '\\') ? $value.' ' : $value;
    }

    /**
     * A saved mapping keeps one import profile, always holding its latest file.
     */
    protected function createTrack(SmartImportRun $run, string $path): JobTrack
    {
        $profile = $run->recipe?->job_instances_id ? $this->jobInstances->find($run->recipe->job_instances_id) : null;

        $settings = [
            'entity_type'           => 'products',
            'type'                  => 'import',
            'action'                => Import::ACTION_APPEND,
            'validation_strategy'   => Import::VALIDATION_STRATEGY_SKIP_ERRORS,
            'allowed_errors'        => 0,
            'field_separator'       => self::DELIMITER,
            'file_path'             => $path,
            'images_directory_path' => $run->media_path,
        ];

        $profile = $profile
            ? $this->jobInstances->update($settings, $profile->id)
            : $this->jobInstances->create([...$settings, 'code' => $this->code($run)]);

        $profile->forceFill(['updated_by' => $run->admin_id, 'file_uploaded_by' => $run->admin_id])->saveQuietly();

        $run->recipe?->update(['job_instances_id' => $profile->id]);

        $track = $this->jobTracks->create([
            ...array_diff_key($settings, ['entity_type' => true]),
            'state'            => Import::STATE_PENDING,
            'meta'             => $profile->toArray(),
            'job_instances_id' => $profile->id,
            'user_id'          => $run->admin_id,
        ]);

        $run->update(['job_track_id' => $track->id]);

        return $track;
    }

    /**
     * Named after the file, so it can be recognised in the job tracker.
     */
    protected function code(SmartImportRun $run): string
    {
        $name = Str::limit(Str::slug(pathinfo($run->file_name, PATHINFO_FILENAME)), 60, '');
        $code = implode('-', array_filter([$name, 'smart-import', $run->id]));

        return $this->jobInstances->findOneByField('code', $code) ? $code.'-'.Str::lower(Str::random(6)) : $code;
    }
}
