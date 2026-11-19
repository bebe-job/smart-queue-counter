-- Import once for existing installations. Safe to run again; preserves queue data.
USE smart_queue_db;

-- Older installations may not yet have the call event sequence used by ESP32.
SET @add_event_column = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'counter_status' AND COLUMN_NAME = 'call_event_id') = 0,
    'ALTER TABLE counter_status ADD COLUMN call_event_id INT UNSIGNED NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE migration_statement FROM @add_event_column;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

INSERT INTO counter_status (counter_id, current_queue_number, is_active)
VALUES (1, 0, TRUE), (2, 0, TRUE)
ON DUPLICATE KEY UPDATE counter_id = VALUES(counter_id);
