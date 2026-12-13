<?php
//
// eZPasswordHash: hashing, type detection, wrapping legacy hashes, rehash
// decisions, the legacy cutoff and password age. No database needed.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class PasswordHashTest extends TestCase
{
    protected function setUp(): void
    {
        eZPasswordHash::resetSettings();
        // Fast hashes for the tests; the cost does not change what is tested.
        eZPasswordHash::setSetting( 'PasswordHashCost', '4' );
    }

    protected function tearDown(): void
    {
        eZPasswordHash::resetSettings();
    }

    public function testLegacyHashesAreTheFormatsBasicWrote()
    {
        // MySQL 4.1 PASSWORD('secret') and md5('secret'), as MySQL/MariaDB and PHP give them.
        $this->assertSame( '*14E65567ABDB5135D0CFD9A70B3032C179A49EE7', eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MYSQL ) );
        $this->assertSame( '5ebe2294ecd0e0f08eab7690d2a6ee69', eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MD5 ) );
        // eZUser::passwordHash() (the pre-2.4.0.10 writer) and legacyHash() agree.
        $this->assertSame( eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MYSQL ),
                           '*' . strtoupper( sha1( sha1( 'secret', true ) ) ) );
        $this->assertFalse( eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_PHP_DEFAULT ) );
    }

    public function testTypeDetection()
    {
        $this->assertSame( eZPasswordHash::TYPE_MYSQL, eZPasswordHash::detectLegacyType( '*14E65567ABDB5135D0CFD9A70B3032C179A49EE7' ) );
        $this->assertSame( eZPasswordHash::TYPE_MYSQL, eZPasswordHash::detectLegacyType( '*14e65567abdb5135d0cfd9a70b3032c179a49ee7' ) );
        $this->assertSame( eZPasswordHash::TYPE_MD5, eZPasswordHash::detectLegacyType( '5ebe2294ecd0e0f08eab7690d2a6ee69' ) );
        $this->assertSame( eZPasswordHash::TYPE_MD5, eZPasswordHash::detectLegacyType( ' 5EBE2294ECD0E0F08EAB7690D2A6EE69 ' ) );
        $this->assertFalse( eZPasswordHash::detectLegacyType( '' ) );
        $this->assertFalse( eZPasswordHash::detectLegacyType( '1a2b3c4d5e6f7a8b' ) );              // pre-4.1 OLD_PASSWORD()
        $this->assertFalse( eZPasswordHash::detectLegacyType( password_hash( 'x', PASSWORD_BCRYPT, array( 'cost' => 4 ) ) ) );

        $this->assertTrue( eZPasswordHash::isLegacy( eZPasswordHash::TYPE_LEGACY ) );
        $this->assertTrue( eZPasswordHash::isLegacy( eZPasswordHash::TYPE_MD5 ) );
        $this->assertTrue( eZPasswordHash::isLegacy( eZPasswordHash::TYPE_MYSQL ) );
        $this->assertFalse( eZPasswordHash::isLegacy( eZPasswordHash::TYPE_BCRYPT_MD5 ) );
        $this->assertTrue( eZPasswordHash::isWrapped( eZPasswordHash::TYPE_BCRYPT_MD5 ) );
        $this->assertTrue( eZPasswordHash::isWrapped( eZPasswordHash::TYPE_BCRYPT_MYSQL ) );
        $this->assertFalse( eZPasswordHash::isWrapped( eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertTrue( eZPasswordHash::isModern( eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertTrue( eZPasswordHash::isModern( eZPasswordHash::TYPE_BCRYPT ) );
        $this->assertFalse( eZPasswordHash::isModern( eZPasswordHash::TYPE_MYSQL ) );
    }

    public function testTypeNamesMatchTheExponentialKernelNumbers()
    {
        // The same numbers as the Exponential 6 ezuser.password_hash_type.
        $this->assertSame( 1, eZPasswordHash::typeID( 'md5_password' ) );
        $this->assertSame( 4, eZPasswordHash::typeID( 'mysql' ) );
        $this->assertSame( 6, eZPasswordHash::typeID( 'bcrypt' ) );
        $this->assertSame( 7, eZPasswordHash::typeID( 'php_default' ) );
        $this->assertSame( 8, eZPasswordHash::typeID( 'bcrypt_md5' ) );
        $this->assertSame( 9, eZPasswordHash::typeID( 'bcrypt_mysql' ) );
        $this->assertFalse( eZPasswordHash::typeID( 'sha1' ) );
        foreach ( array( 0, 1, 4, 6, 7, 8, 9 ) as $type )
            $this->assertSame( $type, eZPasswordHash::typeID( eZPasswordHash::typeName( $type ) ) );
    }

    public function testHashAndVerify()
    {
        $hash = eZPasswordHash::hash( 'secret' );
        $this->assertIsString( $hash );
        $this->assertSame( 'bcrypt', password_get_info( $hash )['algoName'] );
        $this->assertTrue( eZPasswordHash::verify( 'secret', $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::verify( 'Secret', $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::verify( '', $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::verify( 'secret', '', eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::verify( array( 'secret' ), $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::verify( true, $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        // A NUL byte: refused for a new password, and never a match (bcrypt throws on PHP 8.4+).
        $this->assertFalse( eZPasswordHash::hash( "sec\0ret" ) );
        $this->assertFalse( eZPasswordHash::verify( "sec\0ret", $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertFalse( eZPasswordHash::hash( '' ) );
        $this->assertFalse( eZPasswordHash::hash( null ) );
    }

    public function testLegacyVerifyIsCaseInsensitiveOnTheStoredHash()
    {
        $mysql = eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MYSQL );
        $md5 = eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MD5 );
        $this->assertTrue( eZPasswordHash::verify( 'secret', $mysql, eZPasswordHash::TYPE_MYSQL ) );
        $this->assertTrue( eZPasswordHash::verify( 'secret', strtolower( $mysql ), eZPasswordHash::TYPE_MYSQL ) );
        $this->assertTrue( eZPasswordHash::verify( 'secret', strtoupper( $md5 ), eZPasswordHash::TYPE_MD5 ) );
        // Type 0: the format says which.
        $this->assertTrue( eZPasswordHash::verify( 'secret', $mysql, eZPasswordHash::TYPE_LEGACY ) );
        $this->assertTrue( eZPasswordHash::verify( 'secret', $md5, eZPasswordHash::TYPE_LEGACY ) );
        $this->assertFalse( eZPasswordHash::verify( 'wrong', $md5, eZPasswordHash::TYPE_LEGACY ) );
        $this->assertFalse( eZPasswordHash::verify( 'secret', 'garbage', eZPasswordHash::TYPE_LEGACY ) );
        // The stored hash typed as the password does not log in.
        $this->assertFalse( eZPasswordHash::verify( $md5, $md5, eZPasswordHash::TYPE_MD5 ) );
    }

    public function testWrapKeepsThePasswordAndHidesTheLegacyHash()
    {
        foreach ( array( eZPasswordHash::TYPE_MYSQL => eZPasswordHash::TYPE_BCRYPT_MYSQL,
                         eZPasswordHash::TYPE_MD5 => eZPasswordHash::TYPE_BCRYPT_MD5 ) as $legacyType => $wrappedType )
        {
            $legacy = eZPasswordHash::legacyHash( 'secret', $legacyType );
            $wrapped = eZPasswordHash::wrap( $legacy );
            $this->assertIsArray( $wrapped );
            list( $hash, $type ) = $wrapped;
            $this->assertSame( $wrappedType, $type );
            $this->assertStringStartsWith( '$2y$', $hash );
            $this->assertStringNotContainsString( ltrim( strtolower( $legacy ), '*' ), strtolower( $hash ) );
            $this->assertTrue( eZPasswordHash::verify( 'secret', $hash, $type ) );
            $this->assertFalse( eZPasswordHash::verify( 'wrong', $hash, $type ) );
            // Knowing the old legacy hash is not enough to log in.
            $this->assertFalse( eZPasswordHash::verify( $legacy, $hash, $type ) );
            // A stored hash in another case wraps to the same password.
            $lower = eZPasswordHash::wrap( strtolower( $legacy ) );
            $this->assertTrue( eZPasswordHash::verify( 'secret', $lower[0], $lower[1] ) );
        }
        $this->assertFalse( eZPasswordHash::wrap( '' ) );
        $this->assertFalse( eZPasswordHash::wrap( 'not a hash' ) );
        $this->assertFalse( eZPasswordHash::wrap( eZPasswordHash::legacyHash( 'secret', eZPasswordHash::TYPE_MD5 ), eZPasswordHash::TYPE_MYSQL ) );
    }

    public function testNeedsRehash()
    {
        $current = eZPasswordHash::hash( 'secret' );
        $this->assertFalse( eZPasswordHash::needsRehash( $current, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        foreach ( array( 0, 1, 4, 6, 8, 9 ) as $type )
            $this->assertTrue( eZPasswordHash::needsRehash( $current, $type ), "type $type" );

        // A change of PasswordHashCost makes the hash out of date.
        eZPasswordHash::setSetting( 'PasswordHashCost', '5' );
        $this->assertTrue( eZPasswordHash::needsRehash( $current, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $this->assertSame( 5, password_get_info( eZPasswordHash::hash( 'secret' ) )['options']['cost'] );

        // Empty cost: PHP's own default.
        eZPasswordHash::setSetting( 'PasswordHashCost', '' );
        $default = password_get_info( password_hash( 'x', PASSWORD_DEFAULT ) )['options']['cost'];
        $this->assertSame( $default, password_get_info( eZPasswordHash::hash( 'secret' ) )['options']['cost'] );

        $this->assertTrue( eZPasswordHash::rehashAtLogin() );
        eZPasswordHash::setSetting( 'PasswordRehashAtLogin', 'disabled' );
        $this->assertFalse( eZPasswordHash::rehashAtLogin() );
    }

    public function testArgonWhenAvailable()
    {
        if ( !defined( 'PASSWORD_ARGON2ID' ) )
            $this->markTestSkipped( 'PHP built without Argon2' );
        eZPasswordHash::setSetting( 'PasswordHashAlgorithm', 'argon2id' );
        $hash = eZPasswordHash::hash( 'secret' );
        $this->assertSame( 'argon2id', password_get_info( $hash )['algoName'] );
        $this->assertTrue( eZPasswordHash::verify( 'secret', $hash, eZPasswordHash::TYPE_PHP_DEFAULT ) );
        $bcrypt = password_hash( 'secret', PASSWORD_BCRYPT, array( 'cost' => 4 ) );
        $this->assertTrue( eZPasswordHash::needsRehash( $bcrypt, eZPasswordHash::TYPE_PHP_DEFAULT ) );
    }

    public function testCutoff()
    {
        $now = mktime( 12, 0, 0, 6, 1, 2027 );
        // Off by default.
        $this->assertFalse( eZPasswordHash::cutoffTime() );
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MYSQL, $now ) );

        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', 'enabled' );
        $this->assertSame( 0, eZPasswordHash::cutoffTime() );
        $this->assertTrue( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MYSQL, $now ) );
        $this->assertTrue( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MD5, $now ) );
        $this->assertTrue( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_LEGACY, $now ) );
        // Wrapped hashes and password_hash() hashes still log in ...
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_BCRYPT_MYSQL, $now ) );
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_PHP_DEFAULT, $now ) );
        // ... unless the wrapped ones are included.
        eZPasswordHash::setSetting( 'LegacyPasswordCutoffIncludesWrapped', 'enabled' );
        $this->assertTrue( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_BCRYPT_MD5, $now ) );
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_PHP_DEFAULT, $now ) );
        eZPasswordHash::setSetting( 'LegacyPasswordCutoffIncludesWrapped', null );

        // A date: from then on.
        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', '2027-06-01' );
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MYSQL, $now - 86400 ) );
        $this->assertTrue( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MYSQL, $now ) );

        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', 'disabled' );
        $this->assertFalse( eZPasswordHash::refusedByCutoff( eZPasswordHash::TYPE_MYSQL, $now ) );

        // A value that cannot be read is not silently off.
        eZPasswordHash::setSetting( 'LegacyPasswordCutoff', 'next tuesday' );
        $this->assertSame( 0, @eZPasswordHash::cutoffTime() );
    }

    public function testMaxAge()
    {
        $now = 2000000000;
        $this->assertFalse( eZPasswordHash::tooOld( $now - 400 * 86400, $now ) );   // 0: never
        eZPasswordHash::setSetting( 'PasswordMaxAge', '90' );
        $this->assertTrue( eZPasswordHash::tooOld( $now - 91 * 86400, $now ) );
        $this->assertFalse( eZPasswordHash::tooOld( $now - 89 * 86400, $now ) );
        $this->assertFalse( eZPasswordHash::tooOld( 0, $now ) );                    // unknown: never
    }

    public function testResetTokenTTL()
    {
        $this->assertSame( 3600, eZPasswordHash::resetTokenTTL() );
        eZPasswordHash::setSetting( 'PasswordResetTokenTTL', '900' );
        $this->assertSame( 900, eZPasswordHash::resetTokenTTL() );
        eZPasswordHash::setSetting( 'PasswordResetTokenTTL', '-5' );
        $this->assertSame( 3600, eZPasswordHash::resetTokenTTL() );
    }

    public function testNoLegacyComparisonWithEqualsOperator()
    {
        // Every comparison of a password or a hash is hash_equals() or password_verify().
        foreach ( array( 'kernel/ezuser/classes/ezpasswordhash.php', 'kernel/ezuser/classes/ezforgot.php' ) as $file )
        {
            $source = file_get_contents( $file );
            $this->assertDoesNotMatchRegularExpression( '/\$(hash|password|stored\w*|token\w*)\s*(===?|!==?)\s*\$/i', $source, $file );
        }
    }
}
