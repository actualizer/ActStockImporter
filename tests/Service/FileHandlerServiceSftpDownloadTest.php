<?php declare(strict_types=1);

namespace ActStockImporter\Tests\Service;

use ActStockImporter\Service\FileHandlerService;
use phpseclib3\Net\SFTP;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

final class FileHandlerServiceSftpDownloadTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/act-stock-importer-' . bin2hex(random_bytes(4));
        mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        $base = $this->projectDir . '/_act_stockimporter';
        foreach ([$base . '/sftp', $base . '/backup', $base] as $dir) {
            array_map('unlink', array_filter(glob($dir . '/*') ?: [], 'is_file'));
            @rmdir($dir);
        }
        @rmdir($this->projectDir);
    }

    public function testFilesAreReturnedInOrderOfTheirRemoteModificationTime(): void
    {
        $sftp = $this->server(['a-new.csv' => 2000, 'b-old.CSV' => 1000]);

        self::assertSame(['b-old.CSV', 'a-new.csv'], $this->names($this->handler($sftp)->getStockFiles()));
        self::assertSame([], $sftp->files);
    }

    public function testFileOfAnAbortedImportIsReturnedAgain(): void
    {
        $handler = $this->handler($this->server(['stock.csv' => 1000]));
        $handler->getStockFiles();

        self::assertSame(['stock.csv'], $this->names($handler->getStockFiles()));
    }

    public function testFilesOutsideTheDownloadDirectoryAreNotImported(): void
    {
        mkdir($this->projectDir . '/_act_stockimporter');
        touch($this->projectDir . '/_act_stockimporter/leftover.csv');

        self::assertSame([], $this->handler($this->server([]))->getStockFiles());
    }

    public function testIncompleteDownloadIsNeitherImportedNorDeletedFromTheServer(): void
    {
        $sftp = $this->server(['stock.csv' => 1000]);
        $sftp->failDownloads = true;

        self::assertSame([], $this->handler($sftp)->getStockFiles());
        self::assertArrayHasKey('stock.csv', $sftp->files);
    }

    public function testFailedDownloadIsReportedUntilItSucceeds(): void
    {
        $sftp = $this->server(['stock.csv' => 1000]);
        $handler = $this->handler($sftp);

        $sftp->failDownloads = true;
        $handler->getStockFiles();
        self::assertSame(['stock.csv'], $handler->getFailedDownloads());

        $sftp->failDownloads = false;
        $handler->getStockFiles();
        self::assertSame([], $handler->getFailedDownloads());
    }

    public function testUnreadableRemoteDirectoryIsAnError(): void
    {
        $sftp = $this->server([]);
        $sftp->listable = false;

        $this->expectExceptionObject(new \RuntimeException('SFTP directory could not be read'));

        $this->handler($sftp)->getStockFiles();
    }

    public function testBackupRetentionStartsWithTheImport(): void
    {
        $handler = $this->handler($this->server(['stock.csv' => 1000]));

        foreach ($handler->getStockFiles() as $file) {
            $handler->backupFile($file);
        }

        self::assertCount(1, glob($this->projectDir . '/_act_stockimporter/backup/*_stock.csv') ?: []);
    }

    /**
     * @param list<string> $files
     *
     * @return list<string>
     */
    private function names(array $files): array
    {
        return array_map('basename', $files);
    }

    private function handler(SFTP $sftp): FileHandlerService
    {
        $config = new StaticSystemConfigService([
            'ActStockImporter.config.importMethod' => 'sftp',
            'ActStockImporter.config.sftpHost' => 'sftp.example.com',
            'ActStockImporter.config.sftpPort' => 22,
            'ActStockImporter.config.sftpUsername' => 'import',
            'ActStockImporter.config.sftpPassword' => 'test',
            'ActStockImporter.config.sftpPath' => '/upload',
        ]);

        return new class($config, new NullLogger(), $this->projectDir, $sftp) extends FileHandlerService {
            public function __construct(
                StaticSystemConfigService $config,
                NullLogger $logger,
                string $projectDir,
                private readonly SFTP $sftp
            ) {
                parent::__construct($config, $logger, $projectDir);
            }

            protected function createSftpClient(string $host, int $port): SFTP
            {
                return $this->sftp;
            }
        };
    }

    /**
     * @param array<string, int> $files modification time by file name
     */
    private function server(array $files): FakeSftp
    {
        return new FakeSftp($files);
    }
}
