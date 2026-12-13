<?php
//
// Definition of eZPasswordHash class
//
// This source file is part of Exponential Basic, publishing software.
//
// Copyright (C) 7x. All rights reserved.
//
// This program is free software; you can redistribute it and/or
// modify it under the terms of the GNU General Public License
// as published by the Free Software Foundation; either version 2
// of the License, or (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with this program; if not, write to the Free Software
// Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, US
//

//!! eZUser
//! Password hash types, hashing, verification and the legacy cutoff.
/*!
  Exponential Basic stored passwords as one unsalted hash in eZUser_User.Password:
  the MySQL 4.1 PASSWORD() format ('*' and 40 upper case hex digits, a double
  SHA-1) on MySQL, MariaDB and SQLite, and an md5 hash (32 hex digits) on
  PostgreSQL and Informix. Both are fast hashes without a salt.

  Since 2.4.0.10 a password is stored with password_hash() in the column
  eZUser_User.PasswordHash, and eZUser_User.PasswordHashType says how it was
  made. The type numbers are the ones of the Exponential 6 ezuser table
  (password_hash_type), with two more for wrapped legacy hashes:

  - TYPE_LEGACY (0): not set yet. The hash is the one in eZUser_User.Password
    and its format tells which legacy type it is (detectLegacyType()).
  - TYPE_MD5 (1), TYPE_MYSQL (4): a legacy hash in eZUser_User.Password.
  - TYPE_BCRYPT (6), TYPE_PHP_DEFAULT (7): password_hash() of the password.
  - TYPE_BCRYPT_MD5 (8), TYPE_BCRYPT_MYSQL (9): password_hash() of the legacy
    hash ("wrapped"). bin/shell/php/ezuserpasswords.php wraps every legacy
    hash at once, so no fast hash is left in the database; at the user's next
    login the password is stored again as TYPE_PHP_DEFAULT.

  Every comparison is timing safe: password_verify() for the password_hash()
  types and hash_equals() for the legacy ones.

  Settings, site.ini [eZUserMain]:
  - PasswordHashAlgorithm: default (PASSWORD_DEFAULT), bcrypt, argon2i or argon2id.
  - PasswordHashCost: the bcrypt cost; empty for PHP's own default.
  - PasswordRehashAtLogin: enabled (default) stores the password again at login
    when its type or its algorithm/cost differs from the settings above.
  - LegacyPasswordCutoff: disabled (default), enabled, or a date (YYYY-MM-DD) from
    which on a plain legacy hash no longer logs in; the user has to reset the password.
  - LegacyPasswordCutoffIncludesWrapped: enabled also refuses wrapped legacy hashes
    after the cutoff. Default disabled.
  - PasswordMaxAge: days after which a password expires; 0 (default) never.
  - PasswordResetTokenTTL: seconds a password reset link stays valid; default 3600.
*/

class eZPasswordHash
{
    const TYPE_LEGACY = 0;
    const TYPE_MD5 = 1;
    const TYPE_MYSQL = 4;
    const TYPE_BCRYPT = 6;
    const TYPE_PHP_DEFAULT = 7;
    const TYPE_BCRYPT_MD5 = 8;
    const TYPE_BCRYPT_MYSQL = 9;

    /// A hash made once per process, verified when no user was found, so that a
    /// login that does not exist costs the same time as a wrong password.
    private static $DummyHash = null;

    /// Settings set by tests or scripts; they win over site.ini.
    private static $Settings = array();

    /*!
      \static
      The name of a type, as the CLI and the logs show it.
    */
    static function typeName( $type )
    {
        switch ( (int) $type )
        {
            case self::TYPE_LEGACY:       return "legacy";
            case self::TYPE_MD5:          return "md5_password";
            case self::TYPE_MYSQL:        return "mysql";
            case self::TYPE_BCRYPT:       return "bcrypt";
            case self::TYPE_PHP_DEFAULT:  return "php_default";
            case self::TYPE_BCRYPT_MD5:   return "bcrypt_md5";
            case self::TYPE_BCRYPT_MYSQL: return "bcrypt_mysql";
        }
        return "unknown";
    }

    /*!
      \static
      The type of a name returned by typeName(), or false.
    */
    static function typeID( $name )
    {
        foreach ( array( self::TYPE_LEGACY, self::TYPE_MD5, self::TYPE_MYSQL, self::TYPE_BCRYPT,
                         self::TYPE_PHP_DEFAULT, self::TYPE_BCRYPT_MD5, self::TYPE_BCRYPT_MYSQL ) as $type )
        {
            if ( self::typeName( $type ) === strtolower( trim( (string) $name ) ) )
                return $type;
        }
        return false;
    }

    /*!
      \static
      The legacy type of a hash stored in eZUser_User.Password, by its format:
      TYPE_MYSQL for '*' and 40 hex digits, TYPE_MD5 for 32 hex digits, false for
      anything else (empty, or a format Exponential Basic never wrote).
    */
    static function detectLegacyType( $storedHash )
    {
        $storedHash = trim( (string) $storedHash );
        if ( preg_match( '/^\*[0-9A-Fa-f]{40}$/', $storedHash ) )
            return self::TYPE_MYSQL;
        if ( preg_match( '/^[0-9A-Fa-f]{32}$/', $storedHash ) )
            return self::TYPE_MD5;
        return false;
    }

    /*!
      \static
      Whether \a $type is a legacy (unsalted, fast) hash in eZUser_User.Password.
    */
    static function isLegacy( $type )
    {
        return in_array( (int) $type, array( self::TYPE_LEGACY, self::TYPE_MD5, self::TYPE_MYSQL ), true );
    }

    /*!
      \static
      Whether \a $type is a legacy hash wrapped in password_hash().
    */
    static function isWrapped( $type )
    {
        return in_array( (int) $type, array( self::TYPE_BCRYPT_MD5, self::TYPE_BCRYPT_MYSQL ), true );
    }

    /*!
      \static
      Whether \a $type is stored in eZUser_User.PasswordHash (made by password_hash()).
    */
    static function isModern( $type )
    {
        return in_array( (int) $type, array( self::TYPE_BCRYPT, self::TYPE_PHP_DEFAULT,
                                             self::TYPE_BCRYPT_MD5, self::TYPE_BCRYPT_MYSQL ), true );
    }

    /*!
      \static
      The legacy hash of \a $password: md5 for TYPE_MD5, the MySQL 4.1 PASSWORD()
      format for TYPE_MYSQL (computed in PHP, as MySQL 8 no longer has PASSWORD()).
      False for any other type.
    */
    static function legacyHash( $password, $type )
    {
        $password = (string) $password;
        switch ( (int) $type )
        {
            case self::TYPE_MD5:   return md5( $password );
            case self::TYPE_MYSQL: return '*' . strtoupper( sha1( sha1( $password, true ) ) );
        }
        return false;
    }

    /*!
      \static
      The wrapped type for a legacy type, or false.
    */
    static function wrappedType( $legacyType )
    {
        switch ( (int) $legacyType )
        {
            case self::TYPE_MD5:   return self::TYPE_BCRYPT_MD5;
            case self::TYPE_MYSQL: return self::TYPE_BCRYPT_MYSQL;
        }
        return false;
    }

    /*!
      \static
      The legacy type inside a wrapped type, or false.
    */
    static function innerType( $wrappedType )
    {
        switch ( (int) $wrappedType )
        {
            case self::TYPE_BCRYPT_MD5:   return self::TYPE_MD5;
            case self::TYPE_BCRYPT_MYSQL: return self::TYPE_MYSQL;
        }
        return false;
    }

    /*!
      \static
      Normalizes a legacy hash the way legacyHash() writes it, so the comparison
      does not depend on the case a database or an import stored it in.
    */
    static function normalizeLegacy( $hash, $type )
    {
        $hash = trim( (string) $hash );
        return (int) $type == self::TYPE_MYSQL ? strtoupper( $hash ) : strtolower( $hash );
    }

    /*!
      \static
      Wraps the legacy hash \a $legacyHash of type \a $legacyType.
      Returns array( wrapped hash, wrapped type ), or false when the hash is not a
      legacy hash of that type.
    */
    static function wrap( $legacyHash, $legacyType = false )
    {
        if ( $legacyType === false || (int) $legacyType == self::TYPE_LEGACY )
            $legacyType = self::detectLegacyType( $legacyHash );
        if ( $legacyType === false || self::detectLegacyType( $legacyHash ) !== (int) $legacyType )
            return false;

        $hash = self::hash( self::normalizeLegacy( $legacyHash, $legacyType ) );
        if ( $hash === false )
            return false;
        return array( $hash, self::wrappedType( $legacyType ) );
    }

    /*!
      \static
      The algorithm password_hash() is called with, from PasswordHashAlgorithm.
    */
    static function algorithm()
    {
        switch ( strtolower( self::setting( "PasswordHashAlgorithm", "default" ) ) )
        {
            case "bcrypt":
                return PASSWORD_BCRYPT;
            case "argon2i":
                if ( defined( "PASSWORD_ARGON2I" ) )
                    return PASSWORD_ARGON2I;
                break;
            case "argon2id":
                if ( defined( "PASSWORD_ARGON2ID" ) )
                    return PASSWORD_ARGON2ID;
                break;
        }
        return PASSWORD_DEFAULT;
    }

    /*!
      \static
      The options password_hash() is called with: the bcrypt cost from
      PasswordHashCost (4 to 31), or none for PHP's own default.
    */
    static function options()
    {
        $cost = trim( (string) self::setting( "PasswordHashCost", "" ) );
        $algorithm = self::algorithm();
        $isBcrypt = ( $algorithm === PASSWORD_BCRYPT || $algorithm === "2y" || $algorithm === 1 );
        if ( $cost !== "" && ctype_digit( $cost ) && $isBcrypt )
            return array( "cost" => max( 4, min( 31, (int) $cost ) ) );
        return array();
    }

    /*!
      \static
      Whether \a $password can be stored with password_hash(): a string without
      a NUL byte (bcrypt refuses those since PHP 8.4, and cuts them off before).
    */
    static function acceptable( $password )
    {
        return is_string( $password ) && $password !== "" && strpos( $password, "\0" ) === false;
    }

    /*!
      \static
      password_hash() of \a $password with the algorithm and cost of the settings,
      or false when it cannot be hashed.
    */
    static function hash( $password )
    {
        if ( !self::acceptable( $password ) )
            return false;
        try
        {
            $hash = password_hash( $password, self::algorithm(), self::options() );
        }
        catch ( \Throwable $e )
        {
            return false;
        }
        return is_string( $hash ) ? $hash : false;
    }

    /*!
      \static
      Whether \a $password matches the stored \a $hash of type \a $type.
      For TYPE_LEGACY the type is taken from the hash's format.
    */
    static function verify( $password, $hash, $type )
    {
        if ( !is_string( $password ) || $password === "" || !is_string( $hash ) || $hash === "" )
            return false;

        $type = (int) $type;
        if ( $type == self::TYPE_LEGACY )
        {
            $type = self::detectLegacyType( $hash );
            if ( $type === false )
                return false;
        }

        if ( $type == self::TYPE_MD5 || $type == self::TYPE_MYSQL )
        {
            return hash_equals( self::normalizeLegacy( $hash, $type ),
                                (string) self::legacyHash( $password, $type ) );
        }

        if ( $type == self::TYPE_BCRYPT || $type == self::TYPE_PHP_DEFAULT )
            return self::passwordVerify( $password, $hash );

        if ( self::isWrapped( $type ) )
            return self::passwordVerify( self::legacyHash( $password, self::innerType( $type ) ), $hash );

        return false;
    }

    /*!
      \static
      password_verify() that returns false instead of throwing (a NUL byte in the
      password makes bcrypt throw a ValueError on PHP 8.4 and later).
    */
    private static function passwordVerify( $password, $hash )
    {
        try
        {
            return password_verify( (string) $password, (string) $hash );
        }
        catch ( \Throwable $e )
        {
            return false;
        }
    }

    /*!
      \static
      Spends the time of one password_verify(), for logins that do not exist.
    */
    static function dummyVerify( $password )
    {
        if ( self::$DummyHash === null )
            self::$DummyHash = self::hash( "exponential-basic-dummy-password" );
        self::passwordVerify( is_string( $password ) ? $password : "", (string) self::$DummyHash );
        return false;
    }

    /*!
      \static
      Whether a password that just verified against \a $hash of type \a $type
      should be stored again: every legacy and wrapped type, TYPE_BCRYPT, and a
      TYPE_PHP_DEFAULT hash whose algorithm or cost differs from the settings.
    */
    static function needsRehash( $hash, $type )
    {
        if ( (int) $type != self::TYPE_PHP_DEFAULT )
            return true;
        return password_needs_rehash( (string) $hash, self::algorithm(), self::options() );
    }

    /*!
      \static
      Whether rehashing at login is switched on (PasswordRehashAtLogin, default enabled).
    */
    static function rehashAtLogin()
    {
        return strtolower( self::setting( "PasswordRehashAtLogin", "enabled" ) ) != "disabled";
    }

    /*!
      \static
      The time from which plain legacy hashes are refused (LegacyPasswordCutoff),
      or false when there is no cutoff. "enabled" is 0, so it is always active.
    */
    static function cutoffTime()
    {
        $value = trim( (string) self::setting( "LegacyPasswordCutoff", "disabled" ) );
        $lower = strtolower( $value );
        if ( $lower === "" || $lower === "disabled" || $lower === "false" || $lower === "0" )
            return false;
        if ( $lower === "enabled" || $lower === "true" || $lower === "1" )
            return 0;
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value ) )
        {
            $time = strtotime( $value );
            if ( $time !== false )
                return $time;
        }
        // A value that cannot be read must not switch the cutoff off silently.
        if ( class_exists( "eZPBLog" ) )
            eZPBLog::writeWarning( "eZPasswordHash: LegacyPasswordCutoff='$value' is not disabled, enabled or a date (YYYY-MM-DD); treated as enabled" );
        return 0;
    }

    /*!
      \static
      Whether a password of type \a $type is refused by the legacy cutoff at \a $now.
    */
    static function refusedByCutoff( $type, $now = false )
    {
        $cutoff = self::cutoffTime();
        if ( $cutoff === false )
            return false;
        if ( $now === false )
            $now = time();
        if ( $now < $cutoff )
            return false;
        if ( self::isLegacy( $type ) )
            return true;
        if ( self::isWrapped( $type ) )
            return strtolower( self::setting( "LegacyPasswordCutoffIncludesWrapped", "disabled" ) ) == "enabled";
        return false;
    }

    /*!
      \static
      Whether a password last changed at \a $changed (Unix time, 0 when unknown)
      is older than PasswordMaxAge days at \a $now.
    */
    static function tooOld( $changed, $now = false )
    {
        $days = (int) self::setting( "PasswordMaxAge", "0" );
        if ( $days <= 0 || (int) $changed <= 0 )
            return false;
        if ( $now === false )
            $now = time();
        return ( (int) $changed + $days * 86400 ) < $now;
    }

    /*!
      \static
      Seconds a password reset link stays valid (PasswordResetTokenTTL, default 3600).
    */
    static function resetTokenTTL()
    {
        $ttl = (int) self::setting( "PasswordResetTokenTTL", "3600" );
        return $ttl > 0 ? $ttl : 3600;
    }

    /*!
      \static
      A setting of site.ini [eZUserMain], or \a $default when it is not set.
    */
    static function setting( $name, $default )
    {
        if ( array_key_exists( $name, self::$Settings ) )
            return self::$Settings[$name];
        if ( class_exists( "eZINI" ) )
        {
            $ini = eZINI::instance( "site.ini" );
            if ( $ini->hasVariable( "eZUserMain", $name ) )
            {
                $value = $ini->variable( "eZUserMain", $name );
                if ( $value !== false && $value !== null && $value !== "" )
                    return $value;
            }
        }
        return $default;
    }

    /*!
      \static
      Sets a setting for this process (tests and scripts); null removes it.
    */
    static function setSetting( $name, $value )
    {
        if ( $value === null )
            unset( self::$Settings[$name] );
        else
            self::$Settings[$name] = $value;
    }

    /*!
      \static
      Removes every setting made with setSetting().
    */
    static function resetSettings()
    {
        self::$Settings = array();
    }
}

?>
