-- Run ONCE in phpMyAdmin (SQL tab) when installing the project

CREATE TABLE IF NOT EXISTS lecture_folders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  lecturer_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add folder_id to lectures if missing
SET @col_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'lectures'
    AND COLUMN_NAME = 'folder_id'
);

SET @sql := IF(@col_exists = 0,
  'ALTER TABLE lectures ADD COLUMN folder_id INT NULL DEFAULT NULL',
  'SELECT \"folder_id already exists\"'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS folder_views (
  id INT AUTO_INCREMENT PRIMARY KEY,
  folder_id INT NOT NULL,
  student_id INT NOT NULL,
  last_viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_view (folder_id, student_id),
  FOREIGN KEY (folder_id) REFERENCES lecture_folders(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;