-- Choosing a doctor or a lawyer by the lowest price can harm the client, so these are booked directly.
-- An admin can switch bidding on or off for each profession.
ALTER TABLE categories
    ADD takes_bids TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Whether clients can post jobs that need this profession';

UPDATE categories SET takes_bids = 0 WHERE slug = 'lawyer' OR parent_id = 1;
