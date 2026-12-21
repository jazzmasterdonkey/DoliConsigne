-- Copyright (C) 2026 jazzmasterdonkey
-- GPLv3 or later
-- Deposit bottles brought back, per category, on a delivery note or directly on an invoice

CREATE TABLE llx_doliconsigne_return (
  rowid          integer AUTO_INCREMENT PRIMARY KEY,
  fk_expedition  integer DEFAULT NULL,
  fk_facture     integer DEFAULT NULL,
  fk_category    integer NOT NULL,
  qty            double(24,8) NOT NULL DEFAULT 0,
  date_creation  datetime,
  fk_user_creat  integer
) ENGINE=innodb;
