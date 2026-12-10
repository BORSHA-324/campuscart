# CampusCart — Database Design

Database: `campuscart` · Engine: InnoDB · Charset: `utf8mb4` / `utf8mb4_unicode_ci`
Source: [`sql/schema.sql`](../sql/schema.sql) · Migration for existing databases:
[`sql/migrations/001-contact-and-messages.sql`](../sql/migrations/001-contact-and-messages.sql) · Tests:
[`tests/Integration/DatabaseTest.php`](../tests/Integration/DatabaseTest.php),
[`tests/Integration/ConversationTest.php`](../tests/Integration/ConversationTest.php)

## ER diagram

```mermaid
erDiagram
    users ||--o{ listings        : "sells"
    users ||--o{ favorites       : "saves"
    users ||--o{ reports         : "files"
    categories ||--o{ listings   : "classifies"
    listings ||--o{ listing_images  : "has"
    listings ||--o{ favorites       : "is saved in"
    listings ||--o{ reports         : "receives"
    listings ||--o{ course_listings : "linked via"
    courses  ||--o{ course_listings : "linked via"
    listings ||--o{ conversations   : "is discussed in"
    users ||--o{ conversations      : "buys / sells in"
    conversations ||--o{ messages   : "contains"
    users ||--o{ messages           : "sends"

    users {
        INT id PK
        VARCHAR name
        VARCHAR email UK
        VARCHAR password_hash
        VARCHAR google_id UK
        VARCHAR profile_picture
        ENUM role
        TIMESTAMP created_at
    }
    categories {
        INT id PK
        VARCHAR name UK
    }
    listings {
        INT id PK
        INT seller_id FK
        INT category_id FK
        VARCHAR title
        TEXT description
        DECIMAL price
        ENUM item_condition
        VARCHAR contact_phone
        ENUM status
        TIMESTAMP created_at
        TIMESTAMP updated_at
    }
    listing_images {
        INT id PK
        INT listing_id FK
        VARCHAR file_path UK
        TIMESTAMP created_at
    }
    favorites {
        INT user_id PK,FK
        INT listing_id PK,FK
        TIMESTAMP created_at
    }
    reports {
        INT id PK
        INT listing_id FK
        INT reporter_id FK
        VARCHAR reason
        ENUM status
        TIMESTAMP created_at
    }
    courses {
        INT id PK
        VARCHAR department
        VARCHAR semester
        VARCHAR course_code UK
        VARCHAR course_name
    }
    course_listings {
        INT course_id PK,FK
        INT listing_id PK,FK
    }
    conversations {
        INT id PK
        INT listing_id FK
        INT buyer_id FK
        INT seller_id FK
        TIMESTAMP created_at
        TIMESTAMP last_message_at
    }
    messages {
        INT id PK
        INT conversation_id FK
        INT sender_id FK
        TEXT body
        TIMESTAMP created_at
        TIMESTAMP read_at
    }
```

`favorites` and `course_listings` are junction tables for many-to-many relationships
(users ↔ listings, courses ↔ listings).

## Tables

### 1. users

| Column          | Type                 | Constraints                                                                                 |
| --------------- | -------------------- | ------------------------------------------------------------------------------------------- |
| id              | INT                  | PK, AUTO_INCREMENT                                                                          |
| name            | VARCHAR(100)         | NOT NULL                                                                                    |
| email           | VARCHAR(150)         | NOT NULL, UNIQUE                                                                            |
| password_hash   | VARCHAR(255)         | NULL (output of `password_hash()`; NULL = account created with Google, no password set yet) |
| google_id       | VARCHAR(255) ASCII   | NULL, UNIQUE (Google's account id, the `sub` of the ID token)                               |
| profile_picture | VARCHAR(500)         | NULL (Google profile photo URL, https on `*.googleusercontent.com` only)                    |
| role            | ENUM('user','admin') | NOT NULL, DEFAULT 'user'                                                                    |
| created_at      | TIMESTAMP            | NOT NULL, DEFAULT CURRENT_TIMESTAMP                                                         |

### 2. categories

| Column | Type        | Constraints        |
| ------ | ----------- | ------------------ |
| id     | INT         | PK, AUTO_INCREMENT |
| name   | VARCHAR(80) | NOT NULL, UNIQUE   |

### 3. listings

| Column         | Type                                 | Constraints                                                     |
| -------------- | ------------------------------------ | --------------------------------------------------------------- |
| id             | INT                                  | PK, AUTO_INCREMENT                                              |
| seller_id      | INT                                  | NOT NULL, FK → users.id (CASCADE)                               |
| category_id    | INT                                  | NOT NULL, FK → categories.id (RESTRICT)                         |
| title          | VARCHAR(150)                         | NOT NULL                                                        |
| description    | TEXT                                 | NOT NULL                                                        |
| price          | DECIMAL(10,2)                        | NOT NULL, CHECK price ≥ 0                                       |
| item_condition | ENUM('new','like_new','good','fair') | NOT NULL                                                        |
| contact_phone  | VARCHAR(20)                          | NULL (optional; stored as digits with an optional leading `+`)  |
| status         | ENUM('available','sold','hidden')    | NOT NULL, DEFAULT 'available'                                   |
| created_at     | TIMESTAMP                            | NOT NULL, DEFAULT CURRENT_TIMESTAMP                             |
| updated_at     | TIMESTAMP                            | NOT NULL, DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

### 4. listing_images

| Column     | Type         | Constraints                          |
| ---------- | ------------ | ------------------------------------ |
| id         | INT          | PK, AUTO_INCREMENT                   |
| listing_id | INT          | NOT NULL, FK → listings.id (CASCADE) |
| file_path  | VARCHAR(255) | NOT NULL, UNIQUE                     |
| created_at | TIMESTAMP    | NOT NULL, DEFAULT CURRENT_TIMESTAMP  |

### 5. favorites

| Column     | Type      | Constraints                             |
| ---------- | --------- | --------------------------------------- |
| user_id    | INT       | PK (part 1), FK → users.id (CASCADE)    |
| listing_id | INT       | PK (part 2), FK → listings.id (CASCADE) |
| created_at | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP     |

### 6. reports

| Column      | Type                                   | Constraints                          |
| ----------- | -------------------------------------- | ------------------------------------ |
| id          | INT                                    | PK, AUTO_INCREMENT                   |
| listing_id  | INT                                    | NOT NULL, FK → listings.id (CASCADE) |
| reporter_id | INT                                    | NOT NULL, FK → users.id (CASCADE)    |
| reason      | VARCHAR(255)                           | NOT NULL                             |
| status      | ENUM('pending','reviewed','dismissed') | NOT NULL, DEFAULT 'pending'          |
| created_at  | TIMESTAMP                              | NOT NULL, DEFAULT CURRENT_TIMESTAMP  |
|             |                                        | UNIQUE (listing_id, reporter_id)     |

### 7. courses

| Column      | Type         | Constraints                     |
| ----------- | ------------ | ------------------------------- |
| id          | INT          | PK, AUTO_INCREMENT              |
| department  | VARCHAR(100) | NOT NULL                        |
| semester    | VARCHAR(50)  | NOT NULL (format: `Semester N`) |
| course_code | VARCHAR(30)  | NOT NULL, UNIQUE                |
| course_name | VARCHAR(150) | NOT NULL                        |

### 8. course_listings

| Column     | Type | Constraints                             |
| ---------- | ---- | --------------------------------------- |
| course_id  | INT  | PK (part 1), FK → courses.id (CASCADE)  |
| listing_id | INT  | PK (part 2), FK → listings.id (CASCADE) |

### 9. conversations

| Column          | Type      | Constraints                                          |
| --------------- | --------- | ---------------------------------------------------- |
| id              | INT       | PK, AUTO_INCREMENT                                   |
| listing_id      | INT       | NOT NULL, FK → listings.id (CASCADE)                 |
| buyer_id        | INT       | NOT NULL, FK → users.id (CASCADE)                    |
| seller_id       | INT       | NOT NULL, FK → users.id (CASCADE)                    |
| created_at      | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP                  |
| last_message_at | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP (sorts the list) |
|                 |           | UNIQUE (listing_id, buyer_id)                        |

### 10. messages

| Column          | Type      | Constraints                                |
| --------------- | --------- | ------------------------------------------ |
| id              | INT       | PK, AUTO_INCREMENT                         |
| conversation_id | INT       | NOT NULL, FK → conversations.id (CASCADE)  |
| sender_id       | INT       | NOT NULL, FK → users.id (CASCADE)          |
| body            | TEXT      | NOT NULL (plain text, 1–2000 characters)   |
| created_at      | TIMESTAMP | NOT NULL, DEFAULT CURRENT_TIMESTAMP        |
| read_at         | TIMESTAMP | NULL until the other person opens the chat |

## Indexes and why they exist

| Index                                                   | Table           | Used by                                     |
| ------------------------------------------------------- | --------------- | ------------------------------------------- |
| `idx_listings_status_created (status, created_at)`      | listings        | Browse and homepage, newest available first |
| `idx_listings_category_status (category_id, status)`    | listings        | Category filter (also backs the FK)         |
| `idx_listings_status_price (status, price)`             | listings        | Min/max price filter                        |
| `idx_listings_seller (seller_id)`                       | listings        | "My listings" (also backs the FK)           |
| `ft_listings_title_description` (FULLTEXT)              | listings        | Keyword search                              |
| `idx_listing_images_listing (listing_id, id)`           | listing_images  | Images of a listing, in upload order        |
| `idx_favorites_listing (listing_id)`                    | favorites       | "Is this listing favorited?" and FK         |
| `idx_reports_status_created (status, created_at)`       | reports         | Admin queue of pending reports              |
| `idx_courses_department_semester`                       | courses         | Course search by department and semester    |
| `idx_course_listings_listing (listing_id)`              | course_listings | Courses linked to a listing                 |
| `uq_conversations_listing_buyer`                        | conversations   | One chat per buyer and listing              |
| `idx_conversations_buyer (buyer_id, last_message_at)`   | conversations   | A buyer's chats, newest first               |
| `idx_conversations_seller (seller_id, last_message_at)` | conversations   | A seller's chats, newest first              |
| `idx_messages_conversation (conversation_id, id)`       | messages        | Loading a chat and polling for new messages |

## Design decisions

1. **Integrity rules live in the database, not only in PHP.** Duplicate emails,
   favorites, reports and course links are blocked by UNIQUE or composite primary keys.
   If two requests arrive at the same moment, the database still refuses the second
   one, which a PHP "check first, then insert" step cannot guarantee.

2. **ON DELETE rules.** If a user is deleted, their listings, favorites and reports are
   deleted too (CASCADE). If a listing is deleted, its images, favorites, reports and
   course links are deleted. **A category cannot be deleted while listings use it**
   (RESTRICT), so the admin must move or remove those listings first. Uploaded image
   files on disk are not removed by the database; the application deletes them.

3. **Auto-hide after three reports needs no extra table or column.** "Flagged for
   review" means `listings.status = 'hidden'` **and** the listing has pending reports.
   The admin report queue is built from that query, so moderation needs no extra table.

4. **Strict SQL mode is required.** XAMPP's MariaDB ships with
   `sql_mode=NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (no strict mode). In that
   mode, an invalid ENUM value such as `status='deleted'` is silently stored as an empty
   string instead of raising an error (proved by the last test in `DatabaseTest.php`).
   The application's database connection therefore sets strict mode on every connection.

5. **Only reference data is seeded.** The schema seeds the 16 categories and a sample
   course catalogue. No fake users or products are inserted; listings come from real
   accounts created through the app. The sample course codes are generic examples that
   an admin can replace.

6. **Private messaging.** A conversation belongs to one listing, one buyer and one seller.
   `seller_id` is copied from the listing when the chat starts, so the privacy check is a
   simple `buyer_id = me OR seller_id = me` in every query (someone else's chat looks
   "not found"). The unique key stops duplicate chats even on a double click. Deleting a
   listing or a user deletes their conversations and messages. Messages are stored as plain
   text and escaped when shown; `read_at` gives the unread badges without an extra table.

7. **Phone numbers are optional and stored per listing**, already cleaned to digits with an
   optional leading `+`, so the value is always safe inside a `tel:` link. The Sell form
   pre-fills the number from the seller's newest listing.

## Re-running and testing

Fresh install (drops and recreates every CampusCart table, **all data is lost**):

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "SOURCE sql/schema.sql"
```

Existing database created before the messaging feature (keeps all data, safe to run twice):

```powershell
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\001-contact-and-messages.sql"
```

Tests: `vendor\bin\phpunit --filter "DatabaseTest|ConversationTest"`. Each test cleans up its own
data, so nothing is left behind.
