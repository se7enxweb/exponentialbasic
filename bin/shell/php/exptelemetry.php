#!/usr/bin/env php
<?php
//
// Sends the anonymous install or upgrade report of a shell script (bin/shell/ezinstaller.sh) to
// install.exponential.earth. documentation/TELEMETRY.md lists what is sent and how to turn it off.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//
// Usage, from anywhere:
//   RUN=$(php bin/shell/php/exptelemetry.php start --type=install --db=mysql)
//   EXP_TELEMETRY_RUN=$RUN php bin/shell/php/exptelemetry.php result --type=install --ok --db=mysql
//   EXP_TELEMETRY_RUN=$RUN php bin/shell/php/exptelemetry.php result --type=install --failed
//
// start prints the run id on standard output (the result call passes it back in EXP_TELEMETRY_RUN, so both calls
// count as one run) and the one-line notice on standard error. Options: --db=<engine> (site.ini
// DatabaseImplementation), --from=<version> (upgrades), --version=<version> (default: lib/version.php),
// --no-telemetry (send nothing). Always exits 0 when the usage is right: a report never fails the caller.
// Exit status 2: wrong usage.
//

if ( PHP_SAPI !== 'cli' )
{
    exit( 1 );
}

$root = dirname( dirname( dirname( __DIR__ ) ) );
require_once $root . '/kernel/classes/expbasictelemetry.php';

$args = array_slice( $argv, 1 );
$verb = count( $args ) ? array_shift( $args ) : '';
$options = array();
foreach ( $args as $arg )
{
    if ( !preg_match( '/^--([a-z-]+)(?:=(.*))?$/', $arg, $m ) ||
         !in_array( $m[1], array( 'type', 'ok', 'failed', 'db', 'from', 'version', 'no-telemetry' ), true ) )
    {
        $verb = '';
        break;
    }
    $options[$m[1]] = isset( $m[2] ) ? $m[2] : true;
}
if ( !in_array( $verb, array( 'start', 'result' ), true ) || ( $verb === 'result' && isset( $options['ok'] ) === isset( $options['failed'] ) ) )
{
    fwrite( STDERR, "Usage: php bin/shell/php/exptelemetry.php start --type=install|upgrade [--db=<engine>] [--from=<version>]\n" .
                    "       php bin/shell/php/exptelemetry.php result --type=install|upgrade --ok|--failed [--db=<engine>] [--from=<version>]\n" );
    exit( 2 );
}

$telemetry = new expBasicTelemetry( isset( $options['type'] ) ? $options['type'] : 'install', getenv(), isset( $options['no-telemetry'] ) );
$version = isset( $options['version'] ) && $options['version'] !== true ? $options['version'] : expBasicTelemetry::version( $root );
$db = isset( $options['db'] ) && $options['db'] !== true ? $options['db'] : '';
$from = isset( $options['from'] ) && $options['from'] !== true ? $options['from'] : '';

if ( $verb === 'start' )
{
    fwrite( STDERR, $telemetry->notice() );
    $telemetry->start( $version, $db, $from );
    print( $telemetry->runID() . "\n" );
}
else
{
    $telemetry->result( isset( $options['ok'] ), $version, $db, $from );
}
exit( 0 );

?>
