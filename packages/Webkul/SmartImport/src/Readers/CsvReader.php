<?php

namespace Webkul\SmartImport\Readers;

use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;

class CsvReader implements TableReader
{
    public const string SHEET = 'csv';

    protected const array DELIMITERS = [',', ';', "\t", '|'];

    protected const int DETECTION_RECORDS = 50;

    protected const int CHUNK = 1048576;

    protected const string JAPANESE = 'SJIS-win';

    /**
     * Share of the letters of a text that its language's most common letters make up, at least.
     */
    protected const float COMMON_LETTERS = 0.35;

    /**
     * Temporary copy of the file in UTF-8 with normalised line endings.
     *
     * @var resource|null
     */
    protected $handle;

    protected string $delimiter = ',';

    /**
     * Whether the first record is an Excel "sep=" instruction.
     */
    protected bool $hasSeparatorLine = false;

    protected ?int $recordBytes = null;

    /**
     * Whether this reader handles the given file extension.
     */
    public static function supports(string $extension): bool
    {
        return in_array($extension, ['csv', 'txt', 'tsv'], true);
    }

    /**
     * Open the file at the given absolute path.
     */
    public function open(string $path): static
    {
        $source = is_file($path) ? fopen($path, 'r') : false;

        throw_if($source === false, UnreadableFileException::corrupt());

        try {
            $this->handle = $this->normalise($source);
        } finally {
            fclose($source);
        }

        $this->detectDelimiter();

        return $this;
    }

    /**
     * Names of the tables the file holds, in file order.
     */
    public function sheets(): array
    {
        return [self::SHEET];
    }

    /**
     * Stream the rows of a sheet that hold at least one value.
     */
    public function rows(string $sheet): iterable
    {
        rewind($this->handle);

        $number = 0;
        $maxColumns = (int) config('smart_import.limits.columns');

        while (($cells = $this->record($this->delimiter)) !== null) {
            $number++;

            throw_if(count($cells) > $maxColumns, UnreadableFileException::tooLarge('file-columns', $maxColumns));

            if ($number === 1 && $this->hasSeparatorLine) {
                continue;
            }

            $row = new RawRow($number, $cells);

            if ($row->filledCount() > 0) {
                yield $row;
            }
        }
    }

    /**
     * Close the file.
     */
    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * Copy the source into a temporary UTF-8 stream with "\n" line endings.
     *
     * @param  resource  $source
     * @return resource
     */
    protected function normalise($source)
    {
        $encoding = $this->encodingOf($source);

        rewind($source);

        if (str_starts_with($encoding, 'UTF-16')) {
            fread($source, 2);
        } elseif (fread($source, 3) !== "\xEF\xBB\xBF") {
            rewind($source);
        }

        $target = tmpfile();

        throw_if($target === false, UnreadableFileException::corrupt());

        $carry = '';
        $endsWithCarriageReturn = false;

        while (! feof($source)) {
            $chunk = $carry.fread($source, self::CHUNK);
            $carry = '';

            if (str_starts_with($encoding, 'UTF-16') && ! feof($source)) {
                $keep = intdiv(strlen($chunk), 4) * 4;
                $carry = substr($chunk, $keep);
                $chunk = substr($chunk, 0, $keep);
            }

            if ($encoding === self::JAPANESE && ! feof($source) && ($end = strrpos($chunk, "\n")) !== false) {
                $carry = substr($chunk, $end + 1);
                $chunk = substr($chunk, 0, $end + 1);
            }

            $text = $encoding === 'UTF-8' ? $chunk : (string) $this->toUtf8($chunk, $encoding);

            if ($endsWithCarriageReturn && str_starts_with($text, "\n")) {
                $text = substr($text, 1);
            }

            $endsWithCarriageReturn = str_ends_with($text, "\r");

            fwrite($target, str_replace(["\r\n", "\r"], "\n", $text));
        }

        return $target;
    }

    /**
     * Detect the encoding: byte order mark first, then whether every byte is valid UTF-8.
     *
     * @param  resource  $source
     */
    protected function encodingOf($source): string
    {
        $start = (string) fread($source, 2);

        if ($start === "\xFF\xFE") {
            return 'UTF-16LE';
        }

        if ($start === "\xFE\xFF") {
            return 'UTF-16BE';
        }

        rewind($source);

        $carry = '';

        while (! feof($source)) {
            $chunk = $carry.fread($source, self::CHUNK);

            $complete = feof($source) ? $chunk : preg_replace('/[\xC0-\xFF][\x80-\xBF]{0,2}\z/', '', $chunk);

            if (! mb_check_encoding($complete, 'UTF-8')) {
                return $this->legacyEncoding($source);
            }

            $carry = substr($chunk, strlen($complete));
        }

        return 'UTF-8';
    }

    /**
     * Text older than UTF-8: Western European, Japanese, or the encoding of "smart_import.encodings" whose
     * most common letters the text is made of. Any other is refused, since a wrong guess would import unreadable text.
     *
     * @param  resource  $source
     *
     * @throws UnreadableFileException
     */
    protected function legacyEncoding($source): string
    {
        rewind($source);

        $sample = (string) fread($source, self::CHUNK);
        $sample = substr($sample, 0, (strrpos($sample, "\n") ?: strlen($sample) - 1) + 1);

        throw_if(str_contains($sample, "\0"), UnreadableFileException::corrupt());

        if ($this->isJapanese($sample)) {
            return self::JAPANESE;
        }

        preg_match_all('/[\x80-\xFF]/', $sample, $high);
        preg_match_all('/[\x80-\xFF]{4,}/', $sample, $words);

        $total = max(1, count($high[0]));
        $inWords = implode('', $words[0]);

        if (strlen($inWords) / $total < 0.3) {
            throw_if(preg_match('/[a-z][\xB3\xB9\xBF][a-z]/i', $sample), UnreadableFileException::unknownEncoding());

            return 'Windows-1252';
        }

        $scores = [];

        foreach (config('smart_import.encodings', []) as $encoding => $letters) {
            $text = $this->toUtf8($inWords, (string) $encoding);

            if ($text === null) {
                continue;
            }

            $text = mb_strtolower($text);

            $scores[$encoding] = preg_match_all('/['.preg_quote((string) $letters, '/').']/u', $text) / max(1, preg_match_all('/\p{L}/u', $text));
        }

        arsort($scores);

        throw_if(($scores[array_key_first($scores)] ?? 0) < self::COMMON_LETTERS, UnreadableFileException::unknownEncoding());

        return (string) array_key_first($scores);
    }

    /**
     * mbstring lacks some code pages, such as Windows-1253, that iconv has where it is installed.
     */
    protected function toUtf8(string $text, string $encoding): ?string
    {
        if (in_array(strtolower($encoding), array_map(strtolower(...), mb_list_encodings()), true)) {
            return (string) mb_convert_encoding($text, 'UTF-8', $encoding);
        }

        if (! function_exists('iconv')) {
            return null;
        }

        try {
            $converted = iconv($encoding, 'UTF-8//IGNORE', $text);
        } catch (\ErrorException) {
            return null;
        }

        return $converted === false ? null : $converted;
    }

    protected function isJapanese(string $sample): bool
    {
        if (! mb_check_encoding($sample, self::JAPANESE)) {
            return false;
        }

        $text = mb_convert_encoding($sample, 'UTF-8', self::JAPANESE);

        return preg_match_all('/[\x{3041}-\x{30FF}]/u', $text) > 0.2 * max(1, preg_match_all('/[^\x00-\x7F]/u', $text));
    }

    /**
     * Choose the delimiter that splits the most records into the same number of cells.
     */
    protected function detectDelimiter(): void
    {
        rewind($this->handle);

        if (preg_match('/^"?sep=(.)"?$/', rtrim((string) fgets($this->handle), "\n"), $match)) {
            $this->delimiter = $match[1];
            $this->hasSeparatorLine = true;

            return;
        }

        $best = 0.0;

        foreach (self::DELIMITERS as $delimiter) {
            $score = $this->scoreDelimiter($delimiter);

            if ($score > $best) {
                $best = $score;
                $this->delimiter = $delimiter;
            }
        }
    }

    /**
     * Share of records agreeing on one width above one cell, with wider tables breaking ties.
     */
    protected function scoreDelimiter(string $delimiter): float
    {
        rewind($this->handle);

        $widths = [];

        while (count($widths) < self::DETECTION_RECORDS && ($cells = $this->record($delimiter)) !== null) {
            if ($cells !== [null]) {
                $widths[] = count($cells);
            }
        }

        $counts = array_count_values(array_filter($widths, fn (int $width): bool => $width > 1));

        if ($counts === []) {
            return 0.0;
        }

        arsort($counts);

        return max($counts) / count($widths) + array_key_first($counts) / 100000;
    }

    /**
     * Read one record, or null at the end of the file. The parser is given a line length, so a line
     * without an end cannot become millions of cells before its size is known.
     *
     * @return list<string|null>|null
     *
     * @throws UnreadableFileException
     */
    protected function record(string $delimiter): ?array
    {
        $this->recordBytes ??= (int) config('smart_import.limits.record_kilobytes') * 1024;

        $start = ftell($this->handle);
        $cells = fgetcsv($this->handle, $this->recordBytes * 2, $delimiter, '"', '');

        if ($cells === false) {
            return null;
        }

        throw_if(ftell($this->handle) - $start > $this->recordBytes, UnreadableFileException::rowTooLong());

        return $cells;
    }
}
