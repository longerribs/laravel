<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\LogRecord;

class ColorizeErrorLogTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        foreach ($monolog->getHandlers() as $handler) {
            if ($handler instanceof RotatingFileHandler) {
                $handler->setFilenameFormat('{filename}-{date}', 'Y-m');
            }

            $handler->setFormatter(new class extends LineFormatter
            {
                public function format(LogRecord $record): string
                {
                    $formatted = parent::format($record);

                    if ($record->level->value >= Level::Error->value) {
                        $trimmed = rtrim($formatted, "\r\n");
                        $newline = substr($formatted, strlen($trimmed));

                        return "\033[31m{$trimmed}\033[0m{$newline}";
                    }

                    return $formatted;
                }
            });
        }
    }
}
