ALTER TABLE admin_notifications
    ADD event_type ENUM('message','departure','confirmed','collected') NOT NULL DEFAULT 'message',
    ADD sale_date DATE NULL,
    ADD INDEX notification_events (event_type,recipient_office_id,id);
ALTER TABLE admin_notification_reads ADD deleted_at DATETIME NULL;
