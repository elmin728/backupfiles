-- ReadVerse Database Schema (MySQL / MariaDB)
CREATE DATABASE IF NOT EXISTS readverse_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE readverse_db;

-- 1. Subscription Plans
CREATE TABLE IF NOT EXISTS plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    slug VARCHAR(30) NOT NULL UNIQUE,
    price_monthly DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    has_full_audiobook TINYINT(1) NOT NULL DEFAULT 0,
    has_karaoke_sync TINYINT(1) NOT NULL DEFAULT 0,
    has_ambient_mixer TINYINT(1) NOT NULL DEFAULT 0,
    has_dynamic_music TINYINT(1) NOT NULL DEFAULT 0,
    has_vocabulary_bank TINYINT(1) NOT NULL DEFAULT 0,
    has_parallel_reader TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plans (id, name, slug, price_monthly, has_full_audiobook, has_karaoke_sync, has_ambient_mixer, has_dynamic_music, has_vocabulary_bank, has_parallel_reader)
VALUES
    (1, 'Free', 'free', 0.00, 0, 0, 0, 0, 0, 0),
    (2, 'Premium', 'premium', 4.99, 1, 0, 1, 0, 1, 0),
    (3, 'Ultra', 'ultra', 9.99, 1, 1, 1, 1, 1, 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    price_monthly = VALUES(price_monthly),
    has_full_audiobook = VALUES(has_full_audiobook),
    has_karaoke_sync = VALUES(has_karaoke_sync),
    has_ambient_mixer = VALUES(has_ambient_mixer),
    has_dynamic_music = VALUES(has_dynamic_music),
    has_vocabulary_bank = VALUES(has_vocabulary_bank),
    has_parallel_reader = VALUES(has_parallel_reader);

-- 2. Users
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NULL,
    oauth_provider VARCHAR(30) NOT NULL DEFAULT 'local',
    oauth_id VARCHAR(120) NULL,
    active_plan_id INT UNSIGNED NOT NULL DEFAULT 1,
    theme_name VARCHAR(40) NOT NULL DEFAULT 'nordic-frost',
    avatar_key VARCHAR(255) NOT NULL DEFAULT 'book',
    color_mode ENUM('light', 'night') NOT NULL DEFAULT 'light',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_plan FOREIGN KEY (active_plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Subscriptions History
CREATE TABLE IF NOT EXISTS subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    status ENUM('active', 'canceled', 'expired') NOT NULL DEFAULT 'active',
    starts_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ends_at DATETIME NULL,
    CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Books Catalog
CREATE TABLE IF NOT EXISTS books (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    open_library_key VARCHAR(64) NOT NULL UNIQUE,
    isbn VARCHAR(20) NULL,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL DEFAULT 'Unknown Author',
    genre VARCHAR(100) NOT NULL DEFAULT 'Fiction',
    publish_year INT NULL,
    page_count INT NOT NULL DEFAULT 250,
    cover_url VARCHAR(500) NULL,
    description TEXT NULL,
    sample_excerpt TEXT NULL,
    is_curated TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_books_isbn (isbn),
    INDEX idx_books_genre (genre),
    INDEX idx_books_curated (is_curated),
    FULLTEXT KEY ft_books_search (title, author, genre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. User Shelves (TBR, Reading, Finished)
CREATE TABLE IF NOT EXISTS user_shelves (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    status ENUM('tbr', 'reading', 'finished') NOT NULL DEFAULT 'tbr',
    current_page INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_book (user_id, book_id),
    CONSTRAINT fk_shelf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_shelf_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. All-Time Top 3 Favorites
CREATE TABLE IF NOT EXISTS user_favorites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    rank_position TINYINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_rank (user_id, rank_position),
    UNIQUE KEY uq_user_fav_book (user_id, book_id),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fav_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Reading Logs (Monthly Pace & Analytics)
CREATE TABLE IF NOT EXISTS reading_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    pages_read INT NOT NULL DEFAULT 0,
    log_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_logs_user_date (user_id, log_date),
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_log_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Book Quotes / Highlights
CREATE TABLE IF NOT EXISTS book_quotes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    page_number INT NOT NULL DEFAULT 1,
    quote_text TEXT NOT NULL,
    highlight_color VARCHAR(20) NOT NULL DEFAULT '#fde047',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_quote_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_quote_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Personal Vocabulary Bank
CREATE TABLE IF NOT EXISTS user_vocabulary (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NULL,
    word VARCHAR(100) NOT NULL,
    translation VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_word (user_id, word),
    CONSTRAINT fk_vocab_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_vocab_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Friendships
CREATE TABLE IF NOT EXISTS friendships (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'accepted', 'dismissed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_friend_pair (sender_id, receiver_id),
    CONSTRAINT fk_fr_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fr_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Friend Chat Messages & Direct Book Recommendations
CREATE TABLE IF NOT EXISTS friend_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    recommended_book_id INT UNSIGNED NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_msg_pair (sender_id, receiver_id),
    CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_book FOREIGN KEY (recommended_book_id) REFERENCES books(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Book Reviews & Ratings
CREATE TABLE IF NOT EXISTS book_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    reviewer_name VARCHAR(80) NOT NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    review_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reviews_book (book_id),
    CONSTRAINT fk_rev_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
