<?php

/**
 * campus_mails_connector comes with ABSOLUTELY NO WARRANTY
 * See the GNU GeneralPublic License for more details.
 * https://www.gnu.org/licenses/gpl-2.0
 *
 * Copyright (C) 2026 Brain Appeal GmbH
 *
 * @copyright 2026 Brain Appeal GmbH (www.brain-appeal.com)
 * @license   GPL-2 (www.gnu.org/licenses/gpl-2.0)
 * @link      https://www.brain-appeal.com/
 */

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\Writer\Enum\Interval;
use TYPO3\CMS\Core\Log\Writer\RotatingFileWriter;

defined('TYPO3') || die();

// Use a custom log file for this extension
$GLOBALS['TYPO3_CONF_VARS']['LOG']['BrainAppeal']['CampusMailsConnector']['writerConfiguration'] = [
    (Environment::getContext()->isDevelopment() ? LogLevel::DEBUG : LogLevel::WARNING) => [
        RotatingFileWriter::class => [
            'interval' => Interval::WEEKLY,
            'maxFiles' => 4,
            'logFileInfix' => 'campus_mails_connector',
        ],
    ],
];
