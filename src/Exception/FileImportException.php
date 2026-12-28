<?php declare(strict_types=1);

namespace ActStockImporter\Exception;

/**
 * The import of a single file failed; the file is still in its import directory.
 */
class FileImportException extends \RuntimeException
{
    public function __construct(
        public readonly string $filePath,
        string $message,
        public readonly bool $retryable = true,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
