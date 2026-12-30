-- Home Mess System / existing database upgrade v1.1
-- Run once in phpMyAdmin during maintenance, AFTER a database backup.
-- IMPORTANT: replace the value with the permanent owner's existing username.
-- The account must exist and be active. No password or financial data is changed.
-- This restores the permanent owner if the previous rotating admin implementation
-- reassigned the admin role. Other legacy admins become standard members.
SET @home_mess_owner_username := 'REPLACE_WITH_PERMANENT_ADMIN_USERNAME';

CREATE TABLE IF NOT EXISTS mess_manager (
    id TINYINT UNSIGNED NOT NULL,
    manager_user_id BIGINT UNSIGNED DEFAULT NULL,
    assigned_by BIGINT UNSIGNED DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_mess_manager_singleton CHECK (id = 1),
    CONSTRAINT fk_mess_manager_user FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_mess_manager_actor FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

SET @home_mess_owner_id := (
    SELECT id FROM users
    WHERE username = @home_mess_owner_username AND status = 'active'
    LIMIT 1
);

-- Preserve the currently active legacy manager on first upgrade only.
-- Prefer a non-owner legacy admin if more than one exists.
SET @home_mess_previous_manager_id := (
    SELECT id FROM users
    WHERE role = 'admin' AND status = 'active'
    ORDER BY (id = @home_mess_owner_id), id
    LIMIT 1
);

INSERT INTO mess_manager (id, manager_user_id, assigned_by)
SELECT 1, @home_mess_previous_manager_id, @home_mess_owner_id
WHERE @home_mess_owner_id IS NOT NULL
ON DUPLICATE KEY UPDATE id=id;

SET @home_mess_manager_inserted := ROW_COUNT();

-- Do not alter anyone's role if the configured owner is missing or inactive.
UPDATE users SET role = 'member', updated_at = CURRENT_TIMESTAMP
WHERE @home_mess_owner_id IS NOT NULL AND role = 'admin' AND id <> @home_mess_owner_id;

UPDATE users SET role = 'admin', updated_at = CURRENT_TIMESTAMP
WHERE @home_mess_owner_id IS NOT NULL AND id = @home_mess_owner_id AND role <> 'admin';

-- Audit the one-time migration without recording credentials.
INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, old_data, new_data, reason, created_at)
SELECT @home_mess_owner_id, 'manager.role_separation', 'mess_manager', 1,
    JSON_OBJECT('legacy_manager_id', @home_mess_previous_manager_id),
    JSON_OBJECT('manager_user_id', mm.manager_user_id, 'permanent_admin_id', @home_mess_owner_id),
    'Separate permanent configuration access from rotating meal operations.', CURRENT_TIMESTAMP
FROM mess_manager mm
WHERE mm.id = 1 AND @home_mess_owner_id IS NOT NULL AND @home_mess_manager_inserted = 1;

COMMIT;

-- Verify the owner and current assignment before reopening the app.
SELECT CASE
    WHEN @home_mess_owner_id IS NULL THEN 'STOP: configure the correct active permanent admin username and rerun.'
    ELSE 'OK: permanent Admin and rotating Manager are separate.'
END AS migration_result;

SELECT u.id, u.name, u.username, u.role, u.status,
    CASE WHEN mm.manager_user_id = u.id AND u.status = 'active' THEN 1 ELSE 0 END AS is_manager
FROM users u LEFT JOIN mess_manager mm ON mm.id = 1
ORDER BY u.id;
