<?php

declare(strict_types=1);

namespace Aprs\Exception;

/**
 * Base interface for every exception thrown by this library.
 *
 * Consumers can catch this to handle any APRS failure without depending on
 * concrete exception classes.
 */
interface AprsException extends \Throwable
{
}
