#!/usr/bin/env php
<?php
//
// Runs the versioned database upgrades of update/database/upgrade/<engine>/
// on the site's database (site.ini [site] DatabaseImplementation).
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//
// Usage, from anywhere:
//   php bin/shell/php/ezupgradedatabase.php            run the pending upgrades
//   php bin/shell/php/ezupgradedatabase.php --status   list the upgrades and whether they ran
//   php bin/shell/php/ezupgradedatabase.php --dry-run  show what would run, change nothing
//   --no-telemetry                                     send no anonymous upgrade report
//
// Every upgrade runs once (recorded in eZSchema_Upgrade); running the command
// again is safe. Back up the database first. Exit status: 0 done, 1 failed,
// 2 wrong usage.
//
// An upgrade that runs (not --status, not --dry-run, not "nothing to do")
// sends an anonymous start and result report to install.exponential.earth:
// documentation/TELEMETRY.md. Off with --no-telemetry, EXP_SETUP_TELEMETRY=0
// or DO_NOT_TRACK=1.
//

if ( PHP_SAPI !== 'cli' )
{
    exit( 1 );
}

$root = dirname( dirname( dirname( __DIR__ ) ) );
chdir( $root );
require_once $root . '/autoload.php';
require_once $root . '/kernel/classes/expbasictelemetry.php';

$options = array_slice( $argv, 1 );
$status = in_array( '--status', $options, true );
$dryRun = in_array( '--dry-run', $options, true );
$noTelemetry = in_array( '--no-telemetry', $options, true );
foreach ( $options as $option )
{
    if ( !in_array( $option, array( '--status', '--dry-run', '--no-telemetry' ), true ) )
    {
        fwrite( STDERR, "Usage: php bin/shell/php/ezupgradedatabase.php [--status | --dry-run] [--no-telemetry]\n" );
        exit( 2 );
    }
}

$db = eZDB::globalDatabase();
if ( !is_object( $db ) )
{
    fwrite( STDERR, "FAIL: no database connection (site.ini [site] DatabaseImplementation)\n" );
    exit( 1 );
}

$upgrade = new eZDBUpgrade( $db );
$engine = $upgrade->engine();
$available = $upgrade->available();
$applied = $upgrade->applied();

print( "Database engine: $engine\n" );

if ( $status )
{
    if ( count( $available ) == 0 )
        print( "No upgrades for $engine in update/database/upgrade/$engine/\n" );
    foreach ( $available as $name )
        printf( "  %-9s %s\n", in_array( $name, $applied, true ) ? "done" : "pending", $name );
    exit( 0 );
}

$pending = $upgrade->pending();
if ( count( $pending ) == 0 )
{
    print( "PASS: nothing to do, every upgrade has run\n" );
    exit( 0 );
}

// The anonymous upgrade report: start now, the result when the run ends, whichever way it ends.
$telemetryOk = false;
if ( !$dryRun )
{
    $telemetry = new expBasicTelemetry( 'upgrade', getenv(), $noTelemetry );
    $telemetryVersion = expBasicTelemetry::version( $root );
    foreach ( $pending as $name )
    {
        if ( preg_match( '/^(\d+(?:\.\d+)+)-/', $name, $vm ) && version_compare( $vm[1], $telemetryVersion, '>' ) )
            $telemetryVersion = $vm[1];
    }
    print( $telemetry->notice() );
    $telemetry->start( $telemetryVersion, $engine );
    register_shutdown_function( function () use ( $telemetry, $telemetryVersion, $engine, &$telemetryOk )
    {
        $telemetry->result( $telemetryOk, $telemetryVersion, $engine );
    } );
}

$report = $upgrade->run( $dryRun );
$failed = false;
foreach ( $report as $name => $entry )
{
    print( ( $dryRun ? "Would run" : "Upgrade" ) . " $name: " . $entry['status'] . "\n" );
    foreach ( $entry['statements'] as $statement )
    {
        $line = preg_replace( '/\s+/', ' ', $statement['sql'] );
        print( "  [" . $statement['action'] . "] " . $line . ( $statement['reason'] !== '' ? "  (" . $statement['reason'] . ")" : "" ) . "\n" );
    }
    if ( $entry['status'] == 'failed' )
    {
        $failed = true;
        print( "  error: " . $entry['error'] . "\n" );
    }
}

if ( $failed )
{
    print( "FAIL: the upgrade stopped; fix the cause and run the command again (finished statements are skipped)\n" );
    exit( 1 );
}

$telemetryOk = true;
print( $dryRun ? "PASS: dry run, nothing changed\n" : "PASS: database upgraded\n" );
exit( 0 );

?>
