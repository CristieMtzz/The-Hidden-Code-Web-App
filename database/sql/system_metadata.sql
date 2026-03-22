CREATE TABLE IF NOT EXISTS system_metadata (
    id INT PRIMARY KEY AUTO_INCREMENT,
    meta_key VARCHAR(50) UNIQUE,
    meta_value TEXT
);

INSERT INTO system_metadata (meta_key, meta_value)
VALUES ('system_signature', '5e884898da28047151d0e56f8dc6292773603d0d6aabbdd62a11ef721d1542d8')
ON DUPLICATE KEY UPDATE meta_value = '5e884898da28047151d0e56f8dc6292773603d0d6aabbdd62a11ef721d1542d8';
