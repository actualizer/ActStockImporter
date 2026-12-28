<?php declare(strict_types=1);

namespace ActStockImporter;

use ActStockImporter\Scheduled\StockImportTask;
use ActStockImporter\Service\FailureNotifier;
use ActStockImporter\Service\ImportRunner;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class ActStockImporter extends Plugin
{
    public function getMigrationNamespace(): string
    {
        return 'ActStockImporter\Migration';
    }

    public function getInstallationDirectory(): string
    {
        return __DIR__ . '/../';
    }

    public function executeComposerCommands(): bool
    {
        return true;
    }

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);

        $container = $this->container;
        if ($container === null) {
            return;
        }

        // Get configured interval or use default
        $configService = $container->get(SystemConfigService::class);
        if (!$configService instanceof SystemConfigService) {
            return;
        }
        $intervalMinutes = $configService->get('ActStockImporter.config.scheduledImportInterval');
        $interval = is_numeric($intervalMinutes) ? (int) $intervalMinutes * 60 : StockImportTask::getDefaultInterval();

        // Register scheduled task
        $taskRepository = $container->get('scheduled_task.repository');
        if (!$taskRepository instanceof EntityRepository) {
            return;
        }
        $taskRepository->create([
            [
                'name' => StockImportTask::getTaskName(),
                'scheduledTaskClass' => StockImportTask::class,
                'runInterval' => $interval,
                'defaultRunInterval' => $interval,
                'status' => 'scheduled',
                'nextExecutionTime' => new \DateTime(),
            ]
        ], $installContext->getContext());

        // Create the local import directory
        $projectDir = $container->getParameter('kernel.project_dir');
        if (!is_string($projectDir)) {
            return;
        }
        $importDir = $projectDir . '/_act_stockimporter';
        if (!file_exists($importDir)) {
            mkdir($importDir, 0755, true);
        }
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        $container = $this->container;
        if (!$uninstallContext->keepUserData() && $container !== null) {
            // Clean up import directory
            $projectDir = $container->getParameter('kernel.project_dir');
            if (is_string($projectDir)) {
                $importDir = $projectDir . '/_act_stockimporter';
                if (is_dir($importDir)) {
                    $this->removeDirectory($importDir);
                }
            }

            $connection = $container->get(Connection::class);
            if ($connection instanceof Connection) {
                $this->removeNotificationData($connection);
            }
        }

        parent::uninstall($uninstallContext);
    }

    private function removeNotificationData(Connection $connection): void
    {
        $technicalNames = [
            FailureNotifier::TEMPLATE_FILE_REJECTED,
            FailureNotifier::TEMPLATE_IMPORT_FAILED,
            FailureNotifier::TEMPLATE_IMPORT_RECOVERED,
        ];
        $connection->executeStatement(
            'DELETE mail_template FROM mail_template
             INNER JOIN mail_template_type ON mail_template_type.id = mail_template.mail_template_type_id
             WHERE mail_template_type.technical_name IN (:names)',
            ['names' => $technicalNames],
            ['names' => ArrayParameterType::STRING]
        );
        $connection->executeStatement(
            'DELETE FROM mail_template_type WHERE technical_name IN (:names)',
            ['names' => $technicalNames],
            ['names' => ArrayParameterType::STRING]
        );
        $connection->executeStatement(
            'DELETE FROM app_config WHERE `key` IN (:keys)',
            ['keys' => [ImportRunner::FILE_ATTEMPTS_KEY, ImportRunner::OUTAGE_KEY]],
            ['keys' => ArrayParameterType::STRING]
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
