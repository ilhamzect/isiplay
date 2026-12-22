<?php

namespace App\Logging;

use App\Support\Redactor;
use Illuminate\Log\Logger;
use Monolog\LogRecord;
use Throwable;

/** Log "tap": masks saved provider credentials in every log line before it's written. */
class RedactSecrets
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(function (LogRecord $record): LogRecord {
            $context = $record->context;
            foreach ($context as $key => $value) {
                if ($value instanceof Throwable) {
                    $context[$key] = Redactor::text(get_class($value).': '.$value->getMessage().' in '.$value->getFile().':'.$value->getLine()."\n".$value->getTraceAsString());
                } elseif (is_string($value)) {
                    $context[$key] = Redactor::text($value);
                } elseif (is_array($value)) {
                    $context[$key] = Redactor::payload($value);
                }
            }

            return $record->with(message: (string) Redactor::text($record->message), context: $context);
        });
    }
}
