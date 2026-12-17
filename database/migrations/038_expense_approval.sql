ALTER TABLE expenses
    ADD approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    ADD reviewed_by INT UNSIGNED NULL,
    ADD reviewed_at DATETIME NULL,
    ADD review_note VARCHAR(255) NULL,
    ADD desk_expense TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX expense_review (recorded_by,office_id,expense_date,approval_status);
UPDATE expenses SET approval_status='approved', review_note='Recorded before expense review was introduced';
ALTER TABLE frontdesk_sales_confirmations
    ADD approved_expenses DECIMAL(12,2) NOT NULL DEFAULT 0,
    ADD net_collected DECIMAL(12,2) NULL;
