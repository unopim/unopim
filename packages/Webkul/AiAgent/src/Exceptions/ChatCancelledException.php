<?php

namespace Webkul\AiAgent\Exceptions;

use RuntimeException;

/**
 * The admin stopped the chat turn; nothing after the stop point runs.
 */
class ChatCancelledException extends RuntimeException {}
