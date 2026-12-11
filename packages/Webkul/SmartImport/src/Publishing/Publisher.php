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

    /**
     * Where the parts of an import file wait until all are written.
     */
    protected const string PARTS_FOLDER = 'smart-imports/publishing/';

    /**
     * Products with variants are written first, then the rest.
     */
    protected const array PASSES = ['=', '!='];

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
        $written = null;

        do {
            $written = $this->writeSlice($run, $written, PHP_INT_MAX);
        } while (! $this->isWritten($written));

        return $this->handOver($run, $written);
    }

    /**
     * Write lines of the import file for some seconds, starting where the last slice stopped; where to go on next.
     * A queue gives a job that runs past its retry time to another worker, so each slice keeps its lines in a part of
     * its own. Parents go first, so variants never precede the product they belong to.
     *
     * @param  array{0: int, 1: int, 2: int, 3: int}|null  $from  Pass, last row id written, lines written and parts kept
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public function writeSlice(SmartImportRun $run, ?array $from, int $seconds): array
    {
        if ($from === null) {
            Event::dispatch('smart_import.publish.before', $run);

            $this->discard($run);
        }

        [$pass, $after, $number, $part] = $from ?? [0, 0, 0, 0];
        $deadline = microtime(true) + $seconds;
        $spool = tmpfile();
        $reached = null;

        for (; $pass < count(self::PASSES); $pass++) {
            $this->checker->chunks($run, function (Collection $rows, CheckContext $context) use ($spool, $deadline, &$number, &$reached): bool {
                $first = [];
                $last = [];

                foreach ($rows as $row) {
                    $first[$row->id] = $number + 1;
                    $number = $this->spool($context, $row, $spool, $number);
                    $last[$row->id] = $number;
                }

                SmartImportRow::query()->whereKey($rows->modelKeys())->update([
                    'first_line' => $this->byId($first),
                    'last_line'  => $this->byId($last),
                ]);

                if (microtime(true) < $deadline) {
                    return true;
                }

                $reached = (int) $rows->last()->id;

                return false;
            }, fn (mixed $query): mixed => $this->importable($query, $run)->where('type', self::PASSES[$pass], 'configurable')->where('id', '>', $after));

            if ($reached !== null) {
                break;
            }

            $after = 0;
        }

        if (ftell($spool) > 0) {
            rewind($spool);

            Storage::disk('private')->put($this->partPath($run, $part++), $spool);
        }

        fclose($spool);

        return [$pass, $reached ?? 0, $number, $part];
    }

    /**
     * Whether a slice reached the end of the import file.
     *
     * @param  array{0: int, 1: int, 2: int, 3: int}  $written
     */
    public function isWritten(array $written): bool
    {
        return $written[0] >= count(self::PASSES);
    }

    /**
     * Turn the written lines into the import file and queue its import, or return null when nothing is ready.
     *
     * @param  array{0: int, 1: int, 2: int, 3: int}  $written  Where the last slice stopped
     *
     * @throws \UnexpectedValueException when parts or lines are missing, rather than importing part of the file
     */
    public function handOver(SmartImportRun $run, array $written): ?JobTrack
    {
        try {
            $path = $this->writeFile($run, $written[3], $written[2]);
        } finally {
            $this->discard($run);
        }

        if ($path === null) {
            return null;
        }

        $track = DB::transaction(fn (): JobTrack => $this->createTrack($run, $path));

        ImportTrackBatch::dispatch($track);

        Event::dispatch('smart_import.publish.after', $run);

        return $track;
    }

    /**
     * Remove the parts of the import file written so far.
     */
    public function discard(SmartImportRun $run): void
    {
        Storage::disk('private')->deleteDirectory($this->partsFolder($run));
    }

    /**
     * The header holds every column any line uses, so the parts are read twice: for the columns, then for the lines.
     */
    protected function writeFile(SmartImportRun $run, int $parts, int $lines): ?string
    {
        if (count(Storage::disk('private')->files($this->partsFolder($run))) !== $parts) {
            throw new \UnexpectedValueException("Run {$run->id} has other import file parts than its {$parts} written.");
        }

        $columns = [];
        $read = 0;

        foreach ($this->writtenLines($run, $parts) as $line) {
            $columns += array_fill_keys(array_keys($line), true);
            $read++;
        }

        if ($read !== $lines) {
            throw new \UnexpectedValueException("Run {$run->id} has {$read} import file lines of its {$lines} written.");
        }

        if ($columns === []) {
            return null;
        }

        $columns = array_map(strval(...), array_keys($columns));
        $path = self::FILE_PREFIX.$run->id.'-'.Str::random(16).'.csv';
        $target = tmpfile();

        fputcsv($target, array_map($this->cell(...), $columns), self::DELIMITER, '"', '');

        foreach ($this->writtenLines($run, $parts) as $line) {
            fputcsv($target, array_map(fn (string $column): string => $this->cell((string) ($line[$column] ?? '')), $columns), self::DELIMITER, '"', '');
        }

        rewind($target);

        Storage::disk('private')->put($path, $target);

        fclose($target);

        return $path;
    }

    /**
     * Lines of the import file written so far, in order.
     *
     * @return \Generator<array<string, mixed>>
     */
    protected function writtenLines(SmartImportRun $run, int $parts): \Generator
    {
        $disk = Storage::disk('private');

        for ($part = 0; $part < $parts; $part++) {
            $stream = $disk->readStream($this->partPath($run, $part));

            if (! is_resource($stream)) {
                throw new \UnexpectedValueException("Part {$part} of the import file of run {$run->id} is missing.");
            }

            while (($json = fgets($stream)) !== false) {
                yield json_decode($json, true);
            }

            fclose($stream);
        }
    }

    protected function partPath(SmartImportRun $run, int $part): string
    {
        return $this->partsFolder($run).'/'.$part.'.jsonl';
    }

    protected function partsFolder(SmartImportRun $run): string
    {
        return self::PARTS_FOLDER.$run->id;
    }

    protected function importable(mixed $query, SmartImportRun $run): mixed
    {
        $only = $run->definition['options']['only'] ?? null;

        return $query->where('status', RowStatus::Ready->value)
            ->when($only !== null, fn ($query) => $query->where('is_update', $only === 'existing'));
    }

    /**
     * @param  resource  $spool
     */
    protected function spool(CheckContext $context, SmartImportRow $row, mixed $spool, int $number): int
    {
        $lines = $this->lines->build($context, $row);

        foreach ($lines as $line) {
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
