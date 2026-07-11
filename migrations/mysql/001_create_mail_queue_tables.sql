CREATE TABLE mail (
    autoincrement_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_name VARCHAR(255) NOT NULL DEFAULT '',
    type VARCHAR(100) NOT NULL DEFAULT 'other',
    subject VARCHAR(255) NOT NULL,
    body LONGTEXT NOT NULL,
    attachments LONGTEXT NOT NULL,
    priority INT NOT NULL DEFAULT 3,
    status VARCHAR(20) NOT NULL DEFAULT 'new',
    add_date DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    PRIMARY KEY (autoincrement_id),
    KEY idx_mail_status_priority_add_date (status, priority, add_date),
    KEY idx_mail_claimed_at (claimed_at)
);

CREATE TABLE mail_log (
    autoincrement_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_name VARCHAR(255) NOT NULL DEFAULT '',
    type VARCHAR(100) NOT NULL DEFAULT 'other',
    subject VARCHAR(255) NOT NULL,
    body LONGTEXT NOT NULL,
    attachments LONGTEXT NOT NULL,
    priority INT NOT NULL DEFAULT 3,
    add_date DATETIME NOT NULL,
    send_date DATETIME NOT NULL,
    send_log LONGTEXT NOT NULL,
    send_type VARCHAR(100) NOT NULL,
    PRIMARY KEY (autoincrement_id),
    KEY idx_mail_log_send_type_send_date (send_type, send_date),
    KEY idx_mail_log_send_date (send_date)
);
