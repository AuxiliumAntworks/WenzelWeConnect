-- Match the local address primary key without truncating BIGINT values.
-- Strict conversion applies even when this session previously allowed coercion.
SET @wz_mssql_address_previous_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = CONCAT_WS(',',NULLIF(@wz_mssql_address_previous_mode,''),'STRICT_ALL_TABLES');
ALTER TABLE mssql_address_number_errors
 MODIFY customer_address_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_mssql_address_error_address FOREIGN KEY(customer_address_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
SET SESSION sql_mode = @wz_mssql_address_previous_mode;
