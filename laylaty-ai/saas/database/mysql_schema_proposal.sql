-- PROPOSAL ONLY: never run against existing production or Laylaty databases.
-- For a NEW independent SaaS MySQL 8+ database. InnoDB, utf8mb4.
CREATE TABLE organizations (
 id VARCHAR(80) PRIMARY KEY,
 name VARCHAR(200) NOT NULL,
 status ENUM('ACTIVE','SUSPENDED') NOT NULL DEFAULT 'ACTIVE',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE users (
 id VARCHAR(80) PRIMARY KEY,
 email VARCHAR(255) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE memberships (
 tenant_id VARCHAR(80) NOT NULL,
 user_id VARCHAR(80) NOT NULL,
 role VARCHAR(50) NOT NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 PRIMARY KEY (tenant_id,user_id),
 FOREIGN KEY (tenant_id) REFERENCES organizations(id),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE subscriptions (
 tenant_id VARCHAR(80) PRIMARY KEY,
 status ENUM('TRIAL','ACTIVE','PAST_DUE','CANCELLED') NOT NULL,
 access_until DATETIME NOT NULL,
 plan_code VARCHAR(50) NOT NULL,
 FOREIGN KEY (tenant_id) REFERENCES organizations(id)
) ENGINE=InnoDB;
CREATE TABLE customers (
 tenant_id VARCHAR(80) NOT NULL,
 id VARCHAR(80) NOT NULL,
 display_name VARCHAR(200) NOT NULL,
 PRIMARY KEY (tenant_id,id),
 FOREIGN KEY (tenant_id) REFERENCES organizations(id)
) ENGINE=InnoDB;
CREATE TABLE conversations (
 tenant_id VARCHAR(80) NOT NULL,
 id VARCHAR(80) NOT NULL,
 customer_id VARCHAR(80) NOT NULL,
 status ENUM('NEW','AI_HANDLING','HUMAN_REQUIRED','HUMAN_HANDLING','RESOLVED','CLOSED') NOT NULL DEFAULT 'NEW',
 version BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE messages (
 tenant_id VARCHAR(80) NOT NULL,
 id CHAR(36) NOT NULL,
 conversation_id VARCHAR(80) NOT NULL,
 author_user_id VARCHAR(80) NULL,
 sender ENUM('CUSTOMER','AI','HUMAN') NOT NULL,
 body TEXT NOT NULL,
 source_version VARCHAR(120) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,id),
 KEY idx_messages_conversation (tenant_id,conversation_id,created_at),
 FOREIGN KEY (tenant_id,conversation_id) REFERENCES conversations(tenant_id,id),
 FOREIGN KEY (tenant_id,author_user_id) REFERENCES memberships(tenant_id,user_id)
) ENGINE=InnoDB;
-- Incomplete by design: requires auditable ACL/roles, session authentication, tenant-scoped
-- services, atomic quota metering, transactional outbox, billing webhook validation,
-- credentials encryption, privacy controls and review before any real deployment.
