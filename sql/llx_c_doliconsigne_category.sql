-- Copyright (C) 2026 jazzmasterdonkey
-- GPLv3 or later
-- Deposit categories (dictionary): one amount per bottle category

CREATE TABLE llx_c_doliconsigne_category (
  rowid             integer AUTO_INCREMENT PRIMARY KEY,
  code              varchar(16) NOT NULL,
  label             varchar(128) NOT NULL,
  amount            double(24,8) NOT NULL DEFAULT 0,
  fk_product        integer DEFAULT NULL,
  fk_product_return integer DEFAULT NULL,
  active            tinyint DEFAULT 1 NOT NULL
) ENGINE=innodb;
