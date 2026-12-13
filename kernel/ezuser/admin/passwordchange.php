<?php
// 
// $id: passwordchange.php 6484 2001-08-17 13:36:01Z jhe $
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

// include_once( "classes/INIFile.php" );
// include_once( "classes/eztemplate.php" );
// include_once( "classes/ezhttptool.php" );

$ini = eZINI::instance( 'site.ini' );
$language = $ini->variable( "eZUserMain", "Language" );
$errorIni = new eZINI( "kernel/ezuser/admin/intl/" . $language . "/passwordchange.php.ini", false );

// include_once( "ezuser/classes/ezuser.php" );
// include_once( "ezuser/classes/ezusergroup.php" );
// include_once( "ezuser/classes/ezmodule.php" );
// include_once( "ezuser/classes/ezpermission.php" );
// include_once( "ezsession/classes/ezsession.php" );

// The form's fields. The admin module's datasupplier sets $action, the user module's
// (which includes this page for /user/passwordchange/) sets $Action.
$Action = isset( $action ) ? $action : ( isset( $Action ) ? $Action : "" );
$OldPassword = eZHTTPTool::getVar( "OldPassword" );
$NewPassword = eZHTTPTool::getVar( "NewPassword" );
$VerifyPassword = eZHTTPTool::getVar( "VerifyPassword" );
$Cancel = eZHTTPTool::getVar( "Cancel" );

// A user whose password has expired is not logged in: the login page remembered
// in the session that the right password was typed (eZUser::startExpiredPasswordChange()).
$user = eZUser::currentUser();
$expiredChange = false;
if ( !$user )
{
    $user = eZUser::expiredPasswordChangeUser();
    $expiredChange = $user ? true : false;
}

if ( !$expiredChange )
    require( "kernel/ezuser/admin/admincheck.php" );

if ( isset( $Cancel ) && $Cancel )
{
    if ( $expiredChange )
        eZUser::clearExpiredPasswordChange();
    eZHTTPTool::header( "Location: /" );
    exit();
}

// Template
$t = new eZTemplate( "kernel/ezuser/admin/" . $ini->variable( "eZUserMain", "AdminTemplateDir" ),
                     "kernel/ezuser/admin/" . "/intl", $language, "passwordchange.php" );
$t->setAllStrings();

$t->set_file( array(
    "change" => "passwordchange.tpl"
    ) );

if ( !$user )
{
    eZHTTPTool::header( "Location: /user/login/" );
    exit();
}

$error_msg = $expiredChange ? $errorIni->variable( "strings", "password_expired" ) : false;

if ( isset( $Action ) && $Action == "update" )
{
    // The old password must be typed again; an expired one counts, one refused by the
    // legacy cutoff does not (it has to be reset by e-mail).
    $check = eZUser::authenticate( $user->login( false ), is_string( $OldPassword ) ? $OldPassword : "" );
    $oldOK = ( $check['status'] == eZUser::AUTH_OK || $check['status'] == eZUser::AUTH_EXPIRED ) &&
             $check['user'] && (int) $check['user']->id() == (int) $user->id();

    if ( !$oldOK )
    {
        $error_msg = $errorIni->variable( "strings", "error_wrong" );
    }
    else if ( !is_string( $NewPassword ) || !eZPasswordHash::acceptable( $NewPassword ) )
    {
        $error_msg = $errorIni->variable( "strings", "error_empty" );
    }
    else if ( !is_string( $VerifyPassword ) || !hash_equals( $NewPassword, $VerifyPassword ) )
    {
        $error_msg = $errorIni->variable( "strings", "error_nomach" );
    }
    else if ( hash_equals( (string) $OldPassword, $NewPassword ) )
    {
        $error_msg = $errorIni->variable( "strings", "error_same" );
    }
    else
    {
        $user->setPassword( $NewPassword );
        if ( !$user->store() )
        {
            $error_msg = $errorIni->variable( "strings", "error_empty" );
        }
        else if ( $expiredChange )
        {
            // New password stored (not expired any more): log in as usual.
            eZUser::clearExpiredPasswordChange();
            eZPBLog::writeNotice( "Expired password changed: " . $user->login( false ) . " from IP: " . $_SERVER['REMOTE_ADDR'] );
            eZUser::loginUser( $user );
            eZHTTPTool::header( "Location: /" );
            exit();
        }
        else
        {
            $error_msg = $errorIni->variable( "strings", "password_update" );
        }
    }
}

$t->set_var( "error_msg", $error_msg ? $error_msg : "" );

$t->set_var( "first_name", $user->firstName() );
$t->set_var( "last_name", $user->lastName() );

$t->set_var( "action_value", "update" );
$t->pparse( "output", "change" );

?>