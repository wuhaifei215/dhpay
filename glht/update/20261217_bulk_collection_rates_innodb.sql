-- 在应用数据库中执行。仅转换产品和商户费率两张配置表的存储引擎。
-- 已是 InnoDB 的表会跳过，避免重复重建。
SET @fee_engine_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_product' AND ENGINE <> 'InnoDB'),
    'ALTER TABLE pay_product ENGINE=InnoDB',
    'DO 0'
);
PREPARE fee_engine_stmt FROM @fee_engine_sql;
EXECUTE fee_engine_stmt;
DEALLOCATE PREPARE fee_engine_stmt;

SET @fee_engine_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_userrate' AND ENGINE <> 'InnoDB'),
    'ALTER TABLE pay_userrate ENGINE=InnoDB',
    'DO 0'
);
PREPARE fee_engine_stmt FROM @fee_engine_sql;
EXECUTE fee_engine_stmt;
DEALLOCATE PREPARE fee_engine_stmt;

-- 旧版安装表只有比例费率。默认值保留原来的按比例收费规则。
SET @fee_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_userrate')
    AND NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_userrate' AND COLUMN_NAME = 'rate_type'),
    'ALTER TABLE pay_userrate ADD COLUMN rate_type TINYINT(1) UNSIGNED NOT NULL DEFAULT 0',
    'DO 0'
);
PREPARE fee_column_stmt FROM @fee_column_sql;
EXECUTE fee_column_stmt;
DEALLOCATE PREPARE fee_column_stmt;

SET @fee_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_userrate')
    AND NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pay_userrate' AND COLUMN_NAME = 'sxffixed'),
    'ALTER TABLE pay_userrate ADD COLUMN sxffixed DECIMAL(10,4) NOT NULL DEFAULT 0.0000',
    'DO 0'
);
PREPARE fee_column_stmt FROM @fee_column_sql;
EXECUTE fee_column_stmt;
DEALLOCATE PREPARE fee_column_stmt;
