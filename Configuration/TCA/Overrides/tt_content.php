<?php

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') || die();

$ll = 'LLL:EXT:campus_mails_connector/Resources/Private/Language/locallang_be.xlf:';
foreach (['NewsletterList' => 'newsletter_list', 'NewsletterShow' => 'newsletter_show'] as $pluginName => $key) {
    $flexForm = 'FILE:EXT:campus_mails_connector/Configuration/FlexForms/' . $pluginName . '.xml';
    // TYPO3 14 registers the FlexForm with the plugin; the parameter does not exist in TYPO3 13
    $contentType = ExtensionUtility::registerPlugin(
        'CampusMailsConnector',
        $pluginName,
        $ll . 'plugin.' . $key . '.title',
        'campus-mails-newsletter',
        'plugins',
        $ll . 'plugin.' . $key . '.description',
        $flexForm
    );
    if ((new Typo3Version())->getMajorVersion() < 14) {
        ExtensionManagementUtility::addPiFlexFormValue('*', $flexForm, $contentType);
    }
    $GLOBALS['TCA']['tt_content']['types'][$contentType]['showitem'] = '
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
            --palette--;;general,
            --palette--;;headers,
        --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.plugin,
            pi_flexform,' . ($pluginName === 'NewsletterList' ? ' pages, recursive,' : '') . '
        --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
            --palette--;;frames,
            --palette--;;appearanceLinks,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
            --palette--;;language,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
            --palette--;;hidden,
            --palette--;;access,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:notes,
            rowDescription,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,
    ';
}
