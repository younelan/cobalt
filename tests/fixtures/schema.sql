CREATE TABLE customers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(190) NOT NULL,
    name VARCHAR(120) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    profile JSON DEFAULT NULL,
    avatar BLOB DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
    customer_id INT UNSIGNED NOT NULL,
    order_no VARCHAR(40) NOT NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT '0.00',
    status ENUM('draft','paid','cancelled') NOT NULL DEFAULT 'draft',
    note TEXT,
    PRIMARY KEY (customer_id, order_no),
    KEY idx_status (status),
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
