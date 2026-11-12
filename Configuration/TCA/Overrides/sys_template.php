<?php

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

// For sites without site sets; otherwise use the site set "brainappeal/campus-mails-connector"
ExtensionManagementUtility::addStaticFile('campus_mails_connector', 'Configuration/TypoScript', 'Campus Mails Connector');
