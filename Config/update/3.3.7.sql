# The content of a block group is kept in a MEDIUMTEXT. The install script created a TEXT, which holds
# 64 KB, on a shop that activated the module without going through an update.
#
# The character set of the column is kept. The step is skipped when the column is already larger, and on
# a shop where the module was never activated, which has no table yet.

SET @thelia_blocks_step = (
    SELECT CONCAT('ALTER TABLE `block_group_i18n` MODIFY `json_content` MEDIUMTEXT CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'block_group_i18n' AND COLUMN_NAME = 'json_content' AND DATA_TYPE = 'text'
);
SET @thelia_blocks_step = IFNULL(@thelia_blocks_step, 'DO 0');
PREPARE thelia_blocks_statement FROM @thelia_blocks_step;
EXECUTE thelia_blocks_statement;
DEALLOCATE PREPARE thelia_blocks_statement;
