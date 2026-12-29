-- polski.berlin - TYPO3 Extension
-- 
-- Author: Dipl.-Inform. Michał Murawicki
-- Rights holder: Roter Ballonchen-Club e.V.
-- 
-- SPDX-License-Identifier: GPL-2.0-or-later
-- 
-- Oprogramowanie powstało w ramach projektu
-- "polski.berlin - Informacyjny portal polonijny
-- dla Polaków w Berlinie (2026)".
-- 
-- Utwór powstał w ramach zlecania przez Kancelarię
-- Senatu realizacji zadań w zakresie opieki nad
-- Polonią i Polakami za granicą w 2026 roku.
-- 
-- Projekt współfinansowany ze środków Kancelarii
-- Senatu RP za pośrednictwem Fundacji Wolność
-- i Demokracja, w ramach konkursu
-- "Senat - Polonia 2026".

CREATE TABLE sys_category (
    tx_polskiberlin_key varchar(191) DEFAULT NULL,
    UNIQUE KEY polskiberlin_category_key (tx_polskiberlin_key)
);

CREATE TABLE pages (
    tx_polskiberlin_district_code varchar(32) DEFAULT '' NOT NULL,
    tx_polskiberlin_district_assignment varchar(32) DEFAULT '' NOT NULL,
    tx_polskiberlin_search_topics int unsigned DEFAULT 0 NOT NULL
);

CREATE TABLE tx_polskiberlin_domain_model_place (
    latitude decimal(10,7) DEFAULT NULL,
    longitude decimal(10,7) DEFAULT NULL,
    country_code varchar(16) DEFAULT 'DE',
    slug varchar(255) DEFAULT '' NOT NULL,
    KEY catalog_slug (pid,slug,sys_language_uid)
);

CREATE TABLE tx_polskiberlin_domain_model_organization (
    slug varchar(255) DEFAULT '' NOT NULL,
    KEY catalog_slug (pid,slug,sys_language_uid)
);

CREATE TABLE tx_polskiberlin_domain_model_organizationplace (
    organization int unsigned DEFAULT 0 NOT NULL,
    place int unsigned DEFAULT 0 NOT NULL,
    relation_role varchar(32) DEFAULT 'other' NOT NULL,
    UNIQUE KEY catalog_relation (organization,place,relation_role),
    KEY catalog_owner_sorting (organization,sorting),
    KEY catalog_place (place)
);

CREATE TABLE tx_polskiberlin_domain_model_organizationsociallink (
    organization int unsigned DEFAULT 0 NOT NULL,
    KEY catalog_owner_sorting (organization,sorting)
);

CREATE TABLE tx_polskiberlin_domain_model_event (
    location_mode varchar(16) DEFAULT 'catalog' NOT NULL,
    location_name varchar(255) DEFAULT '' NOT NULL,
    street varchar(255) DEFAULT '' NOT NULL,
    house_number varchar(32) DEFAULT '' NOT NULL,
    postal_code varchar(32) DEFAULT '' NOT NULL,
    city varchar(255) DEFAULT 'Berlin' NOT NULL,
    country_code varchar(16) DEFAULT 'DE' NOT NULL,
    district varchar(32) DEFAULT '' NOT NULL,
    latitude decimal(10,7) DEFAULT NULL,
    longitude decimal(10,7) DEFAULT NULL,
    address_visibility varchar(16) DEFAULT 'hidden' NOT NULL,
    geo_precision varchar(16) DEFAULT 'unknown' NOT NULL,
    access_note text DEFAULT NULL,
    price_amount decimal(10,2) DEFAULT NULL,
    price_currency char(3) DEFAULT 'EUR' NOT NULL,
    slug varchar(255) DEFAULT '' NOT NULL,
    KEY catalog_slug (pid,slug,sys_language_uid)
);

CREATE TABLE tx_polskiberlin_domain_model_eventoccurrence (
    event int unsigned DEFAULT 0 NOT NULL,
    location_mode varchar(16) DEFAULT 'inherit' NOT NULL,
    location_name varchar(255) DEFAULT '' NOT NULL,
    street varchar(255) DEFAULT '' NOT NULL,
    house_number varchar(32) DEFAULT '' NOT NULL,
    postal_code varchar(32) DEFAULT '' NOT NULL,
    city varchar(255) DEFAULT 'Berlin' NOT NULL,
    country_code varchar(16) DEFAULT 'DE' NOT NULL,
    district varchar(32) DEFAULT '' NOT NULL,
    latitude decimal(10,7) DEFAULT NULL,
    longitude decimal(10,7) DEFAULT NULL,
    address_visibility varchar(16) DEFAULT 'hidden' NOT NULL,
    geo_precision varchar(16) DEFAULT 'unknown' NOT NULL,
    access_note text DEFAULT NULL,
    starts_at bigint DEFAULT NULL,
    ends_at bigint DEFAULT NULL,
    KEY event_date (event,occurrence_status,starts_at)
);

CREATE TABLE tx_polskiberlin_event_organizer_mm (
    UNIQUE KEY event_organizer (uid_local,uid_foreign)
);

CREATE TABLE tx_polskiberlin_domain_model_placesociallink (
    place int unsigned DEFAULT 0 NOT NULL,
    KEY catalog_owner_sorting (place,sorting)
);

CREATE TABLE tx_polskiberlin_domain_model_contentsubmission (
    uid int unsigned NOT NULL AUTO_INCREMENT,
    pid int unsigned NOT NULL DEFAULT 0,
    crdate int unsigned NOT NULL DEFAULT 0,
    tstamp int unsigned NOT NULL DEFAULT 0,
    submission_type varchar(16) NOT NULL DEFAULT '',
    action varchar(16) NOT NULL DEFAULT '',
    target_uid int unsigned NOT NULL DEFAULT 0,
    payload mediumtext,
    contact_name varchar(120) NOT NULL DEFAULT '',
    contact_email varchar(254) NOT NULL DEFAULT '',
    submitted_by_fe_user int unsigned NOT NULL DEFAULT 0,
    status varchar(16) NOT NULL DEFAULT 'new',
    reviewed_by_be_user int unsigned NOT NULL DEFAULT 0,
    reviewed_at int unsigned NOT NULL DEFAULT 0,
    review_note text,
    draft_uid int unsigned NOT NULL DEFAULT 0,
    resolved_record_uid int unsigned NOT NULL DEFAULT 0,
    attachment_references int unsigned NOT NULL DEFAULT 0,
    request_key varchar(64) DEFAULT NULL,
    purged_at int unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY (uid),
    UNIQUE KEY submission_request (request_key),
    KEY queue (pid,status,crdate),
    KEY retention (pid,purged_at,status,reviewed_at)
) ENGINE=InnoDB;

CREATE TABLE fe_users (
    tx_polskiberlin_email varchar(254) DEFAULT NULL,
    UNIQUE KEY pb_account_email (tx_polskiberlin_email)
);

CREATE TABLE tx_polskiberlin_domain_model_usereventinteraction (
    pid int unsigned NOT NULL,
    fe_user int unsigned NOT NULL,
    event int unsigned NOT NULL,
    is_liked tinyint unsigned NOT NULL DEFAULT 0,
    is_attending tinyint unsigned NOT NULL DEFAULT 0,
    crdate int unsigned NOT NULL,
    tstamp int unsigned NOT NULL,
    PRIMARY KEY (fe_user,event)
) ENGINE=InnoDB;

CREATE TABLE tx_polskiberlin_domain_model_userorganizationfavorite (
    pid int unsigned NOT NULL,
    fe_user int unsigned NOT NULL,
    organization int unsigned NOT NULL,
    crdate int unsigned NOT NULL,
    tstamp int unsigned NOT NULL,
    PRIMARY KEY (fe_user,organization)
) ENGINE=InnoDB;

CREATE TABLE tx_polskiberlin_domain_model_userplacefavorite (
    pid int unsigned NOT NULL,
    fe_user int unsigned NOT NULL,
    place int unsigned NOT NULL,
    crdate int unsigned NOT NULL,
    tstamp int unsigned NOT NULL,
    PRIMARY KEY (fe_user,place)
) ENGINE=InnoDB;

CREATE TABLE tx_polskiberlin_accounttoken (
    fe_user int unsigned NOT NULL,
    purpose varchar(16) NOT NULL,
    digest varchar(64) NOT NULL,
    expires int unsigned NOT NULL,
    pending_email varchar(254) NOT NULL DEFAULT '',
    PRIMARY KEY (fe_user,purpose),
    UNIQUE KEY pb_token (digest),
    KEY expiry (expires)
) ENGINE=InnoDB;

CREATE TABLE tx_polskiberlin_session (
	ses_id varchar(190) DEFAULT '' NOT NULL,
	ses_iplock varchar(39) DEFAULT '' NOT NULL,
	ses_userid int(11) unsigned DEFAULT '0' NOT NULL,
	ses_tstamp int(11) unsigned DEFAULT '0' NOT NULL,
	ses_data mediumblob,
	ses_permanent tinyint(1) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (ses_id),
	KEY pb_session_user (ses_userid),
    KEY ses_tstamp (ses_tstamp, ses_userid)
);
