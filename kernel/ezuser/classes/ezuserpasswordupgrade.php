<?php
//
// Definition of eZUserPasswordUpgrade class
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
//! Converts the stored legacy password hashes of all users at once, and expires passwords.
/*!
  wrapAll() replaces every legacy hash in eZUser_User.Password (MySQL
  PASSWORD() format or md5) by password_hash() of that hash, in
  eZUser_User.PasswordHash with the type bcrypt_mysql or bcrypt_md5, and empties
  the Password column. No user has to do anything: the next login checks the
  wrapped hash and stores the password as plain password_hash() (php_default).

  It is idempotent: rows that are wrapped already are left alone, and each row
  is only changed when it still holds the hash that was read, so a user who
  logs in while it runs keeps the new password.

  bin/shell/php/ezuserpasswords.php is the command line for it.
*/

class eZUserPasswordUpgrade
{
    /*!
      \static
      Counts the users by how their password is stored.
      Returns array( 'total' => n, 'types' => array( type name => n ),
                     'expired' => n, 'unknown_ids' => array( IDs of legacy rows of an unknown format ),
                     'columns' => whether the database has the password columns ).
    */
    static function status( $db = false )
    {
        if ( !$db )
            $db = eZDB::globalDatabase();

        $columns = eZUser::hasPasswordColumns( $db );
        $select = $columns ? "ID, Password, PasswordHashType, PasswordExpired" : "ID, Password";
        $rows = array();
        $db->array_query( $rows, "SELECT $select FROM eZUser_User ORDER BY ID" );

        $status = array( 'total' => 0, 'types' => array(), 'expired' => 0, 'unknown_ids' => array(), 'columns' => $columns );
        foreach ( (array) $rows as $row )
        {
            $status['total']++;
            $type = $columns ? (int) $row[$db->fieldName( "PasswordHashType" )] : eZPasswordHash::TYPE_LEGACY;
            if ( $type == eZPasswordHash::TYPE_LEGACY )
            {
                $detected = eZPasswordHash::detectLegacyType( $row[$db->fieldName( "Password" )] );
                if ( $detected === false )
                {
                    $status['unknown_ids'][] = (int) $row[$db->fieldName( "ID" )];
                    $name = "legacy (unknown format)";
                }
                else
                {
                    $name = eZPasswordHash::typeName( $detected ) . " (legacy)";
                }
            }
            else
            {
                $name = eZPasswordHash::typeName( $type );
            }
            $status['types'][$name] = ( isset( $status['types'][$name] ) ? $status['types'][$name] : 0 ) + 1;
            if ( $columns && (int) $row[$db->fieldName( "PasswordExpired" )] == 1 )
                $status['expired']++;
        }
        ksort( $status['types'] );
        return $status;
    }

    /*!
      \static
      Wraps every legacy hash. With \a $dryRun nothing is written.
      \a $progress, when callable, is called with ( done, total ) after each batch.
      Returns array( 'wrapped' => n, 'skipped' => n (already wrapped or newer),
                     'unknown_ids' => IDs of legacy rows of an unknown format (left as they are),
                     'failed_ids' => IDs whose update failed ),
      or false when the database has no password columns yet.
    */
    static function wrapAll( $db = false, $dryRun = false, $batchSize = 200, $progress = null )
    {
        if ( !$db )
            $db = eZDB::globalDatabase();
        if ( !eZUser::hasPasswordColumns( $db ) )
            return false;

        $result = array( 'wrapped' => 0, 'skipped' => 0, 'unknown_ids' => array(), 'failed_ids' => array() );
        $batchSize = max( 1, (int) $batchSize );

        $legacyTypes = (int) eZPasswordHash::TYPE_LEGACY . "," . (int) eZPasswordHash::TYPE_MD5 . "," . (int) eZPasswordHash::TYPE_MYSQL;
        $rows = array();
        $db->array_query( $rows, "SELECT ID FROM eZUser_User WHERE PasswordHashType IN ( $legacyTypes ) ORDER BY ID" );
        $ids = array();
        foreach ( (array) $rows as $row )
            $ids[] = (int) $row[$db->fieldName( "ID" )];
        $total = count( $ids );
        $done = 0;

        foreach ( array_chunk( $ids, $batchSize ) as $chunk )
        {
            $rows = array();
            $db->array_query( $rows, "SELECT ID, Password, PasswordHashType, PasswordChanged FROM eZUser_User
                                      WHERE ID IN ( " . implode( ",", $chunk ) . " )" );
            if ( !$dryRun )
                $db->begin();
            foreach ( (array) $rows as $row )
            {
                $id = (int) $row[$db->fieldName( "ID" )];
                $legacy = trim( (string) $row[$db->fieldName( "Password" )] );
                $type = (int) $row[$db->fieldName( "PasswordHashType" )];
                $changed = (int) $row[$db->fieldName( "PasswordChanged" )];

                if ( !eZPasswordHash::isLegacy( $type ) )
                {
                    $result['skipped']++;
                    continue;
                }
                $legacyType = eZPasswordHash::detectLegacyType( $legacy );
                if ( $legacyType === false || ( $type != eZPasswordHash::TYPE_LEGACY && $type != $legacyType ) )
                {
                    $result['unknown_ids'][] = $id;
                    continue;
                }
                if ( $dryRun )
                {
                    $result['wrapped']++;
                    continue;
                }

                $wrapped = eZPasswordHash::wrap( $legacy, $legacyType );
                if ( $wrapped === false )
                {
                    $result['failed_ids'][] = $id;
                    continue;
                }
                list( $hash, $wrappedType ) = $wrapped;

                // PasswordMaxAge counts from now for users whose last change is not known.
                $changedSQL = $changed > 0 ? "" : ", PasswordChanged='" . (int) time() . "'";
                $res = $db->query( "UPDATE eZUser_User SET
                                    Password='',
                                    PasswordHash='" . $db->escapeString( $hash ) . "',
                                    PasswordHashType='" . (int) $wrappedType . "'$changedSQL
                                    WHERE ID='$id' AND PasswordHashType='$type'
                                    AND Password='" . $db->escapeString( $row[$db->fieldName( "Password" )] ) . "'" );
                if ( $res === false )
                    $result['failed_ids'][] = $id;
                else
                    $result['wrapped']++;
            }
            if ( !$dryRun )
                $db->commit();
            $done += count( $chunk );
            if ( is_callable( $progress ) )
                call_user_func( $progress, $done, $total );
        }
        return $result;
    }

    /*!
      \static
      Marks passwords expired (\a $expired true) or not. \a $where is 'all', 'legacy'
      (plain or wrapped legacy hashes), or array( 'id' => n ) / array( 'login' => s ).
      Returns the number of users matched, or false when the database has no
      password columns yet or nothing was given.
    */
    static function setExpired( $where, $expired = true, $db = false )
    {
        if ( !$db )
            $db = eZDB::globalDatabase();
        if ( !eZUser::hasPasswordColumns( $db ) )
            return false;

        if ( $where === 'all' )
            $condition = "1=1";
        else if ( $where === 'legacy' )
            $condition = "PasswordHashType IN ( " . implode( ",", array( eZPasswordHash::TYPE_LEGACY, eZPasswordHash::TYPE_MD5, eZPasswordHash::TYPE_MYSQL,
                                                                          eZPasswordHash::TYPE_BCRYPT_MD5, eZPasswordHash::TYPE_BCRYPT_MYSQL ) ) . " )";
        else if ( is_array( $where ) && isset( $where['id'] ) )
            $condition = "ID='" . (int) $where['id'] . "'";
        else if ( is_array( $where ) && isset( $where['login'] ) && $where['login'] !== '' )
            $condition = "Login='" . $db->escapeString( (string) $where['login'] ) . "'";
        else
            return false;

        $row = array();
        $db->query_single( $row, "SELECT count( ID ) AS Count FROM eZUser_User WHERE $condition" );
        $count = is_array( $row ) ? (int) $row[$db->fieldName( "Count" )] : 0;

        $db->query( "UPDATE eZUser_User SET PasswordExpired='" . ( $expired ? 1 : 0 ) . "' WHERE $condition" );
        return $count;
    }
}

?>
