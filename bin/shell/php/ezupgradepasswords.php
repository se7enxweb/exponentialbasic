#!/usr/bin/env php
<?php
//
// Upgrades an existing Exponential Basic site to bcrypt passwords in one run, after the 2.4.0.10 files are
// installed: backup, class autoloads, database upgrade, conversion of every legacy hash, status.
// documentation/upgrade/2.4.0.10-bcrypt-passwords.md describes the same steps one by one.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//
// Usage, from anywhere:
//   php bin/shell/php/ezupgradepasswords.php [--dry-run] [--backup-dir=<dir>] [--batch=200]
//   php bin/shell/php/ezupgradepasswords.php --skip-backup --i-have-a-backup     (backup made by other means)
//   --no-telemetry: send no anonymous upgrade report (documentation/TELEMETRY.md; also EXP_SETUP_TELEMETRY=0 or
//   DO_NOT_TRACK=1). A run that is not a dry run reports its start and its result to install.exponential.earth.
//
// The backup: SQLite with SQLite3::backup(), MySQL/MariaDB with mysqldump, PostgreSQL with pg_dump, into
// <backup-dir> (default var/backup/), readable by the file owner only. Informix: make the backup yourself and
// use --skip-backup --i-have-a-backup. Every step prints PASS or FAIL; the first FAIL stops the run.
// Exit status: 0 done, 1 failed, 2 wrong usage.
//

if ( PHP_SAPI !== 'cli' )
{
    exit( 1 );
}

$root = dirname( dirname( dirname( __DIR__ ) ) );
chdir( $root );

$options = array();
foreach ( array_slice( $argv, 1 ) as $arg )
{
    if ( !preg_match( '/^--([a-z-]+)(?:=(.*))?$/', $arg, $m ) ||
         !in_array( $m[1], array( 'dry-run', 'backup-dir', 'batch', 'skip-backup', 'i-have-a-backup', 'no-telemetry' ), true ) )
    {
        fwrite( STDERR, "Usage: php bin/shell/php/ezupgradepasswords.php [--dry-run] [--backup-dir=<dir>] [--batch=200]\n" .
                        "       php bin/shell/php/ezupgradepasswords.php --skip-backup --i-have-a-backup [--dry-run]\n" );
        exit( 2 );
    }
    $options[$m[1]] = isset( $m[2] ) ? $m[2] : true;
}
$dryRun = isset( $options['dry-run'] );

// The anonymous upgrade report: start now, the result when the run ends, whichever way it ends (every FAIL exits).
require_once $root . '/kernel/classes/expbasictelemetry.php';
$telemetryOk = false;
if ( !$dryRun )
{
    $telemetry = new expBasicTelemetry( 'upgrade', getenv(), isset( $options['no-telemetry'] ) );
    $telemetryVersion = expBasicTelemetry::version( $root );
    if ( version_compare( '2.4.0.10', $telemetryVersion, '>' ) )
        $telemetryVersion = '2.4.0.10';
    // the engine as site.ini says, read as text: the settings classes are not loaded yet
    $telemetryDb = '';
    foreach ( array( 'settings/site.ini', 'settings/override/site.ini.append', 'settings/override/site.ini.append.php' ) as $iniFile )
    {
        $iniText = is_file( $root . '/' . $iniFile ) ? (string) file_get_contents( $root . '/' . $iniFile ) : '';
        if ( preg_match_all( '/^\s*DatabaseImplementation\s*=\s*([A-Za-z0-9]+)/m', $iniText, $dm ) )
            $telemetryDb = end( $dm[1] );
    }
    print( $telemetry->notice() );
    $telemetry->start( $telemetryVersion, $telemetryDb );
    register_shutdown_function( function () use ( $telemetry, $telemetryVersion, $telemetryDb, &$telemetryOk )
    {
        $telemetry->result( $telemetryOk, $telemetryVersion, $telemetryDb );
    } );
}

function ezupw_step( $ok, $text )
{
    print( ( $ok ? "PASS" : "FAIL" ) . "  $text\n" );
    if ( !$ok )
    {
        print( "Stopped. Nothing after this step has run. See documentation/passwords/FAQ.md.\n" );
        exit( 1 );
    }
}

print( "Exponential Basic: upgrade to bcrypt passwords" . ( $dryRun ? " (dry run)" : "" ) . "\n" );
ezupw_step( PHP_VERSION_ID >= 70400, "PHP " . PHP_VERSION . " (7.4 or later)" );
ezupw_step( is_file( "kernel/ezuser/classes/ezpasswordhash.php" ) && is_dir( "update/database/upgrade" ),
            "the 2.4.0.10 files are installed" );

// 1. The class autoloads, so the new classes are found by this run and by the site.
if ( !$dryRun )
{
    $out = array();
    exec( escapeshellarg( PHP_BINARY ) . " bin/shell/php/ezpgenerateautoloads.php -k --exclude=vendor 2>&1", $out, $rc );
    ezupw_step( $rc === 0 && is_file( "var/autoload/ezp_kernel.php" ) &&
                strpos( file_get_contents( "var/autoload/ezp_kernel.php" ), "eZPasswordHash" ) !== false,
                "class autoloads regenerated (var/autoload/ezp_kernel.php)" );
}
require_once $root . '/autoload.php';
// An autoload map that is not regenerated yet (dry run) does not know the new classes.
foreach ( array( "eZDBUpgrade" => "kernel/classes/ezdbupgrade.php", "eZPasswordHash" => "kernel/ezuser/classes/ezpasswordhash.php",
                 "eZUserPasswordUpgrade" => "kernel/ezuser/classes/ezuserpasswordupgrade.php" ) as $class => $file )
{
    if ( !class_exists( $class ) )
        require_once $root . '/' . $file;
}

$ini = eZINI::instance( 'site.ini' );
$engine = $ini->variable( 'site', 'DatabaseImplementation' );
$db = eZDB::globalDatabase();
ezupw_step( is_object( $db ), "database connection ($engine)" );

// 2. The backup.
if ( isset( $options['skip-backup'] ) )
{
    ezupw_step( isset( $options['i-have-a-backup'] ), "backup skipped: confirmed with --i-have-a-backup" );
}
else if ( $dryRun )
{
    print( "SKIP  backup (dry run)\n" );
}
else
{
    $dir = rtrim( isset( $options['backup-dir'] ) && $options['backup-dir'] !== true ? $options['backup-dir'] : "var/backup", "/" );
    if ( !is_dir( $dir ) )
        mkdir( $dir, 0700, true );
    $stamp = date( "Ymd-His" );
    $old = umask( 077 );
    $ok = false;
    $target = "";
    switch ( $engine )
    {
        case "sqlite":
        {
            $path = eZSQLite3DB::databasePath( $ini->variable( 'site', 'DatabaseSQLitePath' ), $ini->variable( 'site', 'DatabaseSQLiteFile' ) );
            $target = "$dir/basic-before-2.4.0.10-$stamp.db";
            $source = new SQLite3( $path, SQLITE3_OPEN_READONLY );
            $copy = new SQLite3( $target );
            $ok = $source->backup( $copy ) && $copy->querySingle( "PRAGMA integrity_check" ) === "ok";
            $copy->close();
            $source->close();
        } break;

        case "mysql":
        {
            $target = "$dir/basic-before-2.4.0.10-$stamp.sql";
            $args = "--single-transaction --routines -u " . escapeshellarg( $ini->variable( 'site', 'User' ) );
            $socket = $ini->hasVariable( 'site', 'MySQLSocket' ) ? $ini->variable( 'site', 'MySQLSocket' ) : 'disabled';
            if ( $socket && $socket !== 'disabled' )
                $args .= " -S " . escapeshellarg( $socket );
            else
            {
                $args .= " -h " . escapeshellarg( $ini->variable( 'site', 'Server' ) );
                if ( $ini->hasVariable( 'site', 'Port' ) && $ini->variable( 'site', 'Port' ) )
                    $args .= " -P " . (int) $ini->variable( 'site', 'Port' );
            }
            putenv( "MYSQL_PWD=" . $ini->variable( 'site', 'Password' ) );
            exec( "mysqldump $args " . escapeshellarg( $ini->variable( 'site', 'Database' ) ) . " > " . escapeshellarg( $target ) . " 2>&1", $out, $rc );
            putenv( "MYSQL_PWD" );
            $ok = $rc === 0 && filesize( $target ) > 0 && strpos( file_get_contents( $target, false, null, max( 0, filesize( $target ) - 200 ) ), "Dump completed" ) !== false;
        } break;

        case "postgresql":
        {
            $target = "$dir/basic-before-2.4.0.10-$stamp.dump";
            $server = $ini->variable( 'site', 'Server' );
            $host = preg_replace( '/\s.*$/', '', $server );
            $port = preg_match( '/port=(\d+)/', $server, $pm ) ? $pm[1] : ( $ini->hasVariable( 'site', 'Port' ) ? (int) $ini->variable( 'site', 'Port' ) : 5432 );
            putenv( "PGPASSWORD=" . $ini->variable( 'site', 'Password' ) );
            exec( "pg_dump -Fc -h " . escapeshellarg( $host ) . " -p " . (int) $port . " -U " . escapeshellarg( $ini->variable( 'site', 'User' ) ) .
                  " -f " . escapeshellarg( $target ) . " " . escapeshellarg( $ini->variable( 'site', 'Database' ) ) . " 2>&1", $out, $rc );
            putenv( "PGPASSWORD" );
            $ok = $rc === 0 && is_file( $target ) && filesize( $target ) > 0;
        } break;

        default:
            print( "The backup of $engine is not automatic: make it yourself, then run with --skip-backup --i-have-a-backup\n" );
    }
    umask( $old );
    ezupw_step( $ok, "backup written: $target" );
}

// 3. The database upgrade.
$upgrade = new eZDBUpgrade( $db );
$report = $upgrade->run( $dryRun );
$failed = false;
foreach ( $report as $name => $entry )
    $failed = $failed || $entry['status'] == 'failed';
ezupw_step( !$failed, ( count( $report ) ? ( $dryRun ? "would run: " : "database upgraded: " ) . implode( ", ", array_keys( $report ) ) : "database already up to date" ) .
                      ( $failed ? " (" . end( $report )['error'] . ")" : "" ) );
eZUser::resetPasswordColumns();

// 4. The conversion.
if ( $dryRun && !eZUser::hasPasswordColumns( $db ) )
{
    $status = eZUserPasswordUpgrade::status( $db );
    print( "SKIP  conversion (dry run, columns not added yet): " . $status['total'] . " users would be wrapped" .
           ( count( $status['unknown_ids'] ) ? ", except " . count( $status['unknown_ids'] ) . " of an unknown format" : "" ) . "\n" );
}
else
{
    $batch = isset( $options['batch'] ) ? max( 1, (int) $options['batch'] ) : 200;
    $result = eZUserPasswordUpgrade::wrapAll( $db, $dryRun, $batch, function ( $done, $total ) { print( "      $done / $total\n" ); } );
    ezupw_step( is_array( $result ) && count( $result['failed_ids'] ) == 0,
                ( $dryRun ? "would wrap " : "wrapped " ) . ( is_array( $result ) ? $result['wrapped'] : 0 ) . " legacy hashes" .
                ( is_array( $result ) && count( $result['unknown_ids'] ) ? "; unknown format, must reset: user IDs " . implode( ", ", $result['unknown_ids'] ) : "" ) );
}

$telemetryOk = true;

// 5. Status.
$status = eZUserPasswordUpgrade::status( $db );
print( "      users: " . $status['total'] . ", " . json_encode( $status['types'] ) . "\n" );
print( $dryRun ? "PASS  dry run finished, nothing changed\n" :
       "PASS  done. Now clear the caches (bin/shell/clearcache.sh), reload PHP-FPM, and verify (upgrade guide, step 6).\n" );
exit( 0 );

?>
