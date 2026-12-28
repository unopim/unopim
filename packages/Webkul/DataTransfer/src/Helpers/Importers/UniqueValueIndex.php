<?php

namespace Webkul\DataTransfer\Helpers\Importers;

use RuntimeException;
use SplTempFileObject;

/**
 * Track first owners across batches. Only bucket offsets stay in memory
 * once the temporary stream spills to disk.
 */
final class UniqueValueIndex
{
    private const BUCKETS = 262144;

    private const RECORD_SIZE = 72;

    /** @var array<int, int> */
    private array $heads = [];

    private int $offset = 0;

    private readonly SplTempFileObject $records;

    public function __construct()
    {
        $this->records = new SplTempFileObject;
    }

    /**
     * Accept a new scoped value or a repeat by its original owner.
     */
    public function claim(string $field, string $scope, string $value, string $owner): bool
    {
        return $this->check($field, $scope, $value, $owner, true);
    }

    /**
     * Claim all fields together so a rejected row leaves its values available.
     *
     * @param  array<string, array{string, string}>  $fields
     * @return list<string>
     */
    public function claimRow(array $fields, string $owner): array
    {
        $conflicts = [];

        foreach ($fields as $field => [$scope, $value]) {
            if (! $this->check($field, $scope, $value, $owner, false)) {
                $conflicts[] = $field;
            }
        }

        if ($conflicts === []) {
            foreach ($fields as $field => [$scope, $value]) {
                $this->claim($field, $scope, $value, $owner);
            }
        }

        return $conflicts;
    }

    private function check(string $field, string $scope, string $value, string $owner, bool $commit): bool
    {
        $key = hash('sha256', serialize([$field, $scope, $value]), true);
        $identity = hash('sha256', $owner, true);
        $bucket = unpack('N', $key)[1] % self::BUCKETS;
        $head = $this->heads[$bucket] ?? -1;

        // Each record links to the previous key in the same bucket.
        for ($position = $head; $position >= 0; $position = unpack('q', $record, 64)[1]) {
            $this->seekRecord($position);
            $record = $this->records->fread(self::RECORD_SIZE);

            if ($record === false || strlen($record) !== self::RECORD_SIZE) {
                throw new RuntimeException(trans('data_transfer::app.validation.errors.system'));
            }

            if (substr($record, 0, 32) === $key) {
                return substr($record, 32, 32) === $identity;
            }
        }

        if (! $commit) {
            return true;
        }

        $this->seekRecord($this->offset);

        if ($this->records->fwrite($key.$identity.pack('q', $head)) !== self::RECORD_SIZE) {
            throw new RuntimeException(trans('data_transfer::app.validation.errors.system'));
        }

        $this->heads[$bucket] = $this->offset;
        $this->offset += self::RECORD_SIZE;

        return true;
    }

    private function seekRecord(int $offset): void
    {
        if ($this->records->fseek($offset) !== 0) {
            throw new RuntimeException(trans('data_transfer::app.validation.errors.system'));
        }
    }
}
