CREATE TABLE IF NOT EXISTS outlet_flowee_config (
    outlet_id INT NOT NULL PRIMARY KEY,
    api_base_url VARCHAR(255) NOT NULL DEFAULT '',
    api_key TEXT NULL,
    petty_cash_account_code VARCHAR(64) NULL,
    grab_fee_account_code VARCHAR(64) NULL,
    petty_cash_category_source VARCHAR(64) NOT NULL DEFAULT 'operational',
    grab_fee_category_source VARCHAR(64) NOT NULL DEFAULT 'operational',
    petty_cash_payment_source VARCHAR(64) NOT NULL DEFAULT 'petty_cash',
    grab_fee_payment_source VARCHAR(64) NOT NULL DEFAULT 'grab',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by VARCHAR(100) NULL,
    created_at DATETIME NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL
);

CREATE TABLE IF NOT EXISTS flowee_expense_send_log (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT NOT NULL,
    period VARCHAR(7) NOT NULL,
    flowee_type VARCHAR(32) NOT NULL,
    external_id VARCHAR(100) NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0,
    account_code VARCHAR(64) NULL,
    request_payload MEDIUMTEXT NULL,
    response_code INT NULL,
    response_body MEDIUMTEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    message VARCHAR(255) NULL,
    sent_by VARCHAR(100) NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NULL,
    UNIQUE KEY uq_flowee_external_id (external_id),
    KEY idx_flowee_outlet_period (outlet_id, period, flowee_type)
);

CREATE TABLE IF NOT EXISTS outlet_flowee_category_account (
    outlet_id INT NOT NULL,
    category_id INT NOT NULL,
    account_code VARCHAR(64) NOT NULL,
    created_by VARCHAR(100) NULL,
    created_at DATETIME NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (outlet_id, category_id),
    KEY idx_flowee_category_account_category (category_id)
);
