<?php declare(strict_types=1);

use ActStockImporter\Command\ImportStockCommand;
use ActStockImporter\Scheduled\StockImportTask;
use ActStockImporter\Scheduled\StockImportTaskHandler;
use ActStockImporter\Service\FileHandlerService;
use ActStockImporter\Service\StockImportService;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->set(ImportStockCommand::class)
        ->public()
        ->args([service(StockImportService::class)])
        ->tag('console.command');

    $services->set(StockImportService::class)
        ->public()
        ->args([
            service('product.repository'),
            service(FileHandlerService::class),
            service('logger'),
        ]);

    $services->set(FileHandlerService::class)
        ->public()
        ->args([
            service(SystemConfigService::class),
            service('logger'),
            '%kernel.project_dir%',
        ]);

    $services->set(StockImportTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(StockImportTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service(SystemConfigService::class),
            service(StockImportService::class),
            service('logger'),
        ])
        ->tag('messenger.message_handler', ['handles' => 'ActStockImporter\\Scheduled\\StockImportTask']);
};
