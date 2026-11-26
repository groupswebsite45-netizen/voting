-- Election stages printed in the official PowerPoint report (JSON list of {name, date, desc}).
ALTER TABLE `elections` ADD COLUMN `report_stages` TEXT NULL AFTER `description`;
