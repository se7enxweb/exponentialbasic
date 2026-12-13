<?php
//
// $Id: forgot.php 9821 2003-05-19 07:30:55Z br $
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

//require( "kernel/ezuser/user/usercheck.php" );
// include_once( "classes/INIFile.php" );
// include_once( "classes/eztemplate.php" );
// include_once( "classes/ezhttptool.php" );

// include_once( "ezuser/classes/ezforgot.php" );
// include_once( "ezmail/classes/ezmail.php" );

//
// Password reset by e-mail.
//
// /user/forgot/            asks for the login and mails a reset link
// /user/forgot/change/<t>  the link: a form to choose a new password, stored
//                          with password_hash(); the link works once and for
//                          site.ini [eZUserMain] PasswordResetTokenTTL seconds
//
// Whether the login exists or has an e-mail address is not shown: every request
// ends on the same "mail sent" page. The link is built from site.ini
// [site] UserSiteURL (or SiteURL), never from the request's Host header.
//

$ini = eZINI::instance( 'site.ini' );
$Language = $ini->variable( "eZUserMain", "Language" );

$languageIni = new eZINI( "kernel/ezuser/user/intl/" . $Language . "/forgot.php.ini", false );

$Login = eZHTTPTool::getVar( "Login" );
$ChangeButton = eZHTTPTool::getVar( "ChangeButton" );

// The host and protocol of the links in the mails.
$siteHost = "";
foreach ( array( "UserSiteURL", "SiteURL" ) as $hostSetting )
{
    if ( $siteHost === "" && $ini->hasVariable( "site", $hostSetting ) )
        $siteHost = trim( (string) $ini->variable( "site", $hostSetting ) );
}
if ( $siteHost === "" )
    $siteHost = isset( $_SERVER["SERVER_NAME"] ) ? $_SERVER["SERVER_NAME"] : "localhost";
$siteProtocol = ( $ini->hasVariable( "site", "UserSiteProtocol" ) && $ini->variable( "site", "UserSiteProtocol" ) )
              ? $ini->variable( "site", "UserSiteProtocol" )
              : ( ( !empty( $_SERVER["HTTPS"] ) && $_SERVER["HTTPS"] != "off" ) ? "https" : "http" );
$siteBase = $siteProtocol . "://" . $siteHost . $ini->WWWDir . $ini->Index;

$reminderMailFromAddress = $ini->variable( "eZUserMain", "ReminderMailFromAddress" );
$bodyFooter = $languageIni->hasVariable( "strings", "body_footer" ) ? $languageIni->variable( "strings", "body_footer" ) : "";

if ( isset( $Action ) && $Action == "change" )
{
    // The token is in the address: keep the page out of caches and the token out of Referer headers.
    if ( !headers_sent() )
    {
        header( "Cache-Control: no-store, no-cache, must-revalidate, max-age=0" );
        header( "Pragma: no-cache" );
        header( "Referrer-Policy: no-referrer" );
    }
    $Token = eZHTTPTool::getVar( "Token" );
    if ( !$Token )
        $Token = isset( $Hash ) ? $Hash : "";
    $Token = is_string( $Token ) ? strtolower( trim( $Token ) ) : "";

    $NewPassword = eZHTTPTool::getVar( "NewPassword" );
    $VerifyPassword = eZHTTPTool::getVar( "VerifyPassword" );

    $t = new eZTemplate( "kernel/ezuser/user/" . $ini->variable( "eZUserMain", "TemplateDir" ),
                         "kernel/ezuser/user/intl", $Language, "forgot.php" );
    // Designs without their own copy use the standard one.
    if ( !file_exists( "kernel/ezuser/user/" . $ini->variable( "eZUserMain", "TemplateDir" ) . "/forgotchange.tpl" ) )
        $t->set_root( "kernel/ezuser/user/templates/standard/" );
    $t->setAllStrings();
    $t->set_file( array( "change" => "forgotchange.tpl" ) );
    $t->set_block( "change", "form_tpl", "form" );
    $t->set_block( "change", "done_tpl", "done" );
    $t->set_block( "change", "invalid_tpl", "invalid" );
    $t->set_var( "form", "" );
    $t->set_var( "done", "" );
    $t->set_var( "invalid", "" );
    $t->set_var( "error_msg", "" );

    $change = new eZForgot();
    $forgotID = $change->check( $Token );
    $user = false;
    if ( $forgotID && $change->get( $forgotID ) )
    {
        $user = new eZUser();
        if ( !$user->get( $change->userID() ) )
            $user = false;
    }

    if ( !$user )
    {
        $t->parse( "invalid", "invalid_tpl" );
    }
    else if ( eZHTTPTool::getVar( "SetPassword" ) )
    {
        $error = false;
        if ( !is_string( $NewPassword ) || $NewPassword === "" || !eZPasswordHash::acceptable( $NewPassword ) )
            $error = $languageIni->variable( "strings", "error_empty" );
        else if ( !is_string( $VerifyPassword ) || !hash_equals( $NewPassword, $VerifyPassword ) )
            $error = $languageIni->variable( "strings", "error_nomatch" );

        if ( $error === false )
        {
            $user->setPassword( $NewPassword );
            if ( $user->store() )
            {
                eZForgot::deleteForUser( $user->id() );
                eZUser::clearExpiredPasswordChange();
                eZPBLog::writeNotice( "Password reset by e-mail link for user ID " . (int) $user->id() . " from IP: " . $_SERVER['REMOTE_ADDR'] );
                $t->parse( "done", "done_tpl" );
            }
            else
            {
                $error = $languageIni->variable( "strings", "error_empty" );
            }
        }

        if ( $error !== false )
        {
            $t->set_var( "error_msg", $error );
            $t->set_var( "token", eZTextTool::htmlspecialchars( $Token ) );
            $t->parse( "form", "form_tpl" );
        }
    }
    else
    {
        $t->set_var( "token", eZTextTool::htmlspecialchars( $Token ) );
        $t->parse( "form", "form_tpl" );
    }

    $t->pparse( "output", "change" );
    return;
}

if ( isset( $ChangeButton ) || ( isset( $Login ) && $Login ) )
{
    // The same answer whatever the login: no way to find out which logins exist.
    $user = ( is_string( $Login ) && $Login !== "" ) ? eZUser::getUser( $Login ) : false;

    if ( $user && eZMail::validate( $user->email() ) )
    {
        $forgot = new eZForgot();
        $forgot->setUserID( $user->id() );
        $forgot->store();

        $bodyText = $languageIni->hasVariable( "strings", "body_text_link" )
                  ? $languageIni->variable( "strings", "body_text_link" )
                  : $languageIni->variable( "strings", "body_text" );

        $mailpassword = new eZMail();
        $mailpassword->setTo( $user->email() );
        $mailpassword->setSubject( $languageIni->variable( "strings", "subject_text" ) . " " . $siteHost );
        $mailpassword->setFrom( $reminderMailFromAddress );

        $body = $bodyText . "\n";
        $body .= $siteBase . "/user/forgot/change/" . $forgot->hash() . "/";
        $body .= $bodyFooter;

        $mailpassword->setBody( $body );

        // Under PHP-FPM the mail is sent after the answer has gone out, so the time of the answer
        // does not tell that the login exists. Other servers (Velocity, mod_php, the PHP built-in
        // server) may not run shutdown functions per request, and the mail never went out: there
        // it is sent now.
        if ( function_exists( "fastcgi_finish_request" ) )
        {
            register_shutdown_function( function () use ( $mailpassword )
            {
                fastcgi_finish_request();
                $mailpassword->send();
            } );
        }
        else
        {
            $mailpassword->send();
        }
    }
    else if ( $user )
    {
        eZPBLog::writeWarning( "Password reset asked for user ID " . (int) $user->id() . " without a valid e-mail address" );
    }

    eZHTTPTool::header( "Location: /user/successfull/" );
    exit();
}

// Template
$t = new eZTemplate( "kernel/ezuser/user/" . $ini->variable( "eZUserMain", "TemplateDir" ), "kernel/ezuser/user/intl", $Language, "forgot.php" );
$t->setAllStrings();

$t->set_file( array( "login" => "forgot.tpl" ) );

$t->pparse( "output", "login" );

?>
