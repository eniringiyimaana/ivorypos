# IvoryPOS - Point of Sale & Business Management System

IvoryPOS is a complete, easy-to-use Point of Sale and Business Management System built with PHP, MySQL, HTML, TailwindCSS, and JavaScript. Designed to run on XAMPP with minimal setup requirements.

## Features

### Core Modules

1. **Authentication**
   - Secure login/logout with session management
   - Role-based access control (Owner, Manager, Cashier)
   - CSRF protection

2. **Dashboard**
   - Real-time sales summary (daily/monthly)
   - Expense tracking
   - Profit calculations
   - Low stock alerts
   - Recent transactions

3. **Sales Module**
   - Create and manage invoices
   - Product variants support (size, color, etc.)
   - Automatic tax calculation
   - Discounts (per item and invoice level)
   - Multiple payment methods
   - Print receipts (A4 and 80mm POS)
   - PDF export
   - Credit notes for returns

4. **Purchases Module**
   - Vendor management
   - Purchase orders
   - Supplier bills
   - Automatic stock updates
   - Debit notes for returns

5. **Inventory Management**
   - Product management with SKU/barcode
   - Product variants
   - Categories
   - Services (non-stock items)
   - Stock adjustments
   - Stock movement history
   - Low stock alerts

6. **Customers & Vendors**
   - Contact management
   - Transaction history
   - Balance tracking

7. **Expenses**
   - Expense categories
   - Receipt tracking
   - Expense reports

8. **Payments**
   - Record customer payments
   - Record vendor payments
   - Multiple payment methods support

9. **Reports**
   - Sales reports (daily/monthly)
   - Expense reports
   - Profit & Loss
   - Inventory reports
   - Top selling products

10. **Settings**
    - Company profile
    - Tax configuration
    - User management
    - Database backup

## Requirements

- XAMPP (PHP 7.4+ and MySQL 5.7+)
- Web browser (Chrome, Firefox, Safari, Edge)
- No additional dependencies required

## Installation

### Step 1: Download and Extract

1. Copy the `ivorypos` folder to your XAMPP `htdocs` directory:
   ```
   C:\xampp\htdocs\ivorypos\
   ```

### Step 2: Create Database

1. Open phpMyAdmin (http://localhost/phpmyadmin)
2. Create a new database named `ivorypos`
3. Import the database schema:
   - Click on the `ivorypos` database
   - Go to the "Import" tab
   - Select the file `database/ivorypos.sql`
   - Click "Go"

### Step 3: Configure Database Connection

1. Open `includes/config.php`
2. Update the database credentials if needed:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'ivorypos');
   define('DB_USER', 'root');      // Default XAMPP username
   define('DB_PASS', '');          // Default XAMPP password (empty)
   ```

### Step 4: Access the Application

1. Open your web browser
2. Navigate to: `http://localhost/ivorypos`
3. Login with default credentials:

   | Role    | Username | Password  |
   |---------|----------|-----------|
   | Owner   | admin    | password  |
   | Manager | manager  | password  |
   | Cashier | cashier  | password  |

## Default Login Credentials

- **Owner (admin)**: Full access to all features
- **Manager**: Access to most features except user management
- **Cashier**: Limited to sales and customer management

## Folder Structure

```
ivorypos/
├── assets/                 # CSS, JS, and images
├── database/              # Database files
│   └── ivorypos.sql       # Database schema
├── includes/              # Core PHP files
│   ├── config.php         # Configuration
│   ├── database.php       # Database connection
│   ├── functions.php      # Helper functions
│   ├── header.php         # Page header template
│   └── footer.php         # Page footer template
├── modules/               # Application modules
│   ├── auth/              # Authentication
│   ├── dashboard/         # Dashboard
│   ├── sales/             # Sales & Invoices
│   ├── purchases/         # Purchases & POs
│   ├── inventory/         # Products & Stock
│   ├── customers/         # Customer management
│   ├── vendors/           # Vendor management
│   ├── expenses/          # Expense tracking
│   ├── payments/          # Payment records
│   ├── reports/           # Reports & Analytics
│   └── settings/          # System settings
├── uploads/               # Uploaded files
│   ├── company/           # Company logos
│   └── products/          # Product images
├── ajax/                  # AJAX handlers
├── index.php              # Main entry point
└── README.md              # This file
```

## Security Features

- PDO prepared statements (SQL injection protection)
- Password hashing (bcrypt)
- CSRF token validation
- XSS protection via output escaping
- Session security settings
- Role-based access control

## Invoice Creation Workflow

1. Navigate to **Sales > New Invoice**
2. Select or add a customer
3. Add products by:
   - Selecting from the product dropdown
   - Choosing variant if applicable
   - Setting quantity and price
4. Apply discounts (optional)
5. Record payment (optional)
6. Save and print receipt

## Backup

### Database Backup
1. Go to **Settings > Backup**
2. Click "Download Database Backup"
3. Save the SQL file to a secure location

### File Backup
Simply copy the entire `ivorypos` folder to create a backup.

## Troubleshooting

### Cannot connect to database
- Ensure MySQL service is running in XAMPP
- Check database credentials in `includes/config.php`
- Verify database `ivorypos` exists

### Permission errors
- Ensure the `uploads` folder is writable
- Check XAMPP permissions

### Session errors
- Clear browser cookies
- Check PHP session configuration

## Customization

### Change Currency
1. Go to **Settings > Company**
2. Update "Currency Symbol" and "Currency Code"
3. Save changes

### Add Payment Methods
Edit the `payment_methods` table in the database to add new payment options.

### Customize Receipt
1. Go to **Settings > Company**
2. Edit "Receipt Header" and "Receipt Footer"
3. Save changes

## Technology Stack

- **Backend**: PHP 7.4+ (Core PHP, no frameworks)
- **Database**: MySQL 5.7+
- **Frontend**: HTML5, TailwindCSS, JavaScript (Vanilla)
- **Icons**: Font Awesome 6
- **Charts**: Chart.js

## License

This project is open source and available for personal and commercial use.

## Support

For issues or questions, please check the troubleshooting section or contact support.

---

**Version**: 1.0.0  
**Released**: 2026
