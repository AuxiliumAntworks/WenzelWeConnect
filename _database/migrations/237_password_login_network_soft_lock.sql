-- Netzwerkgebundener Soft-Lock gegen gezielte Account-Lockout-Angriffe.
-- Es wird nur ein SHA-256-Hash des IPv4-/24- bzw. IPv6-/64-Netzes gespeichert.

ALTER TABLE users
    ADD COLUMN failed_login_network_key CHAR(64) NULL AFTER failed_login_count;
