-- GaoMaja geography master (utf8mb4 for Marathi)
-- Chain: रिजन → लोकसभा → जिला → विधानसभा → तालुका → पंचायत_समिति → सर्कल → ग्रामपंचायत → गाँव

CREATE DATABASE IF NOT EXISTS gaomaja
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE gaomaja;

SET NAMES utf8mb4;

-- 1. रिजन
CREATE TABLE IF NOT EXISTS regions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  region_code VARCHAR(32) NOT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  headquarters VARCHAR(191) DEFAULT NULL,
  district_count INT DEFAULT NULL,
  assembly_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  gmuf_project_count INT DEFAULT NULL,
  UNIQUE KEY uq_region_code (region_code),
  KEY idx_region_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. लोकसभा
CREATE TABLE IF NOT EXISTS loksabhas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  eci_no VARCHAR(32) DEFAULT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  reservation VARCHAR(64) DEFAULT NULL,
  district_count INT DEFAULT NULL,
  assembly_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  gmuf_selected_assembly VARCHAR(255) DEFAULT NULL,
  search_name VARCHAR(191) DEFAULT NULL,
  remark TEXT DEFAULT NULL,
  UNIQUE KEY uq_ls_lgd (lgd_code),
  KEY idx_ls_name (name_mr),
  KEY idx_ls_eci (eci_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. जिला
CREATE TABLE IF NOT EXISTS districts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  census_2011_code VARCHAR(32) DEFAULT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  old_name_2008 VARCHAR(191) DEFAULT NULL,
  region_code VARCHAR(32) DEFAULT NULL,
  region_name VARCHAR(191) DEFAULT NULL,
  zp_lgd_code VARCHAR(32) DEFAULT NULL,
  is_zp VARCHAR(32) DEFAULT NULL,
  gmuf_phase VARCHAR(64) DEFAULT NULL,
  loksabha VARCHAR(191) DEFAULT NULL,
  assembly_main_count INT DEFAULT NULL,
  taluka_count INT DEFAULT NULL,
  panchayat_samiti_count INT DEFAULT NULL,
  zp_circle_count INT DEFAULT NULL,
  gram_panchayat_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  gmuf_selected_assembly VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY uq_dist_lgd (lgd_code),
  KEY idx_dist_region (region_code),
  KEY idx_dist_ls (loksabha),
  KEY idx_dist_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. विधानसभा
CREATE TABLE IF NOT EXISTS vidhansabhas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  eci_no VARCHAR(32) DEFAULT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  search_name VARCHAR(191) DEFAULT NULL,
  reservation VARCHAR(64) DEFAULT NULL,
  loksabha_eci VARCHAR(32) DEFAULT NULL,
  loksabha_name VARCHAR(191) DEFAULT NULL,
  main_district_code VARCHAR(32) DEFAULT NULL,
  main_district_name VARCHAR(191) DEFAULT NULL,
  all_districts VARCHAR(255) DEFAULT NULL,
  region_name VARCHAR(191) DEFAULT NULL,
  taluka_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  gp_count INT DEFAULT NULL,
  urban_rural VARCHAR(64) DEFAULT NULL,
  project_type VARCHAR(128) DEFAULT NULL,
  gmuf_selection VARCHAR(128) DEFAULT NULL,
  gmuf_note TEXT DEFAULT NULL,
  remark TEXT DEFAULT NULL,
  help_district_search VARCHAR(191) DEFAULT NULL,
  mla_2024 VARCHAR(191) DEFAULT NULL,
  party_2024 VARCHAR(128) DEFAULT NULL,
  mla_mobile VARCHAR(64) DEFAULT NULL,
  mla_email VARCHAR(191) DEFAULT NULL,
  mla_status VARCHAR(64) DEFAULT NULL,
  UNIQUE KEY uq_vs_lgd (lgd_code),
  KEY idx_vs_eci (eci_no),
  KEY idx_vs_dist (main_district_code),
  KEY idx_vs_ls (loksabha_name),
  KEY idx_vs_region (region_name),
  KEY idx_vs_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. तालुका
CREATE TABLE IF NOT EXISTS talukas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  census_2011_code VARCHAR(32) DEFAULT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  district_code VARCHAR(32) DEFAULT NULL,
  district_name VARCHAR(191) DEFAULT NULL,
  region_name VARCHAR(191) DEFAULT NULL,
  ps_code VARCHAR(32) DEFAULT NULL,
  ps_name VARCHAR(191) DEFAULT NULL,
  vidhansabha VARCHAR(191) DEFAULT NULL,
  zp_circle VARCHAR(191) DEFAULT NULL,
  gp_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  name_source_mr VARCHAR(191) DEFAULT NULL,
  help_district VARCHAR(191) DEFAULT NULL,
  help_vidhansabha VARCHAR(191) DEFAULT NULL,
  UNIQUE KEY uq_tal_lgd (lgd_code),
  KEY idx_tal_dist (district_code),
  KEY idx_tal_vs (vidhansabha),
  KEY idx_tal_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. पंचायत समिती
CREATE TABLE IF NOT EXISTS panchayat_samitis (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  district_code VARCHAR(32) DEFAULT NULL,
  district_name VARCHAR(191) DEFAULT NULL,
  main_taluka_code VARCHAR(32) DEFAULT NULL,
  main_taluka_name VARCHAR(191) DEFAULT NULL,
  other_talukas VARCHAR(255) DEFAULT NULL,
  gp_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  UNIQUE KEY uq_ps_lgd (lgd_code),
  KEY idx_ps_dist (district_code),
  KEY idx_ps_tal (main_taluka_code),
  KEY idx_ps_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. सर्कल (ZP सर्कल)
CREATE TABLE IF NOT EXISTS zp_circles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zp_circle_id VARCHAR(32) NOT NULL,
  district_code VARCHAR(32) DEFAULT NULL,
  district_name VARCHAR(191) DEFAULT NULL,
  circle_no_2023 VARCHAR(32) DEFAULT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  name_mr VARCHAR(191) DEFAULT NULL,
  taluka_code VARCHAR(32) DEFAULT NULL,
  taluka_name VARCHAR(191) DEFAULT NULL,
  ps_group VARCHAR(255) DEFAULT NULL,
  vidhansabha VARCHAR(191) DEFAULT NULL,
  gp_count INT DEFAULT NULL,
  village_count INT DEFAULT NULL,
  source_match VARCHAR(191) DEFAULT NULL,
  help_district VARCHAR(191) DEFAULT NULL,
  help_vidhansabha VARCHAR(191) DEFAULT NULL,
  UNIQUE KEY uq_circle_id (zp_circle_id),
  KEY idx_cir_dist (district_code),
  KEY idx_cir_tal (taluka_code),
  KEY idx_cir_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. ग्रामपंचायत
CREATE TABLE IF NOT EXISTS gram_panchayats (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  district_code VARCHAR(32) DEFAULT NULL,
  district_name VARCHAR(191) DEFAULT NULL,
  taluka_code VARCHAR(32) DEFAULT NULL,
  taluka_name VARCHAR(191) DEFAULT NULL,
  ps_code VARCHAR(32) DEFAULT NULL,
  ps_name VARCHAR(191) DEFAULT NULL,
  zp_circle_id VARCHAR(32) DEFAULT NULL,
  zp_circle_name VARCHAR(191) DEFAULT NULL,
  vs_eci VARCHAR(32) DEFAULT NULL,
  vidhansabha VARCHAR(191) DEFAULT NULL,
  other_vidhansabha VARCHAR(255) DEFAULT NULL,
  loksabha VARCHAR(191) DEFAULT NULL,
  village_count INT DEFAULT NULL,
  help_vidhansabha VARCHAR(191) DEFAULT NULL,
  sarpanch_2022 VARCHAR(191) DEFAULT NULL,
  mobile_2022 VARCHAR(64) DEFAULT NULL,
  other_contact_2022 VARCHAR(191) DEFAULT NULL,
  address_2022 TEXT DEFAULT NULL,
  email_2022 VARCHAR(191) DEFAULT NULL,
  sarpanch_match VARCHAR(191) DEFAULT NULL,
  UNIQUE KEY uq_gp_lgd (lgd_code),
  KEY idx_gp_dist (district_code),
  KEY idx_gp_tal (taluka_code),
  KEY idx_gp_ps (ps_code),
  KEY idx_gp_circle (zp_circle_id),
  KEY idx_gp_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. गाँव
CREATE TABLE IF NOT EXISTS villages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lgd_code VARCHAR(32) NOT NULL,
  census_2011_code VARCHAR(32) DEFAULT NULL,
  name_mr VARCHAR(191) NOT NULL,
  name_en VARCHAR(191) DEFAULT NULL,
  type VARCHAR(64) DEFAULT NULL,
  status VARCHAR(64) DEFAULT NULL,
  district_code VARCHAR(32) DEFAULT NULL,
  district_name VARCHAR(191) DEFAULT NULL,
  taluka_code VARCHAR(32) DEFAULT NULL,
  taluka_name VARCHAR(191) DEFAULT NULL,
  ps_code VARCHAR(32) DEFAULT NULL,
  ps_name VARCHAR(191) DEFAULT NULL,
  gp_code VARCHAR(32) DEFAULT NULL,
  gp_name VARCHAR(191) DEFAULT NULL,
  zp_circle_id VARCHAR(32) DEFAULT NULL,
  zp_circle_name VARCHAR(191) DEFAULT NULL,
  ps_group VARCHAR(255) DEFAULT NULL,
  vs_eci VARCHAR(32) DEFAULT NULL,
  vidhansabha VARCHAR(191) DEFAULT NULL,
  other_vidhansabha VARCHAR(255) DEFAULT NULL,
  loksabha VARCHAR(191) DEFAULT NULL,
  region_name VARCHAR(191) DEFAULT NULL,
  gmuf_selection VARCHAR(128) DEFAULT NULL,
  remark TEXT DEFAULT NULL,
  UNIQUE KEY uq_vil_lgd (lgd_code),
  KEY idx_vil_dist (district_code),
  KEY idx_vil_tal (taluka_code),
  KEY idx_vil_gp (gp_code),
  KEY idx_vil_circle (zp_circle_id),
  KEY idx_vil_name (name_mr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo seed (optional — remove after real CSV upload)
INSERT INTO regions (region_code, name_mr, name_en, headquarters, district_count)
VALUES ('R01', 'नागपूर', 'Nagpur', 'नागपूर', 1)
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO loksabhas (lgd_code, eci_no, name_mr, name_en)
VALUES ('LS01', '10', 'नागपूर', 'Nagpur')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO districts (lgd_code, name_mr, name_en, region_code, region_name, loksabha)
VALUES ('D01', 'नागपूर', 'Nagpur', 'R01', 'नागपूर', 'नागपूर')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO vidhansabhas (lgd_code, eci_no, name_mr, name_en, loksabha_name, main_district_code, main_district_name, region_name)
VALUES ('VS01', '100', 'नागपूर दक्षिण', 'Nagpur South', 'नागपूर', 'D01', 'नागपूर', 'नागपूर')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO talukas (lgd_code, name_mr, name_en, district_code, district_name, region_name, vidhansabha)
VALUES ('T01', 'नागपूर ग्रामीण', 'Nagpur Rural', 'D01', 'नागपूर', 'नागपूर', 'नागपूर दक्षिण')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO panchayat_samitis (lgd_code, name_mr, name_en, district_code, district_name, main_taluka_code, main_taluka_name)
VALUES ('PS01', 'नागपूर', 'Nagpur', 'D01', 'नागपूर', 'T01', 'नागपूर ग्रामीण')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO zp_circles (zp_circle_id, district_code, district_name, circle_no_2023, name_en, name_mr, taluka_code, taluka_name, vidhansabha)
VALUES ('C01', 'D01', 'नागपूर', '1', 'Nagpur Circle 1', 'नागपूर सर्कल १', 'T01', 'नागपूर ग्रामीण', 'नागपूर दक्षिण')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO gram_panchayats (lgd_code, name_mr, name_en, district_code, district_name, taluka_code, taluka_name, ps_code, ps_name, zp_circle_id, zp_circle_name, vidhansabha, loksabha)
VALUES ('GP01', 'उमरेड', 'Umred', 'D01', 'नागपूर', 'T01', 'नागपूर ग्रामीण', 'PS01', 'नागपूर', 'C01', 'नागपूर सर्कल १', 'नागपूर दक्षिण', 'नागपूर')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);

INSERT INTO villages (lgd_code, name_mr, name_en, district_code, district_name, taluka_code, taluka_name, ps_code, ps_name, gp_code, gp_name, zp_circle_id, zp_circle_name, vidhansabha, loksabha, region_name)
VALUES ('V01', 'उमरेड गाव', 'Umred Village', 'D01', 'नागपूर', 'T01', 'नागपूर ग्रामीण', 'PS01', 'नागपूर', 'GP01', 'उमरेड', 'C01', 'नागपूर सर्कल १', 'नागपूर दक्षिण', 'नागपूर', 'नागपूर')
ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr);
