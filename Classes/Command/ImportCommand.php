<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Command;

use BrainAppeal\CampusMailsConnector\Import\Exception\ApiException;
use BrainAppeal\CampusMailsConnector\Import\ImportOptions;
use BrainAppeal\CampusMailsConnector\Import\ImportResult;
use BrainAppeal\CampusMailsConnector\Import\NewsletterImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsCommand(
    name: 'campusmails:import',
    description: 'Imports the newsletters of a Campus Mails instance, including images and attachments.'
)]
class ImportCommand extends Command
{
    /**
     * Environment variable with the API key; keeps the key out of the scheduler task and the database
     */
    public const API_KEY_ENVIRONMENT_VARIABLE = 'CAMPUS_MAILS_API_KEY';

    /**
     * Number of import errors in the message of the scheduler task
     */
    private const MAXIMUM_ERRORS_IN_EXCEPTION = 3;

    public function __construct(
        private readonly NewsletterImporter $newsletterImporter,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp(
                'Imports newsletters that were sent with Campus Mails and are available in the web view. '
                . 'By default, each run checks all newsletters (within --since, --until and --mandator): new ones are imported, '
                . 'newsletters no longer listed by Campus Mails (deleted or web view disabled) are deleted in TYPO3. '
                . 'With --partial, only the newsletters created since the last run are requested and nothing is deleted. '
                . 'Existing newsletters are never updated, because Campus Mails does not report changes. '
                . 'Run it regularly with the scheduler task "Execute console commands".'
            )
            ->addArgument('base-url', InputArgument::REQUIRED, 'Base URL of the Campus Mails instance, e.g. https://mails.example.org')
            ->addArgument('pid', InputArgument::REQUIRED, 'Uid of the page (storage folder) for the newsletter records')
            ->addOption('api-key', null, InputOption::VALUE_REQUIRED, 'API key with permission "read newsletters only". Default: environment variable ' . self::API_KEY_ENVIRONMENT_VARIABLE)
            ->addOption('folder', null, InputOption::VALUE_REQUIRED, 'Folder for images and attachments as combined identifier', ImportOptions::DEFAULT_FOLDER)
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Language uid (sys_language_uid) of the imported newsletters, -1 = all languages', '0')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'Only newsletters created at or after this date (ISO 8601, e.g. 2026-01-01)')
            ->addOption('until', null, InputOption::VALUE_REQUIRED, 'Only newsletters created up to this date (ISO 8601); a date without time includes the whole day')
            ->addOption('mandator', null, InputOption::VALUE_REQUIRED, 'Only newsletters of these mandators of Campus Mails (comma-separated ids)')
            ->addOption('partial', null, InputOption::VALUE_NONE, 'Only request the newsletters created since the last run; faster, but neither finds newsletters whose web view was enabled later nor deletes newsletters deleted in Campus Mails')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of newsletters to import in this run; the run also ends after as many failed newsletters (at least 10), 0 = no limit', '0')
            ->addOption('download-delay', null, InputOption::VALUE_REQUIRED, 'Pause between two file downloads in seconds; avoids the rate limit of Campus Mails', (string)ImportOptions::DEFAULT_DOWNLOAD_DELAY)
            ->addOption('file-host', null, InputOption::VALUE_REQUIRED, 'Additional hosts from which images and attachments may be downloaded (comma-separated), if Campus Mails does not deliver them from the host of the base URL')
            ->addOption('hide-new', null, InputOption::VALUE_NONE, 'Create newly imported newsletters as hidden, e.g. to keep test newsletters off the website; existing newsletters are not changed')
            ->addOption('storage-days', null, InputOption::VALUE_REQUIRED, 'Storage time of the mailings in Campus Mails in days (setting "Löschen von Mailings"); newsletters younger than this are deleted in TYPO3, even if they are older than the oldest listed one, 0 = unknown', '0')
            ->addOption('delete-files', null, InputOption::VALUE_NONE, 'Delete the images and attachments of the newsletters deleted by the import as well, if they are not used elsewhere; restored newsletters then lack their files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $options = $this->createImportOptions($input);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($io, $output, $e->getMessage(), Command::INVALID, $e);
        }
        if (BackendUtility::getRecord('pages', $options->pid, 'uid') === null) {
            return $this->fail($io, $output, sprintf('The page with uid %d does not exist.', $options->pid), Command::INVALID);
        }
        $this->bootstrap();

        $locker = $this->lockFactory->createLocker(
            'campus_mails_import_' . sha1($options->getStateKey()),
            LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK
        );
        try {
            $isLocked = $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockAcquireWouldBlockException) {
            $isLocked = false;
        }
        if (!$isLocked) {
            $io->warning(sprintf('Another import from %s is running.', $options->getStateKey()));
            return Command::SUCCESS;
        }
        try {
            $io->title(sprintf('Import newsletters from %s', $options->getStateKey()));
            $result = $this->newsletterImporter->run($options);
        } catch (ApiException $e) {
            return $this->fail($io, $output, $e->getMessage(), Command::FAILURE, $e);
        } finally {
            $locker->release();
        }
        $this->writeResult($io, $result);
        if ($result->failed > 0 && $output instanceof NullOutput) {
            $errors = array_slice($result->errors, 0, self::MAXIMUM_ERRORS_IN_EXCEPTION);
            if (count($result->errors) > count($errors)) {
                $errors[] = sprintf('… and %d more errors.', count($result->errors) - count($errors));
            }
            throw new \RuntimeException(sprintf(
                'The import from %s failed for %d newsletters (details in var/log/typo3_campus_mails_connector_*.log): %s',
                $options->getStateKey(),
                $result->failed,
                implode(' ', $errors)
            ), 1764686402);
        }
        return $result->failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Outputs the error and returns the exit code. Without output (the scheduler task "Execute console commands"
     * uses a NullOutput and only reports a generic failure), an exception with the message is thrown instead,
     * so that the scheduler displays and stores the actual error.
     *
     * @throws \RuntimeException
     */
    private function fail(SymfonyStyle $io, OutputInterface $output, string $message, int $exitCode, ?\Throwable $previous = null): int
    {
        if ($output instanceof NullOutput) {
            throw new \RuntimeException($message, 1764686401, $previous);
        }
        $io->error($message);
        return $exitCode;
    }

    /**
     * Initialize backend user and authentication for CLI environment
     */
    protected function bootstrap(): void
    {
        // The DataHandler and FAL require a backend user
        if (Environment::isCli()) {
            Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
            Bootstrap::initializeBackendAuthentication();
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function createImportOptions(InputInterface $input): ImportOptions
    {
        $apiKey = (string)$input->getOption('api-key');
        if ($apiKey === '') {
            $apiKey = (string)getenv(self::API_KEY_ENVIRONMENT_VARIABLE);
        }
        if ($apiKey === '') {
            throw new \InvalidArgumentException(sprintf('No API key given. Use --api-key or the environment variable %s.', self::API_KEY_ENVIRONMENT_VARIABLE), 1762863001);
        }
        $since = $this->parseDate($input, 'since');
        $until = $this->parseDate($input, 'until');
        // A date without time includes the whole day
        if ($until !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$input->getOption('until')))) {
            $until = $until->modify('+1 day');
        }
        foreach (['pid' => $input->getArgument('pid'), 'limit' => $input->getOption('limit'), 'storage-days' => $input->getOption('storage-days')] as $name => $value) {
            if (!ctype_digit((string)$value)) {
                throw new \InvalidArgumentException(sprintf('"%s" must be a non-negative integer.', $name), 1762863003);
            }
        }
        if (!preg_match('/^(?:-1|\d+)$/', (string)$input->getOption('language'))) {
            throw new \InvalidArgumentException('"language" must be -1 or a non-negative integer.', 1762863004);
        }
        $mandators = [];
        foreach (GeneralUtility::trimExplode(',', (string)$input->getOption('mandator'), true) as $mandator) {
            if (!ctype_digit($mandator)) {
                throw new \InvalidArgumentException(sprintf('Invalid mandator id "%s".', $mandator), 1762863005);
            }
            $mandators[] = (int)$mandator;
        }
        $downloadDelay = (string)$input->getOption('download-delay');
        if (!is_numeric($downloadDelay)) {
            throw new \InvalidArgumentException('"download-delay" must be a number of seconds.', 1762863006);
        }
        return new ImportOptions(
            (string)$input->getArgument('base-url'),
            $apiKey,
            (int)$input->getArgument('pid'),
            (string)$input->getOption('folder'),
            (int)$input->getOption('language'),
            $since,
            (bool)$input->getOption('partial'),
            (int)$input->getOption('limit'),
            $until,
            $mandators,
            (float)$downloadDelay,
            (bool)$input->getOption('hide-new'),
            (int)$input->getOption('storage-days'),
            (bool)$input->getOption('delete-files'),
            GeneralUtility::trimExplode(',', (string)$input->getOption('file-host'), true),
        );
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function parseDate(InputInterface $input, string $optionName): ?\DateTimeImmutable
    {
        $value = trim((string)$input->getOption($optionName));
        if ($value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw new \InvalidArgumentException(sprintf('Invalid date for --%s: %s', $optionName, $value), 1762863002, $e);
        }
    }

    private function writeResult(SymfonyStyle $io, ImportResult $result): void
    {
        $io->definitionList(
            ['Requested since (createdAt)' => $result->createdAfter ?? 'beginning'],
            ['Requested before (createdAt)' => $result->createdBefore ?? '-'],
            ['Created' => (string)$result->created],
            ['Skipped (already imported)' => (string)$result->skipped],
            ['No longer available' => (string)$result->unavailable],
            ['Deleted (no longer listed by Campus Mails)' => (string)$result->removed],
            ['Deleted files' => (string)$result->removedFiles],
            ['Failed' => (string)$result->failed],
            ['Stored import state' => $result->cursor ?? '-'],
        );
        if ($result->limitReached) {
            $io->note('The limit was reached. The next run continues with the remaining newsletters.');
        }
        foreach ($result->warnings as $warning) {
            $io->warning($warning);
        }
        foreach ($result->errors as $error) {
            $io->error($error);
        }
        if ($result->failed === 0) {
            $io->success('Import finished.');
        }
    }
}
