-- DESIGN PROPOSAL ONLY. Do not execute on existing Laylaty databases.
-- New isolated MySQL 8.0+ integration, to be reviewed against actual Laylaty source.
CREATE TABLE merchant_join_applications (
 id VARCHAR(80) PRIMARY KEY,
 merchant_user_id VARCHAR(80) NOT NULL,
 business_name VARCHAR(200) NOT NULL,
 status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
 reviewed_by VARCHAR(80) NULL,
 version BIGINT UNSIGNED NOT NULL DEFAULT 0,
 submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 INDEX idx_application_status (status, submitted_at),
 INDEX idx_application_merchant (merchant_user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE merchant_join_service_choices (
 application_id VARCHAR(80) NOT NULL,
 service_code ENUM('LAYLATY_MARKETPLACE','LAYLATY_POS','LAYLATY_ACCOUNTING','LAYLATY_HALLS','LAYLATY_AI') NOT NULL,
 status ENUM('SELECTED','ACTIVE') NOT NULL DEFAULT 'SELECTED',
 activated_by VARCHAR(80) NULL,
 activated_at DATETIME NULL,
 PRIMARY KEY(application_id, service_code),
 FOREIGN KEY(application_id) REFERENCES merchant_join_applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE merchant_join_decisions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 application_id VARCHAR(80) NOT NULL,
 actor_user_id VARCHAR(80) NOT NULL,
 action ENUM('SUBMITTED','APPROVED','REJECTED','SERVICE_ACTIVATED') NOT NULL,
 service_code VARCHAR(40) NULL,
 version BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_application_audit (application_id, created_at),
 FOREIGN KEY(application_id) REFERENCES merchant_join_applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Actual production: enforce one active PENDING/APPROVED application per merchant transactionally,
-- authenticated merchant ownership, admin RBAC, immutable audit, encrypted attachment storage,
-- document verification, explicit billing/eligibility and reliable provisioning/outbox.
-- Do NOT run migrations without a separate sandbox DB and explicit review.
