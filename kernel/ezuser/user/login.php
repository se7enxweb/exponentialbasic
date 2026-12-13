<?php
// 
// $Id: login.php 9518 2002-05-08 11:51:36Z vl $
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
// include_once( "classes/ezlog.php" );
// include_once( "classes/ezhttptool.php" );
// include_once( "classes/eztexttool.php" );

$ini = eZINI::instance( 'site.ini' );
$Language = $ini->variable( "eZUserMain", "Language" );
$UserWithAddress = $ini->variable( "eZUserMain", "UserWithAddress" );

$Forgot = eZHTTPTool::getVar( "Forgot" );
$Register = eZHTTPTool::getVar( "Register" );
$Username = eZHTTPTool::getVar( "Username" );
$Password = eZHTTPTool::getVar( "Password" );
$RedirectURL = eZHTTPTool::getVar( "RedirectURL" );

// include_once( "ezuser/classes/ezuser.php" );
// include_once( "ezuser/classes/ezusergroup.php" );
// include_once( "ezuser/classes/ezmodule.php" );
// include_once( "ezuser/classes/ezpermission.php" );
// include_once( "ezsession/classes/ezsession.php" );

if ( isset( $Forgot ) )
{
    eZHTTPTool::header( "Location: /user/forgot/" );
    exit();
}

if ( isset( $Register ) )
{
    if ( $UserWithAddress == "enabled" )
    {
        eZHTTPTool::header( "Location: /user/userwithaddress/new/" );
    }
    else
    {
        eZHTTPTool::header( "Location: /user/user/new/" );        
    }
    exit();
}

unset ( $t );

// Template
$t = new eZTemplate( "kernel/ezuser/user/" . $ini->variable( "eZUserMain", "TemplateDir" ),
                     "kernel/ezuser/user/intl", $Language, "login.php" );

$t->setAllStrings();

$t->set_file( array("login" => "login.tpl") );

$t->set_block( "login", "buttons_tpl", "buttons" );

$t->set_var( "buttons", "" );
if ( $ini->variable( "eZUserMain", "RequireUserLogin" ) != "enabled" )
    $t->parse( "buttons", "buttons_tpl" );
else
$t->set_var( "buttons", "" );


if ( isset( $Action ) && $Action == "login" )
{
    $authentication = eZUser::authenticate( $Username, $Password );
    $user = $authentication['status'] == eZUser::AUTH_OK ? $authentication['user'] : false;

    if ( $authentication['status'] == eZUser::AUTH_EXPIRED )
    {
        // The right password, but expired: choose a new one first.
        eZPBLog::writeNotice( "Expired password: $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
        eZUser::startExpiredPasswordChange( $authentication['user'] );
        eZHTTPTool::header( "Location: /user/passwordchange/" );
        exit();
    }

    if ( $authentication['status'] == eZUser::AUTH_RESET_REQUIRED )
    {
        // The right password, but a legacy hash after the cutoff: reset it by e-mail.
        eZPBLog::writeNotice( "Legacy password refused after the cutoff: $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
        eZHTTPTool::header( "Location: /user/norights/?Error=PasswordResetRequired" );
        exit();
    }

    if ( $user )
    {
        if ( $user->get( $user->id() ) )
        {
            $logins = $user->getLogins( $user->id() );
            $AllowSimultaneousLogins =  $ini->variable( "eZUserMain", "SimultaneousLogins" );

            if ( $AllowSimultaneousLogins == "disabled" )
            {
                $MaxLogins = "1";
            }
            else
            {
                $MaxLogins = $user->simultaneousLogins();
            }
            
            if ( ( $MaxLogins  == "0" ) || ( $logins < $MaxLogins ) )
            {
                eZPBLog::writeNotice( "User login: $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
                eZUser::loginUser( $user );
                
                if ( $user->cookieLogin() == true )
                {
                    $user->setCookieValues();
                }

                $mainGroup = $user->groupDefinition( true );
                if ( ( $mainGroup ) && $mainGroup->groupURL() )
                {
                    eZHTTPTool::header( "Location: " . $mainGroup->groupURL() );
                    exit();
                }
                else if ( $RedirectURL )
                {
                    $stringTmp = explode( '/', $RedirectURL );
                    
                    if ( $stringTmp[2] == "norights" )
                    {
                        eZHTTPTool::header( "Location: /" );
                        exit();
                    }
                    else
                    {
                        if ( $RedirectURL == "" )
                        {
                            $RedirectURL = "/";
                        }

                        eZHTTPTool::header( "Location: ".$RedirectURL );
                        exit();
                    }
                }
                else
                {
                    eZHTTPTool::header( "Location: /" );
                    exit();
                }
            }
            else
            {
                eZPBLog::writeWarning( "Max limit reached: $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
                eZHTTPTool::header( "Location: /user/norights/?Error=MaxLogins&RedirectURL=$RedirectURL" );
                exit();
            }
        }
        else
        {
            eZPBLog::writeError( "Couldn't recieve userinformastion on : $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
            eZHTTPTool::header( "Location: /user/norights/?Error=UnknownError&RedirectURL=$RedirectURL" );
            exit();
        }
    }
    else
    {
        eZPBLog::writeWarning( "Bad login: $Username from IP: " . $_SERVER['REMOTE_ADDR'] );
        eZHTTPTool::header( "Location: /user/norights/?Error=WrongPassword&RedirectURL=$RedirectURL" );
        exit();
    }
    
}

if ( isset( $Action ) && $Action == "logout" )
{
    eZUser::clearAutoCookieLogin();
    eZUser::logout();
    eZHTTPTool::header( "Location: /" );
    exit();
}

$t->set_var( "redirect_url", eZTextTool::htmlspecialchars( $RedirectURL ) );
// $t->set_var( "redirect_url", $RedirectURL );
$t->set_var( "action_value", "login" );

$t->pparse( "output", "login" );

?>