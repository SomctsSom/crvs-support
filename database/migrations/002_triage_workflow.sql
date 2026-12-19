-- Support triage workflow: requester email and support-document requirement per category
SET NAMES utf8mb4;
SET time_zone = '+03:00';

ALTER TABLE tickets
  ADD COLUMN requester_email VARCHAR(150) NULL AFTER requester_phone;

ALTER TABLE categories
  ADD COLUMN requires_document TINYINT(1) NOT NULL DEFAULT 0 AFTER default_priority;

UPDATE categories
   SET requires_document = 1
 WHERE name IN ('User account creation', 'Access or permission change', 'User deactivation or profile change');

INSERT INTO categories (kind, name, default_unit_id, default_priority, requires_document, active, sort_order)
SELECT 'service_request', 'User deactivation or profile change',
       (SELECT id FROM units WHERE code = 'SYS' LIMIT 1), 'P2', 1, 1, 2
 WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'User deactivation or profile change');

INSERT INTO categories (kind, name, default_unit_id, default_priority, requires_document, active, sort_order)
SELECT 'incident', 'Certificate printing issue',
       (SELECT id FROM units WHERE code = 'DESK' LIMIT 1), 'P2', 0, 1, 5
 WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Certificate printing issue');
