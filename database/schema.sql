-- CRVS ICT Daily Management System — database schema
-- Target: MariaDB 10.11 / 11.x, InnoDB, utf8mb4
-- Run:  mariadb -u root -p crvs_ict < database/schema.sql

SET NAMES utf8mb4;
SET time_zone = '+03:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Organisation
-- ---------------------------------------------------------------------------
CREATE TABLE departments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(120) NOT NULL,
  code        VARCHAR(20)  NOT NULL,
  is_ict      TINYINT(1)   NOT NULL DEFAULT 0,
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE units (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  department_id  INT UNSIGNED NOT NULL,
  name           VARCHAR(120) NOT NULL,
  code           VARCHAR(20)  NOT NULL,
  head_user_id   INT UNSIGNED NULL,
  active         TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_units_code (code),
  KEY ix_units_department (department_id),
  CONSTRAINT fk_units_department FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE districts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  state       VARCHAR(80)  NOT NULL,
  name        VARCHAR(120) NOT NULL,
  code        VARCHAR(20)  NOT NULL,
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_districts_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name             VARCHAR(150) NOT NULL,
  username              VARCHAR(60)  NOT NULL,
  email                 VARCHAR(150) NULL,
  phone                 VARCHAR(40)  NULL,
  job_title             VARCHAR(120) NULL,
  password_hash         VARCHAR(255) NOT NULL,
  department_id         INT UNSIGNED NULL,
  unit_id               INT UNSIGNED NULL,
  district_id           INT UNSIGNED NULL,
  is_active             TINYINT(1)   NOT NULL DEFAULT 1,
  must_change_password  TINYINT(1)   NOT NULL DEFAULT 1,
  failed_logins         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until          DATETIME     NULL,
  last_login_at         DATETIME     NULL,
  password_changed_at   DATETIME     NULL,
  created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY ix_users_unit (unit_id),
  KEY ix_users_district (district_id),
  CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments(id),
  CONSTRAINT fk_users_unit       FOREIGN KEY (unit_id)       REFERENCES units(id),
  CONSTRAINT fk_users_district   FOREIGN KEY (district_id)   REFERENCES districts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE units ADD CONSTRAINT fk_units_head FOREIGN KEY (head_user_id) REFERENCES users(id) ON DELETE SET NULL;

-- ---------------------------------------------------------------------------
-- Access control: roles, permissions with scopes, report grants
-- ---------------------------------------------------------------------------
CREATE TABLE roles (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(40)  NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  VARCHAR(255) NULL,
  is_system    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code            VARCHAR(60)  NOT NULL,
  module          VARCHAR(40)  NOT NULL,
  description     VARCHAR(255) NOT NULL,
  allowed_scopes  VARCHAR(60)  NOT NULL DEFAULT 'all',  -- comma list of own,unit,district,all,granted
  sort_order      SMALLINT     NOT NULL DEFAULT 0,
  UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
  role_id        INT UNSIGNED NOT NULL,
  permission_id  INT UNSIGNED NOT NULL,
  scope          ENUM('own','unit','district','all','granted') NOT NULL DEFAULT 'all',
  PRIMARY KEY (role_id, permission_id, scope),
  CONSTRAINT fk_rp_role       FOREIGN KEY (role_id)       REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
  user_id  INT UNSIGNED NOT NULL,
  role_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reports (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(10)  NOT NULL,
  name          VARCHAR(120) NOT NULL,
  description   VARCHAR(255) NOT NULL,
  module        VARCHAR(40)  NOT NULL,
  sort_order    SMALLINT     NOT NULL DEFAULT 0,
  UNIQUE KEY uq_reports_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_report_access (
  role_id      INT UNSIGNED NOT NULL,
  report_id    INT UNSIGNED NOT NULL,
  restriction  ENUM('none','own_unit','own_district') NOT NULL DEFAULT 'none',
  PRIMARY KEY (role_id, report_id),
  CONSTRAINT fk_rra_role   FOREIGN KEY (role_id)   REFERENCES roles(id)   ON DELETE CASCADE,
  CONSTRAINT fk_rra_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_report_access (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  report_id    INT UNSIGNED NOT NULL,
  unit_id      INT UNSIGNED NULL,       -- NULL = any unit
  district_id  INT UNSIGNED NULL,       -- NULL = any district
  expires_on   DATE         NULL,
  granted_by   INT UNSIGNED NULL,
  granted_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_ura_user (user_id),
  CONSTRAINT fk_ura_user     FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE,
  CONSTRAINT fk_ura_report   FOREIGN KEY (report_id)   REFERENCES reports(id)   ON DELETE CASCADE,
  CONSTRAINT fk_ura_unit     FOREIGN KEY (unit_id)     REFERENCES units(id)     ON DELETE CASCADE,
  CONSTRAINT fk_ura_district FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE,
  CONSTRAINT fk_ura_granter  FOREIGN KEY (granted_by)  REFERENCES users(id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Lookups
-- ---------------------------------------------------------------------------
CREATE TABLE categories (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind              ENUM('incident','service_request') NOT NULL,
  name              VARCHAR(120) NOT NULL,
  default_unit_id   INT UNSIGNED NULL,
  default_priority  ENUM('P1','P2','P3','P4') NOT NULL DEFAULT 'P3',
  requires_document TINYINT(1)   NOT NULL DEFAULT 0,
  active            TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order        SMALLINT     NOT NULL DEFAULT 0,
  KEY ix_categories_kind (kind),
  CONSTRAINT fk_categories_unit FOREIGN KEY (default_unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sla_policies (
  priority        ENUM('P1','P2','P3','P4') NOT NULL PRIMARY KEY,
  name            VARCHAR(40) NOT NULL,
  response_hours  DECIMAL(6,2) NOT NULL,
  resolve_hours   DECIMAL(6,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Support tickets: incidents and service requests
-- ---------------------------------------------------------------------------
CREATE TABLE tickets (
  id                       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref                      VARCHAR(20)  NOT NULL,
  kind                     ENUM('incident','service_request') NOT NULL,
  title                    VARCHAR(200) NOT NULL,
  description              TEXT         NOT NULL,
  category_id              INT UNSIGNED NULL,
  priority                 ENUM('P1','P2','P3','P4') NOT NULL DEFAULT 'P3',
  status                   ENUM('new','assigned','in_progress','pending_user','resolved','closed','cancelled','rejected') NOT NULL DEFAULT 'new',
  channel                  ENUM('portal','phone','whatsapp','email','walk_in','radio','other') NOT NULL DEFAULT 'portal',
  requester_id             INT UNSIGNED NULL,
  requester_name           VARCHAR(150) NULL,
  requester_phone          VARCHAR(40)  NULL,
  requester_email          VARCHAR(150) NULL,
  department_id            INT UNSIGNED NULL,
  district_id              INT UNSIGNED NULL,
  location                 VARCHAR(150) NULL,
  asset_tag                VARCHAR(60)  NULL,
  affected_users           SMALLINT UNSIGNED NULL,
  needed_by                DATE         NULL,
  participants             SMALLINT UNSIGNED NULL,
  assigned_unit_id         INT UNSIGNED NULL,
  assigned_to              INT UNSIGNED NULL,
  created_by               INT UNSIGNED NOT NULL,
  response_due_at          DATETIME     NULL,
  resolve_due_at           DATETIME     NULL,
  first_response_at        DATETIME     NULL,
  resolved_at              DATETIME     NULL,
  resolved_by              INT UNSIGNED NULL,
  closed_at                DATETIME     NULL,
  resolution               TEXT         NULL,
  root_cause               TEXT         NULL,
  resolution_code          ENUM('fixed','workaround','replaced','configured','account_created','delivered','referred','no_fault','duplicate') NULL,
  satisfaction             TINYINT UNSIGNED NULL,
  feedback                 VARCHAR(500) NULL,
  reopen_count             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tickets_ref (ref),
  KEY ix_tickets_status (status),
  KEY ix_tickets_created (created_at),
  KEY ix_tickets_assigned (assigned_to),
  KEY ix_tickets_unit (assigned_unit_id),
  KEY ix_tickets_district (district_id),
  KEY ix_tickets_requester (requester_id),
  CONSTRAINT fk_tickets_category   FOREIGN KEY (category_id)      REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_tickets_requester  FOREIGN KEY (requester_id)     REFERENCES users(id)      ON DELETE SET NULL,
  CONSTRAINT fk_tickets_department FOREIGN KEY (department_id)    REFERENCES departments(id),
  CONSTRAINT fk_tickets_district   FOREIGN KEY (district_id)      REFERENCES districts(id),
  CONSTRAINT fk_tickets_unit       FOREIGN KEY (assigned_unit_id) REFERENCES units(id),
  CONSTRAINT fk_tickets_assignee   FOREIGN KEY (assigned_to)      REFERENCES users(id)      ON DELETE SET NULL,
  CONSTRAINT fk_tickets_creator    FOREIGN KEY (created_by)       REFERENCES users(id),
  CONSTRAINT fk_tickets_resolver   FOREIGN KEY (resolved_by)      REFERENCES users(id)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Change logsheet
-- ---------------------------------------------------------------------------
CREATE TABLE changes (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref                VARCHAR(20)  NOT NULL,
  title              VARCHAR(200) NOT NULL,
  area               ENUM('firewall','network','database','github','security','servers','apps','other') NOT NULL,
  category           ENUM('standard','normal','major','emergency') NOT NULL,
  change_type        VARCHAR(80)  NOT NULL,
  system_asset       VARCHAR(200) NOT NULL,
  unit_id            INT UNSIGNED NULL,
  changed_from       TEXT         NOT NULL,
  changed_to         TEXT         NOT NULL,
  reason             TEXT         NOT NULL,
  requested_by       VARCHAR(150) NULL,
  impact             TEXT         NULL,
  test_plan          TEXT         NULL,
  rollback_plan      TEXT         NULL,
  planned_start      DATETIME     NULL,
  planned_end        DATETIME     NULL,
  notice_sent_at     DATETIME     NULL,
  status             ENUM('draft','submitted','approved','rejected','completed','verified','returned','cancelled') NOT NULL DEFAULT 'draft',
  approver_id        INT UNSIGNED NULL,
  approved_at        DATETIME     NULL,
  approval_note      VARCHAR(500) NULL,
  verbal_approval    VARCHAR(200) NULL,
  implementer_id     INT UNSIGNED NULL,
  actual_start       DATETIME     NULL,
  actual_end         DATETIME     NULL,
  result             ENUM('successful','successful_with_issues','rolled_back','failed') NULL,
  tests_evidence     TEXT         NULL,
  incident_ref       VARCHAR(40)  NULL,
  completed_at       DATETIME     NULL,
  verified_by        INT UNSIGNED NULL,
  verified_at        DATETIME     NULL,
  review_note        VARCHAR(500) NULL,
  created_by         INT UNSIGNED NOT NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_changes_ref (ref),
  KEY ix_changes_status (status),
  KEY ix_changes_area (area),
  KEY ix_changes_unit (unit_id),
  KEY ix_changes_actual (actual_start),
  CONSTRAINT fk_changes_unit        FOREIGN KEY (unit_id)        REFERENCES units(id),
  CONSTRAINT fk_changes_approver    FOREIGN KEY (approver_id)    REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_changes_implementer FOREIGN KEY (implementer_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_changes_verifier    FOREIGN KEY (verified_by)    REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_changes_creator     FOREIGN KEY (created_by)     REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Daily plans and reports
-- ---------------------------------------------------------------------------
CREATE TABLE daily_reports (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id              INT UNSIGNED NOT NULL,
  report_date          DATE         NOT NULL,
  status               ENUM('planned','submitted','reviewed','returned') NOT NULL DEFAULT 'planned',
  plan_submitted_at    DATETIME     NULL,
  report_submitted_at  DATETIME     NULL,
  summary              TEXT         NULL,
  blockers             TEXT         NULL,
  reviewed_by          INT UNSIGNED NULL,
  reviewed_at          DATETIME     NULL,
  review_note          VARCHAR(500) NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_daily_user_date (user_id, report_date),
  KEY ix_daily_date (report_date),
  CONSTRAINT fk_daily_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_daily_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE daily_items (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  daily_report_id  INT UNSIGNED NOT NULL,
  description      VARCHAR(500) NOT NULL,
  activity_type    ENUM('support','change','project','meeting','training','presentation','user_admin','maintenance','admin','other') NOT NULL DEFAULT 'other',
  link_ref         VARCHAR(20)  NULL,           -- INC-/SR-/CR-/TSK- reference
  is_planned       TINYINT(1)   NOT NULL DEFAULT 1,
  is_urgent        TINYINT(1)   NOT NULL DEFAULT 0,
  status           ENUM('planned','done','in_progress','not_started','carried_over') NOT NULL DEFAULT 'planned',
  hours            DECIMAL(4,2) NULL,
  outcome          VARCHAR(500) NULL,
  sort_order       SMALLINT     NOT NULL DEFAULT 0,
  KEY ix_items_report (daily_report_id),
  CONSTRAINT fk_items_report FOREIGN KEY (daily_report_id) REFERENCES daily_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Sprints and Tasks
-- ---------------------------------------------------------------------------
CREATE TABLE sprints (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  goal         VARCHAR(500) NULL,
  start_date   DATE         NOT NULL,
  end_date     DATE         NOT NULL,
  status       ENUM('planned','active','completed') NOT NULL DEFAULT 'planned',
  created_by   INT UNSIGNED NOT NULL,
  started_at   DATETIME     NULL,
  completed_at DATETIME     NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_sprints_status (status),
  CONSTRAINT fk_sprints_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref            VARCHAR(20)  NOT NULL,
  title          VARCHAR(200) NOT NULL,
  description    TEXT         NULL,
  unit_id        INT UNSIGNED NULL,
  assigned_to    INT UNSIGNED NULL,
  created_by     INT UNSIGNED NOT NULL,
  priority       ENUM('P1','P2','P3','P4') NOT NULL DEFAULT 'P3',
  status         ENUM('todo','in_progress','blocked','done','cancelled') NOT NULL DEFAULT 'todo',
  source         ENUM('internal','directive','meeting','ticket','change','project') NOT NULL DEFAULT 'internal',
  ticket_id      INT UNSIGNED NULL,
  sprint_id      INT UNSIGNED NULL,
  board_order    INT          NOT NULL DEFAULT 0,
  due_date       DATE         NULL,
  estimate_hours DECIMAL(5,2) NULL,
  started_at     DATETIME     NULL,
  blocked_reason VARCHAR(500) NULL,
  completed_at   DATETIME     NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tasks_ref (ref),
  KEY ix_tasks_assigned (assigned_to),
  KEY ix_tasks_unit (unit_id),
  KEY ix_tasks_status (status),
  KEY ix_tasks_sprint (sprint_id),
  CONSTRAINT fk_tasks_unit     FOREIGN KEY (unit_id)     REFERENCES units(id),
  CONSTRAINT fk_tasks_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_tasks_creator  FOREIGN KEY (created_by)  REFERENCES users(id),
  CONSTRAINT fk_tasks_ticket   FOREIGN KEY (ticket_id)   REFERENCES tickets(id) ON DELETE SET NULL,
  CONSTRAINT fk_tasks_sprint   FOREIGN KEY (sprint_id)   REFERENCES sprints(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Shared: comments, timelines, attachments, notifications, audit, counters
-- ---------------------------------------------------------------------------
CREATE TABLE comments (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type  ENUM('ticket','change','task') NOT NULL,
  entity_id    INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  body         TEXT         NOT NULL,
  is_internal  TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_comments_entity (entity_type, entity_id),
  CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE entity_events (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type  ENUM('ticket','change','task','daily') NOT NULL,
  entity_id    INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NULL,
  event        VARCHAR(40)  NOT NULL,
  from_value   VARCHAR(200) NULL,
  to_value     VARCHAR(200) NULL,
  note         VARCHAR(500) NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_events_entity (entity_type, entity_id),
  CONSTRAINT fk_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attachments (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type    ENUM('ticket','change','task') NOT NULL,
  entity_id      INT UNSIGNED NOT NULL,
  original_name  VARCHAR(255) NOT NULL,
  stored_name    VARCHAR(80)  NOT NULL,
  mime           VARCHAR(100) NOT NULL,
  size_bytes     INT UNSIGNED NOT NULL,
  sha256         CHAR(64)     NOT NULL,
  uploaded_by    INT UNSIGNED NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attachments_stored (stored_name),
  KEY ix_attachments_entity (entity_type, entity_id),
  CONSTRAINT fk_attachments_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  title       VARCHAR(200) NOT NULL,
  body        VARCHAR(500) NULL,
  link        VARCHAR(200) NULL,
  is_read     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_notifications_user (user_id, is_read),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  action       VARCHAR(60)  NOT NULL,
  entity_type  VARCHAR(40)  NULL,
  entity_id    INT UNSIGNED NULL,
  details      LONGTEXT     NULL CHECK (details IS NULL OR JSON_VALID(details)),
  ip_address   VARCHAR(45)  NULL,
  user_agent   VARCHAR(255) NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_audit_created (created_at),
  KEY ix_audit_user (user_id),
  KEY ix_audit_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE counters (
  name   VARCHAR(20)  NOT NULL,
  year   SMALLINT     NOT NULL,
  value  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (name, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  name   VARCHAR(60)  NOT NULL PRIMARY KEY,
  value  VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
