CREATE TABLE IF NOT EXISTS bca_statement_closing (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    outlet_id INT NOT NULL,
    period_month CHAR(7) NOT NULL,
    closed_by VARCHAR(100) DEFAULT NULL,
    closed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bca_statement_closing_outlet_period (outlet_id, period_month),
    KEY idx_bca_statement_closing_period (period_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
