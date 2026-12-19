-- Add Jira-style sprints and Kanban board metadata to tasks (MySQL 8 and MariaDB compatible)
SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE TABLE IF NOT EXISTS sprints (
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

ALTER TABLE tasks
  ADD COLUMN sprint_id      INT UNSIGNED NULL AFTER ticket_id,
  ADD COLUMN board_order    INT NOT NULL DEFAULT 0 AFTER sprint_id,
  ADD COLUMN estimate_hours DECIMAL(5,2) NULL AFTER due_date,
  ADD COLUMN started_at     DATETIME NULL AFTER estimate_hours,
  ADD COLUMN blocked_reason VARCHAR(500) NULL AFTER started_at,
  ADD KEY ix_tasks_sprint (sprint_id),
  ADD CONSTRAINT fk_tasks_sprint FOREIGN KEY (sprint_id) REFERENCES sprints(id) ON DELETE SET NULL;
