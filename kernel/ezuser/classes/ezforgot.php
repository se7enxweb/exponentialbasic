<?php
// 
// $Id: ezforgot.php 9818 2003-05-16 13:15:58Z br $
//
// Created on: <20-Sep-2000 13:32:11 ce>
//
// This source file is part of Exponential Basic, publishing software.
//
// Copyright (C) 1999-2001 eZ Systems.  All rights reserved.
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
//! eZForgot handles forgotten password. The user send a mail and get a hash returned, the user use the hash to get a new password.
/*!
  The reset link carries a token of 64 hex digits from random_bytes(). The
  database keeps only a SHA-256 hash of it (the first 32 hex digits, which fit
  the Hash column), so the table does not hold a usable link. A token is valid
  for site.ini [eZUserMain] PasswordResetTokenTTL seconds (default 3600), once:
  making a new one or using it removes the user's other tokens.

  Example code:
  \code

  // Create a forgot object and store it in the database.
  $forgot = new eZForgot( $userID );
  
  $forgot->setUserID( $userID );
  $forgot->store(); // The store function generate a hash.

  // Return the token for the link (only right after store())
  $hashVaraiable = $forgot->hash();

  // Check if the hash is legal.
  $forgot->check( $hashVariable );

  \endcode
  \sa eZUser eZUserGroup eZPermission eZForgot
*/

// include_once( "classes/ezdb.php" );
// include_once( "classes/ezdatetime.php" );
// include_once( "ezuser/classes/ezuser.php" );
// include_once( "ezuser/classes/ezusergroup.php" );
// include_once( "ezaddress/classes/ezaddress.php" );
// include_once( "ezsession/classes/ezsession.php" );

class eZForgot
{
    /*!
      Constructs a new eZForgot object.

      If $id is set the object's values are fetched from the
      database.
    */
    function __construct( $id=-1 )
    {
        if ( $id != -1 )
        {
            $this->ID = $id;
            $this->get( $this->ID );
        }
    }

    /*!
      Stores or updates a eZForgot object in the database.
    */
    function store()
    {
        $db = eZDB::globalDatabase();

        // The token goes into the link; only its hash is stored.
        $this->Hash = bin2hex( random_bytes( 32 ) );
        $tokenHash = eZForgot::tokenHash( $this->Hash );

        $dbError = false;
        $res = true;
        $db->begin( );        
        
        if ( !isset( $this->ID ) )
        {
            $db->lock( "eZUser_Forgot" );

            // One valid link per user: the newest.
            $db->query( "DELETE FROM eZUser_Forgot WHERE UserID='" . (int) $this->UserID . "'" );

            $nextID = $db->nextID( "eZUser_Forgot", "ID" );

            $timeStamp = (new eZDateTime())->timeStamp( true );

            $res = $db->query( "INSERT INTO eZUser_Forgot
                                 ( ID, UserID, Hash, Time )
                                 VALUES ( '" . (int) $nextID . "',
                                          '" . (int) $this->UserID . "',
                                          '$tokenHash',
                                          '" . (int) $timeStamp . "' )" );
            
			$this->ID = $nextID;
        }

        $db->unlock();
        
        if ( $res == false )
            $db->rollback();
        else
            $db->commit();
        
        return true;
    }

    /*!
      Deletes a eZForgot object from the database.

    */
    function delete()
    {
        $db = eZDB::globalDatabase();

        if ( isset( $this->ID ) )
        {
            $db->query( "DELETE FROM eZUser_Forgot WHERE ID='$this->ID'" );
        }
        
        return true;
    }

    /*!
      Fetches the object information from the database.

      True is retuned if successful, false (0) if not.
    */
    function get( $id=-1 )
    {
        $db = eZDB::globalDatabase();

        $ret = false;
        if ( $id != -1 )
        {
            $db->array_query( $forgot_array, "SELECT * FROM eZUser_Forgot WHERE ID='$id'" );

            if ( count( $forgot_array ) > 1 )
            {
                die( "Error: User's with the same ID was found in the database. This shouldent happen." );
            }
            else if ( count( $forgot_array ) == 1 )
            {
                $this->ID = $forgot_array[0][$db->fieldName("ID")];
                $this->Time = $forgot_array[0][$db->fieldName("Time")];
                $this->UserID = $forgot_array[0][$db->fieldName("UserID")];

                $ret = true;
            }
        }
        return $ret;
    }

    /*!
      Checks the token \a $hash of a reset link.
      Returns the ID of its row when the token is known and not older than
      PasswordResetTokenTTL seconds, false otherwise. An expired token is removed.
    */
    function check( $hash )
    {
        $db = eZDB::globalDatabase();
        $ret = false;

        if ( !is_string( $hash ) || !preg_match( '/^[0-9a-f]{64}$/', $hash ) )
            return false;

        $tokenHash = eZForgot::tokenHash( $hash );
        $forgot_array = array();
        $db->array_query( $forgot_array, "SELECT ID, Hash, Time FROM eZUser_Forgot WHERE Hash='$tokenHash'" );

        if ( is_array( $forgot_array ) && count( $forgot_array ) == 1 )
        {
            $row = $forgot_array[0];
            $id = (int) $row[$db->fieldName( "ID" )];
            if ( !hash_equals( $tokenHash, (string) $row[$db->fieldName( "Hash" )] ) )
                return false;

            if ( (int) $row[$db->fieldName( "Time" )] + eZPasswordHash::resetTokenTTL() < time() )
            {
                $db->query( "DELETE FROM eZUser_Forgot WHERE ID='$id'" );
                return false;
            }
            $ret = $id;
        }
        return $ret;
    }

    /*!
      \static
      What is stored for a token: the first 32 hex digits of its SHA-256 hash.
    */
    static function tokenHash( $token )
    {
        return substr( hash( "sha256", (string) $token ), 0, 32 );
    }

    /*!
      \static
      Removes every reset link of the user \a $userID.
    */
    static function deleteForUser( $userID )
    {
        $db = eZDB::globalDatabase();
        return $db->query( "DELETE FROM eZUser_Forgot WHERE UserID='" . (int) $userID . "'" );
    }

    /*!
      Returns the object id.
    */
    function id()
    {
        return $this->ID;
    }

    /*!
      Returns the users login.
    */
    function userID( )
    {
       return $this->UserID;
    }

    /*!
      Sets the login.
    */
    function setUserID( $value )
    {
       $this->UserID = $value;
    }

    /*!
      Returns the token for the reset link; only known right after store(),
      as the database keeps its hash only.
    */
    function hash()
    {
       return $this->Hash;
    }

    var $UserID;
    var $ID;
    var $Hash;
    var $Time;
}

?>