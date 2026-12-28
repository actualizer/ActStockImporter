<?php declare(strict_types=1);

namespace ActStockImporter\Tests\Service;

use ActStockImporter\Service\FailureNotifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Content\MailTemplate\MailTemplateEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Mime\Email;

final class FailureNotifierTest extends TestCase
{
    private const SALES_CHANNEL_ID = '0190c7f0a1b27d3f8a5e6b7c8d9e0f10';
    private const LANGUAGE_ID = '0190c7f0a1b27d3f8a5e6b7c8d9e0f11';

    /** @var list<array{data: array<string, mixed>, context: Context, templateData: array<string, mixed>}> */
    private array $sent = [];

    public function testSendsToAllValidRecipientsInTheLanguageOfTheSalesChannel(): void
    {
        $sent = $this->notifier('shop@example.com; broken , agency@example.com')->fileRejected('stock.csv', 'broken file');

        self::assertTrue($sent);
        self::assertCount(1, $this->sent);
        $mail = $this->sent[0];
        self::assertSame(['shop@example.com' => 'shop@example.com', 'agency@example.com' => 'agency@example.com'], $mail['data']['recipients']);
        self::assertSame(self::SALES_CHANNEL_ID, $mail['data']['salesChannelId']);
        self::assertSame(self::LANGUAGE_ID, $mail['context']->getLanguageId());
        self::assertSame(['fileName' => 'stock.csv', 'errorMessage' => 'broken file'], $mail['templateData']['stockImport']);
    }

    public function testSendsNothingWithoutRecipient(): void
    {
        self::assertFalse($this->notifier('')->fileRejected('stock.csv', 'broken file'));
        self::assertSame([], $this->sent);
    }

    public function testFailingMailServiceDoesNotBreakTheImport(): void
    {
        self::assertFalse($this->notifier('shop@example.com', new \RuntimeException('mail down'))->fileRejected('stock.csv', 'x'));
    }

    private function notifier(string $recipients, ?\Throwable $failure = null): FailureNotifier
    {
        $mailService = $this->createStub(AbstractMailService::class);
        $mailService->method('send')->willReturnCallback(
            function (array $data, Context $context, array $templateData) use ($failure): Email {
                if ($failure !== null) {
                    throw $failure;
                }
                $this->sent[] = ['data' => $data, 'context' => $context, 'templateData' => $templateData];

                return new Email();
            }
        );

        $template = new MailTemplateEntity();
        $template->setUniqueIdentifier('template');
        $template->setTranslated([
            'senderName' => 'Shop',
            'subject' => 'Subject',
            'contentHtml' => '<p>Text</p>',
            'contentPlain' => 'Text',
        ]);

        $salesChannel = new SalesChannelEntity();
        $salesChannel->setId(self::SALES_CHANNEL_ID);
        $salesChannel->setUniqueIdentifier(self::SALES_CHANNEL_ID);
        $salesChannel->setLanguageId(self::LANGUAGE_ID);

        return new FailureNotifier(
            $mailService,
            new StaticEntityRepository([new MailTemplateCollection([$template])]),
            new StaticEntityRepository([new SalesChannelCollection([$salesChannel])]),
            new StaticSystemConfigService(['ActStockImporter.config.notificationRecipients' => $recipients]),
            new NullLogger()
        );
    }
}
