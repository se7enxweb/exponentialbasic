<?php
//
// The anonymous install and upgrade reports (expBasicTelemetry, bin/shell/php/exptelemetry.php): what a report
// holds, the opt-outs, the run id handed over by another install path, and the two calls of one run against a
// local stand-in of the receiver (tests/fixtures/telemetry_receiver.php). No test reaches the network.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

require_once dirname( dirname( __DIR__ ) ) . '/kernel/classes/expbasictelemetry.php';

class TelemetryTest extends TestCase
{
    const RUN_PATTERN = '/^[0-9a-f]{32}$/';
    const KEYS = array( 'kind', 'schema', 'run_id', 'type', 'channel', 'internal', 'exponential', 'upgrade_from', 'php', 'db', 'reinstall', 'via', 'events' );

    private static $server;
    private static $port;
    private static $log;

    public static function setUpBeforeClass(): void
    {
        $dir = dirname( dirname( __DIR__ ) ) . '/var/tmp/ebtest';
        if ( !is_dir( $dir ) )
            mkdir( $dir, 0700, true );
        self::$log = $dir . '/telemetry-' . bin2hex( random_bytes( 4 ) ) . '.log';
        touch( self::$log );
        $socket = stream_socket_server( 'tcp://127.0.0.1:0' );
        self::$port = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
        fclose( $socket );
        $cmd = escapeshellarg( PHP_BINARY ) . ' -S 127.0.0.1:' . self::$port . ' ' . escapeshellarg( dirname( __DIR__ ) . '/fixtures/telemetry_receiver.php' );
        self::$server = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ),
                                   $pipes, null, array( 'EB_TELEMETRY_LOG' => self::$log ) );
        for ( $i = 0; $i < 50; $i++ )
        {
            $c = @fsockopen( '127.0.0.1', self::$port, $errno, $errstr, 0.1 );
            if ( $c )
            {
                fclose( $c );
                break;
            }
            usleep( 100000 );
        }
    }

    public static function tearDownAfterClass(): void
    {
        if ( is_resource( self::$server ) )
        {
            proc_terminate( self::$server );
            proc_close( self::$server );
        }
        if ( is_file( self::$log ) )
            unlink( self::$log );
    }

    private function env( array $env = array() )
    {
        return $env + array( 'EXP_TELEMETRY_URL' => 'http://127.0.0.1:' . self::$port . '/api/v1/telemetry' );
    }

    private function reports()
    {
        $out = array();
        foreach ( file( self::$log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line )
        {
            list( $method, $uri, $body ) = explode( ' ', $line, 3 );
            $this->assertSame( 'POST', $method );
            $this->assertSame( '/api/v1/telemetry', $uri );
            $out[] = json_decode( $body, true );
        }
        file_put_contents( self::$log, '' );
        return $out;
    }

    public function testInstallReportHoldsOnlySchemaFields()
    {
        $t = new expBasicTelemetry( 'install', array() );
        $p = $t->payload( array( 'start' ), '2.4.0.10', 'mysql' );
        $this->assertSame( 'run', $p['kind'] );
        $this->assertSame( 2, $p['schema'] );
        $this->assertSame( 'basic', $p['channel'] );
        $this->assertSame( 'install', $p['type'] );
        $this->assertSame( 'server', $p['via'] );
        $this->assertFalse( $p['internal'] );
        $this->assertSame( array( 'start' ), $p['events'] );
        $this->assertMatchesRegularExpression( self::RUN_PATTERN, $p['run_id'] );
        $this->assertMatchesRegularExpression( '/^\d\.\d{1,2}$/', $p['php'] );
        $this->assertSame( 'mysql', $p['db'] );
        $this->assertSame( array(), array_diff( array_keys( $p ), self::KEYS ), 'no key the receiver refuses' );
        $this->assertArrayNotHasKey( 'upgrade_from', $p, 'upgrade_from only on upgrades' );
        $this->assertLessThan( 4096, strlen( json_encode( $p ) ) );
        $this->assertNull( $t->payload( array( 'start' ), 'dev-master' ), 'no release number, no report' );
        $this->assertSame( array( 'auto.Final', 'result.success' ), expBasicTelemetry::resultEvents( true, 'install' ) );
        $this->assertSame( array( 'result.failure' ), expBasicTelemetry::resultEvents( false, 'install' ) );
    }

    public function testUpgradeReportCarriesBothVersions()
    {
        $t = new expBasicTelemetry( 'upgrade', array() );
        $p = $t->payload( expBasicTelemetry::resultEvents( true, 'upgrade' ), '2.4.0.10', 'informix', 'v2.4.0.9' );
        $this->assertSame( 'upgrade', $p['type'] );
        $this->assertSame( '2.4.0.9', $p['upgrade_from'] );
        $this->assertSame( array( 'result.success' ), $p['events'], 'upgrades: start and result only' );
        $this->assertSame( 'other', $p['db'] );
        $this->assertSame( 'postgresql', expBasicTelemetry::database( 'PostgreSQL' ) );
        $this->assertSame( 'sqlite', expBasicTelemetry::database( 'sqlite' ) );
        $this->assertSame( '', expBasicTelemetry::database( '' ) );
    }

    public function testOptOuts()
    {
        foreach ( array( array( 'EXP_SETUP_TELEMETRY' => '0' ), array( 'DO_NOT_TRACK' => '1' ), array( 'DO_NOT_TRACK' => 'true' ) ) as $env )
        {
            $t = new expBasicTelemetry( 'install', $this->env( $env ) );
            $this->assertFalse( $t->enabled(), json_encode( $env ) );
            $this->assertSame( '', $t->notice() );
            $this->assertSame( 0, $t->start( '2.4.0.10' ) );
        }
        $flag = new expBasicTelemetry( 'install', $this->env(), true );
        $this->assertFalse( $flag->enabled(), '--no-telemetry' );
        $this->assertSame( 0, $flag->start( '2.4.0.10' ) );
        $this->assertTrue( ( new expBasicTelemetry( 'install', array( 'DO_NOT_TRACK' => '0' ) ) )->enabled() );
        $this->assertTrue( ( new expBasicTelemetry( 'install', array( 'EXP_SETUP_TELEMETRY' => '1' ) ) )->enabled() );
        $this->assertSame( array(), $this->reports(), 'nothing was sent' );
    }

    public function testInternalAndHandOver()
    {
        $run = str_repeat( 'c', 32 );
        $t = new expBasicTelemetry( 'install', array( 'EXP_TELEMETRY_CHANNEL_INTERNAL' => '1', 'EXP_TELEMETRY_RUN' => $run, 'EXP_TELEMETRY_CHANNEL' => 'installer' ) );
        $p = $t->payload( array( 'start' ), '2.4.0.10' );
        $this->assertTrue( $p['internal'] );
        $this->assertSame( $run, $p['run_id'], 'the run of the install path that called us' );
        $this->assertSame( 'installer', $p['channel'] );
        $bad = new expBasicTelemetry( 'install', array( 'EXP_TELEMETRY_RUN' => 'not hex', 'EXP_TELEMETRY_CHANNEL' => 'somewhere' ) );
        $this->assertSame( 'basic', $bad->payload( array( 'start' ), '2.4.0.10' )['channel'] );
        $this->assertNotSame( 'not hex', $bad->runID() );
    }

    public function testStartAndResultAreTwoCallsOfOneRun()
    {
        $t = new expBasicTelemetry( 'install', $this->env( array( 'EXP_TELEMETRY_CHANNEL_INTERNAL' => '1' ) ) );
        $this->assertSame( 204, $t->start( '2.4.0.10', 'sqlite' ) );
        $this->assertSame( 204, $t->result( true, '2.4.0.10', 'sqlite' ) );
        $this->assertSame( 0, $t->result( true, '2.4.0.10', 'sqlite' ), 'one result per run' );
        $r = $this->reports();
        $this->assertCount( 2, $r );
        $this->assertSame( $r[0]['run_id'], $r[1]['run_id'] );
        $this->assertSame( array( 'start' ), $r[0]['events'] );
        $this->assertSame( array( 'auto.Final', 'result.success' ), $r[1]['events'] );
        $this->assertTrue( $r[1]['internal'] );

        // the same without cURL, through PHP's http:// streams
        $s = new expBasicTelemetry( 'upgrade', $this->env() );
        $s->UseCurl = false;
        $this->assertSame( 204, $s->start( '2.4.0.10', 'postgresql', '2.4.0.9' ) );
        $this->assertSame( 204, $s->result( false, '2.4.0.10', 'postgresql', '2.4.0.9' ) );
        $r = $this->reports();
        $this->assertCount( 2, $r );
        $this->assertSame( array( 'result.failure' ), $r[1]['events'] );
        $this->assertSame( $r[0]['run_id'], $r[1]['run_id'] );
    }

    public function testUnreachableReceiverNeverFails()
    {
        $t = new expBasicTelemetry( 'install', array( 'EXP_TELEMETRY_URL' => 'http://127.0.0.1:1/api/v1/telemetry' ) );
        $began = microtime( true );
        $this->assertSame( 0, $t->start( '2.4.0.10' ) );
        $t->UseCurl = false;
        $this->assertSame( 0, $t->result( true, '2.4.0.10' ) );
        $this->assertLessThan( 2 * expBasicTelemetry::TIMEOUT + 1, microtime( true ) - $began );
    }

    public function testCommandLineStartAndResult()
    {
        $php = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( dirname( __DIR__ ) ) . '/bin/shell/php/exptelemetry.php' );
        $url = 'EXP_TELEMETRY_URL=' . escapeshellarg( 'http://127.0.0.1:' . self::$port . '/api/v1/telemetry' );
        $run = trim( (string) shell_exec( "$url $php start --type=upgrade --db=mysql --from=2.4.0.9 2>/dev/null" ) );
        $this->assertMatchesRegularExpression( self::RUN_PATTERN, $run );
        exec( "$url EXP_TELEMETRY_RUN=$run $php result --type=upgrade --failed --db=mysql --from=2.4.0.9 2>&1", $out, $rc );
        $this->assertSame( 0, $rc );
        $r = $this->reports();
        $this->assertCount( 2, $r );
        $this->assertSame( $run, $r[0]['run_id'] );
        $this->assertSame( $run, $r[1]['run_id'] );
        $this->assertSame( array( 'result.failure' ), $r[1]['events'] );
        $this->assertSame( '2.4.0.9', $r[1]['upgrade_from'] );
        $notice = (string) shell_exec( "$url $php start --type=install 2>&1 >/dev/null" );
        $this->assertStringContainsString( 'DO_NOT_TRACK=1', $notice, 'one line says what is sent and how to turn it off' );
        $this->assertSame( 1, substr_count( trim( $notice ), "\n" ) + 1 );
        $this->reports();
        exec( "$url DO_NOT_TRACK=1 $php start --type=install 2>&1", $quiet );
        $this->assertCount( 1, $quiet, 'opted out: the run id only, no notice' );
        exec( "$php bogus 2>&1", $usage, $rc );
        $this->assertSame( 2, $rc );
        $this->assertSame( array(), $this->reports() );
    }
}
