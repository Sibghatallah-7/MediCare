CREATE DATABASE IF NOT EXISTS medicare_pharmacy_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medicare_pharmacy_db;


CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 username VARCHAR(32) NULL UNIQUE,
 email VARCHAR(150) NOT NULL UNIQUE,
 phone VARCHAR(30) NULL,
 profile_picture VARCHAR(255) NULL,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','pharmacist') NOT NULL DEFAULT 'pharmacist',
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_users_role_active (role,is_active)
) ENGINE=InnoDB;

CREATE TABLE categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL UNIQUE,description VARCHAR(255),is_active TINYINT(1) DEFAULT 1) ENGINE=InnoDB;
CREATE TABLE manufacturers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) NOT NULL UNIQUE,contact_email VARCHAR(150),phone VARCHAR(30),is_active TINYINT(1) DEFAULT 1) ENGINE=InnoDB;
CREATE TABLE suppliers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) NOT NULL,contact_person VARCHAR(100),email VARCHAR(150),phone VARCHAR(30),address VARCHAR(255),is_active TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE patients (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,patient_code VARCHAR(30) NOT NULL UNIQUE,name VARCHAR(100) NOT NULL,phone VARCHAR(30),email VARCHAR(150),address VARCHAR(255),date_of_birth DATE NULL,gender ENUM('Male','Female','Other'),is_active TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_patients_name(name),INDEX idx_patients_phone(phone)) ENGINE=InnoDB;

CREATE TABLE medicines (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, medicine_code VARCHAR(40) NOT NULL UNIQUE, brand_name VARCHAR(150) NOT NULL,generic_name VARCHAR(150) NOT NULL,
 category_id INT UNSIGNED NOT NULL,manufacturer_id INT UNSIGNED NULL,strength VARCHAR(50),dosage_form VARCHAR(50),unit VARCHAR(20) DEFAULT 'Tablet',
 reorder_level INT UNSIGNED NOT NULL DEFAULT 10,description TEXT,is_active TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_medicines_brand(brand_name),INDEX idx_medicines_generic(generic_name),INDEX idx_medicines_category(category_id),
 CONSTRAINT fk_medicine_category FOREIGN KEY(category_id) REFERENCES categories(id),CONSTRAINT fk_medicine_manufacturer FOREIGN KEY(manufacturer_id) REFERENCES manufacturers(id)
) ENGINE=InnoDB;

CREATE TABLE medicine_batches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,medicine_id INT UNSIGNED NOT NULL,batch_number VARCHAR(60) NOT NULL,expiry_date DATE NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,purchase_price DECIMAL(12,2) UNSIGNED NOT NULL,selling_price DECIMAL(12,2) UNSIGNED NOT NULL,
 received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,created_by INT UNSIGNED NULL,
 UNIQUE KEY uq_medicine_batch(medicine_id,batch_number),INDEX idx_batch_fefo(medicine_id,expiry_date,quantity),INDEX idx_batch_expiry(expiry_date),INDEX idx_batch_stock(quantity),
 CONSTRAINT fk_batch_medicine FOREIGN KEY(medicine_id) REFERENCES medicines(id),CONSTRAINT fk_batch_user FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE purchases (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,purchase_number VARCHAR(40) NOT NULL UNIQUE,supplier_id INT UNSIGNED NOT NULL,
 status ENUM('pending','received','cancelled') DEFAULT 'pending',purchase_date DATE NOT NULL,invoice_number VARCHAR(80),subtotal DECIMAL(12,2) DEFAULT 0,
 discount DECIMAL(12,2) DEFAULT 0,tax DECIMAL(12,2) DEFAULT 0,total DECIMAL(12,2) DEFAULT 0,notes TEXT,created_by INT UNSIGNED NULL,received_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_purchase_supplier FOREIGN KEY(supplier_id) REFERENCES suppliers(id),CONSTRAINT fk_purchase_creator FOREIGN KEY(created_by) REFERENCES users(id),CONSTRAINT fk_purchase_receiver FOREIGN KEY(received_by) REFERENCES users(id),
 CONSTRAINT chk_purchases_values CHECK(subtotal>=0 AND discount>=0 AND tax>=0 AND total>=0),
 INDEX idx_purchases_status(status)
) ENGINE=InnoDB;

CREATE TABLE purchase_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,purchase_id BIGINT UNSIGNED NOT NULL,medicine_id INT UNSIGNED NOT NULL,batch_number VARCHAR(60) NOT NULL,
 expiry_date DATE NOT NULL,quantity INT UNSIGNED NOT NULL,purchase_price DECIMAL(12,2) UNSIGNED NOT NULL,selling_price DECIMAL(12,2) UNSIGNED NOT NULL,
 line_total DECIMAL(12,2) UNSIGNED NOT NULL,
 CONSTRAINT fk_pi_purchase FOREIGN KEY(purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
 CONSTRAINT fk_pi_medicine FOREIGN KEY(medicine_id) REFERENCES medicines(id),
 CONSTRAINT chk_purchase_item_quantity CHECK(quantity>0),
 CONSTRAINT chk_purchase_item_prices CHECK(purchase_price>=0 AND selling_price>=0)
) ENGINE=InnoDB;

CREATE TABLE sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,invoice_number VARCHAR(40) NOT NULL UNIQUE,patient_id INT UNSIGNED NULL,
 status ENUM('completed','cancelled','refunded') DEFAULT 'completed',subtotal DECIMAL(12,2) UNSIGNED NOT NULL,discount DECIMAL(12,2) UNSIGNED DEFAULT 0,
 tax DECIMAL(12,2) UNSIGNED DEFAULT 0,total DECIMAL(12,2) UNSIGNED NOT NULL,payment_method ENUM('cash','card','mobile','insurance') DEFAULT 'cash',
 amount_paid DECIMAL(12,2) UNSIGNED DEFAULT 0,change_amount DECIMAL(12,2) UNSIGNED DEFAULT 0,notes TEXT,created_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,cancelled_at TIMESTAMP NULL,
 CONSTRAINT fk_sale_patient FOREIGN KEY(patient_id) REFERENCES patients(id), CONSTRAINT fk_sale_user FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT chk_sales_values CHECK(subtotal>=0 AND discount>=0 AND tax>=0 AND total>=0 AND amount_paid>=0 AND change_amount>=0),
 INDEX idx_sales_date(created_at),INDEX idx_sales_status(status)
) ENGINE=InnoDB;

CREATE TABLE sale_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sale_id BIGINT UNSIGNED NOT NULL,medicine_id INT UNSIGNED NOT NULL,batch_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,unit_price DECIMAL(12,2) UNSIGNED NOT NULL,purchase_cost DECIMAL(12,2) UNSIGNED NOT NULL,line_total DECIMAL(12,2) UNSIGNED NOT NULL,
 CONSTRAINT fk_si_sale FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE,CONSTRAINT fk_si_medicine FOREIGN KEY(medicine_id) REFERENCES medicines(id),CONSTRAINT fk_si_batch FOREIGN KEY(batch_id) REFERENCES medicine_batches(id),
 CONSTRAINT chk_sale_item_quantity CHECK(quantity>0),
 CONSTRAINT chk_sale_item_values CHECK(unit_price>=0 AND purchase_cost>=0 AND line_total>=0),
 INDEX idx_sale_items_sale(sale_id)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,batch_id BIGINT UNSIGNED NOT NULL,movement_type ENUM('purchase','sale','sale_cancel','adjustment','expired','refund') NOT NULL,
 quantity INT NOT NULL,reference_type VARCHAR(30),reference_id BIGINT UNSIGNED NULL,note VARCHAR(255),created_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sm_batch FOREIGN KEY(batch_id) REFERENCES medicine_batches(id),CONSTRAINT fk_sm_user FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT chk_stock_movement_quantity CHECK(quantity<>0),
 INDEX idx_sm_batch_created(batch_id,created_at),INDEX idx_stock_movements_reference(reference_type,reference_id)
) ENGINE=InnoDB;

CREATE TABLE prescriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,patient_id INT UNSIGNED NOT NULL,prescribed_by VARCHAR(150),prescription_date DATE,
 file_name VARCHAR(255) NOT NULL,stored_name VARCHAR(255) NOT NULL,mime_type VARCHAR(100) NOT NULL,file_size INT UNSIGNED NOT NULL,
 status ENUM('pending','verified','rejected') DEFAULT 'pending',notes TEXT,uploaded_by INT UNSIGNED NULL,verified_by INT UNSIGNED NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_pres_patient FOREIGN KEY(patient_id) REFERENCES patients(id),CONSTRAINT fk_pres_uploader FOREIGN KEY(uploaded_by) REFERENCES users(id),CONSTRAINT fk_pres_verifier FOREIGN KEY(verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,type ENUM('low_stock','expired','expiry_30','expiry_60','pending_purchase') NOT NULL,title VARCHAR(150) NOT NULL,
 message VARCHAR(255) NOT NULL,link VARCHAR(255),reference_id BIGINT UNSIGNED,is_read TINYINT(1) DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_notifications_read(type,is_read),UNIQUE KEY uq_notification_target(type,reference_id)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,action VARCHAR(100) NOT NULL,description VARCHAR(255),target_id BIGINT UNSIGNED,
 ip_address VARCHAR(45),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_audit_user FOREIGN KEY(user_id) REFERENCES users(id),INDEX idx_audit_action(action),INDEX idx_audit_created(created_at)
) ENGINE=InnoDB;

CREATE TABLE settings (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,setting_key VARCHAR(100) NOT NULL UNIQUE,setting_value VARCHAR(255) NOT NULL,
 setting_group VARCHAR(50) DEFAULT 'general',updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO users(name,username,email,password_hash,role) VALUES
('System Administrator','admin','admin@medicare.test','$2y$10$OEssfU7hwkbqjE81dJHwGODZNj7Duq1FPv8tHn0NcCyC0tDWku7ry','admin'),
('Ayesha Khan','ayesha','pharmacist@medicare.test','$2y$10$OEssfU7hwkbqjE81dJHwGODZNj7Duq1FPv8tHn0NcCyC0tDWku7ry','pharmacist');
INSERT INTO categories(name,description) VALUES ('Analgesics','Pain relief medicines'),('Antibiotics','Antibiotic medicines'),('Antacids','Digestive acid control'),('Antihistamines','Allergy medicines'),('Vitamins','Vitamin supplements'),('Cardiovascular','Heart and blood pressure medicines');
INSERT INTO manufacturers(name,phone) VALUES ('MediPharm Pakistan','+92-300-1111111'),('HealthCare Labs','+92-300-2222222'),('Geno Pharmaceuticals','+92-300-3333333'),('Global Pharma','+92-300-4444444');
INSERT INTO suppliers(name,contact_person,phone,email,address) VALUES ('Pak Medical Distributors','Tariq Mahmood','+92-300-5555555','tariq@pakmed.example','Lahore, Pakistan'),('Swift Pharma Supply','Sara Ali','+92-300-6666666','sara@swiftpharma.example','Islamabad, Pakistan');
INSERT INTO settings(setting_key,setting_value,setting_group) VALUES ('pharmacy_name','MediCare','general'),('pharmacy_address','123 Health Avenue, Lahore','general'),('pharmacy_phone','+92-42-111-3600','general'),('low_stock_threshold','10','inventory'),('expiry_warning_days','60','inventory'),('tax_rate','5','billing'),('currency','PKR','billing');

INSERT INTO patients(patient_code,name,phone,email,address,date_of_birth,gender) VALUES
('PAT-0001','Muhammad Ali','+92-300-1010101','ali@example.test','Lahore','1992-04-12','Male'),
('PAT-0002','Fatima Zahra','+92-300-2020202','fatima@example.test','Islamabad','1988-09-23','Female'),
('PAT-0003','Ahmed Raza','+92-300-3030303','ahmed@example.test','Rawalpindi','2001-01-17','Male');

INSERT INTO medicines(medicine_code,brand_name,generic_name,category_id,manufacturer_id,strength,dosage_form,unit,reorder_level,description) VALUES
('MED-001','Panadol','Paracetamol',1,1,'500 mg','Tablet','Tablet',20,'Fever and mild pain relief'),
('MED-002','Augmentin','Co-amoxiclav',2,2,'625 mg','Tablet','Tablet',10,'Broad-spectrum antibiotic'),
('MED-003','Risek','Omeprazole',3,1,'20 mg','Capsule','Capsule',15,'Acid reflux and ulcer treatment'),
('MED-004','Citizine','Cetirizine',4,3,'10 mg','Tablet','Tablet',15,'Antihistamine for allergies'),
('MED-005','Surbex-T','Vitamin B Complex',5,4,'N/A','Tablet','Tablet',25,'Vitamin B supplementation'),
('MED-006','Concor','Bisoprolol',6,2,'5 mg','Tablet','Tablet',10,'Blood pressure and heart treatment');

INSERT INTO medicine_batches(medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,created_by) VALUES
(1,'PND-2401',DATE_ADD(CURDATE(),INTERVAL 180 DAY),120,18.00,25.00,1),
(1,'PND-2308',DATE_ADD(CURDATE(),INTERVAL 25 DAY),8,17.50,25.00,1),
(2,'AUG-2403',DATE_ADD(CURDATE(),INTERVAL 300 DAY),60,95.00,130.00,1),
(3,'RSK-2402',DATE_ADD(CURDATE(),INTERVAL 45 DAY),12,55.00,78.00,1),
(4,'CTZ-2306',DATE_ADD(CURDATE(),INTERVAL 15 DAY),5,32.00,45.00,1),
(5,'SBX-2405',DATE_ADD(CURDATE(),INTERVAL 400 DAY),150,70.00,95.00,1),
(6,'CON-2401',DATE_ADD(CURDATE(),INTERVAL 500 DAY),35,110.00,150.00,1),
(1,'PND-EXPIRED',DATE_SUB(CURDATE(),INTERVAL 10 DAY),20,17.00,25.00,1);

INSERT INTO purchases(purchase_number,supplier_id,status,purchase_date,invoice_number,subtotal,total,created_by,received_by)
VALUES ('PO-DEMO-001',1,'received',DATE_SUB(CURDATE(),INTERVAL 15 DAY),'SP-10452',900.00,900.00,1,1);
INSERT INTO purchase_items(purchase_id,medicine_id,batch_number,expiry_date,quantity,purchase_price,selling_price,line_total)
VALUES (1,1,'PND-2401',DATE_ADD(CURDATE(),INTERVAL 180 DAY),50,18.00,25.00,900.00);

INSERT INTO sales(invoice_number,patient_id,status,subtotal,discount,tax,total,payment_method,amount_paid,change_amount,created_by,created_at)
VALUES ('INV-DEMO-001',1,'completed',50.00,0.00,2.50,52.50,'cash',60.00,7.50,2,DATE_SUB(CURDATE(),INTERVAL 1 DAY));
INSERT INTO sale_items(sale_id,medicine_id,batch_id,quantity,unit_price,purchase_cost,line_total)
VALUES (1,1,1,2,25.00,18.00,50.00);