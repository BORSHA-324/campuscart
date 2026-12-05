-- =====================================================================
-- Migration 001: seller phone number + in-app messaging
--
-- For a database that was created with an older sql/schema.sql.
-- Safe to run more than once, and it keeps all existing data.
-- (A fresh install from sql/schema.sql already contains these changes.)
--
-- Run:  C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\001-contact-and-messages.sql
--   or: phpMyAdmin > campuscart > Import > choose this file > Go
-- =====================================================================

SET NAMES utf8mb4;

-- Optional phone number per listing, stored normalised (e.g. +8801712345678).
ALTER TABLE listings
    ADD COLUMN IF NOT EXISTS contact_phone VARCHAR(20) NULL DEFAULT NULL AFTER item_condition;

-- One private conversation per buyer and listing.
CREATE TABLE IF NOT EXISTS conversations (
    id              INT       NOT NULL AUTO_INCREMENT,
    listing_id      INT       NOT NULL,
    buyer_id        INT       NOT NULL,
    seller_id       INT       NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_message_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_conversations_listing_buyer (listing_id, buyer_id),
    KEY idx_conversations_buyer (buyer_id, last_message_at),
    KEY idx_conversations_seller (seller_id, last_message_at),

    CONSTRAINT fk_conversations_listing
        FOREIGN KEY (listing_id) REFERENCES listings (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_conversations_buyer
        FOREIGN KEY (buyer_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_conversations_seller
        FOREIGN KEY (seller_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages inside a conversation. read_at is NULL until the other person opens it.
CREATE TABLE IF NOT EXISTS messages (
    id              INT       NOT NULL AUTO_INCREMENT,
    conversation_id INT       NOT NULL,
    sender_id       INT       NOT NULL,
    body            TEXT      NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at         TIMESTAMP NULL DEFAULT NULL,

    PRIMARY KEY (id),
    KEY idx_messages_conversation (conversation_id, id),
    KEY idx_messages_sender (sender_id),

    CONSTRAINT fk_messages_conversation
        FOREIGN KEY (conversation_id) REFERENCES conversations (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_messages_sender
        FOREIGN KEY (sender_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
