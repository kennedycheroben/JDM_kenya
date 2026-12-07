-- JDM Kenya YouTube video library. Apply manually during deployment.
CREATE TABLE IF NOT EXISTS video_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_video_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS videos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    description TEXT NULL,
    youtube_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    youtube_url VARCHAR(500) NOT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    display_order INT NOT NULL DEFAULT 0,
    view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_videos_slug (slug),
    UNIQUE KEY uq_videos_youtube_id (youtube_id),
    KEY idx_videos_public_order (is_published, published_at, id),
    KEY idx_videos_featured (is_published, is_featured, published_at),
    KEY idx_videos_category (category_id, is_published, published_at),
    CONSTRAINT fk_videos_category FOREIGN KEY (category_id) REFERENCES video_categories(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_videos_creator FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO video_categories (name, slug) VALUES
('Sermons','sermons'),('Bible Study','bible-study'),('Evangelism','evangelism'),
('Discipleship','discipleship'),('Events','events'),('Testimonies','testimonies'),
('Worship','worship'),('Other','other');
