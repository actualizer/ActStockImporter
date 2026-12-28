<?php declare(strict_types=1);

namespace ActStockImporter\Service;

use ActStockImporter\Exception\FileImportException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Adapter\Storage\AbstractKeyValueStorage;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Runs the import and keeps track of repeated failures, so that a defective file
 * cannot hold back later deliveries and the operator learns about it.
 */
class ImportRunner
{
    public const FILE_ATTEMPTS_KEY = 'act_stock_importer.file_attempts';
    public const OUTAGE_KEY = 'act_stock_importer.outage';

    private const DEFAULT_THRESHOLD = 3;

    public function __construct(
        private readonly StockImportService $stockImportService,
        private readonly FileHandlerService $fileHandler,
        private readonly FailureNotifier $notifier,
        private readonly AbstractKeyValueStorage $storage,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @throws \Throwable the failure of the import, after it has been recorded
     */
    public function run(): void
    {
        try {
            $this->stockImportService->import();
        } catch (FileImportException $e) {
            $this->handleFileFailure($e);

            throw $e;
        } catch (\Throwable $e) {
            $this->recordOutage($e);

            throw $e;
        }

        $this->endOutage();
    }

    private function handleFileFailure(FileImportException $e): void
    {
        $fileName = basename($e->filePath);

        if ($e->retryable) {
            // The modification time tells a new delivery under the same name from the failed one.
            $file = $fileName . '|' . (int) filemtime($e->filePath);
            $attempts = $this->load(self::FILE_ATTEMPTS_KEY);
            $count = ($attempts['file'] ?? null) === $file ? $this->count($attempts) + 1 : 1;

            if ($count < $this->getThreshold()) {
                $this->save(self::FILE_ATTEMPTS_KEY, ['file' => $file, 'count' => $count]);

                return;
            }
        }

        try {
            $this->fileHandler->rejectFile($e->filePath);
        } catch (\Throwable $moveError) {
            $this->recordOutage($moveError);
            $this->logger->error('Actualize Stock Importer: Defective file could not be moved', [
                'file' => $fileName,
                'error' => $moveError->getMessage(),
            ]);

            return;
        }

        $this->storage->remove(self::FILE_ATTEMPTS_KEY);
        $this->notifier->fileRejected($fileName, $e->getMessage());
    }

    private function recordOutage(\Throwable $e): void
    {
        $outage = $this->load(self::OUTAGE_KEY);
        $count = $this->count($outage) + 1;
        $since = is_string($outage['since'] ?? null) ? $outage['since'] : date('Y-m-d H:i T');
        $notified = ($outage['notified'] ?? false) === true;

        if (!$notified && $count >= $this->getThreshold()) {
            $notified = $this->notifier->importFailed($count, $since, $e->getMessage());
        }

        $this->save(self::OUTAGE_KEY, ['count' => $count, 'since' => $since, 'notified' => $notified]);
    }

    private function endOutage(): void
    {
        $outage = $this->load(self::OUTAGE_KEY);
        if ($outage === []) {
            return;
        }

        $this->storage->remove(self::OUTAGE_KEY);
        if (($outage['notified'] ?? false) === true) {
            $this->notifier->importRecovered();
        }
    }

    private function getThreshold(): int
    {
        $threshold = $this->systemConfigService->get('ActStockImporter.config.failureThreshold');

        return is_numeric($threshold) ? max(1, (int) $threshold) : self::DEFAULT_THRESHOLD;
    }

    /**
     * @param array<mixed> $state
     */
    private function count(array $state): int
    {
        return is_int($state['count'] ?? null) ? $state['count'] : 0;
    }

    /**
     * @return array<mixed>
     */
    private function load(string $key): array
    {
        $value = $this->storage->get($key);
        $state = is_string($value) ? json_decode($value, true) : null;

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function save(string $key, array $state): void
    {
        $this->storage->set($key, json_encode($state, \JSON_THROW_ON_ERROR));
    }
}
