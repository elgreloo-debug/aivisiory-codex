-- Apply after 001 and 002. No public content CMS.
CREATE TABLE IF NOT EXISTS user_preferences (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 locale ENUM('en','uk','ru') NOT NULL DEFAULT 'en',
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_preferences_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS blog_posts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 translation_group VARCHAR(80) NOT NULL,
 locale ENUM('en','uk','ru') NOT NULL,
 slug VARCHAR(180) NOT NULL,
 title VARCHAR(255) NOT NULL,
 meta_description VARCHAR(320) NOT NULL,
 body_html MEDIUMTEXT NOT NULL,
 published_at DATETIME NULL,
 source_version VARCHAR(80) NOT NULL,
 UNIQUE KEY uq_blog_locale_slug(locale,slug),
 UNIQUE KEY uq_blog_group_locale(translation_group,locale),
 KEY idx_blog_listing(locale,published_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
