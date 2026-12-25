-- Money is a whole number in the currency's smallest unit used in practice
-- (TZS has no cents in use), always stored next to a currency code.
-- All DATETIME values are UTC.

CREATE TABLE countries (
    code CHAR(2) PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    currency CHAR(3) NOT NULL,
    phone_prefix VARCHAR(5) NOT NULL,
    timezone VARCHAR(40) NOT NULL,
    languages VARCHAR(40) NOT NULL,
    payment_provider VARCHAR(30) NULL,
    sms_provider VARCHAR(30) NULL,
    active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE regions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    name VARCHAR(60) NOT NULL,
    UNIQUE KEY uq_region (country_code, name),
    FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB;

-- Business numbers per country. NULL means "not decided yet": the rule is off.
CREATE TABLE settings (
    country_code CHAR(2) NOT NULL,
    name VARCHAR(60) NOT NULL,
    value VARCHAR(255) NULL,
    PRIMARY KEY (country_code, name),
    FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    phone VARCHAR(16) NOT NULL UNIQUE,
    email VARCHAR(190) NULL,
    name VARCHAR(100) NOT NULL,
    role ENUM('client', 'pro', 'admin') NOT NULL,
    language CHAR(2) NOT NULL DEFAULT 'en',
    created_at DATETIME NOT NULL,
    FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB;

CREATE TABLE otp_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(16) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    KEY idx_otp_phone (phone, created_at),
    KEY idx_otp_ip (ip, created_at)
) ENGINE=InnoDB;

CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    slug VARCHAR(60) NOT NULL UNIQUE,
    name VARCHAR(60) NOT NULL,
    keywords VARCHAR(255) NOT NULL DEFAULT '',
    position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (parent_id) REFERENCES categories (id)
) ENGINE=InnoDB;

CREATE TABLE pro_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    category_id INT UNSIGNED NOT NULL,
    region_id INT UNSIGNED NOT NULL,
    slug VARCHAR(80) NOT NULL UNIQUE,
    display_name VARCHAR(80) NOT NULL,
    headline VARCHAR(120) NOT NULL,
    bio TEXT NOT NULL,
    area VARCHAR(80) NOT NULL DEFAULT '',
    photo VARCHAR(80) NULL,
    trust_level ENUM('new', 'verified') NOT NULL DEFAULT 'new',
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    KEY idx_pro_browse (published_at, category_id, region_id),
    FOREIGN KEY (user_id) REFERENCES users (id),
    FOREIGN KEY (category_id) REFERENCES categories (id),
    FOREIGN KEY (region_id) REFERENCES regions (id)
) ENGINE=InnoDB;

CREATE TABLE services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    title VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    booking_style ENUM('slot', 'quote') NOT NULL,
    pricing ENUM('fixed', 'from', 'quote') NOT NULL,
    price BIGINT UNSIGNED NULL,
    currency CHAR(3) NOT NULL,
    deposit_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    duration_minutes SMALLINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    KEY idx_service_pro (pro_id, active),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id),
    FOREIGN KEY (category_id) REFERENCES categories (id)
) ENGINE=InnoDB;

CREATE TABLE portfolio_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    title VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_portfolio_pro (pro_id),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id)
) ENGINE=InnoDB;

CREATE TABLE portfolio_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id INT UNSIGNED NOT NULL,
    file VARCHAR(80) NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (item_id) REFERENCES portfolio_items (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Local wall-clock hours in the pro's country. weekday: 1 = Monday ... 7 = Sunday.
CREATE TABLE availability (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    starts TIME NOT NULL,
    ends TIME NOT NULL,
    UNIQUE KEY uq_day (pro_id, weekday),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id)
) ENGINE=InnoDB;

CREATE TABLE blocked_dates (
    pro_id INT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    PRIMARY KEY (pro_id, day),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id)
) ENGINE=InnoDB;

CREATE TABLE plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    name VARCHAR(40) NOT NULL,
    monthly_price BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL,
    commission_bps SMALLINT UNSIGNED NOT NULL COMMENT 'Basis points: 1000 = 10%',
    max_services SMALLINT UNSIGNED NULL,
    max_photos SMALLINT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB;

CREATE TABLE subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    status ENUM('active', 'lapsed', 'cancelled') NOT NULL,
    current_period_end DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_sub_pro (pro_id, status),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id),
    FOREIGN KEY (plan_id) REFERENCES plans (id)
) ENGINE=InnoDB;

CREATE TABLE bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference CHAR(8) NOT NULL UNIQUE,
    client_id INT UNSIGNED NOT NULL,
    pro_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    service_title VARCHAR(100) NOT NULL COMMENT 'Copied, so later edits do not change the booking',
    style ENUM('slot', 'quote') NOT NULL,
    status ENUM('requested', 'quoted', 'confirmed', 'done', 'completed', 'cancelled', 'disputed') NOT NULL,
    pay_method ENUM('online', 'cash') NOT NULL,
    agreed_price BIGINT UNSIGNED NULL,
    deposit_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL,
    completion_code CHAR(4) NULL,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    preferred_date DATE NULL,
    location VARCHAR(190) NOT NULL DEFAULT '',
    details TEXT NOT NULL,
    cancelled_by INT UNSIGNED NULL,
    cancel_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_booking_client (client_id, status),
    KEY idx_booking_pro (pro_id, status, starts_at),
    FOREIGN KEY (client_id) REFERENCES users (id),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id),
    FOREIGN KEY (service_id) REFERENCES services (id),
    FOREIGN KEY (cancelled_by) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE quotes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('sent', 'accepted', 'replaced', 'declined') NOT NULL DEFAULT 'sent',
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_quote_booking (booking_id, status),
    FOREIGN KEY (booking_id) REFERENCES bookings (id)
) ENGINE=InnoDB;

CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NULL,
    subscription_id INT UNSIGNED NULL,
    method ENUM('mobile_money', 'card', 'cash') NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL,
    provider_reference VARCHAR(100) NULL UNIQUE,
    status ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings (id),
    FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)
) ENGINE=InnoDB;

-- The Hub Wallet. Rows are only ever added; a balance is the sum of the rows.
CREATE TABLE ledger_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    booking_id INT UNSIGNED NULL,
    type ENUM('held', 'released', 'commission', 'cash_commission', 'refund', 'payout', 'top_up') NOT NULL,
    amount BIGINT NOT NULL,
    currency CHAR(3) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_ledger_pro (pro_id, created_at),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id),
    FOREIGN KEY (booking_id) REFERENCES bookings (id)
) ENGINE=InnoDB;

CREATE TABLE payouts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pro_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL,
    phone VARCHAR(16) NOT NULL,
    provider_reference VARCHAR(100) NULL UNIQUE,
    status ENUM('pending', 'paid', 'failed') NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id)
) ENGINE=InnoDB;

CREATE TABLE reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    stars TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings (id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    channel ENUM('sms', 'email') NOT NULL,
    template VARCHAR(60) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('queued', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'queued',
    created_at DATETIME NOT NULL,
    sent_at DATETIME NULL,
    KEY idx_notification_queue (status, id),
    FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB;
