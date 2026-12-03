<?php

namespace Webkul\AiAgent\Exceptions;

use RuntimeException;

/**
 * Thrown when the daily AI token budget is used up before a provider call.
 */
class TokenBudgetExceededException extends RuntimeException {}
