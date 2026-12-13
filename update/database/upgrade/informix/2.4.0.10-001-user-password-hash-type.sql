-- Exponential Basic 2.4.0.10: password hash type, password_hash() storage and password expiry.
--
-- eZUser_User keeps its Password column (the legacy hash) and gets:
--   PasswordHash      the password_hash() hash (bcrypt by default)
--   PasswordHashType  how the password is stored: 0 legacy (format of Password), 1 md5, 4 mysql,
--                     6 bcrypt, 7 php_default, 8 bcrypt_md5 and 9 bcrypt_mysql (wrapped legacy hashes)
--   PasswordExpired   1: the user must choose a new password at the next login
--   PasswordChanged   Unix time the password was last set (0: unknown), for PasswordMaxAge
--
-- Run it with: php bin/shell/php/ezupgradedatabase.php
-- The runner skips a column that exists, so this file can run again after a stop half way.

ALTER TABLE eZUser_User ADD PasswordHash varchar(255) default NULL;
ALTER TABLE eZUser_User ADD PasswordHashType int default 0 NOT NULL;
ALTER TABLE eZUser_User ADD PasswordExpired int default 0 NOT NULL;
ALTER TABLE eZUser_User ADD PasswordChanged int default 0 NOT NULL;
