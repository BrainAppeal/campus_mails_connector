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

use BrainAppeal\CampusMailsConnector\Controller\NewsletterController;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\Writer\Enum\Interval;
use TYPO3\CMS\Core\Log\Writer\RotatingFileWriter;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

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

ExtensionUtility::configurePlugin(
    'CampusMailsConnector',
    'NewsletterList',
    [NewsletterController::class => 'list'],
    [],
    ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);
ExtensionUtility::configurePlugin(
    'CampusMailsConnector',
    'NewsletterShow',
    [NewsletterController::class => 'show'],
    [],
    ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);
// HTML of the newsletter for the iframe of the detail view; rendered by its own page type, not selectable by editors
ExtensionUtility::configurePlugin(
    'CampusMailsConnector',
    'NewsletterHtml',
    [NewsletterController::class => 'html'],
    [],
    ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
);
// Extbase always creates a content element. It would output the HTML without the Content-Security-Policy of the page type.
ExtensionManagementUtility::addTypoScript(
    'campus_mails_connector',
    'setup',
    'tt_content.campusmailsconnector_newsletterhtml >',
    'defaultContentRendering'
);
