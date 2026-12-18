# GREENTECH — Setup with XAMPP (PHP + MySQL)

## 1. Put the files in XAMPP
Copy the whole `greentech` folder into `C:\xampp\htdocs\`, so you have:

```
C:\xampp\htdocs\greentech\
  index.html
  img\          (photos)
  api\          (PHP files that talk to the database)
  database\greentech_db.sql
```

## 2. Start XAMPP
Open the XAMPP Control Panel and click **Start** on **Apache** and **MySQL**.

## 3. Create the database
1. Go to http://localhost/phpmyadmin
2. Click the **SQL** tab (or **Import**)
3. Paste or import `database/greentech_db.sql` and click **Go**

This creates `greentech_db` with all tables, triggers, views and sample data.

## 4. Open the website
Go to **http://localhost/greentech/**

Demo accounts:
- Farmer: `john@greentech.ph` / `farmer123`
- Customer: `ana@greentech.ph` / `customer123`

If your MySQL root user has a password, put it in `api/db.php` (`DB_PASS`).

> If you open `index.html` by double-clicking it, the site still works,
> but it saves to your browser instead of the database.

## Tables

| Table | What it stores |
|---|---|
| users | Every account (Customer or Farmer), with a bcrypt password hash |
| farmer_profiles | Extra farmer info (bio, join date), 1:1 with users |
| pay_accounts | Farmer GCash / Landbank: last 4 digits + hash only |
| categories | Vegetables, Fruits, Grains & Rice, Eco Products |
| products | Items posted by farmers (soft delete with `is_active`) |
| cart_items | Saved cart per user |
| orders | One per farmer per checkout, with delivery and payment info |
| order_items | Products in each order (price copied at checkout) |
| order_status_history | Every status change, filled in by triggers |
| subscribers | Newsletter and Get In Touch emails |

Views: `v_product_catalog`, `v_farmer_sales`, `v_low_stock`.
Triggers: `trg_order_created`, `trg_order_status`.

## ERD

```mermaid
erDiagram
  USERS ||--o| FARMER_PROFILES : "is a"
  FARMER_PROFILES ||--o{ PAY_ACCOUNTS : has
  FARMER_PROFILES ||--o{ PRODUCTS : posts
  CATEGORIES ||--o{ PRODUCTS : groups
  USERS ||--o{ CART_ITEMS : saves
  PRODUCTS ||--o{ CART_ITEMS : "in"
  USERS ||--o{ ORDERS : places
  FARMER_PROFILES ||--o{ ORDERS : fulfills
  ORDERS ||--|{ ORDER_ITEMS : contains
  PRODUCTS ||--o{ ORDER_ITEMS : "sold as"
  ORDERS ||--o{ ORDER_STATUS_HISTORY : logs
```
