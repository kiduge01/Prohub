ALTER TABLE bookings
    MODIFY status ENUM('requested', 'quoted', 'awaiting_payment', 'confirmed', 'done', 'completed', 'cancelled', 'disputed') NOT NULL,
    ADD commission_bps SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Locked when the price is agreed. 1000 = 10%' AFTER deposit_amount,
    ADD pay_by DATETIME NULL AFTER commission_bps,
    ADD done_at DATETIME NULL AFTER completion_code,
    ADD done_token CHAR(32) NULL UNIQUE AFTER done_at,
    ADD completed_at DATETIME NULL AFTER done_token,
    ADD KEY idx_booking_pay_by (status, pay_by),
    ADD KEY idx_booking_done (status, done_at);

ALTER TABLE payments
    MODIFY status ENUM('pending', 'paid', 'failed', 'reversed') NOT NULL,
    ADD user_id INT UNSIGNED NOT NULL COMMENT 'Who pays' AFTER id,
    ADD top_up_pro_id INT UNSIGNED NULL AFTER subscription_id,
    ADD phone VARCHAR(16) NOT NULL AFTER method,
    ADD refunded BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount,
    ADD KEY idx_payment_status (status, created_at),
    ADD FOREIGN KEY (user_id) REFERENCES users (id),
    ADD FOREIGN KEY (top_up_pro_id) REFERENCES pro_profiles (id);

-- Each row moves one of two pots. 'held' is client money waiting for a job to finish.
-- 'available' is the pro's own balance, and may go below zero.
ALTER TABLE ledger_entries
    MODIFY type ENUM('held', 'released', 'commission', 'cash_commission', 'refund', 'reversal', 'payout', 'payout_fee', 'payout_returned', 'top_up') NOT NULL,
    ADD pot ENUM('held', 'available') NOT NULL AFTER booking_id,
    ADD KEY idx_ledger_booking (booking_id, pot);

-- Money going out: a pro's cash-out, or a refund to a client (pro_id is then empty).
-- 'manual' means the provider could not send it and an admin has to.
ALTER TABLE payouts
    MODIFY pro_id INT UNSIGNED NULL,
    MODIFY status ENUM('pending', 'sending', 'sent', 'paid', 'failed', 'manual') NOT NULL DEFAULT 'pending',
    ADD kind ENUM('cash_out', 'refund') NOT NULL AFTER id,
    ADD user_id INT UNSIGNED NOT NULL COMMENT 'Who receives it' AFTER kind,
    ADD booking_id INT UNSIGNED NULL AFTER pro_id,
    ADD fee BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount,
    ADD next_try_at DATETIME NOT NULL AFTER status,
    ADD KEY idx_payout_queue (status, next_try_at),
    ADD FOREIGN KEY (user_id) REFERENCES users (id),
    ADD FOREIGN KEY (booking_id) REFERENCES bookings (id);

CREATE TABLE disputes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    opened_by INT UNSIGNED NULL COMMENT 'Empty when the system opened it',
    reason TEXT NOT NULL,
    status ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
    refund_amount BIGINT UNSIGNED NULL,
    note TEXT NULL,
    resolved_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    KEY idx_dispute_status (status, id),
    KEY idx_dispute_booking (booking_id),
    FOREIGN KEY (booking_id) REFERENCES bookings (id),
    FOREIGN KEY (opened_by) REFERENCES users (id),
    FOREIGN KEY (resolved_by) REFERENCES users (id)
) ENGINE=InnoDB;
