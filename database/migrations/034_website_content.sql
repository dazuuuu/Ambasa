CREATE TABLE IF NOT EXISTS website_content (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('home','services','blog') NOT NULL,
    title VARCHAR(150) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    image_path VARCHAR(160) NULL,
    price DECIMAL(10,2) NULL,
    published_at DATETIME NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX website_public (kind, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO website_content (id, kind, title, body, published_at)
VALUES (1, 'home', 'Your Journey of Exploration Begins Here!',
    'Experience the comfort of Kenya’s open road as you travel the Nairobi–Marsabit–Moyale corridor with Ambasa Liner — reliable coaches, friendly crew, every single day.', NOW())
ON DUPLICATE KEY UPDATE id = id;
