CREATE TABLE migrations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  migration VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  batch INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE employee (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ecode VARCHAR(64) NULL
) ENGINE=InnoDB;

CREATE TABLE muser (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NULL,
  levid INT NULL,
  role_type INT NULL,
  username VARCHAR(255) NULL,
  uname VARCHAR(255) NULL,
  spassword VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  guard_name VARCHAR(255) NOT NULL,
  UNIQUE KEY roles_name_guard_unique (name, guard_name)
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  guard_name VARCHAR(255) NOT NULL,
  UNIQUE KEY permissions_name_guard_unique (name, guard_name)
) ENGINE=InnoDB;

CREATE TABLE model_has_roles (
  role_id BIGINT UNSIGNED NOT NULL,
  model_type VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  model_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, model_id, model_type),
  KEY model_has_roles_model_id_model_type_index (model_id, model_type)
) ENGINE=InnoDB;

CREATE TABLE model_has_permissions (
  permission_id BIGINT UNSIGNED NOT NULL,
  model_type VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  model_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (permission_id, model_id, model_type),
  KEY model_has_permissions_model_id_model_type_index (model_id, model_type)
) ENGINE=InnoDB;

CREATE TABLE role_has_permissions (
  permission_id BIGINT UNSIGNED NOT NULL,
  role_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (permission_id, role_id)
) ENGINE=InnoDB;

INSERT INTO migrations (migration, batch)
VALUES ('2026_08_22_000001_add_half_day_mode_to_benefit_table', 7);

INSERT INTO employee (id, ecode) VALUES (1, 'SQL-EMP-1');
INSERT INTO roles (id, name, guard_name) VALUES
  (1, 'employee', 'web'),
  (2, 'admin', 'web');
INSERT INTO permissions (id, name, guard_name)
VALUES (1, 'employee leave print', 'web');
INSERT INTO role_has_permissions (permission_id, role_id) VALUES (1, 1);
INSERT INTO muser (id, employee_id, username, uname) VALUES
  (1, 1, 'sql-employee', 'sql-employee'),
  (2, NULL, 'sql-admin', 'sql-admin');
INSERT INTO model_has_roles (role_id, model_type, model_id) VALUES
  (1, 'App\\Models\\UserManagement\\UserModel', 1),
  (2, 'App\\Models\\UserManagement\\UserModel', 2);
