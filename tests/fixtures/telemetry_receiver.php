<?php
//
// A stand-in for install.exponential.earth/api/v1/telemetry (php -S router) for TelemetryTest: appends every
// request body to the file in EB_TELEMETRY_LOG and answers 204, as the receiver does when it stored a report.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

$log = getenv( 'EB_TELEMETRY_LOG' );
if ( $log )
    file_put_contents( $log, $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . ' ' . file_get_contents( 'php://input' ) . "\n", FILE_APPEND );
http_response_code( 204 );
