-- Created automatically by notify.php, but you can also run it manually in phpMyAdmin (database: voltes_v)

CREATE TABLE IF NOT EXISTS notification_recipients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  whatsapp_number VARCHAR(20) DEFAULT NULL,   -- 639171234567 (no +)
  viber_id VARCHAR(100) DEFAULT NULL,         -- filled in automatically by viber_webhook.php
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_viber (viber_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notification_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  channel VARCHAR(20),
  recipient VARCHAR(120),
  ok TINYINT(1),
  response TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Example: add a WhatsApp recipient
-- INSERT INTO notification_recipients (name, whatsapp_number) VALUES ('Cherry Bundalian', '639171234567');
