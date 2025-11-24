-- CO2 / GHG alapadatok
CREATE TABLE IF NOT EXISTS activity_data (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  scope ENUM('S1','S2','S3') NOT NULL,
  type VARCHAR(100) NOT NULL,
  quantity DECIMAL(20,3) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  source VARCHAR(255) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_period (period_start, period_end)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- aggregált / kalkulált eredmények (ebből számol a trend)
CREATE TABLE IF NOT EXISTS emissions_calc (
  id INT AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('S1','S2','S3') NOT NULL,
  co2e_kg DECIMAL(20,3) NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ec_period (period_start, period_end),
  INDEX idx_ec_scope (scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- célkitűzések / targetek
CREATE TABLE IF NOT EXISTS targets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  baseline_year INT NOT NULL,
  target_year INT NOT NULL,
  target_value DECIMAL(12,3) NOT NULL,
  unit VARCHAR(50) DEFAULT 'kgCO2e',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- kockázatok / lehetőségek
CREATE TABLE IF NOT EXISTS risks_opps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category ENUM('risk','opportunity') NOT NULL,
  title VARCHAR(255) NOT NULL,
  impact TEXT NULL,
  mitigation TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
