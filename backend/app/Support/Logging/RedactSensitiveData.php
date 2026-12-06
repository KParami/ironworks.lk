<?php

namespace App\Support\Logging;

use App\Support\Security\Redactor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Monolog processor: every log line passes through the Redactor before it is written (SEC-07). */
final class RedactSensitiveData implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: Redactor::text($record->message),
            context: Redactor::array($record->context),
            extra: Redactor::array($record->extra),
        );
    }
}
