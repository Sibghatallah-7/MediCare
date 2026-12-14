USE medicare_pharmacy_db;

INSERT IGNORE INTO settings(setting_key,setting_value,setting_group) VALUES
 ('pharmacy_name','MediCare','general'),
 ('pharmacy_address','Not Provided','general'),
 ('pharmacy_phone','Not Provided','general'),
 ('pharmacy_email','Not Provided','general'),
 ('pharmacy_registration','Not Provided','general'),
 ('pharmacy_logo','assets/images/pharmacy-logo-placeholder.png','general');

CREATE TABLE IF NOT EXISTS generated_reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 report_reference VARCHAR(60) NOT NULL,
 report_type VARCHAR(40) NOT NULL,
 title VARCHAR(150) NOT NULL,
 period_from DATE NULL,
 period_to DATE NULL,
 filters_json TEXT NULL,
 generated_by INT UNSIGNED NULL,
 generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_generated_report_reference(report_reference),
 CONSTRAINT fk_report_user FOREIGN KEY(generated_by) REFERENCES users(id),
 INDEX idx_generated_reports_type_date(report_type,generated_at)
) ENGINE=InnoDB;
