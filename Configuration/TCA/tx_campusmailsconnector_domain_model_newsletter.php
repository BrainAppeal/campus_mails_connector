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
use TYPO3\CMS\Core\Information\Typo3Version;

$ll = 'LLL:EXT:campus_mails_connector/Resources/Private/Language/locallang_db.xlf:tx_campusmailsconnector_domain_model_newsletter';

$tca = [
    'ctrl' => [
        'title' => $ll,
        'label' => 'subject',
        'label_alt' => 'dispatched_at',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'default_sortby' => 'dispatched_at DESC',
        'languageField' => 'sys_language_uid',
        'delete' => 'deleted',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        // Copies of imported newsletters are no longer linked to Campus Mails
        'setToDefaultOnCopy' => 'cm_import_source,cm_import_id,cm_import_key,cm_imported_at,cm_removed_at,data_hash',
        'typeicon_classes' => [
            'default' => 'campus-mails-newsletter',
        ],
        'security' => [
            'ignorePageTypeRestriction' => true,
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                subject, slug, dispatched_at, web_view_url, html,
                --div--;' . $ll . '.tab.files,
                    images, attachments, inline_files,
                --div--;' . $ll . '.tab.import,
                    cm_import_source, cm_mandator_name, cm_mandator_id, cm_import_id, cm_import_key, source_created_at, cm_imported_at,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
                    sys_language_uid,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                    hidden',
        ],
    ],
    // The columns "sys_language_uid" and "hidden" are created by the Core from "ctrl"
    'columns' => [
        'subject' => [
            'label' => $ll . '.subject',
            'config' => [
                'type' => 'input',
                'size' => 50,
                'max' => 255,
                'eval' => 'trim',
                'required' => true,
            ],
        ],
        'slug' => [
            'exclude' => true,
            'label' => $ll . '.slug',
            'config' => [
                'type' => 'slug',
                'searchable' => false,
                'size' => 50,
                'generatorOptions' => [
                    'fields' => ['subject'],
                    'replacements' => [
                        '/' => '-',
                    ],
                ],
                'fallbackCharacter' => '-',
                'eval' => 'uniqueInPid',
                'default' => '',
            ],
        ],
        'dispatched_at' => [
            'label' => $ll . '.dispatched_at',
            'config' => [
                'type' => 'datetime',
                'searchable' => false,
                'default' => 0,
            ],
        ],
        'web_view_url' => [
            'exclude' => true,
            'label' => $ll . '.web_view_url',
            'description' => $ll . '.web_view_url.description',
            'config' => [
                'type' => 'link',
                'searchable' => false,
                'allowedTypes' => ['url'],
                'readOnly' => true,
            ],
        ],
        'html' => [
            'exclude' => true,
            'label' => $ll . '.html',
            'description' => $ll . '.html.description',
            'config' => [
                'type' => 'text',
                'searchable' => false,
                'renderType' => 'codeEditor',
                'format' => 'html',
                'rows' => 30,
            ],
        ],
        'images' => [
            'exclude' => true,
            'label' => $ll . '.images',
            'config' => [
                'type' => 'file',
                'allowed' => 'common-image-types',
            ],
        ],
        'attachments' => [
            'exclude' => true,
            'label' => $ll . '.attachments',
            'config' => [
                'type' => 'file',
            ],
        ],
        'inline_files' => [
            'exclude' => true,
            'label' => $ll . '.inline_files',
            'description' => $ll . '.inline_files.description',
            'config' => [
                'type' => 'file',
            ],
        ],
        // "readOnly" only applies to the form. The import finds its records by the fields with "HIDE_FOR_NON_ADMINS",
        // so the DataHandler must not accept them from editors.
        'cm_import_source' => [
            'exclude' => true,
            'displayCond' => 'HIDE_FOR_NON_ADMINS',
            'label' => $ll . '.cm_import_source',
            'config' => [
                'type' => 'input',
                'searchable' => false,
                'size' => 30,
                'readOnly' => true,
            ],
        ],
        'cm_mandator_id' => [
            'exclude' => true,
            'displayCond' => 'HIDE_FOR_NON_ADMINS',
            'label' => $ll . '.cm_mandator_id',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'cm_mandator_name' => [
            'exclude' => true,
            'label' => $ll . '.cm_mandator_name',
            'config' => [
                'type' => 'input',
                'searchable' => false,
                'size' => 30,
                'readOnly' => true,
            ],
        ],
        'cm_import_id' => [
            'exclude' => true,
            'displayCond' => 'HIDE_FOR_NON_ADMINS',
            'label' => $ll . '.cm_import_id',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'cm_import_key' => [
            'exclude' => true,
            'displayCond' => 'HIDE_FOR_NON_ADMINS',
            'label' => $ll . '.cm_import_key',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'readOnly' => true,
            ],
        ],
        'source_created_at' => [
            'exclude' => true,
            'displayCond' => 'HIDE_FOR_NON_ADMINS',
            'label' => $ll . '.source_created_at',
            'config' => [
                'type' => 'datetime',
                'searchable' => false,
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'cm_imported_at' => [
            'exclude' => true,
            'label' => $ll . '.cm_imported_at',
            'config' => [
                'type' => 'datetime',
                'searchable' => false,
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'data_hash' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ],
];

// TYPO3 13 searches only the fields in "searchFields"; TYPO3 14 uses the field option "searchable" instead
if ((new Typo3Version())->getMajorVersion() < 14) {
    $tca['ctrl']['searchFields'] = 'subject,cm_import_key';
}

return $tca;
