<?php declare(strict_types=1);

namespace ActStockImporter\Service;

use Psr\Log\LoggerInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use phpseclib3\Net\SFTP;

class FileHandlerService
{
    private SystemConfigService $systemConfigService;
    private LoggerInterface $logger;
    private string $projectDir;

    public function __construct(
        SystemConfigService $systemConfigService,
        LoggerInterface $logger,
        string $projectDir
    ) {
        $this->systemConfigService = $systemConfigService;
        $this->logger = $logger;
        $this->projectDir = $projectDir;
    }

    /**
     * Get all stock files to process, sorted by modification time
     * @return array<string> Array of file paths
     */
    public function getStockFiles(): array
    {
        $importMethod = $this->systemConfigService->get('ActStockImporter.config.importMethod');

        if ($importMethod === 'sftp') {
            return $this->getStockFilesFromSftp();
        }

        return $this->getStockFilesFromLocal();
    }

    /**
     * Parse CSV file and aggregate stock data
     *
     * @return array<string, array{stock: int, active: bool}>
     */
    public function parseCSV(string $filePath): array
    {
        $stocks = [];

        if (($handle = fopen($filePath, "r")) !== false) {
            // Skip header row
            fgetcsv($handle, 1000, ";", "\"", "\\");

            while (($data = fgetcsv($handle, 1000, ";", "\"", "\\")) !== false) {
                if (count($data) < 3) {
                    continue;
                }

                $articleNumber = (string)$data[0];
                $stock = (int)$data[1];
                $active = (bool)$data[2];

                // Aggregate stock for duplicate product numbers
                if (!isset($stocks[$articleNumber])) {
                    $stocks[$articleNumber] = [
                        'stock' => $stock,
                        'active' => $active
                    ];
                } else {
                    // Add stock for duplicate entries
                    $stocks[$articleNumber]['stock'] += $stock;
                    // If any entry is active, keep product active
                    $stocks[$articleNumber]['active'] = $stocks[$articleNumber]['active'] || $active;
                }
            }
            fclose($handle);
        }

        return $stocks;
    }

    /**
     * Move processed file to backup directory and clean up old backups
     */
    public function backupFile(string $filePath): void
    {
        $backupDir = $this->projectDir . '/_act_stockimporter/backup';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $fileName = basename($filePath);
        $backupFile = date('Y-m-d_H-i-s') . '_' . $fileName;
        $backupPath = $backupDir . '/' . $backupFile;

        rename($filePath, $backupPath);
        // The retention period counts from the import, not from the supplier's file date.
        touch($backupPath);
        $this->logger->info('Actualize Stock Importer: Moved processed file to backup', [
            'originalFile' => $fileName,
            'backupFile' => $backupFile
        ]);

        // Clean up old backup files
        $this->cleanupBackupFiles();
    }

    /**
     * Clean up old backup files based on retention period
     */
    private function cleanupBackupFiles(): void
    {
        $backupDir = $this->projectDir . '/_act_stockimporter/backup';
        if (!is_dir($backupDir)) {
            return;
        }

        $retentionRaw = $this->systemConfigService->get('ActStockImporter.config.backupRetentionDays');
        $retentionDays = is_numeric($retentionRaw) ? (int)$retentionRaw : 30;
        $cutoffTime = strtotime("-{$retentionDays} days");

        $files = glob($backupDir . '/*.[cC][sS][vV]');
        if ($files === false) {
            return;
        }
        $deletedCount = 0;

        foreach ($files as $file) {
            $modTime = (int) filemtime($file);
            if ($modTime < $cutoffTime) {
                if (unlink($file)) {
                    $deletedCount++;
                    $this->logger->debug('Actualize Stock Importer: Deleted old backup file', [
                        'file' => basename($file),
                        'age' => floor((time() - $modTime) / 86400) . ' days'
                    ]);
                }
            }
        }

        if ($deletedCount > 0) {
            $this->logger->info('Actualize Stock Importer: Cleaned up old backup files', [
                'deletedCount' => $deletedCount,
                'retentionDays' => $retentionDays
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function getStockFilesFromLocal(): array
    {
        $importDir = $this->projectDir . '/_act_stockimporter';
        if (!is_dir($importDir)) {
            mkdir($importDir, 0755, true);
        }

        return $this->getFilesOldestFirst($importDir . '/*.csv');
    }

    /**
     * @return list<string>
     */
    private function getFilesOldestFirst(string $pattern): array
    {
        $files = glob($pattern);
        if ($files === false || $files === []) {
            return [];
        }

        // Sort files by modification time (oldest first)
        usort($files, function($a, $b) {
            return (int) filemtime($a) - (int) filemtime($b);
        });

        return $files;
    }

    /**
     * @return list<string>
     */
    private function getStockFilesFromSftp(): array
    {
        $host = $this->systemConfigService->getString('ActStockImporter.config.sftpHost');
        $port = $this->systemConfigService->getInt('ActStockImporter.config.sftpPort');
        $username = $this->systemConfigService->getString('ActStockImporter.config.sftpUsername');
        $password = $this->systemConfigService->getString('ActStockImporter.config.sftpPassword');
        $remotePath = $this->systemConfigService->getString('ActStockImporter.config.sftpPath');

        if ($host === '' || $username === '' || $password === '' || $remotePath === '') {
            $this->logger->error('Actualize Stock Importer: Missing SFTP configuration');
            throw new \RuntimeException('Missing SFTP configuration');
        }

        try {
            $sftp = $this->createSftpClient($host, $port);
            if (!$sftp->login($username, $password)) {
                throw new \RuntimeException('SFTP Login failed');
            }

            $files = $sftp->nlist($remotePath);
            if ($files === false) {
                throw new \RuntimeException('SFTP directory could not be read');
            }

            // Separate from the local import directory: whatever is in here is still to be imported.
            $downloadDir = $this->projectDir . '/_act_stockimporter/sftp';
            if (!is_dir($downloadDir)) {
                mkdir($downloadDir, 0755, true);
            }

            // Filter for CSV files and download them
            foreach ($files as $file) {
                if (preg_match('/\.csv$/i', $file) !== 1) {
                    continue;
                }

                $remotefile = rtrim($remotePath, '/') . '/' . $file;
                $localFile = $downloadDir . '/' . $file;
                $partialFile = $localFile . '.part';

                $modTime = $sftp->filemtime($remotefile);
                if (!(bool) $sftp->get($remotefile, $partialFile)) {
                    $this->logger->error('Actualize Stock Importer: SFTP download failed', [
                        'file' => $file
                    ]);
                    continue;
                }

                if (is_int($modTime)) {
                    touch($partialFile, $modTime);
                }
                if (!rename($partialFile, $localFile)) {
                    throw new \RuntimeException('Downloaded file could not be stored: ' . $file);
                }

                $sftp->delete($remotefile);
                $this->logger->info('Actualize Stock Importer: Downloaded file from SFTP', [
                    'file' => $file
                ]);
            }

            return $this->getFilesOldestFirst($downloadDir . '/*.[cC][sS][vV]');

        } catch (\Exception $e) {
            $this->logger->error('Actualize Stock Importer: SFTP error', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    protected function createSftpClient(string $host, int $port): SFTP
    {
        return new SFTP($host, $port);
    }
}
