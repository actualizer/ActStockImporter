<?php declare(strict_types=1);

namespace ActStockImporter\Service;

use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Sends the mails about failed imports to the configured recipients.
 */
class FailureNotifier
{
    public const TEMPLATE_FILE_REJECTED = 'act_stock_importer.file_rejected';
    public const TEMPLATE_IMPORT_FAILED = 'act_stock_importer.import_failed';
    public const TEMPLATE_IMPORT_RECOVERED = 'act_stock_importer.import_recovered';

    private const MAX_ERROR_LENGTH = 500;

    /**
     * @param EntityRepository<MailTemplateCollection> $mailTemplateRepository
     * @param EntityRepository<SalesChannelCollection> $salesChannelRepository
     */
    public function __construct(
        private readonly AbstractMailService $mailService,
        private readonly EntityRepository $mailTemplateRepository,
        private readonly EntityRepository $salesChannelRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    public function fileRejected(string $fileName, string $errorMessage): bool
    {
        return $this->send(self::TEMPLATE_FILE_REJECTED, [
            'fileName' => $fileName,
            'errorMessage' => mb_substr($errorMessage, 0, self::MAX_ERROR_LENGTH),
        ]);
    }

    public function importFailed(int $failureCount, string $since, string $errorMessage): bool
    {
        return $this->send(self::TEMPLATE_IMPORT_FAILED, [
            'failureCount' => $failureCount,
            'since' => $since,
            'errorMessage' => mb_substr($errorMessage, 0, self::MAX_ERROR_LENGTH),
        ]);
    }

    public function importRecovered(): bool
    {
        return $this->send(self::TEMPLATE_IMPORT_RECOVERED, []);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function send(string $technicalName, array $values): bool
    {
        $recipients = $this->getRecipients();
        if ($recipients === []) {
            return false;
        }

        try {
            $salesChannel = $this->getSalesChannel();
            $context = $this->createContext($salesChannel);

            $criteria = new Criteria();
            $criteria->addFilter(new EqualsFilter('mailTemplateType.technicalName', $technicalName));
            $criteria->setLimit(1);
            $template = $this->mailTemplateRepository->search($criteria, $context)->getEntities()->first();
            if ($template === null) {
                throw new \RuntimeException('Mail template not found: ' . $technicalName);
            }

            $data = [
                'recipients' => $recipients,
                'senderName' => $template->getTranslation('senderName'),
                'subject' => $template->getTranslation('subject'),
                'contentHtml' => $template->getTranslation('contentHtml'),
                'contentPlain' => $template->getTranslation('contentPlain'),
            ];
            if ($salesChannel !== null) {
                // Header and footer of the shop's mails are resolved through the sales channel.
                $data['salesChannelId'] = $salesChannel->getId();
            }

            return $this->mailService->send($data, $context, ['stockImport' => $values]) !== null;
        } catch (\Throwable $e) {
            $this->logger->error('Actualize Stock Importer: Notification mail could not be sent', [
                'template' => $technicalName,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    private function getRecipients(): array
    {
        $configured = $this->systemConfigService->getString('ActStockImporter.config.notificationRecipients');

        $addresses = preg_split('/[\s,;]+/', $configured, -1, \PREG_SPLIT_NO_EMPTY);
        if ($addresses === false) {
            return [];
        }

        $recipients = [];
        foreach ($addresses as $address) {
            if (filter_var($address, \FILTER_VALIDATE_EMAIL) === false) {
                $this->logger->warning('Actualize Stock Importer: Invalid notification recipient skipped');
                continue;
            }
            $recipients[$address] = $address;
        }

        return $recipients;
    }

    private function getSalesChannel(): ?SalesChannelEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        $criteria->addFilter(new EqualsFilter('typeId', Defaults::SALES_CHANNEL_TYPE_STOREFRONT));
        $criteria->addSorting(new FieldSorting('createdAt'));
        $criteria->setLimit(1);

        return $this->salesChannelRepository->search($criteria, Context::createCLIContext())->getEntities()->first();
    }

    private function createContext(?SalesChannelEntity $salesChannel): Context
    {
        if ($salesChannel === null) {
            return Context::createCLIContext();
        }

        return new Context(
            new SystemSource(),
            languageIdChain: array_values(array_unique([$salesChannel->getLanguageId(), Defaults::LANGUAGE_SYSTEM]))
        );
    }
}
