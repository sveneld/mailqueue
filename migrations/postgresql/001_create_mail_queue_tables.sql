CREATE TABLE mail (
    autoincrement_id BIGSERIAL PRIMARY KEY,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_name VARCHAR(255) NOT NULL DEFAULT '',
    type VARCHAR(100) NOT NULL DEFAULT 'other',
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    attachments TEXT NOT NULL,
    priority INTEGER NOT NULL DEFAULT 3,
    status VARCHAR(20) NOT NULL DEFAULT 'new',
    add_date TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    claimed_at TIMESTAMP(0) WITHOUT TIME ZONE NULL
);

CREATE INDEX idx_mail_status_priority_add_date ON mail (status, priority DESC, add_date ASC);
CREATE INDEX idx_mail_claimed_at ON mail (claimed_at);

CREATE TABLE mail_log (
    autoincrement_id BIGSERIAL PRIMARY KEY,
    recipient_email VARCHAR(255) NOT NULL,
    recipient_name VARCHAR(255) NOT NULL DEFAULT '',
    type VARCHAR(100) NOT NULL DEFAULT 'other',
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    attachments TEXT NOT NULL,
    priority INTEGER NOT NULL DEFAULT 3,
    add_date TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    send_date TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    send_log TEXT NOT NULL,
    send_type VARCHAR(100) NOT NULL
);

CREATE INDEX idx_mail_log_send_type_send_date ON mail_log (send_type, send_date);
CREATE INDEX idx_mail_log_send_date ON mail_log (send_date);
