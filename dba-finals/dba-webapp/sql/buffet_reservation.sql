-- Buffet Reservation System (MySQL 8)
CREATE DATABASE IF NOT EXISTS buffet_reservation;
USE buffet_reservation;

-- Drop in reverse dependency order so the script can be re-run
DROP TABLE IF EXISTS payment;
DROP TABLE IF EXISTS purchase;
DROP TABLE IF EXISTS reservation;
DROP TABLE IF EXISTS buffet_package;
DROP TABLE IF EXISTS dining_table;
DROP TABLE IF EXISTS customer;

CREATE TABLE customer (
    customer_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    contact_number  VARCHAR(20)  NOT NULL,
    email           VARCHAR(100) UNIQUE,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE dining_table (
    table_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    table_number  VARCHAR(10) NOT NULL UNIQUE,
    capacity      TINYINT UNSIGNED NOT NULL,
    CHECK (capacity > 0)
);

CREATE TABLE buffet_package (
    package_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    package_name    VARCHAR(100) NOT NULL UNIQUE,
    description     VARCHAR(255),
    price_per_head  DECIMAL(10,2) NOT NULL,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (price_per_head >= 0)
);

CREATE TABLE reservation (
    reservation_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id      INT UNSIGNED NOT NULL,
    table_id         INT UNSIGNED NOT NULL,
    reservation_date DATE NOT NULL,
    reservation_time TIME NOT NULL,
    number_of_guests TINYINT UNSIGNED NOT NULL,
    status           ENUM('pending','confirmed','completed','cancelled')
                     NOT NULL DEFAULT 'pending',
    notes            VARCHAR(255),
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (number_of_guests > 0),
    -- lunch is 11:30 until 18:00; dinner is 18:00 through 23:30.
    -- completed and cancelled rows store NULL and do not hold the table.
    active_seating VARCHAR(6)
        GENERATED ALWAYS AS (
            CASE
                WHEN status NOT IN ('pending','confirmed') THEN NULL
                WHEN reservation_time >= '11:30:00' AND reservation_time < '18:00:00' THEN 'lunch'
                WHEN reservation_time >= '18:00:00' AND reservation_time <= '23:30:00' THEN 'dinner'
                ELSE NULL
            END
        ) STORED,
    UNIQUE KEY uq_table_seating (table_id, reservation_date, active_seating),
    CONSTRAINT fk_reservation_customer
        FOREIGN KEY (customer_id) REFERENCES customer(customer_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservation_table
        FOREIGN KEY (table_id) REFERENCES dining_table(table_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE purchase (
    purchase_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT UNSIGNED NOT NULL,
    package_id      INT UNSIGNED NOT NULL,
    quantity        SMALLINT UNSIGNED NOT NULL,          -- number of heads
    total_amount    DECIMAL(10,2) NOT NULL,              -- quantity * price_per_head
    CHECK (quantity > 0),
    CONSTRAINT fk_purchase_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_purchase_package
        FOREIGN KEY (package_id) REFERENCES buffet_package(package_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE payment (
    payment_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT UNSIGNED NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    payment_method  ENUM('cash','card','gcash','bank_transfer') NOT NULL,
    payment_date    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0),
    CONSTRAINT fk_payment_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id)
        ON UPDATE CASCADE ON DELETE CASCADE
);

-- Sample data
INSERT INTO customer (name, contact_number, email, created_at) VALUES
    ('Ana Reyes',           '09171230001', 'ana.reyes@gmail.com',           '2026-11-18 09:15:00'),
    ('Marco Villanueva',    '09181230002', 'marco.villanueva@gmail.com',    '2026-11-20 11:40:00'),
    ('Liza Gonzales',       '09191230003', 'liza.gonzales@yahoo.com',       '2026-11-19 14:05:00'),
    ('Paolo Mendoza',       '09201230004', 'paolo.mendoza@gmail.com',       '2026-11-22 16:20:00'),
    ('Camille Torres',      '09211230005', 'camille.torres@gmail.com',      '2026-11-21 10:10:00'),
    ('Rafael Cruz',         '09221230006', 'rafael.cruz@yahoo.com',         '2026-11-23 13:30:00'),
    ('Sofia Bautista',      '09231230007', 'sofia.bautista@gmail.com',      '2026-11-24 09:45:00'),
    ('Diego Ramos',         '09241230008', 'diego.ramos@gmail.com',         '2026-11-25 18:05:00'),
    ('Isabelle Navarro',    '09251230009', 'isabelle.navarro@yahoo.com',    '2026-11-26 12:15:00'),
    ('Gabriel Santos',      '09261230010', 'gabriel.santos@gmail.com',      '2026-11-28 15:50:00'),
    ('Hannah Lim',          '09271230011', 'hannah.lim@gmail.com',          '2026-11-29 11:05:00'),
    ('Nathan Garcia',       '09281230012', 'nathan.garcia@yahoo.com',       '2026-12-01 17:25:00'),
    ('Patricia Aquino',     '09291230013', 'patricia.aquino@gmail.com',     '2026-12-02 08:40:00'),
    ('Vincent Chua',        '09301230014', 'vincent.chua@gmail.com',        '2026-12-03 19:10:00'),
    ('Andrea Flores',       '09311230015', 'andrea.flores@yahoo.com',       '2026-12-04 10:55:00'),
    ('Miguel Tan',          '09321230016', 'miguel.tan@gmail.com',          '2026-12-05 13:20:00'),
    ('Bianca Dela Rosa',    '09331230017', 'bianca.delarosa@gmail.com',     '2026-12-06 16:45:00'),
    ('Carlo Pascual',       '09341230018', 'carlo.pascual@yahoo.com',       '2026-12-08 09:30:00'),
    ('Denise Ong',          '09351230019', 'denise.ong@gmail.com',          '2026-12-09 14:15:00'),
    ('Enrico Villamor',     '09361230020', 'enrico.villamor@gmail.com',     '2026-12-10 11:00:00'),
    ('Fiona Castillo',      '09371230021', 'fiona.castillo@yahoo.com',      '2026-12-11 18:35:00'),
    ('Harold Sy',           '09381230022', 'harold.sy@gmail.com',           '2026-12-10 08:20:00'),
    ('Irene Magno',         '09391230023', 'irene.magno@gmail.com',         '2026-12-12 15:10:00'),
    ('Jerome Uy',           '09401230024', 'jerome.uy@yahoo.com',           '2026-12-12 10:40:00'),
    ('Katrina Velasco',     '09411230025', 'katrina.velasco@gmail.com',     '2026-12-13 12:55:00'),
    ('Leo Fernandez',       '09421230026', 'leo.fernandez@gmail.com',       '2026-12-14 17:05:00'),
    ('Monica Gutierrez',    '09431230027', 'monica.gutierrez@yahoo.com',    '2026-12-14 09:25:00'),
    ('Oscar Domingo',       '09441230028', 'oscar.domingo@gmail.com',       '2026-12-15 13:45:00'),
    ('Pia Salazar',         '09451230029', 'pia.salazar@gmail.com',         '2026-12-15 19:20:00'),
    ('Quincy Robles',       '09461230030', 'quincy.robles@yahoo.com',       '2026-12-16 11:30:00'),
    ('Rosa Mercado',        '09471230031', 'rosa.mercado@gmail.com',        '2026-12-16 16:00:00'),
    ('Samuel Yap',          '09481230032', 'samuel.yap@gmail.com',          '2026-12-16 08:50:00'),
    ('Teresa Abad',         '09491230033', 'teresa.abad@yahoo.com',         '2026-12-17 10:15:00'),
    ('Ulysses Co',          '09501230034', 'ulysses.co@gmail.com',          '2026-12-17 11:40:00'),
    ('Vanessa Pineda',      '09511230035', 'vanessa.pineda@gmail.com',      '2026-12-17 13:05:00'),
    ('William Go',          '09521230036', 'william.go@yahoo.com',          '2026-12-17 14:25:00'),
    ('Xenia Marquez',       '09531230037', 'xenia.marquez@gmail.com',       '2026-12-17 15:50:00'),
    ('Ysabel Rivera',       '09541230038', 'ysabel.rivera@gmail.com',       '2026-11-27 10:05:00'),
    ('Zachary De Leon',     '09551230039', 'zachary.deleon@gmail.com',      '2026-12-02 18:15:00');

INSERT INTO dining_table (table_number, capacity) VALUES
    ('T4-01', 4), ('T4-02', 4), ('T4-03', 4), ('T4-04', 4),
    ('T4-05', 4), ('T4-06', 4), ('T4-07', 4), ('T4-08', 4),
    ('T6-01', 6), ('T6-02', 6), ('T6-03', 6),
    ('T6-04', 6), ('T6-05', 6), ('T6-06', 6),
    ('T10-01', 10), ('T10-02', 10), ('T10-03', 10), ('T10-04', 10),
    ('T14-01', 14), ('T14-02', 14);

INSERT INTO buffet_package (package_name, description, price_per_head) VALUES
    ('Lunch Buffet',  'Weekday lunch, unlimited',    499.00),
    ('Dinner Buffet', 'Dinner with premium dishes',  799.00);

-- 45 bookings. Six guests (1, 5, 10, 16, 22, 28) each have a second visit.
-- Lunch uses package 1 (499). Dinner uses package 2 (799). Quantity equals guests.
INSERT INTO reservation (customer_id, table_id, reservation_date, reservation_time, number_of_guests, status, notes, created_at) VALUES
    (1,  9,  '2026-12-02', '18:00:00', 5,  'completed', 'Anniversary dinner',          '2026-11-18 09:20:00'),
    (2,  1,  '2026-11-28', '12:00:00', 3,  'completed', NULL,                          '2026-11-20 11:45:00'),
    (3,  15, '2026-11-29', '18:30:00', 8,  'completed', 'Birthday celebration',        '2026-11-19 14:10:00'),
    (4,  10, '2026-11-29', '12:30:00', 4,  'completed', NULL,                          '2026-11-22 16:25:00'),
    (5,  2,  '2026-12-06', '19:00:00', 2,  'completed', NULL,                          '2026-11-21 10:15:00'),
    (6,  19, '2026-11-30', '12:00:00', 12, 'completed', 'Company lunch',               '2026-11-23 13:35:00'),
    (7,  3,  '2026-12-01', '11:30:00', 4,  'completed', NULL,                          '2026-11-24 09:50:00'),
    (8,  11, '2026-12-02', '18:00:00', 6,  'completed', 'Date night',                  '2026-11-25 18:10:00'),
    (9,  16, '2026-12-03', '12:00:00', 7,  'completed', NULL,                          '2026-11-26 12:20:00'),
    (10, 4,  '2026-12-05', '17:30:00', 3,  'completed', NULL,                          '2026-11-28 15:55:00'),
    (11, 12, '2026-12-06', '12:30:00', 5,  'completed', NULL,                          '2026-11-29 11:10:00'),
    (12, 20, '2026-12-07', '18:30:00', 10, 'completed', 'Family reunion',              '2026-12-01 17:30:00'),
    (13, 5,  '2026-12-08', '11:30:00', 2,  'completed', NULL,                          '2026-12-02 08:45:00'),
    (14, 13, '2026-12-10', '19:00:00', 6,  'completed', NULL,                          '2026-12-03 19:15:00'),
    (15, 17, '2026-12-12', '12:00:00', 9,  'completed', 'Office outing',               '2026-12-04 11:00:00'),
    (16, 6,  '2026-12-13', '18:00:00', 4,  'completed', NULL,                          '2026-12-05 13:25:00'),
    (17, 14, '2026-12-14', '12:30:00', 4,  'completed', NULL,                          '2026-12-06 16:50:00'),
    (18, 7,  '2026-12-16', '17:30:00', 2,  'completed', NULL,                          '2026-12-08 09:35:00'),
    (19, 8,  '2026-12-17', '11:30:00', 4,  'confirmed', 'High chair requested',        '2026-12-09 14:20:00'),
    (20, 9,  '2026-12-17', '12:00:00', 5,  'confirmed', NULL,                          '2026-12-10 11:05:00'),
    (21, 15, '2026-12-17', '18:00:00', 8,  'confirmed', 'Birthday cake after 8',       '2026-12-11 18:40:00'),
    (22, 1,  '2026-12-17', '18:30:00', 3,  'confirmed', NULL,                          '2026-12-10 08:25:00'),
    (23, 19, '2026-12-17', '19:00:00', 11, 'confirmed', NULL,                          '2026-12-12 15:15:00'),
    (24, 2,  '2026-12-18', '12:00:00', 4,  'confirmed', NULL,                          '2026-12-12 10:45:00'),
    (25, 10, '2026-12-19', '18:00:00', 6,  'confirmed', 'Anniversary',                 '2026-12-13 13:00:00'),
    (26, 16, '2026-12-20', '12:30:00', 8,  'confirmed', NULL,                          '2026-12-14 17:10:00'),
    (27, 3,  '2026-12-21', '17:30:00', 2,  'confirmed', NULL,                          '2026-12-14 09:30:00'),
    (28, 11, '2026-12-23', '19:00:00', 5,  'confirmed', 'Christmas dinner with family','2026-12-15 13:50:00'),
    (29, 20, '2026-12-24', '18:00:00', 14, 'confirmed', 'Noche Buena',                 '2026-12-15 19:25:00'),
    (30, 4,  '2026-12-26', '12:00:00', 3,  'confirmed', NULL,                          '2026-12-16 11:35:00'),
    (31, 12, '2026-12-28', '18:30:00', 4,  'confirmed', NULL,                          '2026-12-16 16:05:00'),
    (32, 5,  '2026-12-19', '11:30:00', 2,  'cancelled', NULL,                          '2026-12-16 08:55:00'),
    (33, 17, '2026-12-22', '18:00:00', 6,  'pending',   'Window seat if possible',     '2026-12-17 10:20:00'),
    (34, 6,  '2026-12-25', '12:00:00', 4,  'cancelled', 'Christmas lunch',             '2026-12-17 11:45:00'),
    (35, 13, '2026-12-27', '17:30:00', 5,  'pending',   NULL,                          '2026-12-17 13:10:00'),
    (36, 18, '2026-12-29', '12:30:00', 10, 'pending',   NULL,                          '2026-12-17 14:30:00'),
    (37, 7,  '2026-12-30', '19:00:00', 3,  'pending',   NULL,                          '2026-12-17 15:55:00'),
    (38, 14, '2026-12-04', '18:00:00', 6,  'cancelled', NULL,                          '2026-11-27 10:10:00'),
    (39, 8,  '2026-12-09', '12:00:00', 4,  'cancelled', NULL,                          '2026-12-02 18:20:00'),
    (1,  10, '2026-12-22', '18:30:00', 4,  'confirmed', 'Return visit',                '2026-12-08 12:00:00'),
    (5,  2,  '2026-12-26', '12:30:00', 2,  'confirmed', NULL,                          '2026-12-06 09:40:00'),
    (10, 15, '2026-12-31', '19:00:00', 7,  'confirmed', 'New Year dinner',             '2026-12-14 16:20:00'),
    (16, 9,  '2026-12-27', '18:00:00', 6,  'confirmed', NULL,                          '2026-12-16 10:00:00'),
    (22, 3,  '2026-12-20', '12:00:00', 4,  'confirmed', NULL,                          '2026-12-16 14:10:00'),
    (28, 19, '2026-12-30', '18:00:00', 8,  'confirmed', NULL,                          '2026-12-17 11:25:00');

INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES
    (1,  2, 5,  3995.00),
    (2,  1, 3,  1497.00),
    (3,  2, 8,  6392.00),
    (4,  1, 4,  1996.00),
    (5,  2, 2,  1598.00),
    (6,  1, 12, 5988.00),
    (7,  1, 4,  1996.00),
    (8,  2, 6,  4794.00),
    (9,  1, 7,  3493.00),
    (10, 2, 3,  2397.00),
    (11, 1, 5,  2495.00),
    (12, 2, 10, 7990.00),
    (13, 1, 2,  998.00),
    (14, 2, 6,  4794.00),
    (15, 1, 9,  4491.00),
    (16, 2, 4,  3196.00),
    (17, 1, 4,  1996.00),
    (18, 2, 2,  1598.00),
    (19, 1, 4,  1996.00),
    (20, 1, 5,  2495.00),
    (21, 2, 8,  6392.00),
    (22, 2, 3,  2397.00),
    (23, 2, 11, 8789.00),
    (24, 1, 4,  1996.00),
    (25, 2, 6,  4794.00),
    (26, 1, 8,  3992.00),
    (27, 2, 2,  1598.00),
    (28, 2, 5,  3995.00),
    (29, 2, 14, 11186.00),
    (30, 1, 3,  1497.00),
    (31, 2, 4,  3196.00),
    (32, 1, 2,  998.00),
    (33, 2, 6,  4794.00),
    (34, 1, 4,  1996.00),
    (35, 2, 5,  3995.00),
    (36, 1, 10, 4990.00),
    (37, 2, 3,  2397.00),
    (38, 2, 6,  4794.00),
    (39, 1, 4,  1996.00),
    (40, 2, 4,  3196.00),
    (41, 1, 2,  998.00),
    (42, 2, 7,  5593.00),
    (43, 2, 6,  4794.00),
    (44, 1, 4,  1996.00),
    (45, 2, 8,  6392.00);

INSERT INTO payment (reservation_id, amount, payment_method, payment_date) VALUES
    (1,  1000.00, 'gcash',         '2026-11-20 14:30:00'),
    (1,  2995.00, 'cash',          '2026-12-02 17:40:00'),
    (2,  1497.00, 'cash',          '2026-11-28 12:10:00'),
    (3,  2000.00, 'card',          '2026-11-22 11:00:00'),
    (3,  4392.00, 'gcash',         '2026-11-29 18:20:00'),
    (4,  1996.00, 'gcash',         '2026-11-29 12:40:00'),
    (5,  500.00,  'bank_transfer', '2026-11-25 09:15:00'),
    (5,  1098.00, 'cash',          '2026-12-06 18:50:00'),
    (6,  5988.00, 'bank_transfer', '2026-11-30 11:20:00'),
    (7,  996.00,  'card',          '2026-11-28 16:00:00'),
    (7,  1000.00, 'cash',          '2026-12-01 11:20:00'),
    (8,  4794.00, 'card',          '2026-12-02 17:45:00'),
    (9,  1500.00, 'gcash',         '2026-12-01 13:10:00'),
    (9,  1993.00, 'cash',          '2026-12-03 12:05:00'),
    (10, 2397.00, 'gcash',         '2026-12-05 17:20:00'),
    (11, 1000.00, 'cash',          '2026-12-04 10:30:00'),
    (11, 1495.00, 'card',          '2026-12-06 12:25:00'),
    (12, 7990.00, 'bank_transfer', '2026-12-07 18:00:00'),
    (13, 498.00,  'gcash',         '2026-12-06 15:40:00'),
    (13, 500.00,  'cash',          '2026-12-08 11:25:00'),
    (14, 4794.00, 'card',          '2026-12-10 18:50:00'),
    (15, 2000.00, 'bank_transfer', '2026-12-08 09:00:00'),
    (15, 2491.00, 'gcash',         '2026-12-12 11:50:00'),
    (16, 3196.00, 'cash',          '2026-12-13 17:55:00'),
    (17, 996.00,  'card',          '2026-12-12 14:15:00'),
    (17, 1000.00, 'cash',          '2026-12-14 12:20:00'),
    (18, 1598.00, 'gcash',         '2026-12-16 17:15:00'),
    (19, 1000.00, 'gcash',         '2026-12-10 13:00:00'),
    (20, 2495.00, 'cash',          '2026-12-17 11:45:00'),
    (21, 3000.00, 'card',          '2026-12-17 09:30:00'),
    (22, 2397.00, 'gcash',         '2026-12-15 16:10:00'),
    (23, 2000.00, 'bank_transfer', '2026-12-17 10:20:00'),
    (24, 800.00,  'gcash',         '2026-12-15 11:00:00'),
    (25, 2000.00, 'card',          '2026-12-16 14:40:00'),
    (26, 1996.00, 'bank_transfer', '2026-12-17 15:05:00'),
    (27, 500.00,  'cash',          '2026-12-16 09:50:00'),
    (28, 2000.00, 'gcash',         '2026-12-17 16:30:00'),
    (29, 3000.00, 'bank_transfer', '2026-12-17 18:10:00'),
    (30, 500.00,  'card',          '2026-12-17 12:15:00'),
    (31, 1598.00, 'cash',          '2026-12-17 13:40:00'),
    (34, 500.00,  'bank_transfer', '2026-12-17 08:40:00'),
    (33, 1000.00, 'gcash',         '2026-12-17 10:35:00'),
    (35, 500.00,  'cash',          '2026-12-17 13:20:00'),
    (37, 800.00,  'card',          '2026-12-17 16:00:00'),
    (41, 500.00,  'gcash',         '2026-12-17 09:10:00'),
    (42, 2000.00, 'gcash',         '2026-12-17 09:50:00'),
    (38, 1000.00, 'gcash',         '2026-12-01 09:45:00'),
    (40, 1500.00, 'card',          '2026-12-10 15:30:00'),
    (43, 1500.00, 'gcash',         '2026-12-16 10:15:00'),
    (44, 996.00,  'card',          '2026-12-17 11:00:00'),
    (45, 2000.00, 'bank_transfer', '2026-12-17 11:40:00');

-- Example: reservation summary with total paid and balance
SELECT r.reservation_id, c.name, t.table_number, r.reservation_date, r.reservation_time,
       p.total_amount,
       COALESCE(SUM(pay.amount), 0) AS paid,
       p.total_amount - COALESCE(SUM(pay.amount), 0) AS balance
FROM reservation r
JOIN customer c       ON c.customer_id = r.customer_id
JOIN dining_table t   ON t.table_id = r.table_id
JOIN purchase p       ON p.reservation_id = r.reservation_id
LEFT JOIN payment pay ON pay.reservation_id = r.reservation_id
GROUP BY r.reservation_id, c.name, t.table_number, r.reservation_date,
         r.reservation_time, p.total_amount;
