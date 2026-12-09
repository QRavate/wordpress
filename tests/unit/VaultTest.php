<?php
use PHPUnit\Framework\TestCase;
use QRavate\Vault;

final class VaultTest extends TestCase {
	public function test_round_trip_and_no_plain_text_stored() {
		$vault  = new Vault( 'salts-of-the-site' );
		$sealed = $vault->seal( 'token-123' );
		$this->assertStringNotContainsString( 'token-123', $sealed );
		$this->assertSame( 'token-123', $vault->open( $sealed ) );
	}

	public function test_other_key_or_garbage_cannot_be_read() {
		$sealed = ( new Vault( 'site-a' ) )->seal( 'token-123' );
		$this->assertNull( ( new Vault( 'site-b' ) )->open( $sealed ) );
		$this->assertNull( ( new Vault( 'site-a' ) )->open( 'not-base64!' ) );
		$this->assertNull( ( new Vault( 'site-a' ) )->open( '' ) );
	}
}
