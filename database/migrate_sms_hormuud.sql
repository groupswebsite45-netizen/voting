-- Hormuud SMS API: new outbox mode + the MessageID Hormuud returns.
ALTER TABLE sms_outbox
    MODIFY mode ENUM('test','hormuud','gateway') NOT NULL DEFAULT 'test',
    ADD COLUMN provider_id VARCHAR(64) NULL AFTER status;
