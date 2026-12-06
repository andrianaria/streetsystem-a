CREATE TABLE outlet (
    id INT PRIMARY KEY, name VARCHAR(100), status VARCHAR(15)
);
INSERT INTO outlet VALUES (7, 'SyntheticOutletA', 'ACTIVE'),
    (56, 'SyntheticOutletB', 'ACTIVE'), (57, 'Fixture Closed', 'INACTIVE');
ALTER TABLE outlet ADD sync_id INT NOT NULL DEFAULT 0;
UPDATE outlet SET sync_id = id;

CREATE TABLE category (
    category_id INT PRIMARY KEY, category_name VARCHAR(100), type VARCHAR(10),
    remarks VARCHAR(100), is_active TINYINT DEFAULT 1
);
INSERT INTO category VALUES (1, 'OMZET', 'INCOME', '', 1),
    (2, 'OPERASIONAL', 'EXPENSE', '', 1), (3, 'GAJI', 'EXPENSE', 'GAJI', 1);

CREATE TABLE payment (payment_id INT PRIMARY KEY, payment_name VARCHAR(100), active TINYINT);
INSERT INTO payment VALUES (1, 'CASH', 1), (2, 'DEBIT BCA', 1), (11, 'GrabFood', 1);

CREATE TABLE cash_flow_header (
    header_id INT AUTO_INCREMENT PRIMARY KEY, outlet_id INT, cash_date DATE,
    cash_beginning DECIMAL(18,2), cash_end DECIMAL(18,2), status VARCHAR(30),
    json_income TEXT, json_expense TEXT, created_by VARCHAR(100), created_date DATETIME
) ENGINE=InnoDB;

CREATE TABLE cash_flow_daily (
    cash_id INT AUTO_INCREMENT PRIMARY KEY, header_id INT, cash_date DATE, outlet_id INT,
    category_id INT, payment_id INT, ref_no VARCHAR(255), sub_amount DECIMAL(18,2),
    tax DECIMAL(18,2), service_charge DECIMAL(18,2), amount DECIMAL(18,2),
    remarks TEXT, created_by VARCHAR(100), created_date DATETIME, last_modified_by VARCHAR(100),
    last_modified_date DATETIME, unpaid TINYINT DEFAULT 0, is_bca_mutation TINYINT DEFAULT 0,
    CONSTRAINT fixture_nonnegative CHECK (amount >= 0)
) ENGINE=InnoDB;

CREATE TABLE cash_count (
    cash_count_id INT AUTO_INCREMENT PRIMARY KEY, header_id INT, cash_count_date DATE,
    cash_count_total DECIMAL(18,2), cash_diff DECIMAL(18,2), cash_taken DECIMAL(18,2),
    json_cashcount TEXT, taken_by VARCHAR(100), reason TEXT, created_by VARCHAR(100),
    created_date DATETIME, cash_put DECIMAL(18,2), put_by VARCHAR(100)
) ENGINE=InnoDB;

CREATE TABLE spoil_list (header_id INT) ENGINE=InnoDB;

CREATE TABLE ingredient_general (ingredient_id INT PRIMARY KEY);
INSERT INTO ingredient_general VALUES (1);

CREATE TABLE stock_list (
    id INT AUTO_INCREMENT PRIMARY KEY, header_id INT NOT NULL, ingredient_id INT NOT NULL,
    measurement DOUBLE, remarks TEXT, created_by VARCHAR(100), created_date DATETIME,
    updated_by VARCHAR(100), updated_date DATETIME, outlet_id INT, stock_date DATE, stock_cost DOUBLE,
    FOREIGN KEY (header_id) REFERENCES cash_flow_header(header_id),
    FOREIGN KEY (ingredient_id) REFERENCES ingredient_general(ingredient_id)
) ENGINE=InnoDB;

ALTER TABLE category ADD is_fee TINYINT NOT NULL DEFAULT 0;
INSERT INTO category (category_id, category_name, type, remarks, is_fee)
VALUES (4, 'FEE (GRAB)', 'EXPENSE', '', 1), (6, 'BAHAN BAKU', 'EXPENSE', '', 0);

INSERT INTO cash_flow_header (outlet_id, cash_date) VALUES (7, '2026-08-20');
INSERT INTO cash_flow_daily
    (header_id, cash_date, outlet_id, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount)
VALUES (LAST_INSERT_ID(), '2026-08-20', 7, 1, 11, 'POS GrabFood', 100000, 10000, 5000, 110000),
    (0, '2026-08-20', 7, 4, 1, 'Fee GrabFood', 0, 0, 0, 10000),
    (0, '2026-08-20', 7, 2, 1, 'Operasional manual', 0, 0, 0, 8000);

INSERT INTO cash_flow_daily
    (header_id, cash_date, outlet_id, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount)
VALUES
    (0, '2026-09-30', 7, 1, 1, 'September POS', 51000, 6000, 3000, 60000),
    (0, '2026-10-31', 7, 1, 1, 'October POS', 95000, 10000, 5000, 110000),
    (0, '2026-10-28', 7, 3, 1, 'SO-FHR/2026/X/001 - Ingredients', 0, 0, 0, 2000),
    (0, '2026-10-28', 7, 3, 1, 'SO-FHR/2026/X/002 - Ingredients', 0, 0, 0, 9000),
    (0, '2026-10-31', 7, 3, 1, 'Bahan baku manual', 0, 0, 0, 7000),
    (0, '2026-10-31', 7, 6, 1, 'Pembelian bahan baku fixture', 0, 0, 0, 100000);

CREATE DATABASE rollrock_franchisor;
GRANT SELECT ON rollrock_franchisor.* TO 'fixture'@'%';
CREATE TABLE rollrock_franchisor.sales_order (
    code VARCHAR(80) PRIMARY KEY, ordered_at DATETIME,
    subtotal_nett DECIMAL(18,2), total_bill DECIMAL(18,2), shipping_charges DECIMAL(18,2),
    payment_status VARCHAR(20), order_status VARCHAR(20)
);
INSERT INTO rollrock_franchisor.sales_order VALUES
    ('SO-SEPT-1', '2026-09-05 12:00:00', 100000, 110000, 10000, 'finished', 'finished'),
    ('SO-SEPT-4', '2026-09-30 19:00:00', NULL, 201000, 1000, 'finished', 'finished'),
    ('SO-OCT-1', '2026-10-02 12:00:00', 200000, 210000, 10000, 'finished', 'finished'),
    ('SO-OCT-4', '2026-10-31 23:59:59', 400000, 410000, 10000, 'finished', 'finished'),
    ('SO-FHR/2026/X/001', '2026-10-28 19:00:00', 2000, 2000, 0, 'pending', 'finished'),
    ('SO-FHR/2026/X/002', '2026-10-28 19:00:00', 9000, 9000, 0, 'finished', 'cancelled');

CREATE TABLE rollrock_franchisor.purchase_order (
    id INT AUTO_INCREMENT PRIMARY KEY, ordered_at DATETIME,
    total_bill DECIMAL(18,2), document_status VARCHAR(20)
);
INSERT INTO rollrock_franchisor.purchase_order (ordered_at, total_bill, document_status) VALUES
    ('2026-10-02 10:00:00', 36000, 'finished'),
    ('2026-10-31 23:59:59', 204000, 'finished'),
    ('2026-10-30 10:00:00', 99999, 'void');
