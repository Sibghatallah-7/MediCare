-- Run once on an existing MediCare database. This only adds nullable account
-- profile fields and does not alter existing users, roles, passwords, or logs.
ALTER TABLE users
    ADD COLUMN username VARCHAR(32) NULL AFTER name,
    ADD COLUMN phone VARCHAR(30) NULL AFTER email,
    ADD COLUMN profile_picture VARCHAR(255) NULL AFTER phone;

-- A deterministic default gives every existing account a unique editable name.
UPDATE users
SET username = CONCAT('user', id)
WHERE username IS NULL OR username = '';

ALTER TABLE users
    ADD UNIQUE KEY uq_users_username (username);
