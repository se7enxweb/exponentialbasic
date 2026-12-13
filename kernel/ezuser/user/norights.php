<?php
//
// $Id: norights.php 9518 2002-05-08 11:51:36Z vl $
//
// Created on: <26-Oct-2000 14:56:23 ce>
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
// include_once( "classes/eztexttool.php" );

$ini = eZINI::instance( 'site.ini' );
$DOC_ROOT = $ini->variable( "eZUserMain", "DocumentRoot" );
$Language = $ini->variable( "eZUserMain", "Language" );
$errorIni = new eZINI( "kernel/ezuser/user/intl/" . $Language . "/norights.php.ini", false );

// include_once( "classes/ezdb.php" );
// include_once( "classes/eztemplate.php" );

$t = new eZTemplate( "kernel/ezuser/user/" . $ini->variable( "eZUserMain", "TemplateDir" ),
"kernel/ezuser/user/" . "/intl", $Language, "norights.php" );
$t->setAllStrings();

$Error = eZHTTPTool::getVar( "Error" );
$RedirectURL = eZHTTPTool::getVar( "RedirectURL" );

switch ( $Error )
{
    case "WrongPassword":
    {
        $errorMsg = $errorIni->variable( "strings", "wrong_password" );
    }
    break;

    case "MaxLogins":
    {
	$errorMsg = $errorIni->variable( "strings", "max_logins" );
    }
    break;

    case "PasswordResetRequired":
    {
        $errorMsg = $errorIni->variable( "strings", "password_reset_required" );
    }
    break;

    default:
    {
        $errorMsg = $errorIni->variable( "strings", "default_error" );
    }
    break;
}

$t->set_var( "redirect_url", '');
if (isset($RedirectURL))
{
	$t->set_var( "redirect_url", eZTextTool::htmlspecialchars( $RedirectURL ) );
}
$t->set_var( "error_msg", $errorMsg );
$t->set_file( array( "norights" => "norights.tpl" ) );

$t->pparse( "output", "norights" );

?>