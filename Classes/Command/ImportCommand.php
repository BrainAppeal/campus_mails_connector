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
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;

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
                . 'Each run requests only the newsletters created since the last run. Existing newsletters are '
                . 'neither updated nor deleted, because Campus Mails does not report changes. '
                . 'Run it regularly with the scheduler task "Execute console commands".'
            )
            ->addArgument('base-url', InputArgument::REQUIRED, 'Base URL of the Campus Mails instance, e.g. https://mails.example.org')
            ->addArgument('pid', InputArgument::REQUIRED, 'Uid of the page (storage folder) for the newsletter records')
            ->addOption('api-key', null, InputOption::VALUE_REQUIRED, 'API key with permission "read newsletters only". Default: environment variable ' . self::API_KEY_ENVIRONMENT_VARIABLE)
            ->addOption('folder', null, InputOption::VALUE_REQUIRED, 'Folder for images and attachments as combined identifier', ImportOptions::DEFAULT_FOLDER)
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Language uid (sys_language_uid) of the imported newsletters', '0')
            ->addOption('since', null, InputOption::VALUE_REQUIRED, 'Only newsletters created at or after this date (ISO 8601, e.g. 2026-01-01). Applies to the first run and to --full')
            ->addOption('full', null, InputOption::VALUE_NONE, 'Check all newsletters again instead of only the new ones; finds newsletters whose web view was enabled later')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of new newsletters to process in this run (imported or failed), 0 = no limit', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $options = $this->createImportOptions($input);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());
            return Command::INVALID;
        }
        if (BackendUtility::getRecord('pages', $options->pid, 'uid') === null) {
            $io->error(sprintf('The page with uid %d does not exist.', $options->pid));
            return Command::INVALID;
        }
        // The DataHandler and FAL require a backend user
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        Bootstrap::initializeBackendAuthentication();

        $locker = $this->lockFactory->createLocker(
            'campus_mails_import_' . sha1($options->importSource),
            LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK
        );
        try {
            $isLocked = $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockAcquireWouldBlockException) {
            $isLocked = false;
        }
        if (!$isLocked) {
            $io->warning(sprintf('Another import from %s is running.', $options->importSource));
            return Command::SUCCESS;
        }
        try {
            $io->title(sprintf('Import newsletters from %s', $options->importSource));
            $result = $this->newsletterImporter->run($options);
        } catch (ApiException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        } finally {
            $locker->release();
        }
        $this->writeResult($io, $result);
        return $result->failed > 0 ? Command::FAILURE : Command::SUCCESS;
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
        $since = null;
        if ((string)$input->getOption('since') !== '') {
            try {
                $since = new \DateTimeImmutable((string)$input->getOption('since'));
            } catch (\Exception $e) {
                throw new \InvalidArgumentException(sprintf('Invalid date for --since: %s', $input->getOption('since')), 1762863002, $e);
            }
        }
        foreach (['pid' => $input->getArgument('pid'), 'language' => $input->getOption('language'), 'limit' => $input->getOption('limit')] as $name => $value) {
            if (!ctype_digit((string)$value)) {
                throw new \InvalidArgumentException(sprintf('"%s" must be a non-negative integer.', $name), 1762863003);
            }
        }
        return new ImportOptions(
            (string)$input->getArgument('base-url'),
            $apiKey,
            (int)$input->getArgument('pid'),
            (string)$input->getOption('folder'),
            (int)$input->getOption('language'),
            $since,
            (bool)$input->getOption('full'),
            (int)$input->getOption('limit'),
        );
    }

    private function writeResult(SymfonyStyle $io, ImportResult $result): void
    {
        $io->definitionList(
            ['Requested since (createdAt)' => $result->createdAfter ?? 'beginning'],
            ['Created' => (string)$result->created],
            ['Skipped (already imported)' => (string)$result->skipped],
            ['No longer available' => (string)$result->unavailable],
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
