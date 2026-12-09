<?php
use PHPUnit\Framework\TestCase;
use QRavate\Oauth;

final class OauthTest extends TestCase {
	public function test_return_address_must_be_https_or_on_the_machine_itself() {
		$this->assertTrue( Oauth::secure_admin( 'https://domaine.fr/wp-admin/admin-post.php?action=qravate_oauth' ) );
		$this->assertTrue( Oauth::secure_admin( 'http://localhost:8720/wp-admin/admin-post.php' ) );
		$this->assertTrue( Oauth::secure_admin( 'http://127.0.0.1/wp-admin/admin-post.php' ) );
		$this->assertFalse( Oauth::secure_admin( 'http://domaine.fr/wp-admin/admin-post.php' ) );
		$this->assertFalse( Oauth::secure_admin( 'http://boutique.test:8720/wp-admin/admin-post.php' ) );
	}
}
