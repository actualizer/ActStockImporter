<?php declare(strict_types=1);

namespace ActStockImporter\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Guarded on the technical name, so an operator's edited template survives a second run.
 */
class Migration1798487420ImportRecoveredMailTemplate extends MigrationStep
{
    private const TECHNICAL_NAME = 'act_stock_importer.import_recovered';
    private const TEMPLATE_NAME = 'act_stock_importer_import_recovered';

    public function getCreationTimestamp(): int
    {
        return 1798487420;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT id FROM mail_template_type WHERE technical_name = :name',
            ['name' => self::TECHNICAL_NAME]
        );
        if ($exists !== false) {
            return;
        }

        // Read before writing: a missing body file must abort instead of storing an empty mail.
        $bodies = ['de-DE' => $this->bodies('de-DE'), 'en-GB' => $this->bodies('en-GB')];

        $connection->transactional(function (Connection $connection) use ($bodies): void {
            $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
            $typeId = Uuid::randomBytes();
            $templateId = Uuid::randomBytes();

            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::TECHNICAL_NAME,
                'available_entities' => json_encode(['salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 0,
                'created_at' => $now,
            ]);

            foreach ($this->languages($connection) as $languageId => $locale) {
                $isGerman = $locale === 'de-DE';
                $body = $bodies[$isGerman ? 'de-DE' : 'en-GB'];
                $connection->insert('mail_template_type_translation', [
                    'mail_template_type_id' => $typeId,
                    'language_id' => $languageId,
                    'name' => $isGerman ? 'Bestandsimport: Störung behoben' : 'Stock import: failure resolved',
                    'created_at' => $now,
                ]);
                $connection->insert('mail_template_translation', [
                    'mail_template_id' => $templateId,
                    'language_id' => $languageId,
                    'sender_name' => '{{ salesChannel.translated.name }}',
                    'subject' => $isGerman ? 'Bestandsimport funktioniert wieder' : 'Stock import is working again',
                    'description' => $isGerman ? 'Entwarnung an den Shopbetreiber nach einer Störung' : 'All-clear for the shop operator after a failure',
                    'content_html' => $body['html'],
                    'content_plain' => $body['plain'],
                    'created_at' => $now,
                ]);
            }
        });
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @return array<string, string> binary language id => locale code; de-DE, en-GB and the system language
     */
    private function languages(Connection $connection): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT language.id AS id, locale.code AS code FROM language
             INNER JOIN locale ON locale.id = language.locale_id
             WHERE locale.code IN (\'de-DE\', \'en-GB\') OR language.id = :system',
            ['system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
        );

        $languages = [];
        foreach ($rows as $row) {
            $languages[(string) $row['id']] = (string) $row['code'];
        }
        // Other languages resolve their translated fields only when the system language has a row.
        $languages[Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)] ??= 'en-GB';

        return $languages;
    }

    /**
     * @return array{html: string, plain: string}
     */
    private function bodies(string $locale): array
    {
        $base = __DIR__ . '/../Resources/views/mail/' . $locale . '/' . self::TEMPLATE_NAME;
        $html = is_readable($base . '.html.twig') ? file_get_contents($base . '.html.twig') : false;
        $plain = is_readable($base . '.text.twig') ? file_get_contents($base . '.text.twig') : false;
        if ($html === false || $html === '' || $plain === false || $plain === '') {
            throw new \RuntimeException('Mail template body missing for ' . $locale . '.');
        }

        return ['html' => $html, 'plain' => $plain];
    }
}
