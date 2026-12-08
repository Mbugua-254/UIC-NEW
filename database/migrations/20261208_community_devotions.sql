CREATE TABLE IF NOT EXISTS community_posts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  display_name VARCHAR(80) NOT NULL,
  message_type ENUM('encouragement','bible_verse') NOT NULL,
  message_text VARCHAR(2000) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_community_posts_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_verses (
  verse_date DATE PRIMARY KEY,
  reference VARCHAR(120) NOT NULL,
  verse_text TEXT NOT NULL,
  translation VARCHAR(80) NOT NULL DEFAULT 'King James Version',
  fetched_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_devotions (
  devotion_date DATE PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  devotion_text TEXT NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_daily_devotion_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;
