<?php

namespace Webkul\AiAgent\Exceptions;

use RuntimeException;

/**
 * The admin stopped an image to product run before the product was created.
 */
class GenerationCancelledException extends RuntimeException {}
