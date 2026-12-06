<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger;

/** Added as `tap` to every log channel in config/logging.php. */
final class RedactingTap
{
    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(new RedactSensitiveData);
    }
}
