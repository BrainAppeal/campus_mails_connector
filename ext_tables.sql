#
# Table structure for table 'tx_campusmailsconnector_domain_model_newsletter'
#
CREATE TABLE tx_campusmailsconnector_domain_model_newsletter (
	subject varchar(255) DEFAULT '' NOT NULL,
	slug varchar(2048),
	dispatched_at int(11) unsigned DEFAULT '0' NOT NULL,
	source_created_at int(11) unsigned DEFAULT '0' NOT NULL,
	web_view_url varchar(2048) DEFAULT '' NOT NULL,
	html mediumtext,
	images int(11) unsigned DEFAULT '0' NOT NULL,
	attachments int(11) unsigned DEFAULT '0' NOT NULL,
	inline_files int(11) unsigned DEFAULT '0' NOT NULL,
	cm_mandator_id int(11) unsigned DEFAULT '0' NOT NULL,
	cm_mandator_name varchar(255) DEFAULT '' NOT NULL,
	cm_import_source varchar(255) DEFAULT '' NOT NULL,
	cm_import_id int(11) unsigned DEFAULT '0' NOT NULL,
	cm_import_key varchar(64) DEFAULT '' NOT NULL,
	cm_imported_at int(11) unsigned DEFAULT '0' NOT NULL,
	cm_removed_at int(11) unsigned DEFAULT '0' NOT NULL,
	data_hash varchar(40) DEFAULT '' NOT NULL,

	KEY cm_import (cm_import_source,cm_import_key),
	KEY dispatched (pid,dispatched_at)
);
