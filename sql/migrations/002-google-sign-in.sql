-- =====================================================================
-- Migration 002: "Continue with Google" sign-in
--
-- For a database that was created with an older sql/schema.sql.
-- Safe to run more than once, and it keeps all existing data:
-- existing users keep their password and simply have no Google account.
-- (A fresh install from sql/schema.sql already contains these changes.)
--
-- Run:  C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\002-google-sign-in.sql
--   or: phpMyAdmin > campuscart > Import > choose this file > Go
-- =====================================================================

SET NAMES utf8mb4;

-- Accounts created with Google have no password until the student sets one,
-- so password_hash may be NULL. Existing hashes are not changed.
ALTER TABLE users
    MODIFY COLUMN password_hash VARCHAR(255) NULL DEFAULT NULL;

-- google_id: Google's permanent account id (the "sub" claim of the ID token).
--   ASCII and binary collation: it is compared exactly, character for character.
-- profile_picture: URL of the Google profile photo, if Google provided one.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS google_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER password_hash,
    ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(500) NULL DEFAULT NULL AFTER google_id;

-- One Google account can belong to at most one CampusCart user.
-- (UNIQUE allows many NULLs, so users without Google are not affected.)
ALTER TABLE users
    ADD UNIQUE INDEX IF NOT EXISTS uq_users_google_id (google_id);
