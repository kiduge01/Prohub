-- A skill is one specific thing done inside a profession, like Networking inside IT support.
CREATE TABLE skills (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL COMMENT 'The profession it is listed under',
    name VARCHAR(60) NOT NULL,
    keywords VARCHAR(255) NOT NULL DEFAULT '',
    UNIQUE KEY uq_skill (category_id, name),
    FOREIGN KEY (category_id) REFERENCES categories (id)
) ENGINE=InnoDB;

CREATE TABLE pro_skills (
    pro_id INT UNSIGNED NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (pro_id, skill_id),
    KEY idx_skill_pro (skill_id, pro_id),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id) ON DELETE CASCADE,
    FOREIGN KEY (skill_id) REFERENCES skills (id)
) ENGINE=InnoDB;

-- Work a client posts for professionals to bid on. It stops taking bids at closes_at.
CREATE TABLE jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference CHAR(8) NOT NULL UNIQUE,
    client_id INT UNSIGNED NOT NULL,
    region_id INT UNSIGNED NOT NULL,
    title VARCHAR(100) NOT NULL,
    details TEXT NOT NULL,
    area VARCHAR(80) NOT NULL DEFAULT '',
    budget BIGINT UNSIGNED NULL COMMENT 'Optional, shown to professionals',
    currency CHAR(3) NOT NULL,
    preferred_date DATE NULL,
    status ENUM('open', 'awarded', 'cancelled') NOT NULL DEFAULT 'open',
    closes_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_job_client (client_id, id),
    KEY idx_job_open (status, closes_at),
    FOREIGN KEY (client_id) REFERENCES users (id),
    FOREIGN KEY (region_id) REFERENCES regions (id)
) ENGINE=InnoDB;

CREATE TABLE job_skills (
    job_id INT UNSIGNED NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (job_id, skill_id),
    KEY idx_skill_job (skill_id, job_id),
    FOREIGN KEY (job_id) REFERENCES jobs (id) ON DELETE CASCADE,
    FOREIGN KEY (skill_id) REFERENCES skills (id)
) ENGINE=InnoDB;

-- One bid per professional per job. Changing a bid raises its version, so a client can never
-- accept a price they have not seen.
CREATE TABLE bids (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id INT UNSIGNED NOT NULL,
    pro_id INT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL,
    days SMALLINT UNSIGNED NOT NULL COMMENT 'Days needed to finish the work',
    deposit_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    message TEXT NOT NULL,
    status ENUM('sent', 'accepted', 'withdrawn') NOT NULL DEFAULT 'sent',
    version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_bid (job_id, pro_id),
    KEY idx_bid_pro (pro_id, status),
    FOREIGN KEY (job_id) REFERENCES jobs (id),
    FOREIGN KEY (pro_id) REFERENCES pro_profiles (id)
) ENGINE=InnoDB;

-- An accepted bid becomes a normal booking. It has a job behind it instead of a listed service.
ALTER TABLE bookings
    MODIFY service_id INT UNSIGNED NULL,
    MODIFY style ENUM('slot', 'quote', 'bid') NOT NULL,
    ADD job_id INT UNSIGNED NULL AFTER service_id,
    ADD FOREIGN KEY (job_id) REFERENCES jobs (id);

INSERT INTO settings (country_code, name, value) VALUES ('TZ', 'max_bids_per_job', NULL);

INSERT INTO skills (category_id, name, keywords)
SELECT c.id, s.name, s.keywords FROM categories c JOIN (
    SELECT 'it-support' AS slug, 'Networking' AS name, 'network wifi router lan mtandao' AS keywords
    UNION ALL SELECT 'it-support', 'Cabling', 'cable ethernet nyaya'
    UNION ALL SELECT 'it-support', 'Computer maintenance', 'repair laptop desktop slow matengenezo'
    UNION ALL SELECT 'it-support', 'Printers', 'printer scanner printa'
    UNION ALL SELECT 'it-support', 'CCTV and security', 'camera kamera ulinzi'
    UNION ALL SELECT 'it-support', 'Servers and backup', 'server cloud data'
    UNION ALL SELECT 'it-support', 'Data recovery', 'lost files disk'
    UNION ALL SELECT 'web-developer', 'Business websites', 'website tovuti'
    UNION ALL SELECT 'web-developer', 'Online shops', 'ecommerce duka'
    UNION ALL SELECT 'web-developer', 'Web systems', 'system database mfumo'
    UNION ALL SELECT 'app-developer', 'Android apps', 'mobile simu'
    UNION ALL SELECT 'app-developer', 'iPhone apps', 'ios mobile'
    UNION ALL SELECT 'builder', 'New houses', 'nyumba'
    UNION ALL SELECT 'builder', 'Roofing', 'paa bati'
    UNION ALL SELECT 'builder', 'Tiling', 'tiles vigae'
    UNION ALL SELECT 'builder', 'Plastering', 'plasta'
    UNION ALL SELECT 'builder', 'Renovation', 'ukarabati'
    UNION ALL SELECT 'electrician', 'House wiring', 'wiring nyaya'
    UNION ALL SELECT 'electrician', 'Solar', 'sola panel'
    UNION ALL SELECT 'electrician', 'Fault finding', 'hitilafu short'
    UNION ALL SELECT 'electrician', 'Generators', 'jenereta'
    UNION ALL SELECT 'plumber', 'Leak repair', 'kuvuja'
    UNION ALL SELECT 'plumber', 'Bathrooms', 'bafu choo shower'
    UNION ALL SELECT 'plumber', 'Water tanks and pumps', 'tanki pampu'
    UNION ALL SELECT 'plumber', 'Drains and sewage', 'mifereji majitaka'
    UNION ALL SELECT 'carpenter', 'Furniture', 'samani'
    UNION ALL SELECT 'carpenter', 'Doors and windows', 'milango madirisha'
    UNION ALL SELECT 'carpenter', 'Kitchens', 'jiko kabati'
    UNION ALL SELECT 'painter', 'House painting', 'nyumba'
    UNION ALL SELECT 'painter', 'Signs', 'mabango'
    UNION ALL SELECT 'architect', 'House plans', 'ramani'
    UNION ALL SELECT 'architect', 'Building permits', 'kibali'
    UNION ALL SELECT 'civil-engineer', 'Structural design', 'nguzo'
    UNION ALL SELECT 'civil-engineer', 'Quantity surveying', 'boq gharama'
    UNION ALL SELECT 'civil-engineer', 'Site supervision', 'usimamizi'
    UNION ALL SELECT 'electrical-engineer', 'Solar system design', 'sola'
    UNION ALL SELECT 'electrical-engineer', 'Industrial power', 'kiwanda'
    UNION ALL SELECT 'mechanical-engineer', 'Machine repair', 'matengenezo'
    UNION ALL SELECT 'mechanical-engineer', 'Air conditioning', 'ac kiyoyozi'
    UNION ALL SELECT 'graphic-designer', 'Logos', 'nembo'
    UNION ALL SELECT 'graphic-designer', 'Packaging', 'vifungashio'
    UNION ALL SELECT 'graphic-designer', 'Posters and flyers', 'matangazo'
    UNION ALL SELECT 'photographer', 'Weddings', 'harusi'
    UNION ALL SELECT 'photographer', 'Product photos', 'bidhaa'
    UNION ALL SELECT 'videographer', 'Event video', 'sherehe'
    UNION ALL SELECT 'videographer', 'Adverts', 'matangazo'
    UNION ALL SELECT 'interior-designer', 'Home interiors', 'nyumba'
    UNION ALL SELECT 'interior-designer', 'Office interiors', 'ofisi'
    UNION ALL SELECT 'tailor', 'Suits', 'suti'
    UNION ALL SELECT 'tailor', 'Uniforms', 'sare'
    UNION ALL SELECT 'tailor', 'Alterations', 'rekebisha'
    UNION ALL SELECT 'fashion-designer', 'Kitenge', 'vitenge'
    UNION ALL SELECT 'fashion-designer', 'Wedding outfits', 'harusi'
    UNION ALL SELECT 'hair-stylist', 'Braids', 'kusuka'
    UNION ALL SELECT 'hair-stylist', 'Barbering', 'kinyozi'
    UNION ALL SELECT 'makeup-artist', 'Bridal makeup', 'bibi harusi'
    UNION ALL SELECT 'accountant', 'Bookkeeping', 'vitabu'
    UNION ALL SELECT 'accountant', 'Tax returns', 'kodi tra'
    UNION ALL SELECT 'accountant', 'Audit', 'ukaguzi'
    UNION ALL SELECT 'lawyer', 'Contracts', 'mikataba'
    UNION ALL SELECT 'lawyer', 'Land matters', 'ardhi'
    UNION ALL SELECT 'lawyer', 'Company registration', 'brela kampuni'
    UNION ALL SELECT 'tutor', 'Mathematics', 'hesabu'
    UNION ALL SELECT 'tutor', 'English', 'kiingereza'
    UNION ALL SELECT 'tutor', 'Science subjects', 'sayansi'
    UNION ALL SELECT 'nurse', 'Care for the elderly', 'wazee'
    UNION ALL SELECT 'nurse', 'Care after surgery', 'upasuaji'
    UNION ALL SELECT 'physiotherapist', 'Sports injuries', 'michezo'
    UNION ALL SELECT 'physiotherapist', 'Back pain', 'mgongo'
    UNION ALL SELECT 'nutritionist', 'Weight plans', 'uzito'
    UNION ALL SELECT 'dentist', 'Braces', 'meno'
    UNION ALL SELECT 'dentist', 'Children', 'watoto'
    UNION ALL SELECT 'doctor', 'Children', 'watoto'
    UNION ALL SELECT 'doctor', 'Home visits', 'nyumbani'
) s ON s.slug = c.slug;
