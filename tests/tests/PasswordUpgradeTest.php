<?php
//
// The password upgrade on a database: the versioned SQL upgrade, wrapping
// the legacy hashes, rehash at login, the legacy cutoff, expiry and the
// password reset link. Runs on the engine of EB_TEST_DB (see tests/README.md);
// it drops and makes eZUser_User, eZUser_Forgot and eZSchema_Upgrade, so it
// must never run on a site's database.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class PasswordUpgradeTest extends TestCase
{
    const UPGRADE = '2.4.0.10-001-user-password-hash-type';

    private $db;

    protected function setUp(): void
    {
        $this->db = EBTestDatabase::connect();
        eZPasswordHash::resetSettings();
        eZPasswordHash::setSetting( 'PasswordHashCost', '4' );
        $this->dropTables();

        // eZUser_User and eZUser_Forgot as Exponential Basic 2.4.0.9 and older made them.
        $this->db->query( "CREATE TABLE eZUser_User (
            ID int NOT NULL DEFAULT 0,
            PersonID int DEFAULT NULL,
            Login varchar(50) NOT NULL DEFAULT '',
            Password varchar(50) NOT NULL DEFAULT '',
            Email varchar(50) DEFAULT NULL,
            FirstName varchar(50) DEFAULT NULL,
            LastName varchar(50) DEFAULT NULL,
            InfoSubscription int DEFAULT 0,
            Signature text NOT NULL,
            SimultaneousLogins int NOT NULL DEFAULT 0,
            CookieLogin int DEFAULT 0,
            AccountNumber varchar(255) DEFAULT NULL,
            PRIMARY KEY (ID) )" );
        $this->db->query( "CREATE TABLE eZUser_Forgot (
            ID int NOT NULL DEFAULT 0,
            UserID int NOT NULL DEFAULT 0,
            Hash varchar(33) DEFAULT NULL,
            Time int NOT NULL DEFAULT 0,
            PRIMARY KEY (ID) )" );
        eZUser::resetPasswordColumns();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        eZUser::resetPasswordColumns();
        eZPasswordHash::resetSettings();
        unset( $GLOBALS['eZCurrentUserObject'] );
    }

    private function dropTables()
    {
        foreach ( array( 'eZUser_User', 'eZUser_Forgot', eZDBUpgrade::REGISTRY ) as $table )
            $this->db->query( "DROP TABLE IF EXISTS $table" );
    }

    /*!
      A user row as the code before 2.4.0.10 wrote it: the legacy hash in Password.
    */
    private function legacyUser( $id, $login, $password, $type )
    {
        $hash = eZPasswordHash::legacyHash( $password, $type );
        $this->db->query( "INSERT INTO eZUser_User ( ID, Login, Password, Email, Signature, SimultaneousLogins )
                           VALUES ( '$id', '$login', '$hash', '$login@example.org', '', '0' )" );
        return $hash;
    }

    private function row( $id )
    {
        $rows = array();
        $this->db->array_query( $rows, "SELECT * FROM eZUser_User WHERE ID='" . (int) $id . "'" );
        $row = array();
        foreach ( $rows[0] as $key => $value )
        {
            if ( !is_int( $key ) )
                $row[strtolower( $key )] = $value;
        }
        return $row;
    }

    private function upgrade()
    {
        $upgrade = new eZDBUpgrade( $this->db );
        $report = $upgrade->run();
        eZUser::resetPasswordColumns();
        return $report;
    }

    private function authStatus( $login, $password )
    {
        $result = eZUser::authenticate( $login, $password );
        return $result['status'];
    }

    public function testUpgradeIsVersionedAndIdempotent()
    {
        $upgrade = new eZDBUpgrade( $this->db );
        $this->assertContains( self::UPGRADE, $upgrade->available() );
        $this->assertContains( self::UPGRADE, $upgrade->pending() );
        $this->assertFalse( eZUser::hasPasswordColumns( $this->db ) );

        // A dry run changes nothing.
        $report = $upgrade->run( true );
        $this->assertSame( 'would run', $report[self::UPGRADE]['status'] );
        $this->assertFalse( $upgrade->columnExists( 'eZUser_User', 'PasswordHash' ) );
        $this->assertFalse( $upgrade->tableExists( eZDBUpgrade::REGISTRY ) );

        $report = $this->upgrade();
        $this->assertSame( 'done', $report[self::UPGRADE]['status'], print_r( $report, true ) );
        foreach ( array( 'PasswordHash', 'PasswordHashType', 'PasswordExpired', 'PasswordChanged' ) as $column )
            $this->assertTrue( $upgrade->columnExists( 'eZUser_User', $column ), $column );
        $this->assertTrue( eZUser::hasPasswordColumns( $this->db ) );
        $this->assertTrue( $upgrade->isApplied( self::UPGRADE ) );
        $this->assertSame( array(), $upgrade->pending() );

        // Again: nothing to do.
        $this->assertSame( array(), $upgrade->run() );

        // Stopped half way (columns there, not recorded): every statement is skipped.
        $this->db->query( "DELETE FROM " . eZDBUpgrade::REGISTRY );
        $report = $upgrade->run();
        $this->assertSame( 'done', $report[self::UPGRADE]['status'] );
        foreach ( $report[self::UPGRADE]['statements'] as $statement )
            $this->assertSame( 'skipped', $statement['action'], $statement['sql'] );
        $this->assertTrue( $upgrade->isApplied( self::UPGRADE ) );
    }

    public function testEveryEngineHasTheSameUpgrades()
    {
        $names = array();
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'informix' ) as $engine )
        {
            $files = glob( "update/database/upgrade/$engine/*.sql" );
            $names[$engine] = array_map( 'basename', $files );
            $this->assertNotEmpty( $names[$engine], $engine );
            foreach ( $files as $file )
                $this->assertNotEmpty( eZDBUpgrade::splitStatements( file_get_contents( $file ) ), $file );
        }
        $this->assertSame( $names['mysql'], $names['postgresql'] );
        $this->assertSame( $names['mysql'], $names['sqlite'] );
        $this->assertSame( $names['mysql'], $names['informix'] );

        $this->assertSame( array( '2.4.0.9-001-a', '2.4.0.10-001-a', '2.4.0.10-002-a', '2.4.1.0-001-a' ),
                           array_values( (function ( $list ) { usort( $list, array( 'eZDBUpgrade', 'compareNames' ) ); return $list; })(
                               array( '2.4.0.10-002-a', '2.4.1.0-001-a', '2.4.0.9-001-a', '2.4.0.10-001-a' ) ) ) );
    }

    public function testLegacyLoginStillWorksBeforeTheUpgrade()
    {
        $this->legacyUser( 1, 'mysqluser', 'secret', eZPasswordHash::TYPE_MYSQL );
        $this->legacyUser( 2, 'md5user', 'hunter2', eZPasswordHash::TYPE_MD5 );

        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'mysqluser', 'secret' ) );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'md5user', 'hunter2' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'md5user', 'secret' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'nobody', 'secret' ) );
        // Nothing could be stored: the row is unchanged.
        $this->assertSame( eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MYSQL ), $this->row( 1 )['password'] );

        // A new password before the upgrade: the legacy hash, as before.
        $user = new eZUser( 2 );
        $user->setPassword( 'newpass' );
        $this->assertTrue( $user->store() );
        $this->assertSame( eZUser::passwordHash( 'newpass', $this->db ), $this->row( 2 )['password'] );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'md5user', 'newpass' ) );
    }

    public function testMd5UsersAreWrappedThenRehashedAtLogin()
    {
        $mysqlHash = $this->legacyUser( 1, 'mysqluser', 'secret', eZPasswordHash::TYPE_MYSQL );
        $md5Hash = $this->legacyUser( 2, 'md5user', 'hunter2', eZPasswordHash::TYPE_MD5 );
        $this->legacyUser( 3, 'idleuser', 'idle-pass', eZPasswordHash::TYPE_MD5 );
        $this->db->query( "INSERT INTO eZUser_User ( ID, Login, Password, Email, Signature, SimultaneousLogins )
                           VALUES ( '4', 'oldformat', '1a2b3c4d5e6f7a8b', 'o@example.org', '', '0' )" );
        $this->upgrade();

        // Legacy rows keep working after the upgrade, before the conversion.
        $this->assertSame( eZUser::AUTH_OK, eZUser::authenticate( 'idleuser', 'idle-pass' )['status'] );
        // (that login rehashed idleuser; put the legacy hash back for the conversion below)
        $this->db->query( "UPDATE eZUser_User SET Password='" . eZPasswordHash::legacyHash( 'idle-pass', eZPasswordHash::TYPE_MD5 ) . "',
                           PasswordHash=NULL, PasswordHashType='0' WHERE ID='3'" );

        // Dry run first.
        $dry = eZUserPasswordUpgrade::wrapAll( $this->db, true );
        $this->assertSame( 3, $dry['wrapped'] );
        $this->assertSame( $mysqlHash, $this->row( 1 )['password'] );

        // The conversion: all at once.
        $result = eZUserPasswordUpgrade::wrapAll( $this->db, false, 2 );
        $this->assertSame( 3, $result['wrapped'] );
        $this->assertSame( array( 4 ), $result['unknown_ids'] );
        $this->assertSame( array(), $result['failed_ids'] );

        $row = $this->row( 1 );
        $this->assertSame( '', $row['password'] );
        $this->assertSame( eZPasswordHash::TYPE_BCRYPT_MYSQL, (int) $row['passwordhashtype'] );
        $this->assertStringStartsWith( '$2y$', $row['passwordhash'] );
        $this->assertGreaterThan( 0, (int) $row['passwordchanged'] );
        $this->assertSame( eZPasswordHash::TYPE_BCRYPT_MD5, (int) $this->row( 2 )['passwordhashtype'] );
        // No legacy hash is left in the table.
        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM eZUser_User WHERE Password='$mysqlHash' OR Password='$md5Hash'" );
        $this->assertCount( 0, $rows );

        // Idempotent.
        $again = eZUserPasswordUpgrade::wrapAll( $this->db );
        $this->assertSame( 0, $again['wrapped'] );

        $status = eZUserPasswordUpgrade::status( $this->db );
        $this->assertSame( 4, $status['total'] );
        $this->assertSame( 1, $status['types']['bcrypt_mysql'] );
        $this->assertSame( 2, $status['types']['bcrypt_md5'] );
        $this->assertSame( array( 4 ), $status['unknown_ids'] );

        // Wrong passwords and the old hash itself do not log in.
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'mysqluser', 'wrong' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'mysqluser', $mysqlHash ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'oldformat', '1a2b3c4d5e6f7a8b' ) );

        // The next login stores plain password_hash() (php_default).
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'mysqluser', 'secret' ) );
        $row = $this->row( 1 );
        $this->assertSame( eZPasswordHash::TYPE_PHP_DEFAULT, (int) $row['passwordhashtype'] );
        $this->assertTrue( password_verify( 'secret', $row['passwordhash'] ) );
        $this->assertSame( '', $row['password'] );
        $user = eZUser::validateUser( 'md5user', 'hunter2' );
        $this->assertInstanceOf( 'eZUser', $user );
        $this->assertSame( 2, (int) $user->id() );
        $this->assertSame( eZPasswordHash::TYPE_PHP_DEFAULT, (int) $this->row( 2 )['passwordhashtype'] );
        // And keeps logging in.
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'mysqluser', 'secret' ) );

        // idleuser did not log in: still wrapped.
        $this->assertSame( eZPasswordHash::TYPE_BCRYPT_MD5, (int) $this->row( 3 )['passwordhashtype'] );

        // The cost setting changes: the next login stores the password with the new cost.
        eZPasswordHash::setSetting( 'PasswordHashCost', '5' );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'mysqluser', 'secret' ) );
        $this->assertSame( 5, password_get_info( $this->row( 1 )['passwordhash'] )['options']['cost'] );

        // PasswordRehashAtLogin=disabled: a wrapped hash still logs in, and stays wrapped.
        eZPasswordHash::setSetting( 'PasswordRehashAtLogin', 'disabled' );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'idleuser', 'idle-pass' ) );
        $this->assertSame( eZPasswordHash::TYPE_BCRYPT_MD5, (int) $this->row( 3 )['passwordhashtype'] );
    }

    public function testCutoffForcesAResetByEmail()
    {
        $this->legacyUser( 1, 'wrapped', 'secret', eZPasswordHash::TYPE_MYSQL );
        $this->upgrade();
        eZUserPasswordUpgrade::wrapAll( $this->db );
        // A legacy row written after the conversion (by code before 2.4.0.10, an import ...).
        $this->legacyUser( 2, 'plain', 'plain-pass', eZPasswordHash::TYPE_MD5 );

        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', 'enabled' );
        // Plain legacy: refused even with the right password; wrong passwords stay "wrong".
        $this->assertSame( eZUser::AUTH_RESET_REQUIRED, $this->authStatus( 'plain', 'plain-pass' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'plain', 'nope' ) );
        $this->assertFalse( eZUser::validateUser( 'plain', 'plain-pass' ) );
        // The refused hash is not rehashed.
        $this->assertSame( eZPasswordHash::legacyHash( 'plain-pass', eZPasswordHash::TYPE_MD5 ), $this->row( 2 )['password'] );

        // Wrapped hashes are not refused unless asked for ...
        eZPasswordHash::setSetting( 'LegacyPasswordCutoffIncludesWrapped', 'enabled' );
        $this->assertSame( eZUser::AUTH_RESET_REQUIRED, $this->authStatus( 'wrapped', 'secret' ) );
        eZPasswordHash::setSetting( 'LegacyPasswordCutoffIncludesWrapped', null );

        // A date in the future: not yet.
        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', date( 'Y-m-d', time() + 3 * 86400 ) );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'wrapped', 'secret' ) );
        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', 'enabled' );

        // The forced reset: a link by e-mail, a new password, then a normal login.
        $forgot = new eZForgot();
        $forgot->setUserID( 2 );
        $forgot->store();
        $token = $forgot->hash();
        $this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $token );

        // Only a hash of the token is stored.
        $rows = array();
        $this->db->array_query( $rows, "SELECT Hash FROM eZUser_Forgot WHERE UserID='2'" );
        $this->assertCount( 1, $rows );
        $stored = array_values( array_filter( $rows[0], 'is_string', ARRAY_FILTER_USE_KEY ) )[0];
        $this->assertNotSame( $token, $stored );
        $this->assertStringNotContainsString( $stored, $token );

        $check = new eZForgot();
        $forgotID = $check->check( $token );
        $this->assertNotFalse( $forgotID );
        $this->assertTrue( $check->get( $forgotID ) );
        $this->assertSame( 2, (int) $check->userID() );
        $this->assertFalse( $check->check( strtoupper( $token ) ) );
        $this->assertFalse( $check->check( substr( $token, 0, 63 ) . ( $token[63] == 'a' ? 'b' : 'a' ) ) );
        $this->assertFalse( $check->check( $stored ) );

        $user = new eZUser( 2 );
        $user->setPassword( 'brand-new-pass' );
        $this->assertTrue( $user->store() );
        eZForgot::deleteForUser( 2 );
        $this->assertFalse( $check->check( $token ), 'a link works once' );

        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'plain', 'brand-new-pass' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'plain', 'plain-pass' ) );
        $this->assertSame( eZPasswordHash::TYPE_PHP_DEFAULT, (int) $this->row( 2 )['passwordhashtype'] );
    }

    public function testResetLinksExpireAndOnlyTheNewestWorks()
    {
        $this->legacyUser( 1, 'someone', 'secret', eZPasswordHash::TYPE_MYSQL );
        $this->upgrade();

        $first = new eZForgot();
        $first->setUserID( 1 );
        $first->store();
        $firstToken = $first->hash();
        $second = new eZForgot();
        $second->setUserID( 1 );
        $second->store();
        $secondToken = $second->hash();
        $this->assertNotSame( $firstToken, $secondToken );

        $check = new eZForgot();
        $this->assertFalse( $check->check( $firstToken ), 'a newer link replaces the older one' );
        $this->assertNotFalse( $check->check( $secondToken ) );

        // Older than PasswordResetTokenTTL: refused and removed.
        eZPasswordHash::setSetting( 'PasswordResetTokenTTL', '600' );
        $this->db->query( "UPDATE eZUser_Forgot SET Time='" . ( time() - 601 ) . "'" );
        $this->assertFalse( $check->check( $secondToken ) );
        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM eZUser_Forgot" );
        $this->assertCount( 0, $rows );

        foreach ( array( '', 'x', null, array( 'a' ), str_repeat( 'g', 64 ), "' OR '1'='1" ) as $bad )
            $this->assertFalse( $check->check( $bad ) );
    }

    public function testExpiredPasswordMustBeChanged()
    {
        $this->legacyUser( 1, 'expiring', 'secret', eZPasswordHash::TYPE_MYSQL );
        $this->upgrade();
        eZUserPasswordUpgrade::wrapAll( $this->db );

        $this->assertSame( 1, eZUserPasswordUpgrade::setExpired( array( 'login' => 'expiring' ), true, $this->db ) );
        // The right password is "expired"; a wrong one is only "wrong".
        $this->assertSame( eZUser::AUTH_EXPIRED, $this->authStatus( 'expiring', 'secret' ) );
        $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( 'expiring', 'nope' ) );
        $this->assertFalse( eZUser::validateUser( 'expiring', 'secret' ) );

        // The change: a new password_hash(), not expired, then a normal login.
        $user = new eZUser( 1 );
        $this->assertTrue( $user->passwordExpired() );
        $user->setPassword( 'next-pass' );
        $this->assertTrue( $user->store() );
        $this->assertSame( 0, (int) $this->row( 1 )['passwordexpired'] );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'expiring', 'next-pass' ) );

        // PasswordMaxAge: a password older than that many days expires.
        eZPasswordHash::setSetting( 'PasswordMaxAge', '30' );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'expiring', 'next-pass' ) );
        $this->db->query( "UPDATE eZUser_User SET PasswordChanged='" . ( time() - 31 * 86400 ) . "' WHERE ID='1'" );
        $this->assertSame( eZUser::AUTH_EXPIRED, $this->authStatus( 'expiring', 'next-pass' ) );

        // setPasswordExpired() on the object, and the CLI's selections.
        $user = new eZUser( 1 );
        $this->assertTrue( $user->setPasswordExpired( false ) );
        $this->assertSame( 1, eZUserPasswordUpgrade::setExpired( 'all', true, $this->db ) );
        $this->assertSame( 0, eZUserPasswordUpgrade::setExpired( 'legacy', true, $this->db ) );
        $this->assertFalse( eZUserPasswordUpgrade::setExpired( array( 'login' => '' ), true, $this->db ) );
    }

    public function testNewUsersGetPasswordHash()
    {
        $this->upgrade();
        $user = new eZUser();
        $user->setLogin( 'fresh' );
        $user->setPassword( 'fresh-pass' );
        $user->setEmail( 'fresh@example.org' );
        $user->setSignature( '' );
        $this->assertTrue( $user->store() );

        $row = $this->row( $user->id() );
        $this->assertSame( '', $row['password'] );
        $this->assertSame( eZPasswordHash::TYPE_PHP_DEFAULT, (int) $row['passwordhashtype'] );
        $this->assertTrue( password_verify( 'fresh-pass', $row['passwordhash'] ) );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'fresh', 'fresh-pass' ) );

        // A password that cannot be hashed changes nothing.
        $user->setPassword( "bad\0pass" );
        $this->assertFalse( @$user->store() );
        $this->assertSame( eZUser::AUTH_OK, $this->authStatus( 'fresh', 'fresh-pass' ) );
    }

    public function testBadInputIsAWrongPassword()
    {
        $this->legacyUser( 1, 'someone', 'secret', eZPasswordHash::TYPE_MYSQL );
        $this->upgrade();
        foreach ( array( array( '', 'secret' ), array( 'someone', '' ), array( null, null ), array( array( 'someone' ), 'secret' ),
                         array( 'someone', array( 'secret' ) ), array( 'someone', true ), array( "someone' OR '1'='1", 'secret' ) ) as $pair )
            $this->assertSame( eZUser::AUTH_WRONG, $this->authStatus( $pair[0], $pair[1] ) );
    }
}
