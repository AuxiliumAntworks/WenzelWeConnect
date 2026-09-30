-- Current production precondition (29.09.2026): all six tables exist and are empty.
-- This patch changes only inherited utf8mb3 fields and table defaults. Explicit
-- ascii fields and MariaDB JSON aliases (utf8mb4_bin) remain unchanged.

ALTER TABLE tenant_offer_status_audit
  MODIFY old_status VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  MODIFY new_status VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE tenant_operation_permissions
  MODIFY area ENUM('mail','numbering') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE tenant_mail_settings
  MODIFY smtp_password_encrypted TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE tenant_number_reservations
  DROP FOREIGN KEY tenant_number_reservations_ibfk_1;

ALTER TABLE tenant_number_ranges
  MODIFY kind ENUM('offers','customers','cooperations') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE tenant_number_reservations
  MODIFY kind ENUM('offers','customers','cooperations') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  ADD CONSTRAINT tenant_number_reservations_ibfk_1 FOREIGN KEY(tenant_id,kind)
    REFERENCES tenant_number_ranges(tenant_id,kind) ON DELETE RESTRICT;

ALTER TABLE tenant_operation_audit
  MODIFY area ENUM('mail','numbering') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  MODIFY reason VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
