<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Functional\Tca;

use BrainAppeal\CampusMailsConnector\Domain\Repository\NewsletterRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NewsletterPermissionsTest extends FunctionalTestCase
{
    private const IMPORT_FIELDS = [
        'cm_import_source' => 'mails.example.org',
        'cm_import_id' => 40,
        'cm_import_key' => 'key',
        'cm_mandator_id' => 3,
        'source_created_at' => 1767225600,
    ];

    protected array $testExtensionsToLoad = ['brainappeal/campus_mails_connector'];

    /**
     * @param list<string> $allowedFields fields with "exclude" that are allowed for the user group
     * @return array<string, mixed> record after editing all fields
     */
    private function editNewsletterAsEditor(array $allowedFields): array
    {
        $table = NewsletterRepository::TABLE;
        $this->insert('be_groups', [
            'uid' => 1,
            'pid' => 0,
            'title' => 'Editors',
            'tables_select' => 'pages,' . $table,
            'tables_modify' => $table,
            'non_exclude_fields' => implode(',', array_map(static fn(string $field): string => $table . ':' . $field, $allowedFields)),
            'db_mountpoints' => '1',
        ]);
        $this->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'editor', 'admin' => 0, 'usergroup' => '1', 'options' => 3]);
        $this->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Newsletters', 'doktype' => 254, 'perms_groupid' => 1, 'perms_group' => Permission::ALL]);
        $this->insert($table, ['uid' => 1, 'pid' => 1, 'subject' => 'Old', 'html' => 'Old'] + self::IMPORT_FIELDS);
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([$table => [1 => [
            'subject' => 'New',
            'html' => 'New',
            'cm_import_source' => 'other.example.org',
            'cm_import_id' => 1,
            'cm_import_key' => 'other',
            'cm_mandator_id' => 1,
            'source_created_at' => 1,
        ]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $record = $this->get(ConnectionPool::class)->getConnectionForTable($table)->select(['*'], $table, ['uid' => 1])->fetchAssociative();
        self::assertIsArray($record);
        self::assertSame('New', $record['subject']);
        return $record;
    }

    #[Test]
    public function editorsCannotChangeTheFieldsTheImportReliesOn(): void
    {
        $record = $this->editNewsletterAsEditor(['html', ...array_keys(self::IMPORT_FIELDS)]);

        self::assertEquals(self::IMPORT_FIELDS, array_intersect_key($record, self::IMPORT_FIELDS));
        self::assertSame('New', $record['html']);
    }

    #[Test]
    public function editorsNeedThePermissionToChangeTheHtml(): void
    {
        self::assertSame('Old', $this->editNewsletterAsEditor([])['html']);
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $row);
    }
}
