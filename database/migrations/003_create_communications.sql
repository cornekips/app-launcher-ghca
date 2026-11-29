CREATE TABLE IF NOT EXISTS communications (
    id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    banner_image_path VARCHAR(255) NULL,
    banner_alt_text VARCHAR(255) NULL,
    banner_link_url VARCHAR(2048) NULL,
    html_content MEDIUMTEXT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_comms_updated_by FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO communications (id, html_content)
    VALUES (1, '<p>Welcome to GHCA Platforms.</p>')
    ON DUPLICATE KEY UPDATE id = id;
