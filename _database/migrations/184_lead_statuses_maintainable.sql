CREATE TABLE IF NOT EXISTS lead_statuses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_closed TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES
('open','Offen',10,0,1,NOW(),NOW()),
('planned','Geplant',20,0,1,NOW(),NOW()),
('waiting_customer','Warte auf Kunde',25,0,1,NOW(),NOW()),
('completed','Erledigt',30,1,1,NOW(),NOW()),
('cancelled','Abgesagt',40,1,1,NOW(),NOW()),
('no_response','Keine Rückmeldung',50,0,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE code=code;
