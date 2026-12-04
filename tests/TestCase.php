<?php

namespace Tests;

use ErrorException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, DatabaseTransactions;

    /**
     * Fail on deprecations raised by first-party code, which Laravel's error handler discards while testing.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $previous = set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use (&$previous): bool {
            if ($this->isFirstPartyDeprecation($level, $file)) {
                throw new ErrorException($message, 0, $level, $file, $line);
            }

            if ($previous === null) {
                return false;
            }

            $previous($level, $message, $file, $line);

            return true;
        });
    }

    /**
     * Determine whether an unsuppressed deprecation came from the application's own code.
     */
    protected function isFirstPartyDeprecation(int $level, string $file): bool
    {
        if (! in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true) || ! (error_reporting() & $level)) {
            return false;
        }

        return str_starts_with($file, base_path('packages').DIRECTORY_SEPARATOR)
            || str_starts_with($file, app_path().DIRECTORY_SEPARATOR);
    }
}
