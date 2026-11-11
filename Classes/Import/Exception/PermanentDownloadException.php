<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import\Exception;

/**
 * The file will never be available: it no longer exists in Campus Mails (e.g. after its expiry date)
 * or the file storage rejects it. Retrying the import does not help.
 */
class PermanentDownloadException extends DownloadException {}
