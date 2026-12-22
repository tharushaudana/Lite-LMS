<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

/** Zoom refused a call or did not answer. The message is for organisers; addresses in it are removed. */
final class ZoomError extends \RuntimeException
{
    public function __construct(public int $status, public int $zoomCode = 0, string $message = '', public int $retryAfter = 0)
    {
        $m = (string)preg_replace(['/[^\s@,;:]+@[^\s@,;:]+/', '#https?://\S+#'], ['(address)', '(link)'], $message);
        parent::__construct(trim("Zoom $status" . ($zoomCode ? "/$zoomCode" : '') . ': ' . mb_substr($m, 0, 200), ': '));
    }
}
