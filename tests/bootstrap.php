<?php
//
// Bootstrap for the Exponential Basic tests (phpunit.xml.dist).
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

chdir( dirname( __DIR__ ) );
error_reporting( E_ALL );
date_default_timezone_set( 'UTC' );

require_once dirname( __DIR__ ) . '/autoload.php';
require_once __DIR__ . '/EBTestDatabase.php';

// Tests run without a site directory: paths are relative to the site root.
$GLOBALS['GlobalSiteIni'] = null;
