<?php
//
// eZMail with site.ini [eZMailMain] Transport=file: the mail is written as an .eml file and
// not sent. No database needed.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class MailTransportTest extends TestCase
{
    private $dir;
    private $saved = array();

    protected function setUp(): void
    {
        $this->dir = 'var/tmp/ebtest/mail-' . bin2hex( random_bytes( 4 ) );
        $ini = eZINI::instance( 'site.ini' );
        foreach ( array( 'Transport', 'FileTransportDir' ) as $name )
            $this->saved[$name] = $ini->hasVariable( 'eZMailMain', $name ) ? $ini->variable( 'eZMailMain', $name ) : '';
        $ini->setVariable( 'eZMailMain', 'Transport', 'file' );
        $ini->setVariable( 'eZMailMain', 'FileTransportDir', $this->dir );
    }

    protected function tearDown(): void
    {
        $ini = eZINI::instance( 'site.ini' );
        foreach ( $this->saved as $name => $value )
            $ini->setVariable( 'eZMailMain', $name, $value );
        foreach ( glob( $this->dir . '/*.eml' ) ?: array() as $file )
            unlink( $file );
        if ( is_dir( $this->dir ) )
            rmdir( $this->dir );
    }

    public function testTheDefaultIsSendmail()
    {
        eZINI::instance( 'site.ini' )->setVariable( 'eZMailMain', 'Transport', 'sendmail' );
        $this->assertSame( 'sendmail', eZMail::transport() );
    }

    public function testFileTransportWritesTheMailAndSendsNothing()
    {
        $this->assertSame( 'file', eZMail::transport() );

        $mail = new eZMail();
        $mail->setTo( 'someone@example.com' );
        $mail->setFrom( 'site@example.com' );
        $mail->setSubject( "Hello\r\nBcc: injected@example.com" );
        $mail->setBody( "Line one\nLine two" );
        $mail->send();

        $files = glob( $this->dir . '/*.eml' );
        $this->assertCount( 1, $files );
        $text = file_get_contents( $files[0] );
        $this->assertStringContainsString( "To: someone@example.com\r\n", $text );
        $this->assertStringContainsString( "From: site@example.com\r\n", $text );
        // A line break in the subject cannot add a header of its own.
        $this->assertStringNotContainsString( "\r\nBcc: injected", $text );
        $this->assertStringContainsString( "\r\n\r\nLine one\nLine two", $text );
    }
}
