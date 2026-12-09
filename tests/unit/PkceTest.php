<?php
use PHPUnit\Framework\TestCase;
use QRavate\Pkce;

final class PkceTest extends TestCase {
	public function test_verifier_is_url_safe_and_long_enough() {
		$verifier = Pkce::random();
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $verifier );
		$this->assertNotSame( $verifier, Pkce::random() );
	}

	public function test_challenge_matches_rfc_7636_example() {
		// RFC 7636, appendix B.
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', Pkce::challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' ) );
	}
}
