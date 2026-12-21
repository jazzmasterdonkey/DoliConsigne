-- Copyright (C) 2026 jazzmasterdonkey
-- GPLv3 or later

ALTER TABLE llx_doliconsigne_return ADD INDEX idx_doliconsigne_return_expedition (fk_expedition);
ALTER TABLE llx_doliconsigne_return ADD INDEX idx_doliconsigne_return_facture (fk_facture);
ALTER TABLE llx_doliconsigne_return ADD INDEX idx_doliconsigne_return_category (fk_category);
