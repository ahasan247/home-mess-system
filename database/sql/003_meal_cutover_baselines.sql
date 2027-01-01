-- Run manually before deploying the backdated-entry code.
-- This stores historical aggregates through 30 December 2026, not transactions.
-- January 2027 remains the first regular accounting month.
CREATE TABLE IF NOT EXISTS meal_cutover_baselines (
    member_id BIGINT UNSIGNED NOT NULL,
    weighted_units DECIMAL(20,6) NOT NULL,
    bazar_expense DECIMAL(16,2) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (member_id),
    CONSTRAINT chk_cutover_units CHECK (weighted_units >= 0),
    CONSTRAINT chk_cutover_expense CHECK (bazar_expense >= 0),
    CONSTRAINT fk_cutover_baseline_member FOREIGN KEY (member_id)
        REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Populate baseline rows using actual historical totals and existing username IDs.
-- The signed opening_member_balances.meal_balance must be the balance through
-- December 30, NOT December 31. No historical cash movement is synthesized.
-- The application enables December 31 entry only after the baseline rows and
-- corresponding January opening rows exist. Never replace these baseline rows
-- once cutover transactions have been recorded.
