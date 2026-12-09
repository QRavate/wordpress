<?php
use PHPUnit\Framework\TestCase;
use QRavate\Site_Identity;

final class SiteIdentityTest extends TestCase {
	public function test_same_site_whatever_the_scheme_www_or_trailing_slash() {
		$saved = Site_Identity::fingerprint( 'https://www.domaine.fr/' );
		$this->assertSame( 'domaine.fr', $saved );
		$this->assertTrue( Site_Identity::same( $saved, 'http://domaine.fr' ) );
		$this->assertTrue( Site_Identity::same( Site_Identity::fingerprint( 'https://domaine.fr/boutique/' ), 'https://www.domaine.fr/boutique' ) );
	}

	public function test_a_copy_is_another_site() {
		$saved = Site_Identity::fingerprint( 'https://domaine.fr' );
		$this->assertFalse( Site_Identity::same( $saved, 'https://staging.domaine.fr' ) );
		$this->assertFalse( Site_Identity::same( $saved, 'https://domaine.fr/test' ) );
		$this->assertFalse( Site_Identity::same( $saved, 'http://localhost:8720' ) );
		$this->assertFalse( Site_Identity::same( '', 'https://domaine.fr' ) );
	}
}
