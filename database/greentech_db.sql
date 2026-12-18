-- =============================================================
--  GREENTECH — Farm-to-Table Platform Database
--  DBMS: MySQL / MariaDB (XAMPP)
--  Normalized to 3NF. Run this whole file in phpMyAdmin (SQL tab)
--  or: mysql -u root < greentech_db.sql
-- =============================================================

DROP DATABASE IF EXISTS greentech_db;
CREATE DATABASE greentech_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE greentech_db;

-- -------------------------------------------------------------
-- 1. USERS  (supertype: every account, Customer or Farmer)
-- -------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role           ENUM('Customer','Farmer') NOT NULL,
  full_name      VARCHAR(100)  NOT NULL,
  email          VARCHAR(150)  NOT NULL,
  phone          VARCHAR(20)   NOT NULL,
  location       VARCHAR(150)  NOT NULL,           -- "City, Province"
  password_hash  VARCHAR(255)  NOT NULL,           -- PHP password_hash() (bcrypt)
  photo          VARCHAR(255)  NULL,               -- path to image file
  status         ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_users_email UNIQUE (email)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 2. FARMER_PROFILES  (subtype of users, 1:1 — only Farmers)
-- -------------------------------------------------------------
CREATE TABLE farmer_profiles (
  farmer_id    INT UNSIGNED PRIMARY KEY,
  bio          TEXT NOT NULL,
  joined_date  DATE NOT NULL,
  CONSTRAINT fk_fp_user FOREIGN KEY (farmer_id) REFERENCES users(user_id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 3. PAY_ACCOUNTS  (a farmer can have many: GCash, Landbank)
--    Full number is never stored — only last 4 digits + a hash.
-- -------------------------------------------------------------
CREATE TABLE pay_accounts (
  pay_account_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  farmer_id       INT UNSIGNED NOT NULL,
  provider        ENUM('GCash','Landbank') NOT NULL,
  account_last4   CHAR(4)      NOT NULL,
  account_hash    VARCHAR(255) NOT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_farmer FOREIGN KEY (farmer_id) REFERENCES farmer_profiles(farmer_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT uq_pay_provider UNIQUE (farmer_id, provider)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 4. CATEGORIES  (lookup table)
-- -------------------------------------------------------------
CREATE TABLE categories (
  category_id  TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(50) NOT NULL,
  CONSTRAINT uq_category_name UNIQUE (name)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 5. PRODUCTS  (each posted by one farmer, in one category)
--    is_active = 0 means "deleted" (soft delete) so past orders
--    still point to a real product row.
-- -------------------------------------------------------------
CREATE TABLE products (
  product_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  farmer_id    INT UNSIGNED NOT NULL,
  category_id  TINYINT UNSIGNED NOT NULL,
  name         VARCHAR(100)  NOT NULL,
  tag          ENUM('Fresh','Eco Product','Ugly Produce') NOT NULL DEFAULT 'Fresh',
  price        DECIMAL(10,2) NOT NULL,
  old_price    DECIMAL(10,2) NULL,                 -- set when discounted
  unit         VARCHAR(20)   NOT NULL,             -- kg, bundle, pack…
  stock        INT UNSIGNED  NOT NULL DEFAULT 0,
  description  TEXT          NOT NULL,
  photo        VARCHAR(255)  NULL,
  is_active    TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prod_farmer   FOREIGN KEY (farmer_id)   REFERENCES farmer_profiles(farmer_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_prod_category FOREIGN KEY (category_id) REFERENCES categories(category_id)
    ON UPDATE CASCADE,
  CONSTRAINT chk_price     CHECK (price > 0),
  CONSTRAINT chk_old_price CHECK (old_price IS NULL OR old_price > price),
  INDEX idx_prod_category (category_id),
  INDEX idx_prod_farmer (farmer_id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 6. CART_ITEMS  (saved cart per user — composite key)
-- -------------------------------------------------------------
CREATE TABLE cart_items (
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  qty         INT UNSIGNED NOT NULL,
  added_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  CONSTRAINT fk_cart_user    FOREIGN KEY (user_id)    REFERENCES users(user_id)       ON DELETE CASCADE,
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
  CONSTRAINT chk_cart_qty CHECK (qty > 0)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 7. ORDERS  (one checkout = one group_no, split into one order
--    per farmer so each farmer manages their own status)
-- -------------------------------------------------------------
CREATE TABLE orders (
  order_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no        VARCHAR(20) NOT NULL,             -- e.g. GT-1041-1
  group_no        VARCHAR(20) NOT NULL,             -- e.g. GT-1041
  customer_id     INT UNSIGNED NOT NULL,
  farmer_id       INT UNSIGNED NOT NULL,
  recipient_name  VARCHAR(100) NOT NULL,
  phone           VARCHAR(20)  NOT NULL,
  address         VARCHAR(255) NOT NULL,
  fulfillment     ENUM('Delivery','Pickup') NOT NULL,
  payment_method  ENUM('GCash','Landbank','Cash on Delivery') NOT NULL,
  subtotal        DECIMAL(10,2) NOT NULL,
  delivery_fee    DECIMAL(10,2) NOT NULL DEFAULT 0,
  total           DECIMAL(10,2) NOT NULL,
  status          ENUM('Pending','Preparing','Out for Delivery','Delivered') NOT NULL DEFAULT 'Pending',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_order_no UNIQUE (order_no),
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES users(user_id),
  CONSTRAINT fk_order_farmer   FOREIGN KEY (farmer_id)   REFERENCES farmer_profiles(farmer_id),
  INDEX idx_order_customer (customer_id),
  INDEX idx_order_farmer (farmer_id),
  INDEX idx_order_group (group_no)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 8. ORDER_ITEMS  (M:N between orders and products)
--    Name and price are copied at checkout so old orders
--    don't change when a farmer edits the product later.
-- -------------------------------------------------------------
CREATE TABLE order_items (
  order_item_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id       INT UNSIGNED NOT NULL,
  product_id     INT UNSIGNED NOT NULL,
  product_name   VARCHAR(100)  NOT NULL,
  unit_price     DECIMAL(10,2) NOT NULL,
  unit           VARCHAR(20)   NOT NULL,
  qty            INT UNSIGNED  NOT NULL,
  line_total     DECIMAL(10,2) AS (unit_price * qty) STORED,
  CONSTRAINT fk_oi_order   FOREIGN KEY (order_id)   REFERENCES orders(order_id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT chk_oi_qty CHECK (qty > 0)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 9. ORDER_STATUS_HISTORY  (audit trail, filled by triggers)
-- -------------------------------------------------------------
CREATE TABLE order_status_history (
  history_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED NOT NULL,
  status      ENUM('Pending','Preparing','Out for Delivery','Delivered') NOT NULL,
  changed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hist_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 10. SUBSCRIBERS  (newsletter / Get In Touch emails)
-- -------------------------------------------------------------
CREATE TABLE subscribers (
  subscriber_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email          VARCHAR(150) NOT NULL,
  subscribed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_sub_email UNIQUE (email)
) ENGINE=InnoDB;

-- =============================================================
-- TRIGGERS
-- =============================================================
DELIMITER $$
CREATE TRIGGER trg_order_created AFTER INSERT ON orders
FOR EACH ROW
BEGIN
  INSERT INTO order_status_history(order_id, status) VALUES (NEW.order_id, NEW.status);
END$$

CREATE TRIGGER trg_order_status AFTER UPDATE ON orders
FOR EACH ROW
BEGIN
  IF NEW.status <> OLD.status THEN
    INSERT INTO order_status_history(order_id, status) VALUES (NEW.order_id, NEW.status);
  END IF;
END$$
DELIMITER ;

-- =============================================================
-- VIEWS (for reports)
-- =============================================================
CREATE VIEW v_product_catalog AS
SELECT p.product_id, p.name AS product, c.name AS category, p.tag, p.price, p.old_price,
       p.unit, p.stock, u.full_name AS farmer, u.location, p.created_at
FROM products p
JOIN categories c ON c.category_id = p.category_id
JOIN users u      ON u.user_id     = p.farmer_id
WHERE p.is_active = 1;

CREATE VIEW v_farmer_sales AS
SELECT u.user_id AS farmer_id, u.full_name AS farmer,
       COUNT(o.order_id)          AS total_orders,
       COALESCE(SUM(o.subtotal),0) AS total_sales,
       COALESCE(SUM(o.status = 'Pending'),0) AS pending_orders
FROM farmer_profiles f
JOIN users u ON u.user_id = f.farmer_id
LEFT JOIN orders o ON o.farmer_id = f.farmer_id
GROUP BY u.user_id, u.full_name;

CREATE VIEW v_low_stock AS
SELECT product_id, name, stock, unit FROM products
WHERE is_active = 1 AND stock <= 5
ORDER BY stock;

-- =============================================================
-- SAMPLE DATA
-- Demo passwords: farmers = farmer123, customer = customer123
-- =============================================================
INSERT INTO categories (name) VALUES ('Vegetables'),('Fruits'),('Grains & Rice'),('Eco Products');

INSERT INTO users (user_id, role, full_name, email, phone, location, password_hash, photo, status, created_at) VALUES
(1,'Farmer','John Dela Cruz','john@greentech.ph','09171234567','Valencia City, Bukidnon','$2y$10$jBWtHmcJ9qluR4kfZbPZS.tzYdYShHR3BNFIxeH3vkwgjrIms2kD.','img/john.jpg','Active','2016-03-12 08:00:00'),
(2,'Farmer','Maria Santos','maria@greentech.ph','09181112222','Malaybalay City, Bukidnon','$2y$10$jBWtHmcJ9qluR4kfZbPZS.tzYdYShHR3BNFIxeH3vkwgjrIms2kD.','img/maria.jpg','Active','2019-06-02 08:00:00'),
(3,'Farmer','Ramon Bautista','ramon@greentech.ph','09193334444','Valencia City, Bukidnon','$2y$10$jBWtHmcJ9qluR4kfZbPZS.tzYdYShHR3BNFIxeH3vkwgjrIms2kD.','img/ramon.jpg','Inactive','2022-01-20 08:00:00'),
(4,'Customer','Ana Reyes','ana@greentech.ph','09205556666','Cagayan de Oro City, Misamis Oriental','$2y$10$VNbnPF8jNJvFFnEMZVg8nuDzHfZftXdNJcZ2PPg.GFGMPPgv/9DL.','img/ana.jpg','Active','2025-08-15 08:00:00');

INSERT INTO farmer_profiles (farmer_id, bio, joined_date) VALUES
(1,'John is a veteran farmer from Bukidnon who specializes in regenerative agriculture. By using natural composting and crop rotation, he ensures the soil stays nutrient-rich without the use of harsh chemical fertilizers. He is a passionate advocate for ''ugly produce'' education—proving to customers that a scarred tomato tastes just as sweet as a perfect one.','2016-03-12'),
(2,'Maria grows highland fruits, root crops and heirloom rice on her family farm near Malaybalay. Fruit that is too ripe for the market goes to local juice makers, so nothing from the field goes to waste.','2019-06-02'),
(3,'Ramon plants sweet corn, potatoes and asparagus in rotation, and sells his odd-shaped harvest at a discount instead of throwing it away.','2022-01-20');

-- account_hash values are placeholders for the demo accounts
INSERT INTO pay_accounts (farmer_id, provider, account_last4, account_hash) VALUES
(1,'GCash','4821','demo-hash'),(1,'Landbank','1190','demo-hash'),
(2,'GCash','7710','demo-hash'),(3,'Landbank','5532','demo-hash');

INSERT INTO products (product_id, farmer_id, category_id, name, tag, price, old_price, unit, stock, description, photo, created_at) VALUES
(1, 1,1,'Organic Lettuce','Fresh',60,NULL,'kg',12,'Crisp lettuce grown in composted raised beds and harvested the morning it ships.','img/lettuce.jpg','2026-12-10'),
(2, 1,1,'Fresh Cucumbers','Fresh',55,NULL,'kg',20,'Crisp, thin-skinned cucumbers picked young. Great for salads and ensalada.','img/cucumber.jpg','2026-12-12'),
(3, 1,4,'Vegetable Seedling Tray','Eco Product',80,NULL,'tray',15,'Hardy vegetable seedlings in a reusable tray. Grow your own greens at home.','img/seedling.jpg','2026-12-05'),
(4, 1,1,'Mixed Veggie Crate','Fresh',350,NULL,'crate',6,'A weekly mix of whatever is best on John''s farm: tomatoes, peppers, beans, carrots and more.','img/crate.jpg','2026-12-14'),
(5, 1,1,'Scarred Tomatoes','Ugly Produce',42,60,'kg',15,'Wind-scarred skins, same sweet flesh. Perfect for sauces and salsa.','img/tomato.jpg','2026-12-15'),
(6, 2,1,'Sweet Carrots','Fresh',70,NULL,'kg',18,'Highland carrots pulled from cool Malaybalay soil. Crunchy and sweet.','img/carrot.jpg','2026-12-09'),
(7, 2,2,'Carabao Mango','Fresh',120,NULL,'kg',10,'Golden, fiberless mangoes picked at full ripeness.','img/mango.jpg','2026-12-11'),
(8, 2,2,'Lakatan Banana','Fresh',80,NULL,'bunch',0,'Sweet, fragrant lakatan bananas, about 12 per bunch.','img/banana.jpg','2026-12-01'),
(9, 2,3,'Dinorado Rice','Fresh',65,NULL,'kg',50,'Aromatic heirloom rice, milled in small batches.','img/ricebag.jpg','2026-12-03'),
(10,3,3,'Sweet Corn','Fresh',15,NULL,'ear',40,'Yellow sweet corn — boil, grill or add to soup.','img/corn.jpg','2026-12-08'),
(11,1,4,'Veggie Compost','Eco Product',150,NULL,'sack',14,'Rich compost made from unsold vegetables. Feeds your garden, keeps food out of landfill.','img/compost.jpg','2026-12-13'),
(12,3,1,'Organic Potatoes','Fresh',75,NULL,'kg',22,'Earthy, floury potatoes from Valencia. Perfect for fries, mash and nilaga.','img/potato.jpg','2026-12-06'),
(13,2,2,'Ugly Avocados','Ugly Produce',84,120,'kg',8,'Scuffed skins, creamy inside. Perfect for shakes and guacamole.','img/avocado.jpg','2026-12-16'),
(14,3,1,'Green Asparagus','Fresh',180,NULL,'kg',12,'Tender spears cut the morning they ship. Quick to grill or stir-fry.','img/asparagus.jpg','2026-12-04');

INSERT INTO orders (order_id, order_no, group_no, customer_id, farmer_id, recipient_name, phone, address, fulfillment, payment_method, subtotal, delivery_fee, total, status, created_at) VALUES
(1,'GT-1039-1','GT-1039',4,1,'Ana Reyes','09205556666','Cagayan de Oro City','Delivery','GCash',162,50,212,'Pending','2026-12-16 10:30:00');
INSERT INTO order_items (order_id, product_id, product_name, unit_price, unit, qty) VALUES
(1,1,'Organic Lettuce',60,'kg',2),(1,5,'Scarred Tomatoes',42,'kg',1);
UPDATE orders SET status='Preparing' WHERE order_id=1;

-- =============================================================
-- SAMPLE QUERIES (try these in phpMyAdmin)
-- =============================================================
-- SELECT * FROM v_product_catalog WHERE category = 'Vegetables' ORDER BY price;
-- SELECT * FROM v_farmer_sales ORDER BY total_sales DESC;
-- SELECT * FROM v_low_stock;
-- SELECT o.order_no, h.status, h.changed_at FROM order_status_history h JOIN orders o USING(order_id);
