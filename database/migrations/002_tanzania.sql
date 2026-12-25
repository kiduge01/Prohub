INSERT INTO countries (code, name, currency, phone_prefix, timezone, languages, active)
VALUES ('TZ', 'Tanzania', 'TZS', '255', 'Africa/Dar_es_Salaam', 'en,sw', 1);

INSERT INTO regions (country_code, name) VALUES
('TZ', 'Arusha'), ('TZ', 'Dar es Salaam'), ('TZ', 'Dodoma'), ('TZ', 'Geita'), ('TZ', 'Iringa'),
('TZ', 'Kagera'), ('TZ', 'Katavi'), ('TZ', 'Kigoma'), ('TZ', 'Kilimanjaro'), ('TZ', 'Lindi'),
('TZ', 'Manyara'), ('TZ', 'Mara'), ('TZ', 'Mbeya'), ('TZ', 'Morogoro'), ('TZ', 'Mtwara'),
('TZ', 'Mwanza'), ('TZ', 'Njombe'), ('TZ', 'Pemba North'), ('TZ', 'Pemba South'), ('TZ', 'Pwani'),
('TZ', 'Rukwa'), ('TZ', 'Ruvuma'), ('TZ', 'Shinyanga'), ('TZ', 'Simiyu'), ('TZ', 'Singida'),
('TZ', 'Songwe'), ('TZ', 'Tabora'), ('TZ', 'Tanga'), ('TZ', 'Unguja North'), ('TZ', 'Unguja South'),
('TZ', 'Zanzibar Urban/West');

-- Not decided yet, so left empty. Fill in a value to switch the rule on.
INSERT INTO settings (country_code, name, value) VALUES
('TZ', 'min_booking_amount', NULL),
('TZ', 'max_booking_amount', NULL),
('TZ', 'max_deposit_percent', NULL),
('TZ', 'wallet_debt_limit', NULL),
('TZ', 'cash_out_fee', NULL),
('TZ', 'commission_bps_new', NULL),
('TZ', 'commission_bps_verified', NULL);

-- keywords holds extra words people search with, including Swahili.
INSERT INTO categories (id, parent_id, slug, name, keywords, position) VALUES
(1, NULL, 'health', 'Health', 'afya hospital clinic', 1),
(2, NULL, 'building', 'Building and repairs', 'ujenzi fundi construction', 2),
(3, NULL, 'engineering', 'Engineering', 'mhandisi uhandisi', 3),
(4, NULL, 'technology', 'Technology', 'teknolojia kompyuta computer', 4),
(5, NULL, 'design', 'Design and media', 'ubunifu creative', 5),
(6, NULL, 'fashion', 'Fashion and beauty', 'mitindo urembo', 6),
(7, NULL, 'business', 'Business and learning', 'biashara elimu', 7);

INSERT INTO categories (parent_id, slug, name, keywords, position) VALUES
(1, 'doctor', 'Doctor', 'daktari physician', 1),
(1, 'dentist', 'Dentist', 'daktari meno tooth teeth', 2),
(1, 'physiotherapist', 'Physiotherapist', 'physio mazoezi viungo', 3),
(1, 'nurse', 'Home nurse', 'muuguzi nesi care', 4),
(1, 'nutritionist', 'Nutritionist', 'lishe diet', 5),
(2, 'builder', 'Builder', 'mjenzi nyumba mason house contractor', 1),
(2, 'electrician', 'Electrician', 'umeme wiring power', 2),
(2, 'plumber', 'Plumber', 'bomba maji pipe leak water', 3),
(2, 'carpenter', 'Carpenter', 'seremala mbao furniture wood', 4),
(2, 'painter', 'Painter', 'rangi paint', 5),
(3, 'architect', 'Architect', 'msanifu majengo ramani plan', 1),
(3, 'civil-engineer', 'Civil engineer', 'structure barabara', 2),
(3, 'electrical-engineer', 'Electrical engineer', 'umeme solar', 3),
(3, 'mechanical-engineer', 'Mechanical engineer', 'mitambo machine', 4),
(4, 'web-developer', 'Web developer', 'website tovuti programmer', 1),
(4, 'app-developer', 'App developer', 'mobile android ios programu', 2),
(4, 'it-support', 'IT support', 'laptop repair network wifi', 3),
(5, 'graphic-designer', 'Graphic designer', 'logo poster branding nembo', 1),
(5, 'photographer', 'Photographer', 'picha photo wedding harusi', 2),
(5, 'videographer', 'Videographer', 'video film', 3),
(5, 'interior-designer', 'Interior designer', 'decor mapambo', 4),
(6, 'tailor', 'Tailor', 'mshonaji cherehani nguo sewing suit', 1),
(6, 'fashion-designer', 'Fashion designer', 'dress gauni kitenge', 2),
(6, 'hair-stylist', 'Hair stylist', 'nywele salon barber kinyozi braids', 3),
(6, 'makeup-artist', 'Makeup artist', 'vipodozi bridal', 4),
(7, 'accountant', 'Accountant', 'mhasibu hesabu tax kodi', 1),
(7, 'lawyer', 'Lawyer', 'mwanasheria wakili legal', 2),
(7, 'tutor', 'Tutor', 'mwalimu masomo teacher tuition', 3);
