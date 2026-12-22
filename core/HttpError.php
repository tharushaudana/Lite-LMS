<?php
declare(strict_types=1);

namespace Lite;

/** Throw to stop a request with a status page: throw new HttpError(404). The message is shown to the user. */
final class HttpError extends \RuntimeException
{
    public function __construct(public int $status, string $message = '')
    {
        parent::__construct($message);
    }
}
