<?php declare(strict_types=1);

namespace ActStockImporter\Tests\Service;

use ActStockImporter\Command\ImportStockCommand;
use ActStockImporter\Exception\FileImportException;
use ActStockImporter\Service\FailureNotifier;
use ActStockImporter\Service\FileHandlerService;
use ActStockImporter\Service\ImportRunner;
use ActStockImporter\Service\StockImportService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Test\Stub\Framework\Adapter\Storage\ArrayKeyValueStorage;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportRunnerTest extends TestCase
{
    private string $projectDir;
    private string $file;

    /** @var list<string> */
    private array $mails = [];
    private bool $mailsArrive = true;
    private ?\Throwable $failure = null;
    private ImportRunner $runner;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/act-stock-importer-' . bin2hex(random_bytes(4));
        mkdir($this->projectDir . '/_act_stockimporter', 0777, true);
        $this->file = $this->projectDir . '/_act_stockimporter/stock.csv';
        file_put_contents($this->file, "number;stock;active\nABC-1;5;1\n");

        $config = new StaticSystemConfigService();
        $importService = $this->createStub(StockImportService::class);
        $importService->method('import')->willReturnCallback(function (): void {
            if ($this->failure !== null) {
                throw $this->failure;
            }
        });

        $record = function (string $mail): bool {
            if ($this->mailsArrive) {
                $this->mails[] = $mail;
            }

            return $this->mailsArrive;
        };
        $notifier = $this->createStub(FailureNotifier::class);
        $notifier->method('fileRejected')->willReturnCallback(static fn (string $file): bool => $record('rejected ' . $file));
        $notifier->method('importFailed')->willReturnCallback(static fn (int $count): bool => $record('failed ' . $count));
        $notifier->method('importRecovered')->willReturnCallback(static fn (): bool => $record('recovered'));

        $this->runner = new ImportRunner(
            $importService,
            new FileHandlerService($config, new NullLogger(), $this->projectDir),
            $notifier,
            new ArrayKeyValueStorage(),
            $config,
            new NullLogger()
        );
    }

    protected function tearDown(): void
    {
        foreach (['/failed', ''] as $dir) {
            array_map('unlink', array_filter(glob($this->projectDir . '/_act_stockimporter' . $dir . '/*') ?: [], 'is_file'));
            @rmdir($this->projectDir . '/_act_stockimporter' . $dir);
        }
        @rmdir($this->projectDir);
    }

    public function testFileIsRejectedAndReportedOnTheThirdFailure(): void
    {
        $this->failure = new FileImportException($this->file, 'broken');

        $this->runImport(2);
        self::assertFileExists($this->file);
        self::assertSame([], $this->mails);

        $this->runImport();
        self::assertFileDoesNotExist($this->file);
        self::assertCount(1, $this->rejectedFiles());
        self::assertSame(['rejected stock.csv'], $this->mails);
    }

    public function testNewDeliveryUnderTheSameNameStartsCountingAgain(): void
    {
        $this->failure = new FileImportException($this->file, 'broken');

        touch($this->file, 1000);
        $this->runImport(2);
        touch($this->file, 2000);
        $this->runImport(2);

        self::assertFileExists($this->file);
    }

    public function testUnreadableFileIsRejectedAtOnce(): void
    {
        $this->failure = new FileImportException($this->file, 'no valid row', retryable: false);

        $this->runImport();

        self::assertCount(1, $this->rejectedFiles());
        self::assertSame(['rejected stock.csv'], $this->mails);
    }

    public function testOutageIsReportedOnceAndFollowedByAnAllClear(): void
    {
        $this->failure = new \RuntimeException('SFTP Login failed');
        $this->runImport(5);
        self::assertSame(['failed 3'], $this->mails);

        $this->failure = null;
        $this->runImport(2);
        self::assertSame(['failed 3', 'recovered'], $this->mails);
        self::assertFileExists($this->file);
    }

    public function testShortOutageIsNotReported(): void
    {
        $this->failure = new \RuntimeException('SFTP Login failed');
        $this->runImport(2);
        $this->failure = null;
        $this->runImport();
        $this->failure = new \RuntimeException('SFTP Login failed');
        $this->runImport(2);

        self::assertSame([], $this->mails);
    }

    public function testOutageMailThatCouldNotBeSentIsTriedAgain(): void
    {
        $this->failure = new \RuntimeException('SFTP Login failed');
        $this->mailsArrive = false;
        $this->runImport(3);
        $this->mailsArrive = true;
        $this->runImport(2);

        self::assertSame(['failed 4'], $this->mails);
    }

    public function testConsoleCommandReportsFailuresByMailToo(): void
    {
        $this->failure = new \RuntimeException('SFTP Login failed');
        $command = new CommandTester(new ImportStockCommand($this->runner));

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(Command::FAILURE, $command->execute([]));
        }

        self::assertStringContainsString('SFTP Login failed', $command->getDisplay());
        self::assertSame(['failed 3'], $this->mails);
    }

    private function runImport(int $times = 1): void
    {
        for ($i = 0; $i < $times; ++$i) {
            try {
                $this->runner->run();
                self::assertNull($this->failure, 'A failed import must be reported to the caller.');
            } catch (\RuntimeException $e) {
                self::assertSame($this->failure, $e);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function rejectedFiles(): array
    {
        return glob($this->projectDir . '/_act_stockimporter/failed/*_stock.csv') ?: [];
    }
}
